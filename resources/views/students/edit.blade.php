@extends('layouts.app')
@section('title',__('Modifier élève'))
@section('content')
<div class="page-head">
 <div><h1>{{ __('Modifier —') }} {{ $student->full_name }}</h1></div>
 <div class="actions">
  <a class="btn btn-gold" href="#paiement">دفع / Paiement</a>
  <a class="btn btn-ghost" href="{{ route('students.index') }}">{{ __('Retour') }}</a>
 </div>
</div>

<div id="paiement" class="card" style="margin-bottom:14px">
 <h3>دفع / Paiement</h3>
 @if($unpaidPayments->isEmpty())
  <p class="muted">{{ __('Aucune facture non payée.') }}</p>
 @else
  <div class="table-wrap">
  <table class="data">
   <thead>
    <tr>
     <th>{{ __('TYPE') }}</th>
     <th>{{ __('PÉRIODE') }}</th>
     <th>{{ __('MONTANT') }}</th>
     <th>{{ __('PAYÉ') }}</th>
     <th>{{ __('RESTANT') }}</th>
     <th>{{ __('STATUT') }}</th>
     <th>{{ __('ACTIONS') }}</th>
    </tr>
   </thead>
   <tbody>
   @foreach($unpaidPayments as $p)
    <tr>
     <td>{{ $p->type }}</td>
     <td>{{ $p->periode }}</td>
     <td><span class="ltr-num">{{ number_format($p->montant,2,',',' ') }}</span></td>
     <td><span class="ltr-num">{{ number_format($p->paye,2,',',' ') }}</span></td>
     <td><span class="ltr-num money-red">{{ number_format($p->restant,2,',',' ') }}</span></td>
     <td><span class="badge {{ $p->statut==='Partiel'?'badge-amber':'badge-red' }}">{{ __($p->statut) }}</span></td>
     <td>
      @if($p->restant>0)
      <details @if($unpaidPayments->count()===1) open @endif>
       <summary class="btn btn-sm btn-gold">{{ __('Encaisser') }}</summary>
       <form method="POST" action="{{ route('payments.encaisser',$p) }}" style="padding:8px;min-width:220px">@csrf
        <div class="form-group"><label>{{ __('Date') }} <span class="req">*</span></label><input class="form-input" style="width:100%" type="date" name="date" value="{{ date('Y-m-d') }}" required></div>
        <div class="form-group"><label>{{ __('Montant (DH)') }} <span class="req">*</span></label><input class="form-input" style="width:100%" type="number" step="0.01" name="montant" value="{{ $p->restant }}" required><div class="muted">{{ __('Paiement partiel autorisé.') }}</div></div>
        <div class="form-group"><label>{{ __('Mode de paiement') }}</label><select class="form-select" style="width:100%" name="mode">@foreach(['Espèces','Virement','Chèque','Carte'] as $m)<option value="{{ $m }}">{{ __($m) }}</option>@endforeach</select></div>
        <div class="form-group"><label>{{ __('Référence') }}</label><input class="form-input" style="width:100%" name="reference"></div>
        <button class="btn btn-gold" type="submit">{{ __('Valider') }}</button>
       </form>
      </details>
      @endif
     </td>
    </tr>
   @endforeach
   </tbody>
  </table>
  </div>
 @endif
</div>

<form class="card" method="POST" action="{{ route('students.update', $student) }}" enctype="multipart/form-data">@csrf @method('PUT')

<div class="form-row">
 <div class="form-group"><label>{{ __('Nom') }} <span class="req">*</span></label><input class="form-input" style="width:100%" name="nom" value="{{ old('nom', $student->nom ?? '') }}" required></div>
 <div class="form-group"><label>{{ __('Prénom') }} <span class="req">*</span></label><input class="form-input" style="width:100%" name="prenom" value="{{ old('prenom', $student->prenom ?? '') }}" required></div>
</div>
<div class="form-row">
 <div class="form-group"><label>{{ __('Date de naissance') }}</label><input class="form-input" style="width:100%" type="date" name="date_naissance" value="{{ old('date_naissance', optional($student->date_naissance ?? null)->format('Y-m-d')) }}"></div>
 <div class="form-group"><label>{{ __('Lieu de naissance') }}</label><input class="form-input" style="width:100%" name="lieu_naissance" value="{{ old('lieu_naissance', $student->lieu_naissance ?? '') }}"></div>
</div>
<div class="form-row">
 <div class="form-group"><label>{{ __('Sexe') }}</label><select class="form-select" style="width:100%" name="sexe"><option value="">—</option><option value="M" @selected(old('sexe',$student->sexe ?? '')=='M')>M</option><option value="F" @selected(old('sexe',$student->sexe ?? '')=='F')>F</option></select></div>
 <div class="form-group"><label>{{ __('CIN') }}</label><input class="form-input" style="width:100%" name="cin" value="{{ old('cin', $student->cin ?? '') }}"></div>
</div>
<div class="form-row">
 <div class="form-group"><label>{{ __('Téléphone') }}</label><input class="form-input" style="width:100%" name="telephone" value="{{ old('telephone', $student->telephone ?? '') }}"></div>
 <div class="form-group"><label>{{ __('Email') }}</label><input class="form-input" style="width:100%" type="email" name="email" value="{{ old('email', $student->email ?? '') }}"></div>
</div>
<div class="form-group"><label>{{ __('Adresse') }}</label><textarea class="form-input" style="width:100%" name="adresse" rows="2">{{ old('adresse', $student->adresse ?? '') }}</textarea></div>
<div class="form-row">
 <div class="form-group">
  <label>{{ __('Niveau scolaire') }}</label>
  <select class="form-select" style="width:100%" name="niveau_scolaire">
    <option value="">—</option>
    @foreach(\App\Models\Student::NIVEAUX_SCOLAIRES as $niv)
      <option value="{{ $niv }}" @selected(old('niveau_scolaire', $student->niveau_scolaire ?? '')==$niv)>{{ __($niv) }}</option>
    @endforeach
  </select>
 </div>
 <div class="form-group"><label>{{ __("Date d'inscription") }}</label><input class="form-input" style="width:100%" type="date" name="date_inscription" value="{{ old('date_inscription', optional($student->date_inscription ?? null)->format('Y-m-d')) }}"></div>
</div>
<div class="form-group">
  <label>{{ __('Classe') }} <span class="muted">({{ __('optionnel') }})</span></label>
  @php
  $selectedClassIds = collect(old('class_ids', $student->relationLoaded('schoolClasses') && $student->schoolClasses->isNotEmpty() ? $student->schoolClasses->pluck('id')->all() : (array_filter([$student->class_id]))))->map(fn($id)=>(int)$id);
@endphp
<input type="hidden" name="class_ids_sync" value="1">
<select class="form-select" style="width:100%;min-height:110px;color:#1e293b;background:#fff" name="class_ids[]" multiple>
  @foreach($classes as $c)
    <option value="{{ $c->id }}" @selected($selectedClassIds->contains((int)$c->id))>{{ $c->nom }}</option>
  @endforeach
</select>
<div class="muted" style="margin-top:4px">{{ __('Vous pouvez choisir plusieurs classes.') }}</div>
  <div class="sub">{{ __('يتم توزيع التلاميذ على الأقسام يدوياً من صفحة الأقسام') }}</div>
</div>
<div class="form-row">
 <div class="form-group"><label>{{ __('Statut') }}</label><select class="form-select" style="width:100%" name="statut">@foreach(['Actif','Suspendu','Transféré','Abandonné','Diplômé','Exclu'] as $s)<option value="{{ $s }}" @selected(old('statut', $student->statut ?? 'Actif')==$s)>{{ __($s) }}</option>@endforeach</select></div>
 <div class="form-group"><label>{{ __('Code Massar') }}</label><input class="form-input" style="width:100%" name="code_massar" value="{{ old('code_massar', $student->code_massar ?? '') }}"></div>
</div>
<div class="form-group"><label>{{ __('Photo') }}</label><input class="form-input" style="width:100%" type="file" name="photo" accept="image/*"></div>
<div class="form-group"><label>{{ __('Parent / Tuteur') }}</label><div class="checkboxes">@foreach($parents as $p)<label><input type="checkbox" name="parents[]" value="{{ $p->id }}" @checked(collect(old('parents', isset($student)?$student->parents->pluck('id')->all():[]))->contains($p->id))> {{ $p->full_name }}</label>@endforeach</div></div>

@include('students.partials.subjects')

<button class="btn btn-gold" type="submit">{{ __('Enregistrer') }}</button>
</form>
@endsection
