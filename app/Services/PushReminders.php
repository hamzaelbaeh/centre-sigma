<?php

namespace App\Services;

use App\Models\ClassSession;
use App\Models\PushSubscription;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * Phone notifications for teacher accounts:
 *  - 2 hours before each of their sessions;
 *  - every Monday from 08:00: "enter this week's sessions".
 * Each message goes once (push_log). Runs from the cron (schedule:run) and, as a fallback, at most every
 * 5 minutes when someone opens the site.
 */
class PushReminders
{
    public const BEFORE_MINUTES = 120;

    public static function tick(): void
    {
        if (! WebPush::enabled()) return;
        if (! Cache::add('push-reminders-tick', 1, 240)) return;
        try {
            self::run();
        } catch (\Throwable $e) {
            report($e);
        }
    }

    /** Returns how many notifications went out. */
    public static function run(?Carbon $now = null): int
    {
        if (! WebPush::enabled()) return 0;
        $now ??= ClassSession::localNow();
        $teachers = User::where('role', User::TEACHER_ROLE)->where('is_active', true)->whereNotNull('teacher_id')
            ->whereIn('id', PushSubscription::select('user_id'))->get();
        if ($teachers->isEmpty()) return 0;

        $sent = 0;
        // 1) Two hours before a session.
        $sessions = ClassSession::with('schoolClass')->where('statut', ClassSession::PREVUE)
            ->whereDate('date', '>=', $now->toDateString())->whereDate('date', '<=', $now->copy()->addDay()->toDateString())->get();
        foreach ($sessions as $s) {
            $start = $s->startsAt();
            if ($start->lte($now) || $now->diffInMinutes($start) > self::BEFORE_MINUTES) continue;
            $tid = $s->teacher_id ?: $s->schoolClass?->teacher_id;
            $users = $teachers->where('teacher_id', $tid);
            if ($users->isEmpty() || ! self::once('s'.$s->id.'-2h')) continue;
            $when = $start->isSameDay($now) ? 'اليوم' : 'غدا';
            $sent += WebPush::toUsers($users, 'تذكير بالحصة ⏰',
                'عندك حصة '.($s->schoolClass?->nom ?? '').' '.$when.' مع '.$start->format('H:i').' (حتى '.substr((string) $s->fin, 0, 5).').',
                route('sessions.index', ['class_id' => $s->class_id]));
        }

        // 2) Monday from 08:00: plan the week.
        if ($now->isMonday() && $now->hour >= 8) {
            $week = $now->copy()->startOfWeek();
            foreach ($teachers as $u) {
                if (! self::once('w'.$u->id.'-'.$week->format('o-W'))) continue;
                $count = ClassSession::visibleTo($u)->where('statut', ClassSession::PREVUE)
                    ->whereBetween('date', [$week->toDateString(), $week->copy()->addDays(6)->toDateString()])->count();
                $body = $count
                    ? 'سيمانة جديدة: عندك '.$count.' حصة مبرمجة. تأكد منهم وزيد اللي ناقص.'
                    : 'سيمانة جديدة: دخل الحصص ديالك ديال هاد السيمانة (الأيام والساعات).';
                $sent += WebPush::toUsers([$u], 'دخل حصص السيمانة 📅', $body, route('sessions.index'));
            }
        }
        return $sent;
    }

    /** True the first time a key is seen. */
    private static function once(string $key): bool
    {
        return DB::table('push_log')->insertOrIgnore(['key' => $key, 'created_at' => now()]) === 1;
    }
}
