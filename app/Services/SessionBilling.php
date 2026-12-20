<?php
namespace App\Services;

use App\Models\Attendance;
use App\Models\Payment;
use App\Models\SessionAdjustment;
use App\Models\Student;
use App\Models\StudentAlert;
use App\Models\Subject;
use Carbon\Carbon;

/**
 * Student status helpers around attendance and payments (unpaid-session suspension, credit, session counts shown on
 * the student page). PRICING NO LONGER LIVES HERE: student invoices are computed by PeriodBilling ("6 periods" system).
 * The per-session pricing (monthly fee / sessions held) and its month-end recomputation were removed.
 * countUpTo()/adjustSessions() remain as information only (they no longer change any invoice).
 */
class SessionBilling
{
    public const SUSPENDED = 'Suspendu temporairement';
    public const WITHDRAWN = 'Retiré';

    public static function studentSubjects(Student $student): array
    {
        $student->loadMissing('subjects');
        $out = [];
        foreach ($student->subjects as $s) {
            $p = $s->pivot->prix ?? null;
            $out[$s->id] = ($p !== null && $p !== '') ? (float) $p : (float) ($s->prix ?? 0);
        }
        return $out;
    }

    /** Credit (advance) the student still has available to deduct from a new invoice. */
    public static function availableCredit(Student $student): float
    {
        $p = Payment::where('student_id', $student->id)->where('statut', '!=', 'Annulé');
        return max(0, round((float) (clone $p)->sum('credit_out') - (float) $p->sum('credit_in'), 2));
    }

    /** Latest manual correction for a student+subject+month. */
    public static function adjustment(int $studentId, int $subjectId, string $periode): ?SessionAdjustment
    {
        return SessionAdjustment::where('student_id', $studentId)->where('subject_id', $subjectId)->where('periode', $periode)
            ->orderByDesc('id')->first();
    }

    /**
     * Sessions counted for a student+subject from the start of the month (or registration) up to $date inclusive.
     * @return array{system:int, count:int, adjusted:bool} system = timetable count, count = effective (with correction)
     */
    public static function countUpTo(Student $student, Subject $subject, string $periode, Carbon $date): array
    {
        $start = Carbon::createFromFormat('Y-m-d', $periode.'-01')->startOfDay();
        $date = $date->copy()->startOfDay();
        $from = $student->date_inscription && $student->date_inscription->gt($start) ? $student->date_inscription->copy()->startOfDay() : $start;
        $system = $date->lt($from) ? 0 : TimetableSnapshot::held($student->class_id, $subject, $from, $date)['held'];
        $adj = self::adjustment($student->id, $subject->id, $periode);
        if (!$adj || $adj->as_of->gt($date)) return ['system' => $system, 'count' => $system, 'adjusted' => false];
        $asOf = $adj->as_of->copy()->startOfDay();
        $after = $date->gt($asOf) ? TimetableSnapshot::held($student->class_id, $subject, $asOf->copy()->addDay()->max($from), $date)['held'] : 0;
        return ['system' => $system, 'count' => $adj->new_count + $after, 'adjusted' => true];
    }

    /** Save a manual correction of the sessions count for the current month (information only, invoices unchanged). */
    public static function adjustSessions(Student $student, Subject $subject, int $newCount, ?string $note, ?int $userId): ?SessionAdjustment
    {
        $periode = today()->format('Y-m');
        $cur = self::countUpTo($student, $subject, $periode, today());
        $adj = SessionAdjustment::create([
            'student_id' => $student->id, 'subject_id' => $subject->id, 'periode' => $periode, 'as_of' => today()->toDateString(),
            'old_count' => $cur['count'], 'new_count' => $newCount, 'user_id' => $userId, 'note' => $note ?: null,
        ]);
        return $adj;
    }

    /** Oldest open invoice (nothing paid counts as unpaid; partial counts as unpaid too). */
    public static function oldestDue(Student $student): ?Payment
    {
        return Payment::where('student_id', $student->id)->activeDue()->orderBy('periode')->first();
    }

    /** Present/late sessions attended while the oldest invoice is still open. */
    public static function unpaidAttended(Student $student): int
    {
        $due = self::oldestDue($student);
        if (!$due) return 0;
        $since = Carbon::createFromFormat('Y-m-d', $due->periode.'-01')->startOfDay();
        if ($student->date_inscription && $student->date_inscription->gt($since)) $since = $student->date_inscription->copy();
        return Attendance::where('student_id', $student->id)->whereIn('status', ['present', 'retard'])
            ->whereDate('date', '>=', $since->toDateString())->count();
    }

    /**
     * Called after attendance is saved. 2nd unpaid session => an alert in the bell, nothing more
     * (owner, 2026-12-20: no automatic suspension; the staff decides). One alert per student and due month.
     */
    public static function checkAfterAttendance(Student $student): void
    {
        if ($student->statut !== 'Actif') return;
        if (self::unpaidAttended($student) < 2) return;
        $due = self::oldestDue($student);
        $message = $student->full_name.' حضر جوج حصص أو كثر وباقي عليه فاتورة '.$due->periode.' — تنبيه فقط، بلا توقيف';
        if (StudentAlert::where('student_id', $student->id)->where('type', 'second_unpaid')->where('message', $message)->exists()) return;
        StudentAlert::create(['student_id' => $student->id, 'type' => 'second_unpaid', 'message' => $message]);
    }

    /** Called after a payment: if nothing is due anymore, reactivate. */
    public static function checkAfterPayment(Student $student): void
    {
        if ($student->statut === self::SUSPENDED && !self::oldestDue($student)) {
            $student->update(['statut' => 'Actif', 'suspendu_at' => null]);
            StudentAlert::where('student_id', $student->id)->whereNull('read_at')->update(['read_at' => now()]);
        }
    }
}
