<?php

declare(strict_types=1);

namespace App\Services;

use App\Enums\ApplicationPluckScope;
use App\Repositories\Contracts\ApplicationRepositoryInterface;
use App\Services\Contracts\ApplicationServiceInterface;
use Illuminate\Support\Collection;
use Maya\Platform\Support\CachesFilterOptions;

class ApplicationService implements ApplicationServiceInterface
{
    use CachesFilterOptions;

    private const CACHE_TTL_SECONDS = 300;

    public function __construct(
        private ApplicationRepositoryInterface $applicationRepository
    ) {}

    public function pluckForFilter(ApplicationPluckScope $scope): Collection
    {
        // Se guarda el array y no la Collection: `cache.serializable_classes` impide recuperar objetos.
        // La clave va versionada: si cambia lo que guarda el closure, hay que subir el sufijo.
        return collect($this->rememberFilterOptions(
            'applications:pluck_for_filter:v3:'.$scope->value,
            self::CACHE_TTL_SECONDS,
            fn (): array => $this->applicationRepository->pluckForFilter($scope)->all(),
        ));
    }
}
