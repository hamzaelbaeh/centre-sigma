@extends('layouts.app')
@section('title',__('Nouvelle classe'))
@section('content')
@php
    $class = $class ?? null;
    $selectedNiveaux = $selectedNiveaux ?? [];
@endphp
<div class="page-head"><div><h1>{{ __('Nouvelle classe') }}</h1></div><a class="btn btn-ghost" href="{{ route('classes.index') }}">{{ __('Retour') }}</a></div>
<form class="card" method="POST" action="{{ route('classes.store') }}">@csrf

<div class="form-group"><label>{{ __('Classe') }} <span class="req">*</span></label><input class="form-input" style="width:100%" name="nom" value="{{ old('nom',$class->nom ?? '') }}" required></div>
@include('classes.partials.niveaux-fields', ['selectedNiveaux' => $selectedNiveaux])
<div class="form-row">
<div class="form-group">
  <label>{{ __('Salle') }}</label>
  <select class="form-select" style="width:100%" name="room_id">
    <option value="">—</option>
    @foreach($rooms as $room)
      <option value="{{ $room->id }}" @selected(old('room_id', $class->room_id ?? '')==$room->id)>{{ $room->nom }}</option>
    @endforeach
  </select>
</div>
<div class="form-group"><label>{{ __('Enseignant principal') }}</label><select class="form-select" style="width:100%" name="teacher_id"><option value="">—</option>@foreach($teachers as $t)<option value="{{ $t->id }}" @selected(old('teacher_id',$class->teacher_id ?? '')==$t->id)>{{ $t->full_name }}</option>@endforeach</select></div>
</div>
<div class="form-group"><label>{{ __('Capacité') }}</label><input class="form-input" style="width:100%;max-width:200px" type="number" name="capacite" value="{{ old('capacite',$class->capacite ?? 30) }}"></div>
<div class="form-group"><label>{{ __('Matière du groupe') }}</label><select class="form-select" style="width:100%" name="subject_id"><option value="">—</option>@foreach($subjectsList as $sub)<option value="{{ $sub->id }}" @selected(old('subject_id', isset($class) ? $class->subjects->first()?->id : '')==$sub->id)>{{ $sub->nom }}</option>@endforeach</select>
<div class="sub">{{ __('Chaque groupe enseigne une seule matière. Les périodes de cette matière commencent à la date d\'inscription de l\'élève, ou à la date de début du groupe s\'il n\'a pas encore commencé.') }}</div></div>
<div class="form-group"><label>{{ __('Date de début du groupe') }}</label><input class="form-input" style="width:100%" type="date" name="date_debut" value="{{ old('date_debut', optional($class->date_debut ?? null)->format('Y-m-d')) }}">
<div class="sub">{{ __('Facturation par périodes : date vide = groupe déjà en cours. Si la date est dans le futur, aucune facture avant cette date ; le mois de début est facturé à partir de la période de cette date (1-5, 6-10, 11-15, 16-20, 21-25, 26-fin).') }}</div></div>
<button class="btn btn-gold" type="submit">{{ __('Enregistrer') }}</button></form>
@endsection
