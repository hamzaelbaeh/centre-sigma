<?php
namespace App\Services;

use App\Models\Payment;
use App\Models\SchoolClass;
use App\Models\Student;
use App\Models\Subject;
use App\Models\SubjectSwitch;
use Carbon\Carbon;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Changing a subject with a stop date and a start date (owner, 2026-12-27).
 *  - months before the stop month keep the OLD subject, whatever is edited later;
 *  - stop month: the old subject is billed up to the period containing its last day, the new subject takes the
 *    remaining periods, so a student who was already active pays the same number of periods as without the change
 *    (the "from day 25 = free" rule is only for new registrations);
 *  - when the new subject only starts in a later month, the old one is billed to the end of the stop month and the
 *    new one from its start period;
 *  - a new subject never starts before its class does (date_debut).
 */
class SubjectSwitches
{
    private static bool $ready = false;

    public static function createTable(): void
    {
        if (Schema::hasTable('subject_switches')) return;
        Schema::create('subject_switches', function (Blueprint $t) {
            $t->id();
            $t->foreignId('student_id')->constrained('students')->cascadeOnDelete();
            $t->foreignId('old_subject_id')->constrained('subjects')->cascadeOnDelete();
            $t->foreignId('old_class_id')->nullable()->constrained('classes')->nullOnDelete();
            $t->decimal('old_prix', 10, 2);
            $t->date('stop_on');
            $t->foreignId('new_subject_id')->constrained('subjects')->cascadeOnDelete();
            $t->foreignId('new_class_id')->nullable()->constrained('classes')->nullOnDelete();
            $t->decimal('new_prix', 10, 2);
            $t->date('start_on');
            $t->unsignedBigInteger('user_id')->nullable();
            $t->timestamps();
        });
    }

    /** The host runs no migrations on deploy: create the table on first use when it is missing. */
    public static function ensureTable(): void
    {
        if (self::$ready) return;
        self::createTable();
        self::$ready = true;
    }

    /** @return Collection<int, SubjectSwitch> oldest first */
    public static function of(Student $student): Collection
    {
        self::ensureTable();
        return SubjectSwitch::with(['oldSubject', 'newSubject', 'oldClass', 'newClass'])
            ->where('student_id', $student->id)->orderBy('id')->get()->values();
    }

    // ---- periods -------------------------------------------------------------------------------------------------

    /** Periods owed for a class in month $periode without any change of subject. */
    private static function classPeriods(?SchoolClass $class, Student $student, string $periode): int
    {
        $start = PeriodBilling::billingStart($class ?? new SchoolClass(), $student->date_inscription, $periode);
        return $start ? PeriodBilling::periodsFrom($start->day) : 0;
    }

    /** Index of the last change before $before that brought in ($key = new_subject_id) or removed (old_subject_id) a subject. */
    private static function lastIndex(Collection $sw, int $subjectId, string $key, int $before): ?int
    {
        for ($i = $before - 1; $i >= 0; $i--) {
            if ((int) $sw[$i]->$key === $subjectId) return $i;
        }
        return null;
    }

    /** Periods of a subject in $periode, counting the changes made before index $before. */
    private static function enrolledPeriods(Collection $sw, int $subjectId, ?SchoolClass $class, int $before, Student $student, string $periode): int
    {
        $in = self::lastIndex($sw, $subjectId, 'new_subject_id', $before);
        $out = self::lastIndex($sw, $subjectId, 'old_subject_id', $before);
        if ($out !== null && ($in === null || $in < $out)) {
            // dropped by a change, then taken again from the class page: it only counts after the month it was dropped
            return $periode > $sw[$out]->stop_on->format('Y-m') ? self::classPeriods($class, $student, $periode) : 0;
        }
        return $in !== null ? self::newPeriods($sw, $in, $student, $periode) : self::classPeriods($class, $student, $periode);
    }

    /** Real first day of the new subject: never before its class starts. */
    public static function effectiveStart(SubjectSwitch $s): Carbon
    {
        $start = Carbon::parse($s->start_on)->startOfDay();
        $debut = $s->newClass?->date_debut;
        return $debut && $debut->gt($start) ? $debut->copy()->startOfDay() : $start;
    }

    private static function sameMonth(SubjectSwitch $s): bool
    {
        return self::effectiveStart($s)->format('Y-m') === $s->stop_on->format('Y-m');
    }

    /** Periods billed for the NEW subject of change $i in $periode. */
    private static function newPeriods(Collection $sw, int $i, Student $student, string $periode): int
    {
        $s = $sw[$i];
        $start = self::effectiveStart($s);
        $month = $start->format('Y-m');
        if ($periode < $month) return 0;
        if ($periode > $month) return PeriodBilling::PERIODS;
        if (!self::sameMonth($s)) return PeriodBilling::PERIODS - PeriodBilling::periodOf($start->day) + 1;
        $before = self::enrolledPeriods($sw, (int) $s->old_subject_id, $s->oldClass, $i, $student, $periode);
        return min($before, PeriodBilling::PERIODS - PeriodBilling::periodOf($s->stop_on->day));
    }

    /** Periods billed for the OLD subject of change $i in $periode. */
    private static function oldPeriods(Collection $sw, int $i, Student $student, string $periode): int
    {
        $s = $sw[$i];
        $stop = $s->stop_on->format('Y-m');
        if ($periode > $stop) return 0;
        $before = self::enrolledPeriods($sw, (int) $s->old_subject_id, $s->oldClass, $i, $student, $periode);
        if ($periode < $stop || !self::sameMonth($s)) return $before;
        return $before - min($before, PeriodBilling::PERIODS - PeriodBilling::periodOf($s->stop_on->day));
    }

    // ---- invoice lines -------------------------------------------------------------------------------------------

    /** Put the changes of subject into the breakdown computed from the current subjects ($b = PeriodBilling::breakdown). */
    public static function applyTo(array $b, Student $student, Collection $sw, string $periode): array
    {
        if ($sw->isEmpty()) return $b;
        $n = $sw->count();
        $prices = Discounts::monthPrices($student, $periode);
        $lines = [];
        $full = 0.0;

        for ($i = 0; $i < $n; $i++) {
            $s = $sw[$i];
            // a subject brought by one change and removed by a later one, or the original subject: one line per stay
            $periods = self::oldPeriods($sw, $i, $student, $periode);
            if ($periods <= 0) continue;
            $sid = (int) $s->old_subject_id;
            $prix = (float) ($prices[$sid] ?? $s->old_prix);
            $lines[] = self::line($sid, $s->oldSubject?->nom ?? '', $prix, $periods, $s->old_class_id, $periode, null,
                $s->stop_on->format('Y-m') === $periode ? $s->stop_on->toDateString() : null);
            if ($s->stop_on->format('Y-m') !== $periode || self::newPeriods($sw, $i, $student, $periode) === 0) $full += $prix;
        }

        foreach ($b['lines'] as $l) {
            $sid = (int) $l['subject_id'];
            $in = self::lastIndex($sw, $sid, 'new_subject_id', $n);
            $out = self::lastIndex($sw, $sid, 'old_subject_id', $n);
            if ($in === null && $out === null) {      // subject never touched by a change
                $lines[] = $l;
                $full += (float) $l['monthly'];
                continue;
            }
            if (!$l['class_id']) continue;            // no class teaches it any more: not invoiced
            $class = SchoolClass::find($l['class_id']);
            $periods = self::enrolledPeriods($sw, $sid, $class, $n, $student, $periode);
            if ($periods <= 0) continue;
            $from = null;
            if ($in !== null && ($out === null || $out < $in) && self::effectiveStart($sw[$in])->format('Y-m') === $periode) {
                $from = self::effectiveStart($sw[$in])->toDateString();
            }
            $lines[] = self::line($sid, $l['subject'], (float) $l['monthly'], $periods, $l['class_id'], $periode, $from ?? $l['from']);
            $full += (float) $l['monthly'];
        }

        $billed = collect($lines)->filter(fn ($l) => $l['periods'] > 0);
        $b['lines'] = array_values($lines);
        $b['active'] = $billed->isNotEmpty() || $b['lines'] !== [] && $b['active'];
        $b['start'] = $billed->pluck('from')->filter()->min();
        $b['periods'] = (int) ($billed->max('periods') ?? 0);
        $b['total'] = round((float) collect($lines)->sum('amount'), 2);
        $b['full'] = round($full, 2);
        return $b;
    }

    private static function line(int $sid, string $nom, float $prix, int $periods, ?int $classId, string $periode, ?string $from, ?string $to = null): array
    {
        return array_filter([
            'subject_id' => $sid, 'subject' => $nom, 'monthly' => $prix,
            'periods' => $periods, 'periods_month' => PeriodBilling::PERIODS,
            'period_price' => round($prix / PeriodBilling::PERIODS, 2), 'amount' => PeriodBilling::amount($prix, $periods),
            'from' => $from ?? $periode.'-01', 'class_id' => $classId, 'method' => 'periods', 'to' => $to,
        ], fn ($v, $k) => $k !== 'to' || $v !== null, ARRAY_FILTER_USE_BOTH);
    }

    // ---- actions -------------------------------------------------------------------------------------------------

    /** Unsaved change built from the form (old class and price taken from the student). */
    public static function make(Student $student, int $oldSubjectId, string $stopOn, SchoolClass $newClass, string $startOn, float $newPrix): SubjectSwitch
    {
        $classes = SchoolClass::with('subjects')->whereIn('id', PeriodBilling::studentClassIds($student))->get();
        $old = PeriodBilling::subjectClasses($classes, [$oldSubjectId])[$oldSubjectId] ?? null;
        $s = new SubjectSwitch([
            'student_id' => $student->id, 'old_subject_id' => $oldSubjectId, 'old_class_id' => $old?->id,
            'old_prix' => SessionBilling::studentSubjects($student)[$oldSubjectId] ?? 0, 'stop_on' => $stopOn,
            'new_subject_id' => $newClass->subjects->first()?->id, 'new_class_id' => $newClass->id,
            'new_prix' => round($newPrix, 2), 'start_on' => $startOn,
        ]);
        $s->setRelation('oldClass', $old)->setRelation('newClass', $newClass);
        $s->setRelation('oldSubject', Subject::find($oldSubjectId))->setRelation('newSubject', $newClass->subjects->first());
        return $s;
    }

    /** Subjects and classes of the student once the change is made: [subject_id => prix], [class ids]. */
    private static function after(Student $student, SubjectSwitch $s): array
    {
        $subjects = SessionBilling::studentSubjects($student);
        unset($subjects[(int) $s->old_subject_id]);
        $subjects[(int) $s->new_subject_id] = (float) $s->new_prix;
        $classes = array_values(array_diff(PeriodBilling::studentClassIds($student), self::droppableClass($s)));
        $classes[] = (int) $s->new_class_id;
        return [$subjects, array_values(array_unique($classes))];
    }

    /** The old class is left only when it teaches the dropped subject (not an old group with no subject chosen). */
    private static function droppableClass(SubjectSwitch $s): array
    {
        return $s->oldClass && $s->oldClass->subjects->contains('id', (int) $s->old_subject_id) ? [(int) $s->old_class_id] : [];
    }

    /** Amounts of the months touched by the change, before saving anything. */
    public static function preview(Student $student, SubjectSwitch $s): array
    {
        [$subjects, $classes] = self::after($student, $s);
        $sw = self::of($student)->push($s)->values();
        $month = $s->stop_on->copy()->startOfMonth();
        $last = max(self::effectiveStart($s)->format('Y-m'), $s->stop_on->copy()->startOfMonth()->addMonth()->format('Y-m'));
        $out = [];
        for ($k = 0; $k < 4 && $month->format('Y-m') <= $last; $k++, $month->addMonth()) {
            $p = $month->format('Y-m');
            $b = PeriodBilling::forStudentWith($student, $p, $subjects, $classes, $sw);
            $out[] = ['periode' => $p, 'total' => $b['total'],
                'lines' => collect($b['lines'])->map(fn ($l) => ['subject' => $l['subject'], 'periods' => $l['periods'], 'amount' => $l['amount']])->all()];
        }
        return ['months' => $out, 'start' => self::effectiveStart($s)->toDateString()];
    }

    public static function apply(Student $student, SubjectSwitch $s): void
    {
        self::ensureTable();
        DB::transaction(function () use ($student, $s) {
            [$subjects, $classes] = self::after($student, $s);
            $s->save();
            self::enrol($student, $subjects, $classes);
            self::rebillFrom($student->fresh(), $s->stop_on->format('Y-m'));
        });
    }

    /** Cancel the LAST change of a student: the old subject and class come back and the same months are computed again. */
    public static function undo(Student $student, SubjectSwitch $s): void
    {
        DB::transaction(function () use ($student, $s) {
            $subjects = SessionBilling::studentSubjects($student);
            unset($subjects[(int) $s->new_subject_id]);
            $subjects[(int) $s->old_subject_id] = (float) $s->old_prix;
            $classes = array_values(array_diff(PeriodBilling::studentClassIds($student), [(int) $s->new_class_id]));
            if ($s->old_class_id) $classes[] = (int) $s->old_class_id;
            $from = $s->stop_on->format('Y-m');
            $s->delete();
            self::enrol($student, $subjects, array_values(array_unique($classes)));
            self::rebillFrom($student->fresh(), $from);
        });
    }

    private static function enrol(Student $student, array $subjects, array $classes): void
    {
        $student->subjects()->sync(collect($subjects)->map(fn ($p) => ['prix' => $p])->all());
        $student->schoolClasses()->sync($classes);
        $student->refreshPrimaryClassId();
    }

    /** Recompute the invoices from month $from on (earlier months are never touched), and make the current month's one if missing. */
    private static function rebillFrom(Student $student, string $from): void
    {
        $months = Payment::where('student_id', $student->id)->where('type', 'Mensualité')->where('statut', '!=', 'Annulé')
            ->where('periode', '>=', $from)->orderBy('periode')->pluck('periode')->all();
        $now = now()->format('Y-m');
        if ($student->statut === 'Actif' && $now >= $from) $months[] = $now;
        $months = array_unique($months);
        sort($months);
        foreach ($months as $p) {
            $r = PeriodBilling::rebillMonth($student->fresh(), $p);
            if ($r['changed']) continue;
            // same total, other subjects: the invoice and its payments stay, only the lines change (teachers' shares, reports)
            $inv = Payment::where('student_id', $student->id)->where('type', 'Mensualité')->where('periode', $p)
                ->where('statut', '!=', 'Annulé')->latest('id')->first();
            if ($inv) {
                $b = PeriodBilling::forStudent($student->fresh(), $p);
                $inv->update(['details' => $b['lines'], 'full_amount' => $b['full']]);
            }
        }
    }
}
