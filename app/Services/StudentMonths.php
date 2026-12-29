<?php
namespace App\Services;

use App\Models\Payment;
use App\Models\SchoolClass;
use App\Models\Student;
use App\Models\StudentMonthEdit;
use Carbon\Carbon;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;

/**
 * Month cards of a student (owner, 2026-12-29): each month shows its subjects with start date, end date, price and
 * amount, and can be corrected by hand. Invoices stay automatic; a month corrected by hand keeps the correction,
 * whatever is generated or recomputed afterwards (PeriodBilling::forStudent asks resolve()).
 *  - an end date ends the subject: it also leaves the later months already invoiced, and the student's subjects;
 *  - a subject added without an end date continues in the later months in the same way;
 *  - "skip" leaves a subject out of ONE month only; a price is for that month only;
 *  - a line whose dates and price are not changed keeps the amount it had.
 * Lines have the shape of Payment.details plus start_on, stop_on and skip.
 */
class StudentMonths
{
    private static bool $ready = false;

    public static function createTable(): void
    {
        if (Schema::hasTable('student_month_edits')) return;
        Schema::create('student_month_edits', function (Blueprint $t) {
            $t->id();
            $t->foreignId('student_id')->constrained('students')->cascadeOnDelete();
            $t->string('periode', 7);
            $t->json('lines');
            $t->json('original');   // the month before the first correction
            $t->unsignedBigInteger('user_id')->nullable();
            $t->timestamps();
            $t->unique(['student_id', 'periode']);
        });
    }

    /**
     * The host runs no migrations on deploy: create the table on first use when it is missing. Never inside a
     * transaction (MariaDB would commit it half-way): no table simply means no correction yet.
     */
    public static function ensureTable(): bool
    {
        if (self::$ready) return true;
        if (DB::transactionLevel() > 0 && !Schema::hasTable('student_month_edits')) return false;
        self::createTable();
        return self::$ready = true;
    }

    public static function edit(Student $student, string $periode): ?StudentMonthEdit
    {
        if (!self::ensureTable()) return null;
        return StudentMonthEdit::where('student_id', $student->id)->where('periode', $periode)->first();
    }

    /** First month from $periode on that was corrected by hand, or null. */
    public static function firstEditedFrom(Student $student, string $periode): ?string
    {
        if (!self::ensureTable()) return null;
        return StudentMonthEdit::where('student_id', $student->id)->where('periode', '>=', $periode)->min('periode');
    }

    private static function label(string $periode): string
    {
        return MonthlyReport::monthLabel($periode);
    }

    // ---- automatic billing asks here -----------------------------------------------------------------------------

    /** The month's breakdown: the hand-made lines when the month was corrected, else the automatic one untouched. */
    public static function resolve(Student $student, string $periode, array $auto): array
    {
        $edit = self::edit($student, $periode);
        if (!$edit) return $auto;
        $lines = array_map(
            fn ($l) => array_diff_key($l, ['start_on' => 1, 'stop_on' => 1, 'skip' => 1]),
            array_values(array_filter(self::withNewSubjects($edit->lines, $periode, $auto), fn ($l) => empty($l['skip'])))
        );
        $billed = collect($lines)->filter(fn ($l) => (float) $l['amount'] > 0);
        return array_merge($auto, [
            'lines' => $lines, 'active' => $billed->isNotEmpty(), 'start' => $billed->pluck('from')->filter()->min(),
            'periods' => (int) ($billed->max('periods') ?? 0), 'total' => self::total($lines),
            'full' => round((float) $billed->sum('monthly'), 2),
        ]);
    }

    /** A subject given to the student after the correction (class page, edit form) is billed from the current month on. */
    private static function withNewSubjects(array $lines, string $periode, array $auto): array
    {
        if ($periode < now()->format('Y-m')) return $lines;
        $known = array_map(fn ($l) => (int) $l['subject_id'], $lines);
        foreach ($auto['lines'] as $l) {
            if ((float) $l['amount'] > 0 && !in_array((int) $l['subject_id'], $known, true)) $lines[] = $l;
        }
        return $lines;
    }

    private static function total(array $lines): float
    {
        return round((float) collect($lines)->filter(fn ($l) => empty($l['skip']))->sum('amount'), 2);
    }

    // ---- cards ---------------------------------------------------------------------------------------------------

    /**
     * Every month of the student, oldest first: from the registration (or the first invoice) to the current month,
     * plus the months already invoiced after it.
     * @return array<string, array{periode:string, label:string, invoice:?Payment, edit:?StudentMonthEdit, lines:array, total:float, due:float, paid:float, before:?float, open:bool}>
     */
    public static function cards(Student $student): array
    {
        self::ensureTable();
        $now = now()->format('Y-m');
        $invoices = Payment::where('student_id', $student->id)->where('type', 'Mensualité')->where('statut', '!=', 'Annulé')
            ->whereNotNull('periode')->orderBy('id')->get()->groupBy('periode');
        $edits = StudentMonthEdit::where('student_id', $student->id)->get()->keyBy('periode');
        $known = $invoices->keys()->merge($edits->keys());
        // a very old (mistyped) registration date must not draw years of empty months
        $first = max($student->date_inscription?->format('Y-m') ?? $now, now()->startOfMonth()->subMonths(12)->format('Y-m'));
        $first = $known->push(min($first, $now))->min();
        $last = max($now, (string) $known->max());

        $cards = [];
        $starts = [];      // subject => real first day of the current stay, shown in the following months
        for ($m = Carbon::createFromFormat('Y-m-d', $first.'-01')->startOfDay(); $m->format('Y-m') <= $last; $m->addMonth()) {
            $p = $m->format('Y-m');
            $rows = $invoices[$p] ?? collect();
            $inv = $rows->last();
            $edit = $edits[$p] ?? null;
            $lines = self::display(self::rawLines($student, $p, $edit, $inv), $p, $starts);
            $cards[$p] = [
                'periode' => $p, 'label' => self::label($p), 'invoice' => $inv, 'edit' => $edit, 'lines' => $lines,
                'total' => self::total($lines), 'due' => round((float) $rows->sum('montant'), 2), 'paid' => round((float) $rows->sum('paye'), 2),
                'before' => $edit ? self::total($edit->original['lines'] ?? []) : null, 'open' => $p <= $now,
            ];
        }
        return $cards;
    }

    private static function rawLines(Student $student, string $periode, ?StudentMonthEdit $edit, ?Payment $inv): array
    {
        $current = $periode >= now()->format('Y-m');
        if ($edit) return $current ? self::withNewSubjects($edit->lines, $periode, PeriodBilling::automatic($student, $periode)) : $edit->lines;
        if ($inv && $inv->details) return $inv->details;
        // no invoice: only the current month shows what the system would bill
        if (!$inv && (!$current || !in_array($student->statut, ['Actif', SessionBilling::SUSPENDED], true))) return [];
        return PeriodBilling::automatic($student, $periode)['lines'];
    }

    /** Complete the lines for display: one line per subject, real start date, end date. */
    private static function display(array $raw, string $periode, array &$starts): array
    {
        $out = [];
        foreach ($raw as $l) {
            $sid = (int) ($l['subject_id'] ?? 0);
            if (!$sid) continue;
            $from = $l['from'] ?? null;
            $l['periods'] = (int) ($l['periods'] ?? 0);
            $l['monthly'] = (float) ($l['monthly'] ?? $l['amount'] ?? 0);
            $l['amount'] = (float) ($l['amount'] ?? 0);
            $l['class_id'] = $l['class_id'] ?? null;
            $l['skip'] = (bool) ($l['skip'] ?? false);
            $l['stop_on'] = $l['stop_on'] ?? $l['to'] ?? null;
            if (!array_key_exists('start_on', $l)) {
                $l['start_on'] = $from && $from > $periode.'-01' ? $from : ($starts[$sid] ?? $from);
            }
            if (isset($out[$sid])) {     // left and taken again in the same month: one line, both amounts
                $l['periods'] += $out[$sid]['periods'];
                $l['amount'] = round($l['amount'] + $out[$sid]['amount'], 2);
                $l['start_on'] = $out[$sid]['start_on'];
            }
            $out[$sid] = $l;
        }
        foreach ($out as $sid => $l) {
            if ($l['stop_on']) unset($starts[$sid]);
            elseif ($l['start_on']) $starts[$sid] = $l['start_on'];
        }
        return array_values($out);
    }

    // ---- computing a correction ----------------------------------------------------------------------------------

    /** Periods owed between two dates inside month $periode (same rules as the automatic billing). */
    public static function periods(?string $start, ?string $stop, string $periode): int
    {
        $day = $start && $start > $periode.'-01' ? (int) substr($start, 8, 2) : 1;
        $n = PeriodBilling::periodsFrom($day);
        if (!$stop || $n === 0) return $n;
        return max(1, PeriodBilling::periodOf((int) substr($stop, 8, 2)) - (PeriodBilling::PERIODS - $n));
    }

    private static function line(int $sid, string $name, ?int $classId, float $prix, ?string $start, ?string $stop, bool $skip, string $periode): array
    {
        $n = self::periods($start, $stop, $periode);
        return array_filter([
            'subject_id' => $sid, 'subject' => $name, 'monthly' => round($prix, 2),
            'periods' => $n, 'periods_month' => PeriodBilling::PERIODS, 'period_price' => round($prix / PeriodBilling::PERIODS, 2),
            'amount' => PeriodBilling::amount($prix, $n), 'from' => max($start ?? '', $periode.'-01'), 'class_id' => $classId,
            'method' => 'periods', 'to' => $stop,
        ], fn ($v, $k) => $k !== 'to' || $v !== null, ARRAY_FILTER_USE_BOTH) + ['start_on' => $start, 'stop_on' => $stop, 'skip' => $skip];
    }

    private static function fail(string $message): never
    {
        throw ValidationException::withMessages(['lines' => $message]);
    }

    /** Lines of the month after the form: [{subject_id | class_id (new subject), start_on, stop_on, prix, skip}]. */
    private static function linesFrom(array $current, array $input, string $periode): array
    {
        $end = Carbon::createFromFormat('Y-m-d', $periode.'-01')->endOfMonth()->toDateString();
        $lines = collect($current)->keyBy('subject_id')->all();
        $classes = SchoolClass::with('subjects')->whereIn('id', collect($input)->pluck('class_id')->filter())->get()->keyBy('id');
        $seen = [];
        foreach ($input as $row) {
            $cur = !empty($row['subject_id']) ? ($lines[(int) $row['subject_id']] ?? null) : null;
            if (!empty($row['subject_id']) && !$cur) self::fail('هاد البطاقة تبدلات من بعد ما حليتيها. عاود حل الصفحة.');
            $subject = $cur ? null : ($classes[(int) ($row['class_id'] ?? 0)] ?? null)?->subjects->first();
            if (!$cur && !$subject) self::fail('اختار المادة اللي بغيتي تزيد.');
            $sid = $cur ? (int) $cur['subject_id'] : (int) $subject->id;
            $name = $cur ? $cur['subject'] : $subject->nom;
            if (isset($seen[$sid]) || (!$cur && isset($lines[$sid]))) self::fail('مادة '.$name.' كاينة من قبل فهاد الشهر.');
            $seen[$sid] = true;

            $start = ($row['start_on'] ?? null) ?: null;
            $stop = ($row['stop_on'] ?? null) ?: null;
            $prix = round((float) $row['prix'], 2);
            $skip = (bool) ($row['skip'] ?? false);
            if (!$cur && !$start) self::fail('عمر تاريخ البداية ديال '.$name.'.');
            if ($cur && $start === $cur['start_on'] && $stop === $cur['stop_on'] && abs($prix - $cur['monthly']) < 0.005) {
                $lines[$sid] = array_merge($cur, ['skip' => $skip]);
                continue;
            }
            if ($start && $start > $end) self::fail('تاريخ البداية ديال '.$name.' خاصو يكون فهاد الشهر ولا من قبل.');
            if ($stop && ($stop < $periode.'-01' || $stop > $end)) self::fail('تاريخ النهاية ديال '.$name.' خاصو يكون وسط '.self::label($periode).'. إلا وقفات فشهر آخر، بدل البطاقة ديال داك الشهر.');
            if ($stop && $start && $stop < $start) self::fail('تاريخ النهاية ديال '.$name.' جا قبل تاريخ البداية.');
            $lines[$sid] = self::line($sid, $name, $cur ? $cur['class_id'] : (int) $row['class_id'], $prix, $start, $stop, $skip, $periode);
        }
        return array_values($lines);
    }

    /** Subjects that continue after the month: [subject_id => line]. */
    private static function continuing(array $lines): Collection
    {
        return collect($lines)->filter(fn ($l) => empty($l['stop_on']))->keyBy('subject_id');
    }

    /**
     * What a new version of month $periode changes: the month itself, the later months already invoiced or corrected
     * (only for the subjects that end or begin), and the student's subjects.
     * @return array{months: array<string, array>, attach: Collection, detach: Collection}
     */
    private static function plan(Student $student, array $cards, string $periode, array $after): array
    {
        $was = self::continuing($cards[$periode]['lines']);
        $is = self::continuing($after);
        $ended = $was->diffKeys($is);
        $begun = $is->diffKeys($was);
        $months = [$periode => $after];
        $final = $after;
        foreach ($cards as $p => $card) {
            if ($p <= $periode || (!$card['invoice'] && !$card['edit'])) continue;
            $lines = collect($card['lines'])->keyBy('subject_id');
            $new = $lines->diffKeys($ended);
            foreach ($begun->diffKeys($lines) as $sid => $l) {
                $new[$sid] = collect($card['edit']?->original['lines'] ?? [])->firstWhere('subject_id', $sid)
                    ?? self::line($sid, $l['subject'], $l['class_id'], (float) $l['monthly'], $l['start_on'], null, false, $p);
            }
            $final = $new->values()->all();
            if ($new->keys()->all() !== $lines->keys()->all()) $months[$p] = $final;
        }
        $enrolled = SessionBilling::studentSubjects($student);
        $stays = self::continuing($final);
        return [
            'months' => $months,
            'attach' => $begun->intersectByKeys($stays)->diffKeys($enrolled),
            'detach' => $ended->diffKeys($stays)->intersectByKeys($enrolled),
        ];
    }

    private static function card(array $cards, string $periode): array
    {
        $card = $cards[$periode] ?? self::fail('هاد الشهر ما كاينش عند هاد التلميذ.');
        if (!$card['open']) self::fail('هاد الشهر باقي ما بداش. البطاقة ديالو كتحل للتعديل ملي يبدا.');
        return $card;
    }

    private static function changes(array $card, array $after): bool
    {
        return $after != $card['lines'] || abs(self::total($after) - $card['due']) > 0.004;
    }

    /** The amounts this correction gives, nothing saved. */
    public static function preview(Student $student, string $periode, array $input): array
    {
        $cards = self::cards($student);
        $card = self::card($cards, $periode);
        $after = self::linesFrom($card['lines'], $input, $periode);
        $plan = self::plan($student, $cards, $periode, $after);
        // same steps as the invoices will take: what a changed month had received goes back to the credit, which pays it again
        $credit = $before = SessionBilling::availableCredit($student);
        foreach ($plan['months'] as $p => $lines) {
            $due = self::total($lines);
            if (abs($due - $cards[$p]['due']) < 0.005) continue;
            $credit += $cards[$p]['paid'];
            $credit -= min($credit, $due);
        }
        return [
            'credit' => ['before' => $before, 'after' => round($credit, 2)],
            'changed' => self::changes($card, $after),
            'lines' => collect($after)->map(fn ($l) => ['subject_id' => $l['subject_id'], 'periods' => $l['periods'], 'amount' => $l['skip'] ? 0 : $l['amount']])->all(),
            'months' => collect($plan['months'])->map(fn ($lines, $p) => [
                'periode' => $p, 'label' => self::label($p), 'before' => $cards[$p]['due'], 'after' => self::total($lines),
            ])->values()->all(),
            'ended' => $plan['detach']->pluck('subject')->values()->all(),
            'begun' => $plan['attach']->pluck('subject')->values()->all(),
        ];
    }

    /** Save the correction and compute the invoices again. False when nothing changes. */
    public static function save(Student $student, string $periode, array $input, ?int $userId = null): bool
    {
        self::ensureTable();
        return DB::transaction(function () use ($student, $periode, $input, $userId) {
            Student::whereKey($student->id)->lockForUpdate()->first();
            $cards = self::cards($student);
            $card = self::card($cards, $periode);
            $after = self::linesFrom($card['lines'], $input, $periode);
            if (!self::changes($card, $after)) return false;
            self::apply($student, $cards, self::plan($student, $cards, $periode, $after), $userId);
            return true;
        });
    }

    /** Put a corrected month back as it was before the first correction; it is automatic again. */
    public static function reset(Student $student, string $periode, ?int $userId = null): void
    {
        self::ensureTable();
        DB::transaction(function () use ($student, $periode, $userId) {
            Student::whereKey($student->id)->lockForUpdate()->first();
            $cards = self::cards($student);
            $card = self::card($cards, $periode);
            if (!$card['edit']) self::fail('هاد الشهر ما فيه حتى تعديل.');
            $plan = self::plan($student, $cards, $periode, $card['edit']->original['lines']);
            self::apply($student, $cards, $plan, $userId);
            foreach (StudentMonthEdit::where('student_id', $student->id)->whereIn('periode', array_keys($plan['months']))->get() as $e) {
                $sort = fn ($lines) => collect($lines)->sortBy('subject_id')->values()->all();
                if ($sort($e->lines) == $sort($e->original['lines'])) $e->delete();
            }
        });
    }

    private static function apply(Student $student, array $cards, array $plan, ?int $userId): void
    {
        foreach ($plan['months'] as $p => $lines) {
            $edit = $cards[$p]['edit'] ?? new StudentMonthEdit(['student_id' => $student->id, 'periode' => $p, 'original' => ['lines' => $cards[$p]['lines']]]);
            $edit->fill(['lines' => $lines, 'user_id' => $userId])->save();
        }
        self::enrol($student, $plan['attach'], $plan['detach']);
        foreach (array_keys($plan['months']) as $p) self::rebill($student, $p);   // oldest first: money already paid moves forward
    }

    private static function enrol(Student $student, Collection $attach, Collection $detach): void
    {
        if ($attach->isEmpty() && $detach->isEmpty()) return;
        // an old student may have his class only in class_id: keep it when the primary class is chosen again below
        if ($student->class_id) $student->schoolClasses()->syncWithoutDetaching([(int) $student->class_id]);
        if ($detach->isNotEmpty()) {
            $student->subjects()->detach($detach->keys()->all());
            $keep = $student->subjects()->pluck('subjects.id');
            $leave = SchoolClass::with('subjects')->whereIn('id', PeriodBilling::studentClassIds($student))->get()
                ->filter(fn ($c) => $c->subjects->pluck('id')->intersect($detach->keys())->isNotEmpty() && $c->subjects->pluck('id')->intersect($keep)->isEmpty());
            $student->schoolClasses()->detach($leave->pluck('id')->all());
        }
        foreach ($attach as $sid => $l) {
            $student->subjects()->syncWithoutDetaching([$sid => ['prix' => $l['monthly']]]);
            if ($l['class_id'] && SchoolClass::whereKey($l['class_id'])->exists()) $student->schoolClasses()->syncWithoutDetaching([(int) $l['class_id']]);
        }
        $student->fresh()->refreshPrimaryClassId();
    }

    private static function rebill(Student $student, string $periode): void
    {
        if (PeriodBilling::rebillMonth($student->fresh(), $periode)['changed']) return;
        // same total, other lines: the invoice and its payments stay
        $inv = Payment::where('student_id', $student->id)->where('type', 'Mensualité')->where('periode', $periode)
            ->where('statut', '!=', 'Annulé')->latest('id')->first();
        if (!$inv) return;
        $b = PeriodBilling::forStudent($student->fresh(), $periode);
        $inv->update(['details' => $b['lines'], 'full_amount' => $b['full']]);
    }
}
