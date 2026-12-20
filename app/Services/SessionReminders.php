<?php

namespace App\Services;

use App\Models\ClassSession;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Schema;

/**
 * Reminders shown in the bell, computed on each page load (no cron needed on the host):
 *  - "attendance": a session is over and nobody recorded its attendance yet;
 *  - "plan": a running class has no session planned in the next 7 days.
 * A teacher account only gets the reminders of its own classes.
 */
class SessionReminders
{
    /** Older sessions without attendance stop nagging after this many days. */
    public const LOOKBACK_DAYS = 60;

    /** Days ahead a class must have at least one planned session. */
    public const PLAN_DAYS = 7;

    /** @return Collection<int, array{type:string, text:string, url:string, sort:string}> */
    public static function for(?User $user): Collection
    {
        if (! $user || ! Schema::hasTable('class_sessions')) return collect();
        return self::attendance($user)->concat(self::planning($user))->values();
    }

    public static function count(?User $user): int
    {
        return self::for($user)->count();
    }

    /** Past sessions still waiting for their attendance, oldest first. */
    public static function attendance(User $user): Collection
    {
        $now = ClassSession::localNow();
        return ClassSession::with(['schoolClass', 'subject'])
            ->visibleTo($user)
            ->where('statut', ClassSession::PREVUE)
            ->whereNull('attendance_taken_at')
            ->whereDate('date', '>=', $now->copy()->subDays(self::LOOKBACK_DAYS)->toDateString())
            ->whereDate('date', '<=', $now->toDateString())
            ->orderBy('date')->orderBy('debut')
            ->get()
            ->filter(fn (ClassSession $s) => $s->needsAttendance($now))
            ->map(fn (ClassSession $s) => [
                'type' => 'attendance',
                'text' => 'خاصك تسجل الغياب: '.($s->schoolClass?->nom ?? '—').' — حصة '.$s->label(),
                'url' => route('sessions.attendance', $s),
                'sort' => '0'.$s->startsAt()->format('YmdHi'),
            ])->values();
    }

    /** Running classes (with active students) that have nothing planned in the coming days. */
    public static function planning(User $user): Collection
    {
        $today = ClassSession::localNow()->startOfDay();
        $until = $today->copy()->addDays(self::PLAN_DAYS - 1);
        $planned = ClassSession::where('statut', ClassSession::PREVUE)
            ->whereDate('date', '>=', $today->toDateString())
            ->whereDate('date', '<=', $until->toDateString())
            ->pluck('class_id')->unique()->all();

        return $user->visibleClasses()
            ->where(fn ($q) => $q->whereNull('date_debut')->orWhereDate('date_debut', '<=', $until->toDateString()))
            ->whereHas('students', fn ($q) => $q->where('students.statut', 'Actif'))
            ->whereNotIn('id', $planned)
            ->get()
            ->map(fn ($c) => [
                'type' => 'plan',
                'text' => 'خاصك تدخل الحصص: '.$c->nom.' — ما كاين حتى حصة مبرمجة فـ'.self::PLAN_DAYS.' أيام الجاية',
                'url' => route('sessions.index', ['class_id' => $c->id]),
                'sort' => '1'.$c->nom,
            ])->values();
    }
}
