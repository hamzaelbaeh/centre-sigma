<?php
namespace App\Http\Controllers;

use App\Models\Attendance;
use App\Models\Payment;
use App\Models\PaymentTransaction;
use App\Models\SchoolClass;
use App\Models\SchoolYear;
use App\Models\Student;
use App\Models\StudentAlert;
use App\Models\Subject;
use App\Models\TimetableSlot;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;

/**
 * Director dashboard (read-only: never writes, never finalizes invoices).
 * Due / collected per month follow the billing logic: the month's invoices (payments.montant = consumed, payments.paye = paid incl. credit).
 * Only REAL invoices and real payments are counted: no estimate / projected amount for students without an invoice
 * (inactive classes have no invoices, so they count for nothing).
 */
class DashboardController extends Controller
{
    public const MONTHS = [1=>'يناير',2=>'فبراير',3=>'مارس',4=>'أبريل',5=>'ماي',6=>'يونيو',7=>'يوليوز',8=>'غشت',9=>'شتنبر',10=>'أكتوبر',11=>'نونبر',12=>'دجنبر'];
    public const DAYS_AR = [1=>'الاثنين',2=>'الثلاثاء',3=>'الأربعاء',4=>'الخميس',5=>'الجمعة',6=>'السبت',7=>'الأحد'];
    public const DAYS_FR = [1=>'Lundi',2=>'Mardi',3=>'Mercredi',4=>'Jeudi',5=>'Vendredi',6=>'Samedi',7=>'Dimanche'];
    public const LEFT = ['Retiré','Abandonné','Transféré','Exclu','Diplômé'];
    public const CYCLES = [
        'maternelle' => ['label'=>'الروض','color'=>'#be185d'],
        'primaire' => ['label'=>'الابتدائي','color'=>'#2563eb'],
        'college'  => ['label'=>'الإعدادي','color'=>'#0f766e'],
        'lycee'    => ['label'=>'الثانوي','color'=>'#b45309'],
        'other'    => ['label'=>'بدون مستوى','color'=>'#64748b'],
    ];
    public const LEVELS_AR = [
        '1ère année primaire'=>'الأول ابتدائي','2ème année primaire'=>'الثاني ابتدائي','3ème année primaire'=>'الثالث ابتدائي',
        '4ème année primaire'=>'الرابع ابتدائي','5ème année primaire'=>'الخامس ابتدائي','6ème année primaire'=>'السادس ابتدائي',
        '1ère année collège'=>'الأولى إعدادي','2ème année collège'=>'الثانية إعدادي','3ème année collège'=>'الثالثة إعدادي',
        'Tronc commun'=>'الجذع المشترك','1ère bac'=>'الأولى باك','2ème bac'=>'الثانية باك','Non scolarisé'=>'غير متمدرس','Maternelle'=>'الروض',
    ];
    /** Level groups shown under each cycle card (headcounts exclude Suspendu*). */
    public const CYCLE_GROUPS = [
        'maternelle' => [
            ['label' => 'الروض', 'levels' => ['Maternelle']],
        ],
        'primaire' => [
            ['label' => '1-2-3 ابتدائي', 'levels' => ['1ère année primaire', '2ème année primaire', '3ème année primaire']],
            ['label' => '4-5-6 ابتدائي', 'levels' => ['4ème année primaire', '5ème année primaire', '6ème année primaire']],
        ],
        'college' => [
            ['label' => 'الأولى إعدادي', 'levels' => ['1ère année collège']],
            ['label' => 'الثانية إعدادي', 'levels' => ['2ème année collège']],
            ['label' => 'الثالثة إعدادي', 'levels' => ['3ème année collège']],
        ],
        'lycee' => [
            ['label' => 'الجذع المشترك', 'levels' => ['Tronc commun']],
            ['label' => 'الأولى باك', 'levels' => ['1ère bac']],
            ['label' => 'الثانية باك', 'levels' => ['2ème bac']],
        ],
    ];
    public const SUBJECT_SHORT = [
        'FR' => 'الفرنسية', 'SUIVI' => 'التتبع', 'CORAN' => 'القرآن',
        'MATH' => 'الرياضيات', 'PHY' => 'الفيزياء', 'ANG' => 'الإنجليزية', 'SVT' => 'علوم الحياة',
    ];

    public static function cycleOf(?string $n): string
    {
        $n = (string) $n;
        if ($n === '') return 'other';
        if ($n === 'Maternelle') return 'maternelle';
        if (str_contains($n, 'primaire')) return 'primaire';
        if (str_contains($n, 'collège') || str_contains($n, 'college')) return 'college';
        if (str_contains($n, 'bac') || str_contains($n, 'Tronc')) return 'lycee';
        return 'other';
    }

    public static function monthLabel(string $periode): string
    {
        $c = Carbon::createFromFormat('Y-m-d', $periode.'-01');
        return self::MONTHS[(int) $c->month].' '.$c->year;
    }

    public function index(Request $request)
    {
        // The secretary does not see the centre's totals: her home page is her own cash register.
        if (!$request->user()?->seesTotals()) return redirect()->route('cash.index');

        $today = today();
        $curPer = $today->format('Y-m');
        $year = SchoolYear::active();
        $p = $request->get('p', 'current');
        $mParam = $request->get('m');

        // ---------- Period ----------
        if ($p === 'year' && $year) {
            $start = Carbon::parse($year->date_debut)->startOfMonth();
            $endCap = Carbon::parse($year->date_fin)->endOfMonth();
            $end = $today->copy()->endOfMonth()->min($endCap);
            if ($end->lt($start)) $end = $start->copy()->endOfMonth();
            $label = 'السنة الدراسية '.$year->nom;
            $prevStart = $start->copy()->subYear(); $prevEnd = $end->copy()->subYear()->endOfMonth();
            $prevLabel = 'السنة الماضية';
        } else {
            if ($p === 'prev') $base = $today->copy()->subMonthNoOverflow();
            elseif ($p === 'month' && $mParam && preg_match('/^\d{4}-\d{2}$/', $mParam)) $base = Carbon::createFromFormat('Y-m-d', $mParam.'-01');
            else { $p = 'current'; $base = $today->copy(); }
            $start = $base->copy()->startOfMonth(); $end = $base->copy()->endOfMonth();
            $label = self::monthLabel($start->format('Y-m'));
            $prevStart = $start->copy()->subMonthNoOverflow()->startOfMonth(); $prevEnd = $prevStart->copy()->endOfMonth();
            $prevLabel = self::monthLabel($prevStart->format('Y-m'));
        }
        $selectedMonth = $start->format('Y-m');

        // ---------- Data (read-only) ----------
        $students = Student::with([
            'subjects', 'parents', 'schoolClass', 'schoolClasses',
            'payments' => fn ($q) => $q->where('statut', '!=', 'Annulé'),
        ])->get();
        $subjects = Subject::with('teachers')->orderBy('id')->get()->keyBy('id');
        $this->tx = PaymentTransaction::join('payments', 'payments.id', '=', 'payment_transactions.payment_id')
            ->get(['payments.student_id', 'payments.type', 'payments.periode', 'payment_transactions.date', 'payment_transactions.montant'])
            ->map(fn ($t) => ['date' => substr((string) $t->date, 0, 10), 'montant' => (float) $t->montant,
                'type' => $t->type, 'periode' => (string) $t->periode, 'student_id' => (int) $t->student_id])
            ->groupBy('student_id');

        $cur = $this->periodStats($students, $start, $end, $curPer);
        $prev = $this->periodStats($students, $prevStart, $prevEnd, $curPer);

        // Monthly expected dues from current enrollments (no invoice required).
        $expectedDue = 0.0;
        foreach ($students as $s) {
            if (str_starts_with((string) $s->statut, 'Suspendu')) continue;
            if (in_array($s->statut, self::LEFT, true)) continue;
            foreach (\App\Services\SessionBilling::studentSubjects($s) as $prix) {
                $expectedDue += (float) $prix;
            }
        }

        $kpi = [
            'due' => $cur['due'], 'paid' => $cur['collected'], 'paid_now' => $cur['cash'], 'carry' => $cur['carry'], 'waiting' => $cur['waiting'], 'rest' => max(0, $cur['due'] - $cur['paid']),
            'rate' => $cur['due'] > 0 ? round($cur['paid'] / $cur['due'] * 100) : 0,
            'estimated' => $cur['estimated'], 'cash' => $this->cash($start, $end),
            'expected_due' => $expectedDue,
            // The period's own due: how much of it is paid, and where that money comes from.
            'own_paid' => $cur['paid'], 'own_now' => $cur['own_now'], 'own_before' => $cur['own_before'], 'own_after' => $cur['own_after'],
            'own_now_rate' => $cur['due'] > 0 ? round($cur['own_now'] / $cur['due'] * 100) : 0,
            // Money inside "collected" that belongs to other months.
            'late' => $cur['late'], 'ahead' => max(0, round($cur['collected'] - $cur['late_net'] - $cur['own_now'] - $cur['own_before'], 2)),
            'active' => $cur['active'], 'suspended' => $cur['suspended'], 'new' => $cur['new'], 'left' => $cur['left'],
        ];
        $kpiPrev = [
            'due' => $prev['due'], 'paid' => $prev['collected'], 'rest' => max(0, $prev['due'] - $prev['paid']),
            'active' => $prev['active'], 'new' => $prev['new'], 'left' => $prev['left'],
            'rate' => $prev['due'] > 0 ? round($prev['paid'] / $prev['due'] * 100) : 0,
        ];

        // ---------- Cycles ----------
        $breakdownByCycle = [];
        foreach (self::CYCLE_GROUPS as $ck => $groups) {
            foreach ($groups as $g) {
                $n = 0;
                $subCounts = [];
                foreach ($students as $s) {
                    if (! $this->isActiveAt($s, $today)) continue;
                    if (str_starts_with((string) $s->statut, 'Suspendu')) continue;
                    if (! in_array((string) $s->niveau_scolaire, $g['levels'], true)) continue;
                    $n++;
                    foreach ($s->subjects as $sub) {
                        $subCounts[$sub->id] = ($subCounts[$sub->id] ?? 0) + 1;
                    }
                }
                if ($n <= 0) continue;
                $gSubs = [];
                foreach ($subjects as $sid => $sub) {
                    $sn = (int) ($subCounts[$sid] ?? 0);
                    if ($sn <= 0) continue;
                    $gSubs[] = [
                        'label' => self::SUBJECT_SHORT[$sub->code] ?? $sub->nom,
                        'code' => $sub->code,
                        'n' => $sn,
                    ];
                }
                $breakdownByCycle[$ck][] = ['label' => $g['label'], 'n' => $n, 'subjects' => $gSubs];
            }
        }

        $cycles = [];
        foreach (self::CYCLES as $key => $meta) {
            $c = $cur['cycles'][$key] ?? null;
            if (in_array($key, ['other', 'maternelle'], true) && (!$c || $c['students'] === 0)) continue;
            $c = $c ?: ['students'=>0,'due'=>0,'paid'=>0,'levels'=>[],'subjects'=>[]];
            $levels = [];
            foreach (Student::NIVEAUX_SCOLAIRES as $lv) {
                if (self::cycleOf($lv) !== $key) continue;
                $levels[] = ['label' => self::LEVELS_AR[$lv] ?? $lv, 'n' => $c['levels'][$lv] ?? 0];
            }
            if ($key === 'other' && isset($c['levels'][''])) $levels[] = ['label'=>'غير محدد','n'=>$c['levels']['']];
            $subjRows = [];
            foreach ($subjects as $sid => $sub) {
                $n = (int) (($c['subjects'][$sid] ?? 0));
                if ($n <= 0) continue;
                $subjRows[] = ['label' => $sub->nom, 'code' => $sub->code, 'n' => $n];
            }
            $cycles[$key] = $meta + $c + ['rest' => max(0, $c['due'] - $c['paid']), 'levelRows' => $levels,
                'collected' => $c['collected'] ?? 0,
                'subjectRows' => $subjRows,
                'breakdown' => $breakdownByCycle[$key] ?? [],
                'rate' => $c['due'] > 0 ? round($c['paid'] / $c['due'] * 100) : 0];
        }

        // ---------- Chart: 6 months ending at the selected period end ----------
        $chart = [];
        $endMonth = $end->copy()->startOfMonth();
        for ($i = 5; $i >= 0; $i--) {
            $m = $endMonth->copy()->subMonthsNoOverflow($i);
            $s = $this->periodStats($students, $m->copy()->startOfMonth(), $m->copy()->endOfMonth(), $curPer, false);
            $chart[] = ['label' => self::MONTHS[(int) $m->month], 'due' => round($s['due']), 'paid' => round($s['collected'])];
        }

        // ---------- Subjects ----------
        $slots = TimetableSlot::with(['subject', 'teacher', 'schoolClass.room'])->get();
        $subjectRows = [];
        foreach ($subjects as $sid => $sub) {
            // only students actually invoiced for this subject in the period (inactive classes/subjects are not counted)
            $act = collect(array_keys($cur['subjStudents'][$sid] ?? []));
            $teachers = $sub->teachers->toBase()->map(fn ($t) => $t->full_name) // toBase: merging names into an empty model collection crashes
                ->merge($slots->where('subject_id', $sid)->map(fn ($sl) => $sl->teacher?->full_name))
                ->filter()->unique()->values();
            $due = $cur['bySubject'][$sid] ?? 0;
            if ($due <= 0) continue;
            $subjectRows[] = ['name' => $sub->nom, 'teachers' => $teachers->implode('، '), 'students' => $act->count(), 'due' => $due];
        }
        usort($subjectRows, fn ($a, $b) => $b['due'] <=> $a['due']);
        $donut = collect($subjectRows)->filter(fn ($r) => $r['due'] > 0)->values();

        // ---------- Unpaid (open invoices up to the end of the period), oldest first ----------
        $endPer = $end->format('Y-m');
        $unpaid = [];
        foreach ($students as $s) {
            $open = $s->payments->filter(fn ($pm) => $pm->periode <= $endPer && (float) $pm->paye < (float) $pm->montant - 0.004)->sortBy('periode');
            if ($open->isEmpty()) continue;
            $first = $open->first();
            $phone = $s->parents->pluck('telephone')->filter()->first() ?: $s->telephone;
            $unpaid[] = [
                'student' => $s, 'level' => self::LEVELS_AR[$s->niveau_scolaire] ?? ($s->niveau_scolaire ?: '—'),
                'since' => $first->periode, 'sinceLabel' => self::monthLabel($first->periode),
                'created' => $first->created_at, 'months' => $open->count(),
                'rest' => $open->sum(fn ($pm) => max(0, (float) $pm->montant - (float) $pm->paye)),
                'phone' => $phone, 'wa' => self::waLink($phone),
                'payUrl' => route('payments.index', ['q' => $s->full_name]),
                'days' => $first->created_at ? (int) $first->created_at->copy()->startOfDay()->diffInDays($today) : 0,
            ];
        }
        usort($unpaid, fn ($a, $b) => [$a['since'], $a['created']] <=> [$b['since'], $b['created']]);

        // ---------- Today's sessions ----------
        $todayFr = self::DAYS_FR[$today->dayOfWeekIso];
        $todaySlots = $slots->where('jour', $todayFr)->sortBy('debut')->values();
        $nextDay = null;
        if ($todaySlots->isEmpty() && $slots->isNotEmpty()) {
            for ($i = 1; $i <= 7; $i++) {
                $d = $today->copy()->addDays($i);
                $ds = $slots->where('jour', self::DAYS_FR[$d->dayOfWeekIso]);
                if ($ds->isNotEmpty()) { $nextDay = ['label' => self::DAYS_AR[$d->dayOfWeekIso].' '.$d->format('d/m'), 'slots' => $ds->sortBy('debut')->values()]; break; }
            }
        }

        // ---------- New registrations ----------
        $newStudents = $students->filter(fn ($s) => $s->date_inscription && $s->date_inscription->betweenIncluded($start, $end))
            ->sortByDesc('date_inscription')->values();

        // ---------- Smart alerts ----------
        $alerts = [];
        $late = collect($unpaid)->filter(fn ($u) => $u['days'] > 10);
        if ($late->isNotEmpty()) {
            $alerts[] = ['level' => 'red', 'title' => $late->count().' تلاميذ عندهم أداء متأخر أكثر من 10 أيام',
                'text' => $late->take(6)->map(fn ($u) => $u['student']->full_name)->implode('، ').($late->count() > 6 ? '…' : ''),
                'url' => route('payments.impayes')];
        }
        $susp = $students->where('statut', \App\Services\SessionBilling::SUSPENDED);
        if ($susp->isNotEmpty()) {
            $alerts[] = ['level' => 'amber', 'title' => $susp->count().' تلاميذ موقوفين مؤقتا (حضرو بلا أداء)',
                'text' => $susp->take(6)->map(fn ($s) => $s->full_name)->implode('، '), 'url' => route('payments.stats')];
        }
        $abs = Attendance::where('status', 'absent')->whereDate('date', '>=', $today->copy()->subDays(30)->toDateString())
            ->selectRaw('student_id, count(*) n')->groupBy('student_id')->having('n', '>=', 3)->get();
        if ($abs->isNotEmpty()) {
            $names = $students->whereIn('id', $abs->pluck('student_id'))->map(fn ($s) => $s->full_name);
            $alerts[] = ['level' => 'amber', 'title' => $abs->count().' تلاميذ غابو 3 مرات أو أكثر فآخر 30 يوم',
                'text' => $names->take(6)->implode('، '), 'url' => route('attendance.absences')];
        }
        foreach (SchoolClass::with('room')->get() as $cl) {
            $cap = (int) ($cl->capacite ?: $cl->room?->capacite);
            if ($cap <= 0) continue;
            $n = $students->filter(fn ($s) => $this->isActiveAt($s, $today) && $s->schoolClasses->contains('id', $cl->id))->count();
            if ($n >= $cap * 0.9) {
                $alerts[] = ['level' => $n >= $cap ? 'red' : 'amber', 'title' => $cl->nom.' عامر: '.$n.' / '.$cap,
                    'text' => 'القسم وصل '.round($n / $cap * 100).'% من الطاقة الاستيعابية', 'url' => route('classes.show', $cl)];
            }
        }
        $noClass = $students->filter(fn ($s) => $this->isActiveAt($s, $today) && $s->schoolClasses->isEmpty());
        if ($noClass->isNotEmpty()) {
            $alerts[] = ['level' => 'blue', 'title' => $noClass->count().' تلاميذ بلا قسم',
                'text' => 'خاصهم يتوزعو على الأقسام باش تتحسب الحصص ديالهم من استعمال الزمن', 'url' => route('classes.index')];
        }
        $noSub = $students->filter(fn ($s) => $this->isActiveAt($s, $today) && $s->subjects->isEmpty());
        if ($noSub->isNotEmpty()) {
            $alerts[] = ['level' => 'blue', 'title' => $noSub->count().' تلاميذ بلا مواد',
                'text' => $noSub->take(6)->map(fn ($s) => $s->full_name)->implode('، '), 'url' => route('students.index')];
        }
        $unread = StudentAlert::whereNull('read_at')->count();
        if ($unread) {
            $alerts[] = ['level' => 'amber', 'title' => $unread.' إشعارات غير مقروءة', 'text' => 'شوف صفحة الإشعارات', 'url' => route('payments.stats').'#alerts'];
        }

        $months = [];
        $m0 = $year ? Carbon::parse($year->date_debut)->startOfMonth() : $today->copy()->subMonths(11)->startOfMonth();
        $m1 = $year ? Carbon::parse($year->date_fin)->startOfMonth() : $today->copy()->startOfMonth();
        for ($m = $m0->copy(); $m->lte($m1); $m->addMonthNoOverflow()) $months[] = ['v' => $m->format('Y-m'), 'l' => self::monthLabel($m->format('Y-m'))];

        $todayLabel = self::DAYS_AR[$today->dayOfWeekIso].' '.$today->format('d').' '.self::MONTHS[(int) $today->month].' '.$today->year;

        $waSent = \App\Services\WhatsApp::lastUnpaid(array_map(fn ($u) => $u['student']->id, $unpaid));

        return view('dashboard.index', compact(
            'p', 'selectedMonth', 'label', 'prevLabel', 'start', 'end', 'year', 'kpi', 'kpiPrev', 'cycles', 'chart', 'subjectRows', 'donut',
            'unpaid', 'todaySlots', 'nextDay', 'newStudents', 'alerts', 'months', 'todayLabel', 'curPer', 'waSent'
        ));
    }

    private function isActiveAt(Student $s, Carbon $date): bool
    {
        if ($s->date_inscription && $s->date_inscription->gt($date)) return false;
        if (in_array($s->statut, self::LEFT, true)) {
            $left = $s->retire_at ?? $s->updated_at;
            // A student who left today no longer counts today (compare with the current time, not midnight).
            $ref = $date->isToday() ? now() : $date;
            return $left && $left->gt($ref);
        }
        return true;
    }

    private function leftBetween(Student $s, Carbon $a, Carbon $b): bool
    {
        if (!in_array($s->statut, self::LEFT, true) || $s->statut === 'Diplômé') return false;
        $left = $s->retire_at ?? $s->updated_at;
        return $left && $left->betweenIncluded($a, $b);
    }

    /** Cash transactions of every student: [student_id => [['date','montant','type','periode'], ...]]. */
    private Collection $tx;

    /**
     * Money collected for the period [$a, $b] for one student =
     * [cash received in the period, advance carried in, part of that cash paid late on earlier months' invoices].
     * Advance carried in = cash received before $a that was not used by the invoices of earlier months
     * (paid ahead for this month, or credit still waiting, e.g. a class that has not started yet).
     */
    private function collectedFor(Student $s, Carbon $a, Carbon $b): array
    {
        $list = isset($this->tx) ? ($this->tx->get($s->id) ?? collect()) : collect();
        if ($list->isEmpty()) return [0.0, 0.0, 0.0];
        $aD = $a->toDateString(); $bD = $b->toDateString(); $m = $a->format('Y-m');
        $cashIn = $list->filter(fn ($t) => $t['date'] >= $aD && $t['date'] <= $bD)->sum('montant');
        $before = $list->filter(fn ($t) => $t['date'] < $aD)->sum('montant');
        // earlier months' invoices, minus what was paid on them late (cash dated from $a on)
        $paidPrev = $s->payments->where('type', '!=', 'Acompte')->filter(fn ($p) => (string) $p->periode < $m)->sum(fn ($p) => (float) $p->paye);
        $late = $list->filter(fn ($t) => $t['date'] >= $aD && $t['type'] !== 'Acompte' && $t['periode'] < $m)->sum('montant');
        $carry = max(0, round($before - max(0, $paidPrev - $late), 2));
        return [round((float) $cashIn, 2), (float) $carry, round((float) $late, 2)];
    }

    /** One student: [cash of the period received on older invoices (corrections included), cash received after it]. */
    private function lateAndAfter(Student $s, Carbon $a, Carbon $b): array
    {
        $list = isset($this->tx) ? ($this->tx->get($s->id) ?? collect()) : collect();
        $aD = $a->toDateString(); $bD = $b->toDateString(); $m = $a->format('Y-m');
        return [
            round((float) $list->filter(fn ($t) => $t['date'] >= $aD && $t['date'] <= $bD && $t['type'] !== 'Acompte' && $t['periode'] < $m)->sum('montant'), 2),
            max(0, round((float) $list->filter(fn ($t) => $t['date'] > $bD)->sum('montant'), 2)),
        ];
    }

    private function cash(Carbon $a, Carbon $b): float
    {
        return (float) PaymentTransaction::whereBetween('date', [$a->toDateString(), $b->toDateString()])->sum('montant');
    }

    /** Due/paid aggregated over every month of [$a, $b]. */
    private function periodStats(Collection $students, Carbon $a, Carbon $b, string $curPer, bool $full = true): array
    {
        $r = ['due' => 0.0, 'paid' => 0.0, 'collected' => 0.0, 'cash' => 0.0, 'carry' => 0.0, 'waiting' => 0.0, 'late' => 0.0, 'late_net' => 0.0, 'own_now' => 0.0, 'own_before' => 0.0, 'own_after' => 0.0, 'estimated' => 0.0, 'cycles' => [], 'bySubject' => [], 'subjStudents' => [],
            'active' => 0, 'suspended' => 0, 'new' => 0, 'left' => 0];
        $pers = [];
        for ($m = $a->copy()->startOfMonth(); $m->lte($b); $m->addMonthNoOverflow()) $pers[] = $m->format('Y-m');

        foreach ($students as $s) {
            $cy = self::cycleOf($s->niveau_scolaire);
            $r['cycles'][$cy] ??= ['students' => 0, 'due' => 0.0, 'paid' => 0.0, 'collected' => 0.0, 'levels' => [], 'subjects' => []];
            // Collected = 3 separate parts: paid in the period / advance from earlier months (both for students
            // billed in the period) / paid but not billed yet in the period (e.g. class not started: credit waiting).
            [$cashIn, $carry, $late] = $this->collectedFor($s, $a, $b);
            $billed = $s->payments->where('type', '!=', 'Acompte')->whereIn('periode', $pers)->isNotEmpty();
            if ($billed) { $r['cash'] += $cashIn; $r['carry'] += $carry; }
            else { $r['cash'] += $late; $r['waiting'] += $cashIn - $late + $carry; } // late payment of an old invoice is not "waiting"
            $r['collected'] += $cashIn + $carry;
            // What is paid on the period's own invoices = before + in the period + after it (always adds up).
            // Advance first (credit is applied when the invoice is made), then cash of the period not received on older
            // invoices. $lateIn can be negative: a correction that takes back the excess of an old invoice.
            $own = (float) $s->payments->where('type', '!=', 'Acompte')->whereIn('periode', $pers)->sum(fn ($p) => (float) $p->paye);
            [$lateIn, $cashAfter] = $this->lateAndAfter($s, $a, $b);
            $ownBefore = min($own, $carry);
            $ownNow = min($own - $ownBefore, max(0, $cashIn - $lateIn));
            // The gap: cash dated after the period, or the excess of an older invoice reused as credit (not late money).
            $gap = max(0, round($own - $ownBefore - $ownNow, 2));
            $ownAfter = min($gap, $cashAfter);
            $fromOld = min($gap - $ownAfter, max(0, $lateIn));
            $rest = $gap - $ownAfter - $fromOld;
            if ($b->isPast()) $ownAfter += $rest; else $ownNow += $rest;
            $r['late'] += max(0, $lateIn) - $fromOld;
            $r['late_net'] += $lateIn - $fromOld;
            $r['own_before'] += $ownBefore;
            $r['own_now'] += $ownNow + $fromOld;
            $r['own_after'] += $ownAfter;
            $r['cycles'][$cy]['collected'] += $cashIn + $carry;
            foreach ($pers as $per) {
                $mEnd = Carbon::createFromFormat('Y-m-d', $per.'-01')->endOfMonth();
                $inv = $s->payments->where('periode', $per)->where('type', '!=', 'Acompte'); // Acompte = credit, not a bill
                if ($inv->isNotEmpty()) {
                    foreach ($inv as $pm) {
                        $r['due'] += (float) $pm->montant; $r['paid'] += (float) $pm->paye;
                        $r['cycles'][$cy]['due'] += (float) $pm->montant; $r['cycles'][$cy]['paid'] += (float) $pm->paye;
                        if ($full) {
                            $lines = is_array($pm->details) ? $pm->details : [];
                            if ($lines) foreach ($lines as $l) { $sid = (int) ($l['subject_id'] ?? 0); $r['bySubject'][$sid] = ($r['bySubject'][$sid] ?? 0) + (float) ($l['amount'] ?? 0); $r['subjStudents'][$sid][$s->id] = true; }
                            else foreach ($s->subjects as $sub) { $r['bySubject'][$sub->id] = ($r['bySubject'][$sub->id] ?? 0) + (float) $sub->pivot->prix; }
                        }
                    }
                }
            }
            if ($this->isActiveAt($s, $b)) {
                $r['active']++;
                $r['cycles'][$cy]['students']++;
                $lv = (string) $s->niveau_scolaire;
                $r['cycles'][$cy]['levels'][$lv] = ($r['cycles'][$cy]['levels'][$lv] ?? 0) + 1;
                if ($s->statut === \App\Services\SessionBilling::SUSPENDED) $r['suspended']++;
                // per-subject headcount: same active set as the card, excluding suspended
                if (!str_starts_with((string) $s->statut, 'Suspendu')) {
                    foreach ($s->subjects as $sub) {
                        $r['cycles'][$cy]['subjects'][$sub->id] = ($r['cycles'][$cy]['subjects'][$sub->id] ?? 0) + 1;
                    }
                }
            }
            if ($s->date_inscription && $s->date_inscription->betweenIncluded($a, $b)) $r['new']++;
            if ($this->leftBetween($s, $a, $b)) $r['left']++;
        }
        return $r;
    }

    public static function waLink(?string $phone): ?string
    {
        $d = preg_replace('/\D+/', '', (string) $phone);
        if ($d === '') return null;
        if (str_starts_with($d, '00')) $d = substr($d, 2);
        if (str_starts_with($d, '0')) $d = '212'.substr($d, 1);
        elseif (strlen($d) === 9) $d = '212'.$d;
        return 'https://wa.me/'.$d;
    }
}
