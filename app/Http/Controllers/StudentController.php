<?php
namespace App\Http\Controllers;

use App\Models\ParentGuardian;
use App\Models\Payment;
use App\Models\PaymentTransaction;
use App\Models\SchoolClass;
use App\Models\SchoolYear;
use App\Models\Student;
use App\Models\Subject;
use App\Services\Matricule;
use App\Services\PeriodBilling;
use App\Services\SessionBilling;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class StudentController extends Controller
{
    public function index(Request $request)
    {
        $q = Student::with(['schoolClass','schoolClasses','parents']);
        if ($search = $request->get('q')) {
            $q->where(function($w) use ($search) {
                $w->where('nom','like',"%$search%")
                  ->orWhere('prenom','like',"%$search%")
                  ->orWhere('matricule','like',"%$search%")
                  ->orWhere('telephone','like',"%$search%");
            });
        }
        if ($request->filled('class_id')) {
            $q->where(function ($w) use ($request) {
                $w->where('class_id', $request->class_id)
                    ->orWhereHas('schoolClasses', fn ($c) => $c->where('classes.id', $request->class_id));
            });
        }
        if ($request->filled('statut')) $q->where('statut', $request->statut);
        $students = $q->orderBy('nom')->paginate(25)->withQueryString();
        $classes = SchoolClass::orderBy('nom')->get();
        return view('students.index', compact('students','classes'));
    }

    public function create()
    {
        $classes = SchoolClass::with(['classLevels', 'subjects'])->orderBy('nom')->get();
        $subjects = Subject::orderBy('nom')->get();
        return view('students.create', compact('classes','subjects'));
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'nom' => 'required|string|max:255',
            'prenom' => 'required|string|max:255',
            'date_naissance' => 'nullable|date',
            'lieu_naissance' => 'nullable|string',
            'sexe' => 'nullable|in:M,F',
            'cin' => 'nullable|string',
            'telephone' => 'nullable|string',
            'email' => 'nullable|email',
            'adresse' => 'nullable|string',
            'niveau_scolaire' => 'nullable|string|in:'.implode(',', \App\Models\Student::NIVEAUX_SCOLAIRES),
            'class_id' => 'nullable|exists:classes,id',
            'class_ids' => 'nullable|array',
            'class_ids.*' => 'exists:classes,id',
            'date_inscription' => 'nullable|date',
            'statut' => 'nullable|string',
            'code_massar' => 'nullable|string',
            'photo' => 'nullable|image|max:2048',
            'parents' => 'nullable|array',
            'parent_id' => 'nullable|exists:parents,id',
            'subjects' => 'nullable|array',
            'subjects.*' => 'exists:subjects,id',
            'subject_prix' => 'nullable|array',
            'subject_prix.*' => 'nullable|numeric|min:0',
            'payment_statut' => 'nullable|in:Non payé,Partiel,Soldé',
            'payment_paye' => 'nullable|numeric|min:0',
            'payment_mode' => 'nullable|in:Espèces,Virement,Chèque,Carte',
        ]);
        if (in_array($data['payment_statut'] ?? 'Non payé', ['Partiel', 'Soldé'], true)) {
            $request->validate([
                'payment_paye' => 'required|numeric|min:0.01',
            ]);
            $data['payment_paye'] = $request->input('payment_paye');
        }
        $np = (array) $request->input('new_parent', []);
        $wantsNewParent = !$request->filled('parent_id')
            && (filled($np['nom'] ?? null) || filled($np['telephone'] ?? null) || filled($np['prenom'] ?? null));
        if ($wantsNewParent) {
            $request->validate([
                'new_parent.nom' => 'required|string|max:255',
                'new_parent.prenom' => 'nullable|string|max:255',
                'new_parent.telephone' => 'required|string|max:30',
            ]);
        }
        $data['statut'] = $data['statut'] ?? 'Actif';
        $data['school_year_id'] = SchoolYear::active()?->id;
        if ($request->hasFile('photo')) {
            $data['photo'] = $request->file('photo')->store('photos', 'public');
        }
        $subjectIds = $data['subjects'] ?? [];
        $subjectPrix = $data['subject_prix'] ?? [];
        $paymentStatut = $data['payment_statut'] ?? 'Non payé';
        $paymentPaye = $data['payment_paye'] ?? null;
        $paymentMode = $data['payment_mode'] ?? 'Espèces';
        $parentIds = $data['parents'] ?? [];
        unset($data['parents'], $data['parent_id'], $data['subjects'], $data['subject_prix'], $data['payment_statut'], $data['payment_paye'], $data['payment_mode']);
        $data['date_inscription'] = $data['date_inscription'] ?? now()->toDateString();

        $student = DB::transaction(function () use ($data, $request, $np, $wantsNewParent, $parentIds, $subjectIds, $subjectPrix, $paymentStatut, $paymentPaye, $paymentMode) {
            // parent: existing (picked) or matched by phone, else created inline with the next number
            $parent = null;
            if ($request->filled('parent_id')) {
                $parent = ParentGuardian::find($request->input('parent_id'));
            } elseif ($wantsNewParent) {
                $parent = Matricule::findParentByPhone($np['telephone'])
                    ?? ParentGuardian::create([
                        'nom' => trim($np['nom']), 'prenom' => filled($np['prenom'] ?? null) ? trim($np['prenom']) : null,
                        'telephone' => trim($np['telephone']),
                    ]);
            }
            if ($parent) $parentIds = [$parent->id];

            $data['matricule'] = Matricule::next($data['niveau_scolaire'] ?? null);
            $classIds = $this->requestedClassIds($request, $data);
            unset($data['class_ids']);
            $data['class_id'] = $classIds[0] ?? null;
            $student = Student::create($data);
            $student->schoolClasses()->sync($classIds);
            $student->refreshPrimaryClassId();
            $student->parents()->sync($parentIds);
            Matricule::refresh($student);
            $this->syncStudentSubjects($student, $subjectIds, $subjectPrix);
            $this->createInitialMensualite($student, $paymentStatut, $paymentPaye, $paymentMode);
            return $student;
        });

        return redirect()->route('students.show', $student)
            ->with('success', __('Élève créé avec succès.'))
            ->with('receipt_new', true);
    }

    public function show(Student $student)
    {
        $student->load(['schoolClass','schoolClasses','parents','payments','subjects']);
        $unpaidPayments = $student->payments
            ->filter(fn ($p) => $p->statut !== 'Annulé' && (float)$p->paye < (float)$p->montant)
            ->sortByDesc('periode')
            ->values();
        $availableCredit = SessionBilling::availableCredit($student);
        $periode = today()->format('Y-m');
        $sessionRows = $student->subjects->map(function ($sub) use ($student, $periode) {
            return ['subject' => $sub] + SessionBilling::countUpTo($student, $sub, $periode, today());
        });
        $adjustments = \App\Models\SessionAdjustment::with(['subject', 'user'])->where('student_id', $student->id)->orderByDesc('id')->limit(30)->get();
        $waDue = \App\Services\WhatsApp::openInvoices($student)->sum(fn ($p) => $p->restant);
        $waSent = \App\Services\WhatsApp::lastUnpaid([$student->id])[$student->id] ?? null;
        return view('students.show', compact('student', 'unpaidPayments', 'sessionRows', 'adjustments', 'periode', 'availableCredit', 'waDue', 'waSent') + StudentMonthController::viewData($student));
    }

    /** Manual correction of the sessions held this month for one subject (up to today). */
    public function adjustSessions(Request $request, Student $student)
    {
        $data = $request->validate([
            'subject_id' => 'required|integer',
            'new_count' => 'required|integer|min:0|max:62',
            'note' => 'nullable|string|max:500',
        ]);
        $subject = $student->subjects()->where('subjects.id', $data['subject_id'])->first();
        abort_unless($subject, 404);
        $cur = SessionBilling::countUpTo($student, $subject, today()->format('Y-m'), today());
        if ((int) $data['new_count'] === $cur['count']) {
            return back()->with('success', __('Aucun changement : le nombre de séances est déjà :n.', ['n' => $cur['count']]));
        }
        SessionBilling::adjustSessions($student, $subject, (int) $data['new_count'], $data['note'] ?? null, \Illuminate\Support\Facades\Auth::id());
        return back()->with('success', __('Séances corrigées : :old → :new (:subject).', ['old' => $cur['count'], 'new' => $data['new_count'], 'subject' => $subject->nom]));
    }

    public function edit(Student $student)
    {
        $subjects = Subject::orderBy('nom')->get();
        $student->load(['parents','subjects','payments','schoolClasses','schoolClass']);
        $unpaidPayments = $student->payments
            ->filter(fn ($p) => $p->statut !== 'Annulé' && (float)$p->paye < (float)$p->montant)
            ->sortByDesc('periode')
            ->values();
        $availableCredit = SessionBilling::availableCredit($student);
        $periode = today()->format('Y-m');
        $sessionRows = $student->subjects->map(fn ($sub) => ['subject' => $sub] + SessionBilling::countUpTo($student, $sub, $periode, today()));
        $adjustments = \App\Models\SessionAdjustment::with(['subject', 'user'])->where('student_id', $student->id)->orderByDesc('id')->limit(30)->get();
        return view('students.edit', compact('student','subjects','unpaidPayments','availableCredit','periode','sessionRows','adjustments'));
    }

    public function update(Request $request, Student $student)
    {
        $data = $request->validate([
            'nom' => 'required|string|max:255',
            'prenom' => 'required|string|max:255',
            'date_naissance' => 'nullable|date',
            'lieu_naissance' => 'nullable|string',
            'sexe' => 'nullable|in:M,F',
            'cin' => 'nullable|string',
            'telephone' => 'nullable|string',
            'email' => 'nullable|email',
            'adresse' => 'nullable|string',
            'niveau_scolaire' => 'nullable|string|in:'.implode(',', \App\Models\Student::NIVEAUX_SCOLAIRES),
            'class_id' => 'nullable|exists:classes,id',
            'class_ids' => 'nullable|array',
            'class_ids.*' => 'exists:classes,id',
            'date_inscription' => 'nullable|date',
            'statut' => 'nullable|string',
            'code_massar' => 'nullable|string',
            'photo' => 'nullable|image|max:2048',
            'parents' => 'nullable|array',
            'subjects' => 'nullable|array',
            'subjects.*' => 'exists:subjects,id',
            'subject_prix' => 'nullable|array',
            'subject_prix.*' => 'nullable|numeric|min:0',
        ]);
        if ($request->hasFile('photo')) {
            $data['photo'] = $request->file('photo')->store('photos', 'public');
        }
        $parents = $data['parents'] ?? [];
        $subjectIds = $data['subjects'] ?? [];
        $subjectPrix = $data['subject_prix'] ?? [];
        $classIds = $this->requestedClassIds($request, $data);
        unset($data['parents'], $data['subjects'], $data['subject_prix'], $data['class_ids']);
        $data['class_id'] = $classIds[0] ?? null;
        $student->update($data);
        $student->schoolClasses()->sync($classIds);
        $student->refreshPrimaryClassId();
        $student->parents()->sync($parents);
        Matricule::refresh($student->fresh());
        $this->syncStudentSubjects($student, $subjectIds, $subjectPrix);
        $this->rebillAfterEdit($student->fresh());
        return redirect()->route('students.index')->with('success', __('Élève mis à jour.'));
    }

    public function updateStatut(Request $request, Student $student)
    {
        $data = $request->validate([
            'statut' => 'required|in:Actif,Suspendu temporairement,Retiré,Suspendu,Transféré,Abandonné,Diplômé,Exclu',
        ]);
        $student->update(['statut' => $data['statut']]);
        return back()->with('success', __('Statut élève mis à jour.'));
    }

    /** Money received beyond the invoices: kept as credit (Acompte) and deducted from the next invoices. */
    public function recordAdvance(Request $request, Student $student)
    {
        $data = $request->validate([
            'date' => 'required|date',
            'montant' => 'required|numeric|min:0.01',
            'mode' => 'nullable|in:Espèces,Virement,Chèque,Carte',
        ]);
        PeriodBilling::recordAdvance($student, (float) $data['montant'], $data['mode'] ?? 'Espèces', $data['date'],
            userId: \App\Models\PaymentTransaction::receiverFrom($request));
        return back()->with('success', __('Avance enregistrée.'));
    }

    /**
     * Discount = a new monthly price for one subject: permanent (changes the student's subject price)
     * or for one month only. Optionally re-bills the current month right away.
     */
    public function storeDiscount(Request $request, Student $student)
    {
        $student->loadMissing('subjects');
        $data = $request->validate([
            'subject_id' => ['required', 'integer', \Illuminate\Validation\Rule::in($student->subjects->pluck('id')->all())],
            'prix' => 'required|numeric|min:0',
            'scope' => 'required|in:permanent,month',
            'periode' => 'nullable|required_if:scope,month|date_format:Y-m',
            'rebill' => 'nullable|boolean',
        ]);
        if ($data['scope'] === 'month' && \App\Services\StudentMonths::edit($student, $data['periode'])) {
            return back()->withErrors(['periode' => 'هاد الشهر معدل بيدك. بدل الثمن من «حساب الشهور».']);
        }
        if ($data['scope'] === 'permanent') {
            $student->subjects()->updateExistingPivot($data['subject_id'], ['prix' => round((float) $data['prix'], 2)]);
        } else {
            \App\Services\Discounts::setMonthPrice($student, (int) $data['subject_id'], $data['periode'], (float) $data['prix']);
        }
        $msg = __('Prix mis à jour.');
        if (!empty($data['rebill'])) {
            $r = PeriodBilling::rebillMonth($student->fresh(), now()->format('Y-m'));
            if ($r['changed']) {
                $msg .= ' '.__('Facture du mois recalculée : :old → :new DH.', [
                    'old' => $r['old'] === null ? '—' : number_format($r['old'], 2, ',', ' '),
                    'new' => number_format($r['new'], 2, ',', ' '),
                ]);
            }
        }
        return back()->with('success', $msg);
    }

    public function destroyDiscount(Student $student, \App\Models\StudentPriceOverride $override)
    {
        abort_unless($override->student_id === $student->id, 404);
        $override->delete();
        return back()->with('success', __('Prix du mois supprimé.'));
    }

    /** Recalculate this month's invoice from the student's current subjects/classes (e.g. a subject dropped). */
    public function rebillMonth(Student $student)
    {
        $r = PeriodBilling::rebillMonth($student, now()->format('Y-m'));
        if (!$r['changed']) {
            return back()->with('success', __('La facture du mois est déjà à jour.'));
        }
        return back()->with('success', __('Facture du mois recalculée : :old → :new DH.', [
            'old' => $r['old'] === null ? '—' : number_format($r['old'], 2, ',', ' '),
            'new' => number_format($r['new'], 2, ',', ' '),
        ]));
    }

    /**
     * Fix a paid amount typed wrong (admin only). The difference is recorded as a new cash line marked "تصحيح"
     * (negative when less was really paid), so the cash history and each user's register stay complete.
     */
    public function correctPayment(Request $request, Student $student)
    {
        $data = $request->validate([
            'payment_id' => ['required', 'integer'],
            'paye' => 'required|numeric|min:0',
            'raison' => 'required|string|max:120',
        ]);
        $done = \Illuminate\Support\Facades\DB::transaction(function () use ($data, $student) {
            $p = Payment::whereKey($data['payment_id'])->where('student_id', $student->id)
                ->where('type', 'Mensualité')->where('statut', '!=', 'Annulé')->lockForUpdate()->first();
            if (!$p) return __('Facture introuvable.');
            if ((float) $p->credit_out > 0.005) return 'هاد الفاتورة خرج منها رصيد زايد، ما يمكنش تتصحّح من هنا.';
            $credit = round((float) $p->credit_in, 2);           // part paid from the student's credit, not cash
            $cash = round((float) $p->transactions()->sum('montant'), 2);
            $target = round((float) $data['paye'], 2);
            if ($target > (float) $p->montant + 0.005) return 'المبلغ أكبر من المستحق ديال الفاتورة.';
            $newCash = round($target - $credit, 2);
            if ($newCash < -0.005) return 'جزء من هاد الفاتورة تخلّص من الرصيد ('.number_format($credit, 2, ',', '.').')، ما يمكنش ينقص من تحت هاد المبلغ.';
            $delta = round($newCash - $cash, 2);
            if (abs($delta) < 0.005) return 'ما كاين حتى فرق.';
            \App\Models\PaymentTransaction::create([
                'payment_id' => $p->id, 'date' => now()->toDateString(), 'montant' => $delta,
                'mode' => 'Espèces', 'reference' => 'تصحيح: '.$data['raison'],
            ]);
            $p->paye = $target;
            $p->refreshStatut();
            return true;
        });
        if ($done !== true) return back()->withErrors(['paye' => $done]);
        return back()->with('success', 'تصحّح المبلغ المؤدى.');
    }

    /**
     * Remove credit (advance) that was recorded by mistake: the money was never really received.
     * Each advance touched is reduced and keeps a negative "تصحيح" cash line; nothing is deleted.
     */
    public function removeCredit(Request $request, Student $student)
    {
        $data = $request->validate([
            'montant' => 'required|numeric|min:0.01',
            'raison' => 'required|string|max:120',
        ]);
        $done = DB::transaction(function () use ($data, $student) {
            $left = round((float) $data['montant'], 2);
            if ($left > \App\Services\SessionBilling::availableCredit($student) + 0.005) {
                return 'المبلغ أكبر من الرصيد اللي باقي عند التلميذ.';
            }
            // Credit lives on advances and on invoices that received more than they cost (their credit_out).
            $advances = Payment::where('student_id', $student->id)
                ->where('statut', '!=', 'Annulé')->where('credit_out', '>', 0)->orderByDesc('id')->lockForUpdate()->get();
            foreach ($advances as $a) {
                if ($left <= 0.005) break;
                $take = round(min($left, (float) $a->credit_out), 2);
                \App\Models\PaymentTransaction::create([
                    'payment_id' => $a->id, 'date' => now()->toDateString(), 'montant' => -$take,
                    'mode' => 'Espèces', 'reference' => 'تصحيح: '.$data['raison'],
                ]);
                // An advance is all credit; on an invoice only the excess (credit_out) goes, what it cost stays paid.
                $cols = $a->type === 'Acompte' ? ['montant', 'paye', 'full_amount', 'credit_out'] : ['credit_out'];
                foreach ($cols as $col) {
                    $a->{$col} = round((float) $a->{$col} - $take, 2);
                }
                $a->save();
                $left = round($left - $take, 2);
            }
            return $left > 0.005 ? 'ما لقيتش فين كاين هاد الرصيد.' : true;
        });
        if ($done !== true) return back()->withErrors(['montant' => $done]);
        return back()->with('success', 'تحيّد الرصيد الزايد.');
    }

    /** Spread the student's credit over the unpaid months again, oldest month first (totals unchanged). */
    public function rebalanceCredit(Student $student)
    {
        $changes = PeriodBilling::rebalanceCredit($student);
        if (!$changes) return back()->with('success', 'الخلاص ديجا مرتب: ما تبدل والو.');
        $txt = collect($changes)->map(fn ($c) => $c['periode'].': '.number_format($c['before'], 2, ',', '.').' ← '.number_format($c['after'], 2, ',', '.'))->implode(' · ');
        return back()->with('success', 'ترتب الخلاص من الشهر القديم: '.$txt);
    }

    public function cancelPayments(Request $request, Student $student)
    {
        $data = $request->validate([
            'payment_ids' => 'required|array|min:1',
            'payment_ids.*' => 'integer|distinct',
        ]);

        $payments = Payment::where('student_id', $student->id)
            ->whereIn('id', $data['payment_ids'])
            ->get();

        if ($payments->count() !== count($data['payment_ids'])) {
            return back()->withErrors(['payment_ids' => __('Factures invalides pour cet élève.')]);
        }

        $cancelled = 0;
        foreach ($payments as $payment) {
            if (!$payment->isCancelable()) {
                continue;
            }
            DB::transaction(function () use ($payment, $student) {
                $payment->statut = 'Annulé';
                $payment->save();
                // Cash already received on this invoice is not lost: it becomes credit for the next invoice.
                // (No new transaction: the cash is already counted once, on the cancelled invoice.)
                $cash = round((float) $payment->transactions()->sum('montant'), 2);
                if ($cash > 0) {
                    Payment::create([
                        'student_id' => $student->id, 'type' => 'Acompte',
                        'montant' => $cash, 'paye' => $cash, 'full_amount' => $cash,
                        'credit_in' => 0, 'credit_out' => $cash, 'estimated' => false,
                        'periode' => $payment->periode, 'sessions' => null,
                        'details' => ['source' => 'cancelled_invoice', 'payment_id' => $payment->id],
                        'statut' => 'Soldé', 'school_year_id' => $payment->school_year_id,
                    ]);
                }
            });
            $cancelled++;
        }

        if ($cancelled === 0) {
            return back()->withErrors(['payment_ids' => __('Aucune facture annulable sélectionnée (restant doit être > 0).')]);
        }

        return back()->with('success', __(':n facture(s) annulée(s).', ['n' => $cancelled]));
    }

    /**
     * Undo the cancellation of ONE monthly invoice of this student: same amount, status recomputed
     * (Non payé / Partiel / Soldé). Touches no other student and no other invoice.
     * Refused when the month already has another active invoice (no double billing), or when cash
     * received on it was moved to credit at cancellation (that credit may already be used).
     */
    public function restorePayment(Request $request, Student $student)
    {
        $data = $request->validate(['payment_id' => ['required', 'integer']]);

        $result = DB::transaction(function () use ($data, $student) {
            $p = Payment::whereKey($data['payment_id'])->where('student_id', $student->id)
                ->where('type', 'Mensualité')->where('statut', 'Annulé')->lockForUpdate()->first();
            if (!$p) return ['error' => __('Facture introuvable.')];

            $other = Payment::where('student_id', $student->id)->where('type', 'Mensualité')
                ->where('periode', $p->periode)->where('statut', '!=', 'Annulé')
                ->whereKeyNot($p->id)->lockForUpdate()->exists();
            if ($other) {
                return ['error' => __('Ce mois a déjà une autre facture active : rétablir celle-ci la compterait deux fois.')];
            }

            $cash = round((float) $p->transactions()->sum('montant'), 2);
            if ($cash > 0.005) {
                return ['error' => __('Cette facture avait des paiements, transformés en crédit à l’annulation : elle ne peut pas être rétablie ici.')];
            }

            // Credit used on it went back to the student's pool at cancellation; it must still be there.
            $creditIn = round((float) $p->credit_in, 2);
            if ($creditIn > 0.005 && SessionBilling::availableCredit($student) + 0.005 < $creditIn) {
                return ['error' => __('Le crédit utilisé par cette facture a déjà servi ailleurs : elle ne peut pas être rétablie ici.')];
            }

            $p->statut = 'Non payé';     // leave "Annulé" first, then recompute from paye/montant
            $p->refreshStatut();
            return ['ok' => $p];
        });

        if (isset($result['error'])) {
            return back()->withErrors(['payment_id' => $result['error']]);
        }
        $p = $result['ok'];
        return back()->with('success', __('Facture :periode rétablie (:montant DH) — statut : :statut.', [
            'periode' => $p->periode,
            'montant' => number_format((float) $p->montant, 2, ',', ' '),
            'statut' => __($p->statut),
        ]));
    }

    public function destroy(Student $student)
    {
        // Deleting cascades to payments and their transactions, which would silently rewrite past revenue.
        $hasMoney = PaymentTransaction::whereIn('payment_id', $student->payments()->select('id'))->exists();
        if ($hasMoney) {
            return back()->withErrors(['error' => __('Cet élève a des paiements enregistrés : il ne peut pas être supprimé. Changez son statut (Retiré, Abandonné...) à la place.')]);
        }
        $student->delete();
        return redirect()->route('students.index')->with('success', __('Élève supprimé.'));
    }

    public function importForm()
    {
        return view('students.import');
    }

    public function importTemplate()
    {
        $headers = [
            'nom', 'prenom', 'date_naissance', 'sexe', 'telephone', 'email',
            'adresse', 'classe', 'statut', 'code_massar',
            'niveau_scolaire', 'parent_nom', 'parent_prenom', 'parent_telephone',
        ];
        return response()->streamDownload(function () use ($headers) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");
            fputcsv($out, $headers, ';');
            fputcsv($out, [
                'Alaoui', 'Sara', '2012-05-14', 'F', '0600000000', 'sara@example.com',
                'Casablanca', '6ème A', 'Actif', 'M123456',
                '3ème année collège', 'Alaoui', 'Karim', '0611223344',
            ], ';');
            fclose($out);
        }, 'modele-eleves.csv', [
            'Content-Type' => 'text/csv; charset=UTF-8',
        ]);
    }

    public function importStore(Request $request)
    {
        $request->validate([
            'file' => 'required|file|mimes:csv,txt|max:5120',
        ]);

        $path = $request->file('file')->getRealPath();
        $handle = fopen($path, 'r');
        if ($handle === false) {
            return back()->withErrors(['file' => 'Impossible de lire le fichier.']);
        }

        $first = fgets($handle);
        if ($first === false) {
            fclose($handle);
            return back()->withErrors(['file' => 'Fichier vide.']);
        }
        // Strip UTF-8 BOM
        $first = preg_replace('/^\xEF\xBB\xBF/', '', $first);
        $delimiter = substr_count($first, ';') >= substr_count($first, ',') ? ';' : ',';
        $headers = str_getcsv(trim($first), $delimiter);
        $headers = array_map(fn ($h) => strtolower(trim($h)), $headers);

        $created = 0;
        $updated = 0;
        $yearId = SchoolYear::active()?->id;
        $classes = SchoolClass::all()->keyBy(fn ($c) => mb_strtolower(trim($c->nom)));

        while (($row = fgetcsv($handle, 0, $delimiter)) !== false) {
            if (count(array_filter($row, fn ($v) => $v !== null && trim((string)$v) !== '')) === 0) {
                continue;
            }
            $data = [];
            foreach ($headers as $i => $key) {
                $data[$key] = isset($row[$i]) ? trim((string) $row[$i]) : null;
            }

            $nom = $data['nom'] ?? null;
            $prenom = $data['prenom'] ?? null;
            if (!$nom || !$prenom) {
                continue;
            }

            $niveau = $data['niveau_scolaire'] ?? ($data['niveau'] ?? null);
            $payload = [
                'nom' => $nom,
                'prenom' => $prenom,
                'date_naissance' => !empty($data['date_naissance']) ? $data['date_naissance'] : null,
                'sexe' => !empty($data['sexe']) ? strtoupper(substr($data['sexe'], 0, 1)) : null,
                'telephone' => $data['telephone'] ?? null,
                'email' => $data['email'] ?? null,
                'adresse' => $data['adresse'] ?? null,
                'statut' => $data['statut'] ?? 'Actif',
                'code_massar' => $data['code_massar'] ?? null,
            ];
            if ($niveau && in_array($niveau, Student::NIVEAUX_SCOLAIRES, true)) {
                $payload['niveau_scolaire'] = $niveau;
            }
            if (!empty($data['classe'])) {
                $cls = $classes->get(mb_strtolower(trim($data['classe'])));
                if ($cls) {
                    $payload['class_id'] = $cls->id;
                }
            }

            $student = null;
            if (!empty($data['matricule'])) {
                $student = Student::where('matricule', $data['matricule'])->first();
            }
            if (!$student) {
                $student = Student::where('nom', $nom)->where('prenom', $prenom)->first();
            }

            if ($student) {
                $student->update($payload);
                if (!empty($payload['class_id'])) {
                    $student->schoolClasses()->syncWithoutDetaching([(int) $payload['class_id']]);
                    $student->refreshPrimaryClassId();
                }
                $this->importLinkParent($student, $data, false);
                $updated++;
            } else {
                $payload['matricule'] = !empty($data['matricule'])
                    ? $data['matricule']
                    : Matricule::next($payload['niveau_scolaire'] ?? null);
                $payload['school_year_id'] = $yearId;
                $payload['date_inscription'] = now()->toDateString();
                $student = Student::create($payload);
                if (!empty($payload['class_id'])) {
                    $student->schoolClasses()->syncWithoutDetaching([(int) $payload['class_id']]);
                    $student->refreshPrimaryClassId();
                }
                $this->importLinkParent($student, $data, true);
                $created++;
            }
        }
        fclose($handle);

        return redirect()->route('students.index')
            ->with('success', __('Import terminé : :created créé(s), :updated mis à jour.', ['created' => $created, 'updated' => $updated]));
    }

    /**
     * Excel/CSV import: link the parent (match by phone when given, else create); no parent info = no link/suffix.
     * Columns: parent_telephone, parent_nom, parent_prenom.
     */
    private function importLinkParent(Student $student, array $row, bool $isNew): void
    {
        $phone = trim((string) ($row['parent_telephone'] ?? ($row['telephone_parent'] ?? '')));
        $pnom = trim((string) ($row['parent_nom'] ?? ''));
        $pprenom = trim((string) ($row['parent_prenom'] ?? ''));
        if ($phone === '' && $pnom === '') return;
        if (!$isNew && $student->parents()->exists()) return;
        $parent = $phone !== '' ? Matricule::findParentByPhone($phone) : null;
        if (!$parent) {
            $parent = ParentGuardian::create([
                'nom' => $pnom !== '' ? $pnom : $student->nom,
                'prenom' => $pprenom !== '' ? $pprenom : null,
                'telephone' => $phone !== '' ? $phone : null,
            ]);
        }
        $student->parents()->syncWithoutDetaching([$parent->id]);
        Matricule::refresh($student->fresh());
    }

    /**
     * Sync enrolled subjects with explicit prix (from form, else subject default).
     */
    /**
     * A correction on the student (subjects, prices, classes, registration date) must reach the invoices:
     * each month that already has an invoice is recomputed, oldest first, so cash already received moves
     * as credit and is never lost. A student who had no invoice yet gets the one of his registration month
     * (e.g. a subject was missing at registration). Months whose amount does not change are left untouched;
     * months with no invoice (suspension, class not started) are not created here.
     */
    private function rebillAfterEdit(Student $student): void
    {
        $months = Payment::where('student_id', $student->id)->where('type', 'Mensualité')
            ->where('statut', '!=', 'Annulé')->orderBy('periode')->pluck('periode')->unique()->values()->all();
        if (!$months && $student->statut === 'Actif' && $student->date_inscription) {
            $months = [$student->date_inscription->format('Y-m')];
        }
        foreach ($months as $periode) {
            if ($this->losesBilledSubject($student, (string) $periode)) continue;
            PeriodBilling::rebillMonth($student->fresh(), (string) $periode);
        }
    }

    /**
     * A PAST invoice keeps a subject the student studied then, even when it is unticked today (it used to be cancelled,
     * and what was still owed with it). Changing a subject with dates: SubjectSwitches. A wrong past invoice is
     * cancelled by hand from the same page.
     */
    private function losesBilledSubject(Student $student, string $periode): bool
    {
        if ($periode >= now()->format('Y-m')) return false;
        $inv = Payment::where('student_id', $student->id)->where('type', 'Mensualité')->where('periode', $periode)
            ->where('statut', '!=', 'Annulé')->latest('id')->first();
        $ids = fn ($lines) => collect($lines)->filter(fn ($l) => (float) ($l['amount'] ?? 0) > 0)->pluck('subject_id')->map(fn ($i) => (int) $i);
        return $ids($inv?->details ?? [])->diff($ids(PeriodBilling::forStudent($student->fresh(), $periode)['lines']))->isNotEmpty();
    }

    /** Validated, unsaved change of subject from the form (stop date of the old subject, class and start date of the new one). */
    private function subjectSwitchFrom(Request $request, Student $student): \App\Models\SubjectSwitch
    {
        $student->load('subjects');
        $data = $request->validate([
            'old_subject_id' => ['required', 'integer', \Illuminate\Validation\Rule::in($student->subjects->pluck('id')->all())],
            'stop_on' => 'required|date|before_or_equal:today',
            'new_class_id' => 'required|integer|exists:classes,id',
            'start_on' => 'required|date|after_or_equal:stop_on',
            'new_prix' => 'required|numeric|min:0',
        ], ['stop_on.before_or_equal' => 'التبديل كيتسجل نهار التوقيف ولا من بعدو، ماشي من قبل.', 'start_on.after_or_equal' => 'بداية المادة الجديدة خاصها تكون نهار التوقيف ولا من بعدو.']);
        $class = SchoolClass::with('subjects')->find($data['new_class_id']);
        $new = $class->subjects->first();
        $error = !$new ? 'هاد القسم ما محددة ليه حتى مادة.'
            : ($student->subjects->contains('id', $new->id) ? 'التلميذ مسجل من قبل فهاد المادة.' : null);
        if ($error) throw \Illuminate\Validation\ValidationException::withMessages(['new_class_id' => $error]);
        $s = \App\Services\SubjectSwitches::make($student, (int) $data['old_subject_id'], $data['stop_on'], $class, $data['start_on'], (float) $data['new_prix']);
        if (!$s->oldClass) throw \Illuminate\Validation\ValidationException::withMessages(['old_subject_id' => 'المادة القديمة ما عندها حتى قسم، يعني ما كتتفوترش. بدّلها من المواد لتحت.']);
        if ($m = \App\Services\StudentMonths::firstEditedFrom($student, $s->stop_on->format('Y-m'))) {
            throw \Illuminate\Validation\ValidationException::withMessages(['stop_on' => 'شهر '.\App\Services\MonthlyReport::monthLabel($m).' معدل بيدك. بدل المادة من «حساب الشهور».']);
        }
        $last = \App\Services\SubjectSwitches::of($student)->last();
        $min = collect([$student->date_inscription, $last?->start_on])->filter()->max();
        if ($min && $s->stop_on->lt($min->copy()->startOfDay())) {
            throw \Illuminate\Validation\ValidationException::withMessages(['stop_on' => 'تاريخ التوقيف خاصو يكون من بعد '.$min->format('d/m/Y').' (التسجيل ولا آخر تبديل).']);
        }
        return $s;
    }

    /** AJAX: what each month will cost with this change (nothing is saved). */
    public function previewSubjectSwitch(Request $request, Student $student)
    {
        return response()->json(\App\Services\SubjectSwitches::preview($student, $this->subjectSwitchFrom($request, $student)));
    }

    public function storeSubjectSwitch(Request $request, Student $student)
    {
        $s = $this->subjectSwitchFrom($request, $student);
        $s->user_id = $request->user()?->id;
        \App\Services\SubjectSwitches::apply($student, $s);
        return back()->with('success', 'تبدلات المادة: '.$s->oldSubject?->nom.' ← '.$s->newSubject?->nom.'. الفواتير من شهر التوقيف تعاود الحساب ديالها، والشهور اللي قبل ما تقاسوش.');
    }

    /** Undo the last change of subject of this student. */
    public function destroySubjectSwitch(Student $student, \App\Models\SubjectSwitch $switch)
    {
        abort_unless((int) $switch->student_id === (int) $student->id, 404);
        if (\App\Services\SubjectSwitches::of($student)->last()?->id !== $switch->id) {
            return back()->withErrors(['switch' => 'خاصك تلغي آخر تبديل هو الأول.']);
        }
        if ($m = \App\Services\StudentMonths::firstEditedFrom($student, $switch->stop_on->format('Y-m'))) {
            return back()->withErrors(['switch' => 'شهر '.\App\Services\MonthlyReport::monthLabel($m).' معدل بيدك. رجعو كيفما كان من «حساب الشهور» هو الأول.']);
        }
        \App\Services\SubjectSwitches::undo($student, $switch);
        return back()->with('success', 'تلغى التبديل ورجعات المادة القديمة.');
    }

    private function syncStudentSubjects(Student $student, array $subjectIds, array $subjectPrix): void
    {
        $subjectIds = array_values(array_unique(array_map('intval', $subjectIds)));
        $defaults = Subject::whereIn('id', $subjectIds)->pluck('prix', 'id');
        $sync = [];
        foreach ($subjectIds as $id) {
            if (array_key_exists($id, $subjectPrix) && $subjectPrix[$id] !== null && $subjectPrix[$id] !== '') {
                $prix = (float) $subjectPrix[$id];
            } elseif (array_key_exists((string) $id, $subjectPrix) && $subjectPrix[(string) $id] !== null && $subjectPrix[(string) $id] !== '') {
                $prix = (float) $subjectPrix[(string) $id];
            } else {
                $prix = (float) ($defaults[$id] ?? 0);
            }
            $sync[$id] = ['prix' => $prix];
        }
        $student->subjects()->sync($sync);
    }

    /**
     * Registration cash is always recorded as an advance (Acompte), even with no class / no invoice.
     * If a period invoice can be created, available credit is then applied to it.
     */
    private function createInitialMensualite(Student $student, string $paymentStatut, $paymentPaye, string $paymentMode = 'Espèces'): void
    {
        $student->load(['subjects', 'schoolClass']);
        $from = $student->date_inscription ? \Carbon\Carbon::parse($student->date_inscription) : now();
        $periode = $from->format('Y-m');
        $b = PeriodBilling::forStudent($student, $periode);
        if ($paymentStatut === 'Non payé') {
            $cash = 0.0;
        } else {
            // Whatever was typed is the cash received. If دفع كامل was left at the prefilled
            // total and the field is empty, fall back to the full monthly sum (never the period due).
            $typed = $paymentPaye !== null && $paymentPaye !== '' ? (float) $paymentPaye : null;
            $full = (float) ($b['full'] ?: $student->monthlyFeeAmount());
            if ($typed !== null) {
                $cash = $typed;
            } elseif ($paymentStatut === 'Soldé') {
                $cash = $full;
            } else {
                $cash = 0.0;
            }
        }
        if ($cash > 0) {
            PeriodBilling::recordAdvance($student, $cash, $paymentMode ?: 'Espèces', $from->toDateString(), null, $periode);
        }
        PeriodBilling::createInvoice($student, $periode, 0);
    }

    /** AJAX: amount shown at registration (periods left in the month per subject; nothing if the class has not started). */
    public function billingPreview(Request $request)
    {
        // all classes picked in the form (each class = one subject); class_id kept for older forms
        $classIds = array_values(array_filter(array_map('intval', (array) $request->input('class_ids', []))));
        if (!$classIds && $request->integer('class_id')) $classIds = [$request->integer('class_id')];
        $subjects = [];
        foreach ((array) $request->input('subjects', []) as $id => $prix) {
            $subjects[(int) $id] = (float) $prix;
        }
        $from = $request->filled('date') ? \Carbon\Carbon::parse($request->input('date')) : now();
        return response()->json(PeriodBilling::breakdown($classIds, $subjects, $from->format('Y-m'), $from));
    }

    public function withdraw(Request $request, Student $student)
    {
        // already stopped, only the invoices are left to cancel: keep the way and the day they left
        $here = in_array($student->statut, ['Actif', SessionBilling::SUSPENDED], true);
        if ($here || !$request->boolean('annuler')) $student->update(['statut' => SessionBilling::WITHDRAWN, 'retire_at' => now()]);
        \App\Models\StudentAlert::where('student_id', $student->id)->whereNull('read_at')->update(['read_at' => now()]);
        // asked on the payments page only: a student who never came owes nothing
        $ids = $request->boolean('annuler') ? Payment::where('student_id', $student->id)->activeDue()->pluck('id')->all() : [];
        if ($ids) {
            $request->merge(['payment_ids' => $ids]);
            $this->cancelPayments($request, $student);
            return back()->with('success', 'توقف التلميذ(ة)، وتلغاو الفواتير اللي ما تخلصوش ('.count($ids).').');
        }
        return back()->with('success', __('التلميذ تسجّل كمنسحب (ما مهتمش).'));
    }

    /**
     * Add a parent to a student from the edit page.
     * Same phone as an existing parent → link that parent, do not create a duplicate.
     */
    public function attachParent(Request $request, Student $student)
    {
        $data = $request->validate([
            'nom' => 'required|string|max:255',
            'prenom' => 'nullable|string|max:255',
            'telephone' => 'required|string|max:30',
            'lien' => 'nullable|in:'.implode(',', ParentGuardian::LIENS),
        ]);
        $existing = Matricule::findParentByPhone($data['telephone']);
        if ($existing) {
            $student->parents()->syncWithoutDetaching([$existing->id]);
            Matricule::refresh($student->fresh());
            session()->flash('success', __('Un parent avec ce téléphone existait déjà : il a été lié à l\'élève.'));
            return response()->json(['ok' => true, 'linked_existing' => true, 'parent_id' => $existing->id]);
        }
        $parent = ParentGuardian::create($data);
        $student->parents()->syncWithoutDetaching([$parent->id]);
        Matricule::refresh($student->fresh());
        session()->flash('success', __('Parent ajouté.'));
        return response()->json(['ok' => true, 'linked_existing' => false, 'parent_id' => $parent->id]);
    }

    /**
     * Update a linked parent's info. Changes apply to all of that parent's children.
     */
    public function updateParent(Request $request, Student $student, ParentGuardian $parent)
    {
        abort_unless($student->parents()->where('parents.id', $parent->id)->exists(), 404);
        $data = $request->validate([
            'nom' => 'required|string|max:255',
            'prenom' => 'nullable|string|max:255',
            'telephone' => ['nullable', 'string', 'max:30', function ($attr, $value, $fail) use ($parent) {
                if (filled($value) && Matricule::findParentByPhone($value, $parent->id)) {
                    $fail(__('Ce numéro de téléphone existe déjà pour un autre parent.'));
                }
            }],
            'lien' => 'nullable|in:'.implode(',', ParentGuardian::LIENS),
        ]);
        $parent->update($data);
        session()->flash('success', __('Parent mis à jour. Cette modification s\'applique à tous ses enfants.'));
        return response()->json(['ok' => true]);
    }

    /** Replace the student's link with another existing parent (the old parent is not deleted). */
    public function replaceParent(Request $request, Student $student)
    {
        $data = $request->validate([
            'current_parent_id' => 'required|integer|exists:parents,id',
            'parent_id' => 'required|integer|exists:parents,id|different:current_parent_id',
        ]);
        abort_unless($student->parents()->where('parents.id', $data['current_parent_id'])->exists(), 404);
        $student->parents()->detach($data['current_parent_id']);
        $student->parents()->syncWithoutDetaching([$data['parent_id']]);
        Matricule::refresh($student->fresh());
        session()->flash('success', __('Le parent a été remplacé.'));
        return response()->json(['ok' => true]);
    }

    private function requestedClassIds(Request $request, array $data = []): array
    {
        if ($request->boolean('class_ids_sync') || $request->exists('class_ids')) {
            $ids = $request->input('class_ids', []);
        } elseif (!empty($data['class_id']) || $request->filled('class_id')) {
            $ids = [$data['class_id'] ?? $request->input('class_id')];
        } else {
            $ids = [];
        }
        return array_values(array_unique(array_filter(array_map('intval', (array) $ids))));
    }
}
