<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Health\JwtConfigHealthCheck;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Maya\Http\Controllers\AbstractHealthCheckController;
use Maya\Http\Health\DatabaseHealthCheck;
use Maya\Http\Health\FdwHealthCheck;
use Maya\Http\Health\HealthCheck;
use Maya\Http\Health\RedisHealthCheck;
use Throwable;

class HealthCheckController extends AbstractHealthCheckController
{
    /**
     * Todo lo que usa la app: si falta la vista de permisos, ninguna ruta con permiso responde.
     *
     * @return array<int, HealthCheck>
     */
    protected function checks(): array
    {
        return [
            ...$this->readinessChecks(),
            $this->withoutDetails(new RedisHealthCheck),
            $this->withoutDetails(new FdwHealthCheck('user_resolved_permissions', 'maya_auth')),
            $this->withoutDetails(new FdwHealthCheck('users', 'odoo')),
            $this->withoutDetails(new FdwHealthCheck('notification_rules', 'dashboard')),
        ];
    }

    /**
     * Retirar el pod no arregla Redis ni las bases de las otras apps, y los retiraría todos a la vez.
     *
     * @return array<int, HealthCheck>
     */
    protected function readinessChecks(): array
    {
        return [
            $this->withoutDetails(new DatabaseHealthCheck),
            $this->withoutDetails(new JwtConfigHealthCheck),
        ];
    }

    /**
     * `/health` es público y el mensaje del error dice qué servidores hay detrás: va al log, una vez
     * por minuto. Desde la 0.24 lo hace shared-http-laravel y este método sobra.
     */
    private function withoutDetails(HealthCheck $check): HealthCheck
    {
        return new readonly class($check) implements HealthCheck
        {
            public function __construct(private HealthCheck $check) {}

            public function name(): string
            {
                return $this->check->name();
            }

            public function check(): array
            {
                $result = $this->check->check();
                if ($result['status'] !== 'ok' && $this->isFirstInAMinute()) {
                    Log::warning('Health check failed', ['check' => $this->name(), 'detail' => $result['message'] ?? null]);
                }

                return ['status' => $result['status']];
            }

            private function isFirstInAMinute(): bool
            {
                $key = "health_failure:{$this->name()}";

                try {
                    return Cache::add($key, 1, 60);
                } catch (Throwable) {
                    // Lo que falla puede ser la propia caché: el límite pasa a los ficheros de este pod.
                    return rescue(fn (): bool => Cache::store('file')->add($key, 1, 60), true, false);
                }
            }
        };
    }
}
