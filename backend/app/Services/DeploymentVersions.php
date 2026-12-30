<?php

declare(strict_types=1);

namespace App\Services;

use App\Dtos\DeploymentStepDto;
use App\Dtos\DeploymentVersionDto;
use App\Enums\DeploymentStatus;
use App\Enums\DeploymentStepState;
use App\Models\DeploymentRelease;
use App\Models\DeploymentState;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/**
 * Las versiones de un servicio, la más nueva primero, con su recorrido: imagen, registry, desarrollo y producción.
 *
 * Junta lo que informa cada agente: las versiones que existen (el de desarrollo) y lo que corre y ha corrido en cada
 * entorno (los dos). No guarda nada.
 */
class DeploymentVersions
{
    /**
     * @param  Collection<int, DeploymentRelease>  $releases  las del servicio, la más nueva primero
     * @param  Collection<string, DeploymentState>  $states  los del servicio, por entorno
     * @param  array<string, array<string, CarbonImmutable>>  $deployed  por entorno y versión, la última vez que se puso
     * @return list<DeploymentVersionDto>
     */
    public function build(Collection $releases, Collection $states, array $deployed): array
    {
        $releases = $releases->values();

        // Lo que corre sale siempre, aunque el agente de desarrollo no lo tenga entre sus versiones.
        foreach ($states as $state) {
            $version = self::plain($state->running_version);
            if ($version !== null && ! $releases->contains('version', $version)) {
                $running = new DeploymentRelease([
                    'service' => $state->service,
                    'version' => $version,
                    'released_at' => $state->deployed_at,
                    'image_status' => DeploymentStatus::Unknown,
                    'registry_status' => DeploymentStatus::Unknown,
                ]);
                $newer = $releases->filter(fn (DeploymentRelease $release): bool => self::isNewerThanRunning($release, $running) === true);
                $releases->splice($newer->isEmpty() ? 0 : $newer->keys()->last() + 1, 0, [$running]);
            }
        }

        return $releases
            ->groupBy(fn (DeploymentRelease $release): string => $release->commit === null
                ? $release->version
                : substr($release->commit, 0, 7))
            ->map(fn (Collection $same): DeploymentVersionDto => $this->version($same, $states, $deployed))
            ->values()
            ->all();
    }

    /**
     * Si una versión es más nueva que otra que corre y que el agente no tiene entre las suyas (`exists` es false): de
     * esa solo se sabe el número y cuándo se puso. Null si no se puede saber.
     */
    public static function isNewerThanRunning(DeploymentRelease $release, DeploymentRelease $running): ?bool
    {
        [$scheme, $number] = self::number($release->version);
        [$runningScheme, $runningNumber] = self::number($running->version);
        if ($scheme !== null && $scheme === $runningScheme) {
            return version_compare($number, $runningNumber, '>');
        }

        // Lo que se publicó después de poner la que corre es más nuevo. Al revés no vale: pudo ser una vuelta atrás.
        return $release->released_at !== null && $running->released_at !== null && $release->released_at->isAfter($running->released_at)
            ? true
            : null;
    }

    /**
     * El número de una etiqueta (`1.2.3`) o de una imagen de `main` (`0.0.0-main.17.gabcdef0`, `19.0-main.19`). Solo se
     * comparan entre sí los de la misma clase.
     *
     * @return array{0: string|null, 1: string}
     */
    private static function number(string $version): array
    {
        return match (true) {
            preg_match('/^\d+(\.\d+)+$/', $version) === 1 => ['tag', $version],
            preg_match('/^(\d+(?:\.\d+)*-main)\.(\d+)(\.|$)/', $version, $match) === 1 => [$match[1], $match[2]],
            default => [null, $version],
        };
    }

    /**
     * @param  Collection<int, DeploymentRelease>  $same
     * @param  Collection<string, DeploymentState>  $states
     * @param  array<string, array<string, CarbonImmutable>>  $deployed
     */
    private function version(Collection $same, Collection $states, array $deployed): DeploymentVersionDto
    {
        /** @var DeploymentRelease $release */
        $release = $same->first(fn (DeploymentRelease $r): bool => $r->tag !== null) ?? $same->first();
        $versions = $same->pluck('version')->all();
        $inRegistry = $this->ownStep($release, 'registry', $release->registry_status);
        $environment = fn (string $name): ?DeploymentStepDto => $states->has($name)
            ? $this->environmentStep($states->get($name), $same, $versions, $deployed[$name] ?? [])
            : null;

        return new DeploymentVersionDto(
            release: $release,
            aliases: array_values(array_diff($versions, [$release->version])),
            image: $this->ownStep($release, 'image', $release->image_status),
            registry: $inRegistry,
            dev: $environment('dev'),
            prod: $environment('prod'),
        );
    }

    /** La imagen o la registry. Mientras esperan, manda lo que dicen sus pasos. */
    private function ownStep(DeploymentRelease $release, string $name, DeploymentStatus $status): DeploymentStepDto
    {
        $stage = $release->stages[$name] ?? null;
        $state = DeploymentStepState::fromStatus($status);
        if ($state === DeploymentStepState::None && $stage !== null) {
            $state = $this->stageState($stage);
        }

        return $this->step($state, $stage, url: $name === 'image' ? $release->image_url : null);
    }

    /**
     * @param  Collection<int, DeploymentRelease>  $same
     * @param  list<string>  $versions
     * @param  array<string, CarbonImmutable>  $deployed
     */
    private function environmentStep(DeploymentState $state, Collection $same, array $versions, array $deployed): DeploymentStepDto
    {
        $current = in_array(self::plain($state->running_version), $versions, true);
        $stage = $state->environment === 'dev' ? $this->latestStage($same) : null;
        $rollout = $state->details['rollout'] ?? null;
        $attempts = array_filter(
            $state->details['history'] ?? [],
            fn (array $entry): bool => in_array($entry['version'], $versions, true),
        );
        $last = $attempts === [] ? null : end($attempts);
        $dates = array_filter([
            $last === null ? null : self::date($last['deployed_at'] ?? null),
            ...array_values(array_intersect_key($deployed, array_flip($versions))),
        ]);
        $at = $dates === [] ? null : max($dates);

        // En marcha: lo que cuenta GitHub, que trae más pasos; si no, lo que se ve en el clúster.
        if ($stage !== null && $this->stageState($stage)->inProgress()) {
            return $this->step($this->stageState($stage), $stage, $current, $at);
        }
        if ($rollout !== null && in_array($rollout['version'], $versions, true)) {
            return $this->step(DeploymentStepState::Running, $rollout, $current, $at, $state->deploy_url);
        }

        if ($current) {
            $down = $state->health === DeploymentStatus::Failed
                || $state->replicas_desired === 0
                || $state->replicas_ready < $state->replicas_desired;

            return $this->step(
                $down ? DeploymentStepState::Failed : DeploymentStepState::Ok,
                $stage,
                true,
                $state->deployed_at ?? $at,
                $state->deploy_url,
                $down ? $state->message : null,
            );
        }

        $failed = ($last['status'] ?? null) === DeploymentStatus::Failed->value
            || ($stage !== null && $this->stageState($stage) === DeploymentStepState::Failed);
        if ($failed) {
            // El motivo del entorno es el de su último intento: solo vale para la última versión que se probó.
            $history = $state->details['history'] ?? [];
            $isLatest = $state->deploy_status === DeploymentStatus::Failed && ($last === null || end($history) === $last
                || in_array($history[count($history) - 2]['version'] ?? null, $versions, true));

            return $this->step(DeploymentStepState::Failed, $stage, false, $at, null, $isLatest ? $state->message : null);
        }

        return $this->step($at === null ? DeploymentStepState::None : DeploymentStepState::Past, $stage, false, $at);
    }

    /**
     * Los pasos de su despliegue más reciente en desarrollo.
     *
     * @param  Collection<int, DeploymentRelease>  $same
     * @return array<string, mixed>|null
     */
    private function latestStage(Collection $same): ?array
    {
        return $same
            ->map(fn (DeploymentRelease $release): ?array => $release->stages['dev'] ?? null)
            ->filter()
            // Uno que espera aún no tiene fecha y es el último que se ha lanzado.
            ->sortByDesc(fn (array $stage): string => $stage['started_at'] ?? '9999')
            ->first();
    }

    /** @param  array<string, mixed>|null  $stage */
    private function step(
        DeploymentStepState $state,
        ?array $stage,
        bool $current = false,
        ?CarbonImmutable $at = null,
        ?string $url = null,
        ?string $message = null,
    ): DeploymentStepDto {
        $running = $state === DeploymentStepState::Running;

        return new DeploymentStepDto(
            state: $state,
            current: $current,
            at: $at,
            url: $url ?? $stage['url'] ?? null,
            message: $message,
            elapsedSeconds: $running ? self::since($stage['started_at'] ?? null) : ($stage['seconds'] ?? null),
            expectedSeconds: $running ? ($stage['expected_seconds'] ?? null) : null,
            percent: $running ? ($stage['percent'] ?? null) : null,
            steps: array_map(fn (array $step): array => [
                'name' => $step['name'],
                'status' => $step['status'],
                'seconds' => $step['status'] === DeploymentStatus::Running->value
                    ? self::since($step['started_at'] ?? null)
                    : ($step['seconds'] ?? null),
                'expected_seconds' => $step['expected_seconds'] ?? null,
            ], $stage['steps'] ?? []),
        );
    }

    /** @param  array<string, mixed>  $stage */
    private function stageState(array $stage): DeploymentStepState
    {
        return DeploymentStepState::fromStatus(DeploymentStatus::from($stage['status']));
    }

    /** Sin el digest que se añade cuando la misma etiqueta lleva otro contenido. */
    private static function plain(?string $version): ?string
    {
        return $version === null ? null : explode('@', $version)[0];
    }

    private static function date(?string $value): ?CarbonImmutable
    {
        return $value === null ? null : CarbonImmutable::parse($value)->setTimezone(config('app.timezone'));
    }

    private static function since(?string $start): ?int
    {
        return $start === null ? null : max(0, (int) round(CarbonImmutable::parse($start)->diffInSeconds(CarbonImmutable::now())));
    }
}
