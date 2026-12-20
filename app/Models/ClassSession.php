<?php

namespace App\Models;

use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** One dated meeting of a class (date + start/end hour), in the centre's local time. */
class ClassSession extends Model
{
    /** Times are typed and shown in Morocco's local time, whatever the app timezone is. */
    public const TZ = 'Africa/Casablanca';

    public const PREVUE = 'prevue';
    public const ANNULEE = 'annulee';

    protected $fillable = [
        'class_id', 'subject_id', 'teacher_id', 'date', 'debut', 'fin', 'salle', 'statut',
        'attendance_taken_at', 'attendance_by', 'created_by',
    ];

    protected function casts(): array
    {
        return ['date' => 'date', 'attendance_taken_at' => 'datetime'];
    }

    public function schoolClass(): BelongsTo { return $this->belongsTo(SchoolClass::class, 'class_id'); }
    public function subject(): BelongsTo { return $this->belongsTo(Subject::class); }
    public function teacher(): BelongsTo { return $this->belongsTo(Teacher::class); }
    public function attendances(): HasMany { return $this->hasMany(Attendance::class, 'class_session_id'); }

    public static function localNow(): Carbon
    {
        return Carbon::now(self::TZ);
    }

    public function startsAt(): Carbon
    {
        return Carbon::parse($this->date->format('Y-m-d').' '.substr((string) $this->debut, 0, 5), self::TZ);
    }

    public function endsAt(): Carbon
    {
        return Carbon::parse($this->date->format('Y-m-d').' '.substr((string) $this->fin, 0, 5), self::TZ);
    }

    public function isCancelled(): bool { return $this->statut === self::ANNULEE; }

    /** The session already took place (its end hour has passed). */
    public function isOver(?Carbon $now = null): bool
    {
        return $this->endsAt()->lte($now ?? self::localNow());
    }

    /** Past, not cancelled, and nobody recorded the attendance yet. */
    public function needsAttendance(?Carbon $now = null): bool
    {
        return ! $this->isCancelled() && $this->attendance_taken_at === null && $this->isOver($now);
    }

    public function label(): string
    {
        return $this->date->format('d/m/Y').' '.substr((string) $this->debut, 0, 5).'-'.substr((string) $this->fin, 0, 5);
    }

    /** Sessions a user may see: everything, or for a teacher account only the classes/sessions they teach. */
    public function scopeVisibleTo(Builder $q, ?User $user): Builder
    {
        if (! $user || ! $user->isTeacher()) return $q;
        $tid = $user->teacher_id;
        if (! $tid) return $q->whereRaw('1 = 0');
        return $q->where(function ($w) use ($tid) {
            $w->where('class_sessions.teacher_id', $tid)
              ->orWhereIn('class_sessions.class_id', SchoolClass::where('teacher_id', $tid)->select('id'));
        });
    }
}
