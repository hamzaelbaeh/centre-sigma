<?php

namespace App\Models;

use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable;

    protected $fillable = [
        'username', 'name', 'email', 'password', 'role', 'is_active',
    ];

    protected $hidden = [
        'password', 'remember_token',
    ];

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'is_active' => 'boolean',
        ];
    }

    public function getAuthIdentifierName(): string
    {
        return 'id';
    }

    /** Roles offered in the users form. */
    public const ROLES = ['Administrateur', 'Direction', 'Comptable', 'Secrétaire', 'Enseignant', 'Surveillant'];

    /** Roles that may manage users, settings, school years, staff, payroll and delete students. */
    public const ADMIN_ROLES = ['Administrateur', 'Direction'];

    /**
     * Admin check. Safety valve: while no active user holds an admin role (e.g. an older database
     * whose roles were never set), every active user keeps admin rights so nobody gets locked out.
     */
    public function isAdmin(): bool
    {
        if (in_array($this->role, self::ADMIN_ROLES, true)) return true;
        return $this->noAdminExists ??= ! static::where('is_active', true)->whereIn('role', self::ADMIN_ROLES)->exists();
    }

    /** Roles that see the centre's totals (student count, turnover, collected, reports). Others only see their own cash. */
    public const TOTALS_ROLES = ['Administrateur', 'Direction', 'Comptable'];

    public function seesTotals(): bool
    {
        return $this->isAdmin() || in_array($this->role, self::TOTALS_ROLES, true);
    }

    /** Per-request memo for isAdmin()'s safety-valve query. */
    private ?bool $noAdminExists = null;
}
