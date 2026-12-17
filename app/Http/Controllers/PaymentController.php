<?php
namespace App\Http\Controllers;

use App\Models\Payment;
use App\Models\PaymentTransaction;
use App\Models\SchoolYear;
use App\Models\Student;
use Illuminate\Http\Request;

class PaymentController extends Controller
{
    public function index(Request $request)
    {
        $periode = $request->get('periode', now()->format('Y-m'));
        $q = Payment::with(['student.schoolClass'])->notCancelled();
        if ($periode) $q->where('periode', $periode);
        if ($s = $request->get('q')) {
            $q->whereHas('student', function($w) use ($s) {
                $w->where('nom','like',"%$s%")->orWhere('prenom','like',"%$s%");
            });
        }
        $payments = $q->orderByDesc('id')->paginate(30)->withQueryString();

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

        return view('payments.index', compact('payments','periode','today','month','total','remaining','seesTotals','lateAlert'));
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
        ]);
        // Row lock: a double click / two cashiers cannot both record against the same remaining amount.
        $recorded = \Illuminate\Support\Facades\DB::transaction(function () use ($payment, $data) {
            $fresh = Payment::whereKey($payment->id)->lockForUpdate()->first();
            $montant = round(min((float) $data['montant'], $fresh->restant), 2);
            if ($fresh->statut === 'Annulé' || $montant <= 0) return false;
            PaymentTransaction::create([
                'payment_id' => $fresh->id,
                'date' => $data['date'],
                'montant' => $montant,
                'mode' => $data['mode'] ?? 'Espèces',
                'reference' => $data['reference'] ?? null,
            ]);
            $fresh->paye = (float) $fresh->paye + $montant;
            $fresh->refreshStatut();
            return true;
        });
        if (! $recorded) {
            return back()->withErrors(['montant' => __('Cette facture est déjà soldée.')]);
        }
        if ($payment->student) \App\Services\SessionBilling::checkAfterPayment($payment->student);
        return back()->with('success', __('Paiement encaissé.'));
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
