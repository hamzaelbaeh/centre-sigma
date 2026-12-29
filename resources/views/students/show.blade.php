@extends('layouts.app')
@section('title',__('Fiche élève'))
@section('content')
<div class="page-head">
 <div><h1>{{ __('Fiche —') }} {{ $student->full_name }}</h1><div class="sub">{{ $student->matricule }} · {{ __($student->statut) }}</div></div>
 <div class="actions"><a class="btn btn-gold" href="#months">حساب الشهور</a><a class="btn btn-ghost" href="{{ route('students.receipt',$student) }}" target="_blank" rel="noopener">{{ __('Imprimer le reçu (PDF)') }}</a><a class="btn btn-ghost" href="{{ route('students.receipt.download',$student) }}">{{ __('Télécharger le reçu') }}</a><a class="btn btn-ghost" href="{{ route('students.edit',$student) }}">{{ __('Modifier') }}</a><a class="btn btn-ghost" href="{{ route('students.index') }}">{{ __('Retour') }}</a></div>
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
 @foreach(\App\Services\SubjectSwitches::of($student) as $sw)
 <p class="muted" dir="rtl" style="margin:6px 0 0">{{ $sw->oldSubject?->nom }} حتى <span class="ltr-num">{{ $sw->stop_on->format('d/m/Y') }}</span>، و{{ $sw->newSubject?->nom }} من <span class="ltr-num">{{ $sw->start_on->format('d/m/Y') }}</span></p>
 @endforeach
 @if($student->subjects->isNotEmpty())<p style="margin-top:8px"><a class="btn btn-sm btn-outline" href="{{ route('students.edit', $student) }}#subject-switch">تبديل مادة</a></p>@endif
 <p style="margin-top:8px"><strong>{{ __('Total mensuel estimé') }} :</strong> {{ number_format($student->monthlyFeeAmount(), 2, ',', ' ') }} DH</p>

 <h3>{{ __('Parents / Tuteurs') }}</h3>
 <ul>@forelse($student->parents as $p)<li><strong class="ltr-num">{{ $p->numero_pad }}-<a href="#" class="js-children" data-url="{{ route('parents.children',$p) }}" title="{{ __('Voir la liste des élèves') }}">{{ $p->children_count }}</a></strong> · {{ $p->full_name }} — {{ $p->telephone }}</li>@empty<li class="muted">{{ __('Aucun') }}</li>@endforelse</ul>
 <h3>{{ __('Paiements') }}</h3>
 @if(($waDue ?? 0) > 0)
 <p style="margin:0 0 8px;padding:8px 10px;background:#fef2f2;border:1px solid #fecaca;border-radius:8px;display:flex;gap:10px;align-items:center;flex-wrap:wrap"><strong style="color:#991b1b">{{ __('Reste à payer') }} : <span class="ltr-num">{{ number_format($waDue, 2, ',', ' ') }} DH</span></strong> @include('partials.wa', \App\Services\WhatsApp::unpaidButtons($student) + ['sent' => $waSent])</p>
 @endif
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
 @if(($availableCredit ?? 0) > 0)
 <p style="margin:8px 0 0;padding:8px 10px;background:#ecfdf5;border:1px solid #86efac;border-radius:8px;color:#166534;font-weight:600">{{ __('Crédit disponible') }} : <span class="ltr-num">{{ number_format($availableCredit, 2, ',', ' ') }} DH</span></p>
 @endif
</div>
</div>

@include('students.partials.months')

@include('parents.partials.children-modal')
@endsection
