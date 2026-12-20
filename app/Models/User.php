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
        'username', 'name', 'email', 'password', 'role', 'teacher_id', 'is_active',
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

    /** Teacher accounts only reach their own classes' sessions and attendance. */
    public const TEACHER_ROLE = 'Enseignant';

    public function isTeacher(): bool
    {
        return $this->role === self::TEACHER_ROLE && ! in_array($this->role, self::ADMIN_ROLES, true);
    }

    public function teacher(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo(Teacher::class);
    }

    /** Classes this user may manage sessions and attendance for. */
    public function visibleClasses(): \Illuminate\Database\Eloquent\Builder
    {
        $q = SchoolClass::query()->orderBy('nom');
        if (! $this->isTeacher()) return $q;
        $tid = $this->teacher_id;
        if (! $tid) return $q->whereRaw('1 = 0');
        return $q->where(fn ($w) => $w->where('teacher_id', $tid)
            ->orWhereIn('id', ClassSession::where('teacher_id', $tid)->select('class_id')));
    }

    /** Per-request memo for isAdmin()'s safety-valve query. */
    private ?bool $noAdminExists = null;
}
