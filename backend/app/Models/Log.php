<?php

declare(strict_types=1);

namespace App\Models;

use App\Casts\LogMetadata;
use Illuminate\Database\Eloquent\Attributes\Guarded;
use Illuminate\Database\Eloquent\Attributes\WithoutTimestamps;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Guarded(['*'])]
#[WithoutTimestamps]
class Log extends Model
{
    use HasFactory;

    protected function casts(): array
    {
        return [
            'metadata' => LogMetadata::class,
            'resolved' => 'boolean',
            'created_at' => 'datetime',
            'line' => 'integer',
        ];
    }

    /**
     * Disable all CRUD operations on the model
     */
    protected static function booted(): void
    {
        static::creating(fn () => false);
        static::updating(fn () => false);
        static::deleting(fn () => false);
        static::saving(fn () => false);
    }

    public function application(): BelongsTo
    {
        return $this->belongsTo(Application::class);
    }

    public function errorCode(): BelongsTo
    {
        return $this->belongsTo(ErrorCode::class);
    }
}
