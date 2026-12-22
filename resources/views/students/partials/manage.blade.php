{{-- Editing actions of a student (shown on the edit page only; the Fiche is read-only). --}}
<div class="grid grid-2" style="margin-bottom:14px">
<div class="card">
 <h3>{{ __('Paiements') }} — {{ __('Actions') }}</h3>
 <form method="POST" action="{{ route('students.rebill', $student) }}" style="margin-top:10px" onsubmit="return confirm(@json(__('Recalculer la facture de ce mois selon les matières et classes actuelles ? L’ancienne facture sera annulée et l’argent déjà payé gardé comme crédit.')));">@csrf
  <button class="btn btn-ghost" type="submit">{{ __('Recalculer la facture du mois') }}</button>
  <span class="muted" style="font-size:12px">{{ __('Après un changement de matières ou de classe (ex. matière retirée).') }}</span>
 </form>
 @if(auth()->user()->isAdmin())
 <form method="POST" action="{{ route('students.credit.rebalance', $student) }}" style="margin-top:10px" onsubmit="return confirm('نرتبو الخلاص ديال هاد التلميذ من الشهر القديم للجديد؟ المجموع ما كيتبدلش.');">@csrf
  <button class="btn btn-ghost" type="submit">رتّب الخلاص من الشهر القديم</button>
  <span class="muted" style="font-size:12px">الفلوس اللي خلص (التسبيق) كتمشي للشهر القديم هو الأول. المجموع المؤدى والباقي ما كيتبدلوش.</span>
 </form>
 @endif
 @php $priceOverrides = \App\Services\Discounts::overrides($student); @endphp
 <details style="margin-top:10px" @if($priceOverrides->isNotEmpty()) open @endif>
  <summary style="cursor:pointer;font-weight:700">{{ __('Réduction (nouveau prix d’une matière)') }}</summary>
  <p class="muted" style="margin:6px 0">{{ __('Les factures n’affichent que le nouveau prix.') }}</p>
  <form method="POST" action="{{ route('students.discounts.store', $student) }}" class="form-row" style="gap:8px;align-items:flex-end;flex-wrap:wrap">@csrf
   <div class="form-group"><label>{{ __('Matière') }}</label><select class="form-select" name="subject_id" required>
    @foreach($student->subjects as $sub)<option value="{{ $sub->id }}">{{ $sub->nom }} ({{ number_format((float) ($sub->pivot->prix ?? $sub->prix), 2, ',', ' ') }} DH)</option>@endforeach
   </select></div>
   <div class="form-group"><label>{{ __('Nouveau prix mensuel (DH)') }}</label><input class="form-input" type="number" name="prix" step="0.01" min="0" required></div>
   <div class="form-group"><label>{{ __('Durée') }}</label><select class="form-select" name="scope" onchange="this.form.periode.disabled=this.value!=='month'">
    <option value="permanent">{{ __('Permanent') }}</option><option value="month">{{ __('Un seul mois') }}</option></select></div>
   <div class="form-group"><label>{{ __('Mois') }}</label><input class="form-input" type="month" name="periode" value="{{ now()->format('Y-m') }}" disabled></div>
   <label style="display:flex;gap:6px;align-items:center"><input type="checkbox" name="rebill" value="1"> {{ __('Appliquer aussi à la facture de ce mois') }}</label>
   <button class="btn btn-gold" type="submit">{{ __('Enregistrer') }}</button>
  </form>
  @if($priceOverrides->isNotEmpty())
  <table class="data" style="margin-top:8px"><thead><tr><th>{{ __('Matière') }}</th><th>{{ __('Mois') }}</th><th>{{ __('Prix') }}</th><th></th></tr></thead><tbody>
   @foreach($priceOverrides as $o)
   <tr><td>{{ $o->subject?->nom }}</td><td>{{ $o->periode }}</td><td>{{ number_format((float) $o->prix, 2, ',', ' ') }} DH</td>
    <td><form method="POST" action="{{ route('students.discounts.destroy', [$student, $o]) }}">@csrf @method('DELETE')<button class="btn btn-sm btn-ghost" type="submit">{{ __('Supprimer') }}</button></form></td></tr>
   @endforeach
  </tbody></table>
  @endif
 </details>
 <details style="margin-top:10px">
  <summary style="cursor:pointer;font-weight:700">{{ __('Enregistrer une avance (crédit)') }}</summary>
  <p class="muted" style="margin:6px 0">{{ __('Argent reçu en plus des factures : il est gardé comme crédit et déduit automatiquement des prochaines factures.') }}</p>
  <form method="POST" action="{{ route('students.advance', $student) }}" class="form-row" style="gap:8px;align-items:flex-end;flex-wrap:wrap">@csrf
   <div class="form-group"><label>{{ __('Date') }}</label><input class="form-input" type="date" name="date" value="{{ now()->toDateString() }}" required></div>
   <div class="form-group"><label>{{ __('Montant (DH)') }}</label><input class="form-input" type="number" name="montant" step="0.01" min="0.01" required></div>
   <div class="form-group"><label>{{ __('Mode de paiement') }}</label><select class="form-select" name="mode"><option>Espèces</option><option>Virement</option><option>Chèque</option><option>Carte</option></select></div>
   <button class="btn btn-gold" type="submit">{{ __('Enregistrer') }}</button>
  </form>
 </details>
 @if(auth()->user()?->isAdmin())
 @php $fixable = $student->payments()->where('type', 'Mensualité')->where('statut', '!=', 'Annulé')->orderByDesc('periode')->get(); @endphp
 @if($fixable->isNotEmpty())
 <details style="margin-top:10px">
  <summary style="cursor:pointer;font-weight:700">تصحيح مبلغ تخلّص غلط</summary>
  <p class="muted" style="margin:6px 0">كتب شحال تخلّص فالحقيقة على هاد الفاتورة. الفرق كيتسجّل كسطر «تصحيح» فالصندوق، والسطر القديم ما كيتمسحش.</p>
  <form method="POST" action="{{ route('students.payments.correct', $student) }}" class="form-row" style="gap:8px;align-items:flex-end;flex-wrap:wrap" onsubmit="return confirm('تأكيد التصحيح؟')">@csrf
   <div class="form-group"><label>الفاتورة</label><select class="form-select" name="payment_id" required>
     @foreach($fixable as $f)<option value="{{ $f->id }}">{{ $f->periode }} — المستحق {{ number_format($f->montant, 2, ',', '.') }} — المؤدى {{ number_format($f->paye, 2, ',', '.') }}</option>@endforeach
   </select></div>
   <div class="form-group"><label>المبلغ اللي تخلّص فالحقيقة (درهم)</label><input class="form-input" type="number" name="paye" step="0.01" min="0" required></div>
   <div class="form-group"><label>السبب</label><input class="form-input" name="raison" maxlength="120" required placeholder="مثلا: غلط فالثمن ملي تسجّل"></div>
   <button class="btn btn-gold" type="submit">صحّح</button>
  </form>
 </details>
 @endif
 @php $creditLeft = \App\Services\SessionBilling::availableCredit($student); @endphp
 @if($creditLeft > 0.005)
 <details style="margin-top:10px">
  <summary style="cursor:pointer;font-weight:700">حيّد رصيد زايد ({{ number_format($creditLeft, 2, ',', '.') }} درهم)</summary>
  <p class="muted" style="margin:6px 0">إلا تسجّل تسبيق ولا خلاص كثر من اللي تعطى فالحقيقة. كيتسجّل سطر «تصحيح» بالناقص فالصندوق.</p>
  <form method="POST" action="{{ route('students.credit.remove', $student) }}" class="form-row" style="gap:8px;align-items:flex-end;flex-wrap:wrap" onsubmit="return confirm('تأكيد؟')">@csrf
   <div class="form-group"><label>المبلغ (درهم)</label><input class="form-input" type="number" name="montant" step="0.01" min="0.01" max="{{ $creditLeft }}" required></div>
   <div class="form-group"><label>السبب</label><input class="form-input" name="raison" maxlength="120" required></div>
   <button class="btn btn-gold" type="submit">حيّد</button>
  </form>
 </details>
 @endif
 @endif
</div>
<div class="card">
 @if($student->statut !== 'Retiré')
 <form method="POST" action="{{ route('students.withdraw', $student) }}" style="margin-top:12px" onsubmit="return confirm('تأكيد: التلميذ ما مهتمش / غادي يوقف؟')">@csrf
  <button class="btn btn-outline" type="submit" style="color:#b91c1c;border-color:#b91c1c">ما مهتمش / غادي يوقف</button>
 </form>
 @else
 <p class="muted" style="margin-top:12px">منسحب منذ {{ optional($student->retire_at)->format('d/m/Y') }}</p>
 @endif
 <h3 style="margin-top:16px">{{ __('Mettre non actif') }}</h3>
 <p class="muted" style="margin-bottom:8px">{{ __('Changer rapidement le statut (Suspendu, Abandonné, etc.).') }}</p>
 <form method="POST" action="{{ route('students.statut', $student) }}" class="filters" style="padding:0;border:0;box-shadow:none;background:transparent">
  @csrf
  <select class="form-select" name="statut" style="min-width:180px">
   @foreach(['Actif','Suspendu temporairement','Retiré','Suspendu','Transféré','Abandonné','Diplômé','Exclu'] as $s)
    <option value="{{ $s }}" @selected($student->statut===$s)>{{ __($s) }}</option>
   @endforeach
  </select>
  <button class="btn btn-outline" type="submit">{{ __('Mettre à jour le statut') }}</button>
 </form>
</div>
</div>
<div class="card" style="margin-top:14px">
 <h3>{{ __('Factures non payées') }}</h3>
 @if(($availableCredit ?? 0) > 0)
  <p style="margin:0 0 10px;padding:8px 10px;background:#ecfdf5;border:1px solid #86efac;border-radius:8px;color:#166534;font-weight:600">
    {{ __('Crédit disponible') }} : <span class="ltr-num">{{ number_format($availableCredit, 2, ',', ' ') }} DH</span>
    <span class="muted" style="font-weight:500"> — {{ __('Il sera déduit des prochaines factures.') }}</span>
  </p>
 @endif
 <p class="muted" style="margin-bottom:10px">{{ __('Annuler une ou plusieurs factures (restant > 0). Les factures annulées n’apparaissent plus comme dues.') }}</p>
 @if($unpaidPayments->isEmpty())
  <p class="muted">{{ __('Aucune facture non payée.') }}</p>
 @else
 <form method="POST" action="{{ route('students.payments.cancel', $student) }}" onsubmit="return confirm(@json(__('Confirmer l’annulation des factures sélectionnées ?')));">
  @csrf
  <div class="table-wrap">
  <table class="data">
   <thead>
    <tr>
     <th style="width:40px"><input type="checkbox" id="select-all-unpaid" title="{{ __('Tout sélectionner') }}"></th>
     <th>{{ __('TYPE') }}</th>
     <th>{{ __('PÉRIODE') }}</th>
     <th>{{ __('MONTANT') }}</th>
     <th>{{ __('PAYÉ') }}</th>
     <th>{{ __('RESTANT') }}</th>
     <th>{{ __('STATUT') }}</th>
    </tr>
   </thead>
   <tbody>
   @foreach($unpaidPayments as $pay)
    <tr>
     <td><input type="checkbox" class="unpaid-cb" name="payment_ids[]" value="{{ $pay->id }}"></td>
     <td>{{ $pay->type }}</td>
     <td>{{ $pay->periode }}</td>
     <td>{{ number_format($pay->montant,2,',',' ') }}</td>
     <td>{{ number_format($pay->paye,2,',',' ') }}</td>
     <td><span class="money-red">{{ number_format($pay->restant,2,',',' ') }}</span></td>
     <td><span class="badge {{ $pay->statut==='Partiel'?'badge-amber':'badge-red' }}">{{ __($pay->statut) }}</span></td>
    </tr>
   @endforeach
   </tbody>
  </table>
  </div>
  <div class="actions" style="margin-top:12px;justify-content:flex-start">
   <button class="btn btn-danger" type="submit">{{ __('Annuler les factures sélectionnées') }}</button>
  </div>
 </form>
 @endif
</div>
@php
  $cancelledInvoices = $student->payments()->where('type', 'Mensualité')->where('statut', 'Annulé')->orderByDesc('periode')->get();
  $activeMonths = $student->payments()->where('type', 'Mensualité')->where('statut', '!=', 'Annulé')->pluck('periode')->all();
@endphp
@if($cancelledInvoices->isNotEmpty())
<div class="card" style="margin-top:14px">
 <h3>{{ __('Factures annulées') }}</h3>
 <p class="muted" style="margin-bottom:10px">{{ __('Rétablir remet la facture avec son montant et recalcule son statut. Impossible si le mois a déjà une autre facture active.') }}</p>
 <div class="table-wrap">
 <table class="data">
  <thead><tr><th>{{ __('PÉRIODE') }}</th><th>{{ __('MONTANT') }}</th><th>{{ __('PAYÉ') }}</th><th></th></tr></thead>
  <tbody>
  @foreach($cancelledInvoices as $pay)
   @php $hasActive = in_array($pay->periode, $activeMonths, true); @endphp
   <tr>
    <td class="ltr-num">{{ $pay->periode }}</td>
    <td class="ltr-num">{{ number_format($pay->montant,2,',',' ') }}</td>
    <td class="ltr-num">{{ number_format($pay->paye,2,',',' ') }}</td>
    <td>
     @if($hasActive)
      <span class="badge badge-gray">{{ __('Mois déjà facturé') }}</span>
     @else
      <form method="POST" action="{{ route('students.payments.restore', $student) }}" style="margin:0"
            onsubmit="return confirm(@json(__('Rétablir la facture :periode ?', ['periode' => $pay->periode])));">
       @csrf
       <input type="hidden" name="payment_id" value="{{ $pay->id }}">
       <button class="btn btn-sm btn-outline" type="submit">{{ __('Rétablir') }}</button>
      </form>
     @endif
    </td>
   </tr>
  @endforeach
  </tbody>
 </table>
 </div>
</div>
@endif
<div class="card" style="margin-top:14px">
 <h3>{{ __('Séances du mois — correction manuelle') }} ({{ \App\Services\MonthlyReport::monthLabel($periode) }})</h3>
 <p class="muted" style="margin-bottom:10px">{{ __('Séances comptées du début du mois (ou de l\'inscription) jusqu\'à aujourd\'hui, pour information. La facturation se fait par périodes et ne dépend plus du nombre de séances.') }}</p>
 <table class="data"><thead><tr><th>{{ __('Matière') }}</th><th>{{ __('Compté par le système') }}</th><th>{{ __('Nombre retenu') }}</th><th>{{ __('Corriger') }}</th></tr></thead><tbody>
 @forelse($sessionRows as $r)
 <tr>
  <td>{{ $r['subject']->nom }}</td>
  <td class="ltr-num">{{ $r['system'] }}</td>
  <td class="ltr-num"><strong>{{ $r['count'] }}</strong> @if($r['adjusted'])<span class="badge badge-amber">{{ __('corrigé') }}</span>@endif</td>
  <td>
   <form method="POST" action="{{ route('students.sessions.adjust', $student) }}" style="display:flex;gap:6px;align-items:center;flex-wrap:wrap">@csrf
    <input type="hidden" name="subject_id" value="{{ $r['subject']->id }}">
    <input class="form-input" style="width:80px" type="number" min="0" max="62" name="new_count" value="{{ $r['count'] }}" required>
    <input class="form-input" style="width:220px" name="note" maxlength="500" placeholder="{{ __('Note (facultatif)') }}">
    <button class="btn btn-outline" type="submit">{{ __('Enregistrer') }}</button>
   </form>
  </td>
 </tr>
 @empty
 <tr><td colspan="4" class="muted">{{ __('Aucune matière') }}</td></tr>
 @endforelse
 </tbody></table>
 @if($adjustments->count())
 <h3 style="margin-top:14px">{{ __('Historique des corrections') }}</h3>
 <table class="data"><thead><tr><th>{{ __('Date') }}</th><th>{{ __('Matière') }}</th><th>{{ __('Ancien') }}</th><th>{{ __('Nouveau') }}</th><th>{{ __('Par') }}</th><th>{{ __('Note') }}</th></tr></thead><tbody>
 @foreach($adjustments as $a)
 <tr><td class="ltr-num">{{ $a->created_at->format('d/m/Y H:i') }}</td><td>{{ $a->subject?->nom }}</td><td class="ltr-num">{{ $a->old_count }}</td><td class="ltr-num">{{ $a->new_count }}</td><td>{{ $a->user?->name ?? '—' }}</td><td>{{ $a->note ?: '—' }}</td></tr>
 @endforeach
 </tbody></table>
 @endif
</div>
@push('scripts')
<script>
(function(){
  const all = document.getElementById('select-all-unpaid');
  if (!all) return;
  all.addEventListener('change', function(){
    document.querySelectorAll('.unpaid-cb').forEach(cb => { cb.checked = all.checked; });
  });
})();
</script>
@endpush
