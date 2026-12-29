<?php
namespace App\Services;

use App\Models\Payment;
use App\Models\PaymentTransaction;
use App\Models\SchoolClass;
use App\Models\SchoolYear;
use App\Models\Student;
use App\Models\Subject;
use Carbon\Carbon;
use Carbon\CarbonInterface;

/**
 * Student invoices — "6 periods" system (replaces the per-session pricing of SessionBilling).
 *
 *  - A month is split into 6 periods: days 1-5, 6-10, 11-15, 16-20, 21-25, 26-end of month.
 *  - Mid-month: starting on day 13, 14, 15 or 16 is billed as half the month (3 periods), director's rule.
 *  - For a month, each subject costs  monthly price (student_subject.prix) x periods / 6, where periods = number of
 *    periods from the one containing the student's start date up to period 6 (day 1-5 => 6/6 = full price,
 *    day 26+ => 1/6). Following months are full price.
 *  - Start date = the later of the student's date_inscription and his class's date_debut (class start).
 *  - NO invoice while the student has no class, or his class has not started yet (date_debut in the future).
 *    A class without date_debut is treated as already running (bill from the later of month start and date_inscription).
 *  - Starting on day 25 or later (FREE_FROM_DAY) costs nothing that month: the first invoice is the next month, full.
 *  - Amounts are rounded to 2 decimals per subject; 6/6 is exactly the monthly price.
 * Teacher pay is not concerned here.
 */
class PeriodBilling
{
    public const PERIODS = 6;
    /** First day of each period. */
    public const PERIOD_STARTS = [1, 6, 11, 16, 21, 26];

    /** Period number (1..6) containing a day of the month. */
    public static function periodOf(int $day): int
    {
        $n = 1;
        foreach (self::PERIOD_STARTS as $i => $first) {
            if ($day >= $first) $n = $i + 1;
        }
        return $n;
    }

    /** Starting on or after this day of the month costs nothing that month: billing begins the next month. */
    public const FREE_FROM_DAY = 25;

    /** Starting between this day and the 16th = half the month (3 periods), like starting on the 16th. */
    public const HALF_FROM_DAY = 13;

    /** Periods billed when starting on $day: from its period to period 6 inclusive (0 from FREE_FROM_DAY on). */
    public static function periodsFrom(int $day): int
    {
        if ($day >= self::FREE_FROM_DAY) return 0;
        if ($day >= self::HALF_FROM_DAY && $day < 16) $day = 16;
        return self::PERIODS - self::periodOf($day) + 1;
    }

    /** Amount for one subject: monthly x periods / 6, rounded to 2 decimals (6 periods = exact monthly price). */
    public static function amount(float $monthly, int $periods): float
    {
        $periods = max(0, min(self::PERIODS, $periods));
        if ($periods === self::PERIODS) return round($monthly, 2);
        return round($monthly * $periods / self::PERIODS, 2);
    }

    /**
     * First billable day of month $periode, or null when nothing is owed that month
     * (no class, class not started, class/student starting after that month).
     */
    public static function billingStart(?SchoolClass $class, ?CarbonInterface $inscription, string $periode): ?Carbon
    {
        if (!$class) return null;
        $monthStart = Carbon::createFromFormat('Y-m-d', $periode.'-01')->startOfDay();
        $monthEnd = $monthStart->copy()->endOfMonth()->startOfDay();
        $start = $monthStart->copy();
        if ($class->date_debut && $class->date_debut->gt($start)) $start = $class->date_debut->copy()->startOfDay();
        if ($inscription && Carbon::parse($inscription)->startOfDay()->gt($start)) $start = Carbon::parse($inscription)->startOfDay();
        return $start->gt($monthEnd) ? null : $start;
    }

    /**
     * For each subject, the class that teaches it among $classes (each class teaches ONE subject; a student is never in
     * two classes of the same subject). A subject that none of the student's classes teaches is never invoiced, even when
     * one of his classes has no subject chosen yet (that class bills nothing until its subject is set).
     * @param \Illuminate\Support\Collection<SchoolClass> $classes ordered, primary class first
     * @return array<int, ?SchoolClass> subject_id => class (null = no class teaches it => not invoiced)
     */
    public static function subjectClasses($classes, array $subjectIds): array
    {
        $classes = collect($classes)->filter()->values();
        $classes->each(fn ($c) => $c->loadMissing('subjects'));
        $map = [];
        foreach ($subjectIds as $id) {
            $map[(int) $id] = $classes->first(fn ($c) => $c->subjects->contains('id', (int) $id));
        }
        return $map;
    }

    /** Load classes by id keeping the given order (primary first). */
    private static function classesInOrder(array $ids)
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', $ids))));
        if (!$ids) return collect();
        $found = SchoolClass::with('subjects')->whereIn('id', $ids)->get()->keyBy('id');
        return collect($ids)->map(fn ($id) => $found[$id] ?? null)->filter()->values();
    }

    /**
     * Invoice lines for month $periode. Each subject is billed from ITS OWN start: the later of the student's
     * registration date and the start date of the class teaching that subject (class without date = already running;
     * subject taught by none of the student's classes = 0, not invoiced).
     * @param int|array|null $classIds the student's class ids, primary first
     * @param array $subjects [subject_id => monthly prix]
     * @param CarbonInterface|null $inscription student's registration date (null = no constraint)
     * @return array{active:bool, start:?string, lines:array, total:float, full:float, periods:int, periode:string}
     */
    public static function breakdown(int|array|null $classIds, array $subjects, string $periode, ?CarbonInterface $inscription = null): array
    {
        $classes = self::classesInOrder((array) $classIds);
        $bySubject = self::subjectClasses($classes, array_keys($subjects));
        $models = Subject::whereIn('id', array_keys($subjects))->get()->keyBy('id');
        $lines = [];
        $total = 0.0; $full = 0.0; $starts = []; $maxPeriods = 0;
        foreach ($subjects as $id => $prix) {
            $sub = $models[$id] ?? null;
            if (!$sub) continue;
            $prix = (float) $prix;
            $class = $bySubject[(int) $id] ?? null;
            $start = self::billingStart($class, $inscription, $periode);
            $periods = $start ? self::periodsFrom($start->day) : 0;
            $amount = self::amount($prix, $periods);
            $lines[] = [
                'subject_id' => (int) $id, 'subject' => $sub->nom, 'monthly' => $prix,
                'periods' => $periods, 'periods_month' => self::PERIODS,
                'period_price' => round($prix / self::PERIODS, 2), 'amount' => $amount,
                'from' => $start?->toDateString(), 'class_id' => $class?->id, 'method' => 'periods',
            ];
            if ($start) $starts[] = $start->toDateString();
            $maxPeriods = max($maxPeriods, $periods);
            $total += $amount; $full += $prix;
        }
        sort($starts);
        $primary = $classes->first();
        return [
            'active' => (bool) $starts, 'start' => $starts[0] ?? null, 'class_start' => $primary?->date_debut?->toDateString(),
            'lines' => $lines, 'total' => round($total, 2), 'full' => round($full, 2), 'periods' => $maxPeriods, 'periode' => $periode,
        ];
    }

    /** The student's class ids, primary class first. */
    public static function studentClassIds(Student $student): array
    {
        $ids = $student->schoolClasses()->orderBy('classes.id')->pluck('classes.id')->all();
        if ($student->class_id) $ids = array_merge([(int) $student->class_id], array_diff($ids, [(int) $student->class_id]));
        return $ids;
    }

    /** What the student owes for month $periode: the month corrected by hand when there is one (StudentMonths), else automatic. */
    public static function forStudent(Student $student, string $periode): array
    {
        return StudentMonths::resolve($student, $periode, self::automatic($student, $periode));
    }

    /** From the student's current subjects, classes and changes of subject, without any correction by hand. */
    public static function automatic(Student $student, string $periode): array
    {
        return self::forStudentWith($student, $periode, SessionBilling::studentSubjects($student), self::studentClassIds($student), SubjectSwitches::of($student));
    }

    /** Same, with given subjects/classes/changes of subject (used to preview a change before saving it). */
    public static function forStudentWith(Student $student, string $periode, array $subjects, array $classIds, $switches): array
    {
        $b = self::breakdown($classIds, Discounts::apply($student, $periode, $subjects), $periode, $student->date_inscription);
        return SubjectSwitches::applyTo($b, $student, $switches, $periode);
    }

    /** Money split of an invoice: [paye, credit_out, credit_used] from amount owed, credit available and cash received. */
    private static function split(float $owed, float $creditIn, float $cash): array
    {
        $creditUsed = min($creditIn, $owed);
        $net = max(0, $owed - $creditUsed);
        return [round(min($cash, $net) + $creditUsed, 2), max(0, round($cash - $net, 2)), $creditUsed];
    }

    private static function statut(float $paye, float $owed): string
    {
        return $paye <= 0 && $owed > 0 ? 'Non payé' : ($paye >= $owed ? 'Soldé' : 'Partiel');
    }

    public static function hasInvoice(Student $student, string $periode): bool
    {
        return Payment::where('student_id', $student->id)->where('type', 'Mensualité')
            ->where('periode', $periode)->where('statut', '!=', 'Annulé')->exists();
    }

    /**
     * Create the monthly invoice of $periode for a student (null when nothing is owed: class not active, no subjects...).
     * Credit left from older invoices is deducted. $cash = cash received now (capped at the full month; any excess
     * over the amount owed becomes credit for the next month).
     */
    public static function createInvoice(Student $student, string $periode, float $cash = 0, ?int $yearId = null): ?Payment
    {
        $b = self::forStudent($student, $periode);
        if (!$b['active'] || $b['total'] <= 0) return null;
        $owed = $b['total'];
        $cash = min(max(0, $cash), $b['full']);
        [$paye, $creditOut, $creditIn] = self::split($owed, min(SessionBilling::availableCredit($student), $owed), $cash);
        $payment = Payment::create([
            'student_id' => $student->id, 'type' => 'Mensualité', 'montant' => $owed, 'paye' => $paye,
            'full_amount' => $b['full'], 'credit_in' => $creditIn, 'credit_out' => $creditOut, 'estimated' => false,
            'periode' => $periode, 'sessions' => null, 'details' => $b['lines'],
            'statut' => self::statut($paye, $owed),
            'school_year_id' => $yearId ?? $student->school_year_id,
        ]);
        if ($cash > 0) {
            PaymentTransaction::create(['payment_id' => $payment->id, 'date' => now()->toDateString(), 'montant' => $cash, 'mode' => 'Espèces']);
        }
        return $payment;
    }

    /**
     * Cash received at registration (or later) is always stored as its own payment (type Acompte).
     * credit_out makes SessionBilling::availableCredit apply it to the next invoice(s).
     * Never returns null when $cash > 0 — independent of class / invoice.
     */
    public static function recordAdvance(Student $student, float $cash, string $mode = 'Espèces', ?string $date = null, ?string $reference = null, ?string $periode = null, ?int $userId = null): ?Payment
    {
        $cash = round(max(0, $cash), 2);
        if ($cash <= 0) return null;
        $date = $date ?: now()->toDateString();
        $periode = $periode ?: Carbon::parse($date)->format('Y-m');
        $payment = Payment::create([
            'student_id' => $student->id,
            'type' => 'Acompte',
            'montant' => $cash,
            'paye' => $cash,
            'full_amount' => $cash,
            'credit_in' => 0,
            'credit_out' => $cash,
            'estimated' => false,
            'periode' => $periode,
            'sessions' => null,
            'details' => ['source' => 'registration'],
            'statut' => 'Soldé',
            'school_year_id' => $student->school_year_id,
        ]);
        PaymentTransaction::create([
            'payment_id' => $payment->id,
            'date' => $date,
            'montant' => $cash,
            'mode' => $mode !== '' ? $mode : 'Espèces',
            'reference' => $reference,
            'user_id' => $userId,
        ]);
        return $payment;
    }

    /**
     * Re-bill month $periode for a student after a change of subjects/classes (on request only).
     * The current invoice is cancelled; cash already received on it becomes credit (Acompte, no new transaction)
     * and credit it used is released; a new invoice is then created from the current subjects (credit deducted).
     * @return array{changed:bool, old:?float, new:?float}
     */
    public static function rebillMonth(Student $student, string $periode): array
    {
        $old = Payment::where('student_id', $student->id)->where('type', 'Mensualité')
            ->where('periode', $periode)->where('statut', '!=', 'Annulé')->latest('id')->first();
        $b = self::forStudent($student, $periode);
        $newTotal = $b['active'] ? round((float) $b['total'], 2) : 0.0;
        if ($old && abs((float) $old->montant - $newTotal) < 0.005) {
            return ['changed' => false, 'old' => (float) $old->montant, 'new' => $newTotal];
        }
        if (!$old && $newTotal <= 0) {
            return ['changed' => false, 'old' => null, 'new' => 0.0];
        }
        $new = \Illuminate\Support\Facades\DB::transaction(function () use ($student, $periode, $old) {
            if ($old) {
                $old->statut = 'Annulé';
                $old->save();
                $cash = round((float) $old->transactions()->sum('montant'), 2);
                if ($cash > 0) {
                    Payment::create([
                        'student_id' => $student->id, 'type' => 'Acompte',
                        'montant' => $cash, 'paye' => $cash, 'full_amount' => $cash,
                        'credit_in' => 0, 'credit_out' => $cash, 'estimated' => false,
                        'periode' => $periode, 'sessions' => null,
                        'details' => ['source' => 'rebill', 'payment_id' => $old->id],
                        'statut' => 'Soldé', 'school_year_id' => $old->school_year_id,
                    ]);
                }
            }
            return self::createInvoice($student->fresh(), $periode, 0, $old?->school_year_id);
        });
        return ['changed' => true, 'old' => $old ? (float) $old->montant : null, 'new' => $new ? (float) $new->montant : 0.0];
    }

    /**
     * Spread a student's credit (advances and overpaid invoices) over the open monthly invoices again,
     * OLDEST month first. Cash paid on an invoice stays on it; only the credit part (credit_in) moves.
     * Totals never change: what the student paid and still owes stay the same, only which month shows it.
     * @return array<int, array{periode:string, before:float, after:float}> invoices whose paid amount changed
     */
    public static function rebalanceCredit(Student $student): array
    {
        return \Illuminate\Support\Facades\DB::transaction(function () use ($student) {
            $all = Payment::where('student_id', $student->id)->where('statut', '!=', 'Annulé')->lockForUpdate()->get();
            $pool = round((float) $all->sum('credit_out'), 2);
            $changes = [];
            $invoices = $all->where('type', 'Mensualité')->sortBy(fn ($p) => $p->periode.'-'.str_pad((string) $p->id, 9, '0', STR_PAD_LEFT));
            foreach ($invoices as $p) {
                $cash = round((float) $p->transactions()->sum('montant') - (float) $p->credit_out, 2);
                $cash = max(0, min($cash, (float) $p->montant));
                $use = round(max(0, min((float) $p->montant - $cash, $pool)), 2);
                $pool = round($pool - $use, 2);
                $paye = round($cash + $use, 2);
                if (abs($paye - (float) $p->paye) > 0.005 || abs($use - (float) $p->credit_in) > 0.005) {
                    $changes[] = ['periode' => $p->periode, 'before' => (float) $p->paye, 'after' => $paye];
                    $p->credit_in = $use;
                    $p->paye = $paye;
                    $p->refreshStatut();
                    $p->save();
                }
            }
            return $changes;
        });
    }

    /** Students that can be invoiced (suspended "Suspendu"/withdrawn/etc. are never invoiced). */
    private static function billableStudents()
    {
        return Student::with(['subjects', 'schoolClass'])
            ->whereIn('statut', ['Actif', SessionBilling::SUSPENDED])
            ->whereNotNull('class_id');
    }

    /**
     * Create the missing invoices of month $periode for every billable student (month-end cron / "Générer" button).
     * Students whose class is not active that month get nothing. Existing invoices are never touched.
     * @return int invoices created
     */
    public static function generateMonth(string $periode, $students = null): int
    {
        $year = SchoolYear::active();
        $created = 0;
        foreach ($students ?? self::billableStudents()->get() as $student) {
            if (self::hasInvoice($student, $periode)) continue;
            if (self::createInvoice($student, $periode, 0, $year?->id)) $created++;
        }
        return $created;
    }

    /**
     * A class just got (or changed) its start date: create the CURRENT month's missing invoices of its students
     * (prorated by period when the class started this month). Earlier months are never generated automatically
     * (use "Générer les mensualités" with the month if needed). Existing invoices are not touched.
     */
    public static function generateForClass(SchoolClass $class): int
    {
        if (!$class->date_debut || $class->date_debut->gt(today())) return 0;
        $students = self::billableStudents()->where(fn ($q) => $q->where('class_id', $class->id)
            ->orWhereHas('schoolClasses', fn ($c) => $c->where('classes.id', $class->id)))->get();
        return self::generateMonth(today()->format('Y-m'), $students);
    }
}
