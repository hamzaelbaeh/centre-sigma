@extends('layouts.app')
@section('title',__('Fiche élève'))
@section('content')
<div class="page-head">
 <div><h1>{{ __('Fiche —') }} {{ $student->full_name }}</h1><div class="sub">{{ $student->matricule }} · {{ __($student->statut) }}</div></div>
 <div class="actions"><a class="btn btn-ghost" href="{{ route('students.receipt',$student) }}" target="_blank" rel="noopener">{{ __('Imprimer le reçu (PDF)') }}</a><a class="btn btn-ghost" href="{{ route('students.receipt.download',$student) }}">{{ __('Télécharger le reçu') }}</a><a class="btn btn-ghost" href="{{ route('students.edit',$student) }}">{{ __('Modifier') }}</a><a class="btn btn-ghost" href="{{ route('students.index') }}">{{ __('Retour') }}</a></div>
</div>
@if(session('receipt_new'))
<div class="card" style="margin-bottom:14px;border:2px solid #16a34a">
 <strong>{{ __('Le reçu d\'inscription (PDF, A4) est prêt.') }}</strong>
 <div class="actions" style="margin-top:10px;justify-content:flex-start">
  <a class="btn btn-gold" href="{{ route('students.receipt',$student) }}" target="_blank" rel="noopener">{{ __('Imprimer (ouvrir le PDF)') }}</a>
  <a class="btn btn-outline" href="{{ route('students.receipt.download',$student) }}">{{ __('Télécharger le PDF') }}</a>
 </div>
</div>
@endif
<div class="grid grid-2">
<div class="card">
 <p><strong>{{ __('Niveau scolaire:') }}</strong> {{ $student->niveau_scolaire ? __($student->niveau_scolaire) : '—' }}</p>
 <p><strong>{{ __('Classe:') }}</strong> {{ $student->schoolClasses->pluck('nom')->join('، ') ?: ($student->schoolClass?->nom ?: '—') }}</p>
 <p><strong>{{ __('Naissance:') }}</strong> {{ optional($student->date_naissance)->format('d/m/Y') }} — {{ $student->lieu_naissance }}</p>
 <p><strong>{{ __('Sexe:') }}</strong> {{ $student->sexe }} · <strong>{{ __('CIN:') }}</strong> {{ $student->cin }}</p>
 <p><strong>{{ __('Tél:') }}</strong> {{ $student->telephone }} · <strong>{{ __('Email:') }}</strong> {{ $student->email }}</p>
 <p><strong>{{ __('Adresse:') }}</strong> {{ $student->adresse }}</p>
 <p><strong>{{ __('Inscription:') }}</strong> {{ optional($student->date_inscription)->format('d/m/Y') }}</p>
 <p><strong>{{ __('Massar:') }}</strong> {{ $student->code_massar }}</p>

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
<div class="card">
 <h3>{{ __('Matières inscrites') }}</h3>
 <table class="data"><thead><tr><th>{{ __('Matière') }}</th><th>{{ __('Prix facturé') }}</th></tr></thead><tbody>
 @forelse($student->subjects as $sub)
 @php
   $prix = $sub->pivot->prix !== null && $sub->pivot->prix !== '' ? (float)$sub->pivot->prix : (float)$sub->prix;
 @endphp
 <tr><td>{{ $sub->nom }}</td><td>{{ number_format($prix, 2, ',', ' ') }} DH</td></tr>
 @empty
 <tr><td colspan="2" class="muted">{{ __('Aucune matière') }}</td></tr>
 @endforelse
 </tbody></table>
 <p style="margin-top:8px"><strong>{{ __('Total mensuel estimé') }} :</strong> {{ number_format($student->monthlyFeeAmount(), 2, ',', ' ') }} DH</p>

 <h3>{{ __('Parents / Tuteurs') }}</h3>
 <ul>@forelse($student->parents as $p)<li><strong class="ltr-num">{{ $p->numero_pad }}-<a href="#" class="js-children" data-url="{{ route('parents.children',$p) }}" title="{{ __('Voir la liste des élèves') }}">{{ $p->children_count }}</a></strong> · {{ $p->full_name }} — {{ $p->telephone }}</li>@empty<li class="muted">{{ __('Aucun') }}</li>@endforelse</ul>
 <h3>{{ __('Paiements') }}</h3>
 <table class="data"><thead><tr><th>{{ __('TYPE') }}</th><th>{{ __('PÉRIODE') }}</th><th>{{ __('MONTANT') }}</th><th>{{ __('PAYÉ') }}</th><th>{{ __('STATUT') }}</th></tr></thead><tbody>
 @forelse($student->payments as $pay)
 <tr>
  <td>{{ $pay->type }}</td>
  <td>{{ $pay->periode }}</td>
  <td>{{ number_format($pay->montant,2,',',' ') }}</td>
  <td>{{ number_format($pay->paye,2,',',' ') }}</td>
  <td><span class="badge {{ $pay->statut==='Soldé'?'badge-green':($pay->statut==='Partiel'?'badge-amber':($pay->statut==='Annulé'?'badge-gray':'badge-red')) }}">{{ __($pay->statut) }}</span></td>
 </tr>
 @empty
 <tr><td colspan="5" class="muted">{{ __('Aucun') }}</td></tr>
 @endforelse
 </tbody></table>
 <form method="POST" action="{{ route('students.rebill', $student) }}" style="margin-top:10px" onsubmit="return confirm(@json(__('Recalculer la facture de ce mois selon les matières et classes actuelles ? L’ancienne facture sera annulée et l’argent déjà payé gardé comme crédit.')));">@csrf
  <button class="btn btn-ghost" type="submit">{{ __('Recalculer la facture du mois') }}</button>
  <span class="muted" style="font-size:12px">{{ __('Après un changement de matières ou de classe (ex. matière retirée).') }}</span>
 </form>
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
</div>
</div>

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
@include('parents.partials.children-modal')
@endsection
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
