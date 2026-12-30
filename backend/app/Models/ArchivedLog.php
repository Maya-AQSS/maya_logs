<?php

declare(strict_types=1);

namespace App\Models;

use App\Casts\LogMetadata;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Database\Eloquent\SoftDeletes;

#[Fillable([
    'application_id',
    'archived_by_id',
    'error_code_id',
    'severity',
    'message',
    'metadata',
    'description',
    'url_tutorial',
    'original_created_at',
    'archived_at',
])]
class ArchivedLog extends Model
{
    use HasFactory, SoftDeletes;

    const CREATED_AT = null;

    const UPDATED_AT = 'updated_at';

    protected static function booted(): void
    {
        // En hard delete (forceDelete) el registro desaparece para siempre,
        // por lo que los comentarios huérfanos deben eliminarse.
        // La transacción que garantiza atomicidad debe ponerse en el Service
        // que llame a forceDelete(), igual que en ErrorCodeService::delete().

        static::forceDeleting(function (self $archivedLog) {
            $archivedLog->comments()->delete();
        });
    }

    protected function casts(): array
    {
        return [
            'metadata' => LogMetadata::class,
            'original_created_at' => 'datetime',
            'archived_at' => 'datetime',
            'deleted_at' => 'datetime',
            'updated_at' => 'datetime',
        ];
    }

    public function application(): BelongsTo
    {
        return $this->belongsTo(Application::class);
    }

    public function archivedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'archived_by_id');
    }

    public function errorCode(): BelongsTo
    {
        return $this->belongsTo(ErrorCode::class);
    }

    public function comments(): MorphMany
    {
        return $this->morphMany(Comment::class, 'commentable');
    }

    /**
     * Aplica eager loading estándar para vistas de lista y detalle.
     *
     * @param  Builder<ArchivedLog>  $query
     * @return Builder<ArchivedLog>
     */
    #[Scope]
    protected function withStandardRelations(Builder $query): Builder
    {
        return $query->with(['application', 'archivedBy', 'errorCode'])->withCount('comments');
    }

    /**
     * Ordena por una jerarquía de severidad (la regla de dominio la aporta el Service:
     * lista ordenada de mayor a menor prioridad), seguida de archived_at e id para
     * paginación estable. La construcción del CASE/ORDER BY SQL vive aquí, en la capa
     * Eloquent, no en el Service.
     *
     * @param  Builder<ArchivedLog>  $query
     * @param  list<string>  $severityHierarchy  severidades ordenadas de mayor a menor prioridad
     * @param  string  $direction  'asc' o 'desc' (aplica al rango de severidad)
     * @return Builder<ArchivedLog>
     */
    #[Scope]
    protected function orderBySeverityRank(Builder $query, array $severityHierarchy, string $direction): Builder
    {
        $dir = strtoupper($direction) === 'DESC' ? 'DESC' : 'ASC';

        $caseStatement = 'CASE severity ';
        $bindings = [];
        foreach ($severityHierarchy as $rank => $severity) {
            $caseStatement .= 'WHEN ? THEN '.($rank + 1).' ';
            $bindings[] = $severity;
        }
        $caseStatement .= 'ELSE '.(count($severityHierarchy) + 1).' END '.$dir;

        return $query
            ->orderByRaw($caseStatement, $bindings)
            ->orderByDesc('archived_at')
            ->orderByDesc('id');
    }

    public function getMetadataFormattedAttribute(): ?string
    {
        if (! is_array($this->metadata) || $this->metadata === []) {
            return null;
        }

        return json_encode($this->metadata, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }
}
