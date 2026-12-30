<?php
namespace App\Http\Controllers;

use App\Models\Payment;
use App\Models\PaymentTransaction;
use App\Models\SchoolYear;
use App\Models\Student;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class PaymentController extends Controller
{
    /** One block per student with all the months, those who owe the most first; the month is only a filter. */
    public function index(Request $request)
    {
        $periode = preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', (string) $request->get('periode')) ? $request->get('periode') : null;
        // An advance is money, not a month: it shows through the months it paid. Anything still owed always shows.
        $shown = fn ($q) => $q->notCancelled()->where(fn ($w) => $w->where('type', 'Mensualité')->orWhereRaw('paye < montant'));
        $students = Student::with(['schoolClass', 'schoolClasses', 'payments' => fn ($q) => $shown($q)->orderBy('periode')->orderBy('id')])
            // a name finds every student; without one: those with an invoice, or with credit waiting for the next one
            ->when($periode || !$request->filled('q'), fn ($q) => $q->where(fn ($w) => $w
                ->whereHas('payments', fn ($x) => $shown($x)->when($periode, fn ($y) => $y->where('periode', $periode)))
                ->when(!$periode, fn ($x) => $x->orWhereIn('id', Payment::notCancelled()->groupBy('student_id')->havingRaw('SUM(credit_out - credit_in) > 0.004')->select('student_id')))))
            ->when($request->get('q'), fn ($q, $s) => $q->named((string) $s))
            ->ofLevel($request->get('niveau'))
            ->addSelect(['reste' => Payment::selectRaw('COALESCE(SUM(montant - paye), 0)')->whereColumn('student_id', 'students.id')->activeDue()])
            ->selectSub(self::credit(), 'credit')
            ->orderByDesc('reste')->orderBy('nom')->orderBy('id')
            ->paginate(30)->withQueryString();

        $noLevel = Student::ofLevel('-')->whereHas('payments', $shown)->exists();
        $seesTotals = (bool) $request->user()?->seesTotals();
        // Monthly routine: pay from the 1st to the 7th. From the 8th, point to the list of late payers.
        $lateAlert = null;
        if (now()->day >= 8) {
            $cur = now()->format('Y-m');
            $count = Payment::notCancelled()->where('type', 'Mensualité')->where('periode', $cur)->whereColumn('paye', '<', 'montant')->count();
            if ($count) $lateAlert = ['periode' => $cur, 'mois' => now()->translatedFormat('F Y'), 'count' => $count];
        }
        $today = PaymentTransaction::whereDate('date', today())->sum('montant');
        $month = PaymentTransaction::whereBetween('date', [now()->startOfMonth()->toDateString(), now()->endOfMonth()->toDateString()])->sum('montant');
        $total = PaymentTransaction::sum('montant');
        $remaining = Payment::notCancelled()->selectRaw('SUM(montant - paye) as r')->value('r') ?? 0;

        return view('payments.index', compact('students','noLevel','periode','today','month','total','remaining','seesTotals','lateAlert') + ['receivers' => PaymentTransaction::receivers()]);
    }

    /** Credit left per student, as in SessionBilling::availableCredit. */
    private static function credit()
    {
        return Payment::selectRaw('COALESCE(SUM(credit_out - credit_in), 0)')->whereColumn('student_id', 'students.id')->notCancelled()->toBase();
    }

    /** Everything about one student's money on one page: pay, credit, months, wrong payments, invoice picture, stop. */
    public function student(Student $student)
    {
        $open = Payment::where('student_id', $student->id)->activeDue()->orderBy('periode')->orderBy('id')->get();
        return view('payments.student', StudentMonthController::viewData($student) + [
            'student' => $student, 'open' => $open, 'rest' => round($open->sum(fn ($p) => $p->restant), 2),
            'credit' => \App\Services\SessionBilling::availableCredit($student), 'lines' => \App\Services\CashFix::lines($student->id),
            'receivers' => PaymentTransaction::receivers(), 'invoice' => \App\Services\InvoiceImage::data($student),
            'waLink' => \App\Services\WhatsApp::link(\App\Services\WhatsApp::phone($student)),
        ]);
    }

    /** A payment typed wrong: the amount really received and who has it. */
    public function fixLine(Request $request, PaymentTransaction $transaction)
    {
        $data = $request->validate(['montant' => 'required|numeric|min:0|max:100000', 'raison' => 'required|string|max:120']);
        \App\Services\CashFix::fix($transaction, round((float) $data['montant'], 2),
            PaymentTransaction::receiverFrom($request), $data['raison']);
        return redirect(route('payments.student', $transaction->payment->student_id).'#lines')->with('success', 'تصلح الخلاص. السطر القديم باقي فالحركات.');
    }

    public function encaisser(Request $request, Payment $payment)
    {
        if ($payment->statut === 'Annulé') {
            return back()->withErrors(['montant' => __('Impossible d\'encaisser une facture annulée.')]);
        }
        $data = $request->validate([
            'date' => 'required|date',
            'montant' => 'required|numeric|min:0.01',
            'mode' => 'nullable|string',
            'reference' => 'nullable|string',
        ]) + ['user_id' => PaymentTransaction::receiverFrom($request)];
        // Row lock: a double click / two cashiers cannot both record against the same remaining amount.
        $credit = 0.0;
        $error = DB::transaction(function () use ($payment, $data, &$credit) {
            $fresh = Payment::whereKey($payment->id)->lockForUpdate()->first();
            if ($fresh->statut === 'Annulé' || $fresh->restant <= 0) return __('Cette facture est déjà soldée.');
            if (!$fresh->student && (float) $data['montant'] > $fresh->restant + 0.004) return 'المبلغ كثر من الباقي. ما تسجل والو.';
            // This month first, then the other open months, and what is still left becomes credit.
            $others = Payment::where('student_id', $fresh->student_id)->whereKeyNot($fresh->id)->activeDue()->orderBy('periode')->orderBy('id')->lockForUpdate()->get();
            $credit = self::spread($fresh->student, collect([$fresh])->concat($fresh->student ? $others : []), $data);
            return null;
        });
        if ($error) return $this->backToStudent($request, $payment->student_id)->withErrors(['montant' => $error]);
        if ($payment->student) \App\Services\SessionBilling::checkAfterPayment($payment->student);
        return $this->backToStudent($request, $payment->student_id)->with('success', __('Paiement encaissé.').self::creditNote($credit));
    }

    /** One amount for all the open months of a student: the oldest month is paid first, the extra becomes credit. */
    public function encaisserTout(Request $request, Student $student)
    {
        $data = $request->validate([
            'date' => 'required|date',
            'montant' => 'required|numeric|min:0.01',
            'reste' => 'required|numeric',
            'mode' => 'nullable|string',
            'reference' => 'nullable|string',
        ]) + ['user_id' => PaymentTransaction::receiverFrom($request)];
        $credit = 0.0;
        $error = DB::transaction(function () use ($student, $data, &$credit) {
            $open = Payment::where('student_id', $student->id)->activeDue()->orderBy('periode')->orderBy('id')->lockForUpdate()->get();
            $rest = round($open->sum(fn ($p) => $p->restant), 2);
            if ($rest <= 0) return 'هاد التلميذ(ة) ما باقي عليه والو.';
            // What the page showed is no longer true: a double click, or someone else recorded a payment meanwhile.
            if (abs($rest - (float) $data['reste']) > 0.004) return 'الباقي تبدل: دابا هو '.self::dh($rest).' درهم. ما تسجل والو، شوف المبلغ وعاود.';
            $credit = self::spread($student, $open, $data);
            return null;
        });
        if ($error) return $this->backToStudent($request, $student->id)->withErrors(['montant' => $error]);
        \App\Services\SessionBilling::checkAfterPayment($student);
        $rest = Payment::where('student_id', $student->id)->activeDue()->get()->sum(fn ($p) => $p->restant);
        return $this->backToStudent($request, $student->id)
            ->with('success', 'تسجل الخلاص ديال '.$student->full_name.': '.self::dh($data['montant']).' درهم. الباقي: '.self::dh($rest).' درهم.'.self::creditNote($credit));
    }

    /** Inside a transaction, on locked invoices: pays them in the given order and keeps the rest as credit (returned). */
    private static function spread(?Student $student, iterable $invoices, array $data): float
    {
        $left = round((float) $data['montant'], 2);
        foreach ($invoices as $p) {
            $part = round(min($left, $p->restant), 2);
            if ($part <= 0) continue;
            self::record($p, $part, $data);
            $left = round($left - $part, 2);
        }
        if ($left < 0.005 || !$student) return 0.0;
        \App\Services\PeriodBilling::recordAdvance($student, $left, $data['mode'] ?? 'Espèces', $data['date'], $data['reference'] ?? null, userId: $data['user_id'] ?? null);
        return $left;
    }

    private static function creditNote(float $credit): string
    {
        return $credit > 0.004 ? ' الزايد '.self::dh($credit).' درهم تسجل كرصيد، وكينقص من الفاتورة الجاية.' : '';
    }

    /** Inside a transaction, on a locked invoice. */
    private static function record(Payment $p, float $amount, array $data): void
    {
        $amount = round(min($amount, $p->restant), 2);
        PaymentTransaction::create([
            'payment_id' => $p->id,
            'date' => $data['date'],
            'montant' => $amount,
            'mode' => $data['mode'] ?? 'Espèces',
            'reference' => $data['reference'] ?? null,
            'user_id' => $data['user_id'] ?? null,
        ]);
        $p->paye = round((float) $p->paye + $amount, 2);
        $p->refreshStatut();
    }

    private static function dh($v): string
    {
        return rtrim(rtrim(number_format((float) $v, 2, ',', '.'), '0'), ',');
    }

    /** The payments page is long: come back to the same student. */
    private function backToStudent(Request $request, ?int $studentId)
    {
        return $request->boolean('liste') ? redirect()->to(url()->previous().'#s-'.$studentId) : back();
    }

    public function generateMensualites(Request $request)
    {
        $periode = $request->get('periode', now()->format('Y-m'));
        abort_unless(preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', (string) $periode), 422);
        // One generation per month at a time: a double click must not create the same invoices twice.
        $created = \Illuminate\Support\Facades\Cache::lock('sigma-generate-'.$periode, 120)
            ->get(fn () => \App\Services\PeriodBilling::generateMonth($periode));
        if ($created === false) {
            return back()->withErrors(['periode' => __('Génération déjà en cours, réessayez dans un instant.')]);
        }
        return back()->with('success', __(':n mensualité(s) générée(s).', ['n' => $created]));
    }

    public function stats()
    {
        $S = \App\Services\SessionBilling::class;
        $monthStart = now()->startOfMonth()->toDateString();
        $due = Student::whereHas('payments', fn ($q) => $q->activeDue())
            ->whereIn('statut', ['Actif', $S::SUSPENDED])->with('schoolClass')->get();
        $rows = $due->map(fn ($s) => ['student' => $s, 'attended' => $S::unpaidAttended($s)]);
        $groups = [
            'new' => $rows->filter(fn ($r) => $r['student']->date_inscription && $r['student']->date_inscription->toDateString() >= $monthStart)->values(),
            'one' => $rows->filter(fn ($r) => $r['attended'] === 1 && $r['student']->statut === 'Actif')->values(),
            'two' => $rows->filter(fn ($r) => $r['student']->statut === $S::SUSPENDED)->values(),
            'all' => $rows->values(),
        ];
        $withdrawn = Student::where('statut', $S::WITHDRAWN)->with('schoolClass')->orderByDesc('retire_at')->get()
            ->map(fn ($s) => ['student' => $s, 'attended' => \App\Models\Attendance::where('student_id', $s->id)->whereIn('status', ['present', 'retard'])->count()]);
        $alerts = \App\Models\StudentAlert::with('student.schoolClass')->whereNull('read_at')->latest()->get();
        return view('payments.stats', compact('groups', 'withdrawn', 'alerts'));
    }

    public function readAlert(\App\Models\StudentAlert $alert)
    {
        $alert->update(['read_at' => now()]);
        return back();
    }

    public function impayes()
    {
        $periode = preg_match('/^\d{4}-\d{2}$/', (string) request('periode')) ? request('periode') : null;
        $payments = Payment::with(['student.schoolClass', 'student.parents'])
            ->activeDue()
            ->when($periode, fn ($q) => $q->where('periode', $periode))
            ->whereHas('student', fn ($q) => $q->where('statut', 'Actif'))
            ->orderByRaw('(montant-paye) desc')
            ->get();
        $waSent = \App\Services\WhatsApp::lastUnpaid($payments->pluck('student_id'));
        return view('payments.impayes', compact('payments', 'waSent'));
    }
}
