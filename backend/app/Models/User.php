<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Auth\Authenticatable;
use Illuminate\Contracts\Auth\Authenticatable as AuthenticatableContract;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\Access\Authorizable;

/**
 * Mapea la vista FDW 'users' → odoo.v_app_users (read-only).
 * PK = res_users.oauth_uid de Odoo, que es el `sub` de Keycloak (D26 R4).
 * Sin timestamps ni password local.
 *
 * Los campos ocultos son PII que no debe salir en una serialización accidental
 * (toArray()/toJson()). Los Resources que necesiten alguno lo leen explícitamente.
 */
#[Fillable([
    'id',
    'email',
    'name',
    'first_name',
    'last_name',
    'username',
    'employee_id',
    'dni',
    'employee_type',
    'is_active',
])]
#[Hidden(['dni', 'employee_id', 'employee_type'])]
#[Table('users', keyType: 'string', incrementing: false, timestamps: false)]
class User extends Model implements \Illuminate\Contracts\Auth\Access\Authorizable, AuthenticatableContract
{
    use Authenticatable, Authorizable, HasFactory;

    protected $casts = [
        'is_active' => 'boolean',
    ];

    public function archivedLogs(): HasMany
    {
        return $this->hasMany(ArchivedLog::class, 'archived_by_id', 'id');
    }

    public function comments(): HasMany
    {
        return $this->hasMany(Comment::class, 'user_id', 'id');
    }
}
