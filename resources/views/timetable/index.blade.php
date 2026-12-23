@extends('layouts.app')
@section('title',__('Emploi du temps'))
@section('content')
@php
    $hm = fn ($t) => substr((string) $t, 0, 5);
    $usedCats = $slots->map(fn ($s) => $classCat[$s->class_id] ?? 'autre')->unique();
@endphp
<div class="page-head"><div><h1>{{ __('Emploi du temps') }}</h1></div>
<div class="actions"><button class="btn btn-ghost" onclick="window.print()">{{ __('Imprimer') }}</button></div></div>

<div class="card tt-toolbar">
<form class="tt-filters" method="GET">
<select class="form-select" name="vue" onchange="this.form.submit()">
<option value="classe" @selected($view==='classe')>{{ __('Vue par classe') }}</option>
<option value="enseignant" @selected($view==='enseignant')>{{ __('Vue par enseignant') }}</option>
<option value="salle" @selected($view==='salle')>{{ __('Vue par salle') }}</option>
</select>
@if($view==='enseignant')
<select class="form-select" name="teacher_id" onchange="this.form.submit()"><option value="">{{ __('Enseignant…') }}</option>@foreach($teachers as $t)<option value="{{ $t->id }}" @selected($teacherId==$t->id)>{{ $t->full_name }}</option>@endforeach</select>
@elseif($view==='classe')
<select class="form-select" name="class_id" onchange="this.form.submit()"><option value="">{{ __('Classe…') }}</option>@foreach($classes as $c)<option value="{{ $c->id }}" @selected($classId==$c->id)>{{ $c->nom }}</option>@endforeach</select>
@endif
</form>

<details class="tt-add" @if($errors->any()) open @endif>
<summary class="btn btn-gold">+ {{ __('Ajouter un créneau') }}</summary>
<div class="tt-add-body">
@if($errors->any())<div class="alert alert-error" style="margin-bottom:10px">@foreach($errors->all() as $e)<div>{{ $e }}</div>@endforeach</div>@endif
<form method="POST" action="{{ route('timetable.store') }}" class="tt-add-form">@csrf
<div class="form-group tt-wide"><label>{{ __('Classe') }} <span class="req">*</span></label><select class="form-select" name="class_id" required>@foreach($classes as $c)<option value="{{ $c->id }}" @selected(old('class_id', $view==='classe' ? $classId : null)==$c->id)>{{ $c->nom }}</option>@endforeach</select></div>
<div class="form-group"><label>{{ __('Enseignant') }}</label><select class="form-select" name="teacher_id"><option value="">—</option>@foreach($teachers as $t)<option value="{{ $t->id }}" @selected(old('teacher_id', $view==='enseignant' ? $teacherId : null)==$t->id)>{{ $t->full_name }}</option>@endforeach</select></div>
<div class="form-group"><label>{{ __('Matières') }}</label><select class="form-select" name="subject_id"><option value="">—</option>@foreach($subjects as $s)<option value="{{ $s->id }}" @selected(old('subject_id')==$s->id)>{{ $s->nom }}</option>@endforeach</select></div>
<div class="form-group"><label>{{ __('Jour') }} <span class="req">*</span></label><select class="form-select" name="jour" required>@foreach(\App\Http\Controllers\TimetableController::JOURS as $j)<option value="{{ $j }}" @selected(old('jour')===$j)>{{ __($j) }}</option>@endforeach</select></div>
<div class="form-group"><label>{{ __('Début') }} <span class="req">*</span></label><input class="form-input" type="time" name="debut" value="{{ old('debut','18:30') }}" required></div>
<div class="form-group"><label>{{ __('Fin') }} <span class="req">*</span></label><input class="form-input" type="time" name="fin" value="{{ old('fin','20:00') }}" required></div>
<div class="form-group"><label>{{ __('Salle') }}</label><input class="form-input" name="salle" list="tt-rooms" value="{{ old('salle') }}" autocomplete="off">
<datalist id="tt-rooms">@foreach($rooms as $r)<option value="{{ $r }}">@endforeach</datalist></div>
<div class="form-group tt-submit"><button class="btn btn-gold" type="submit">{{ __('Ajouter un créneau') }}</button></div>
</form>
</div>
</details>
</div>

<div class="card tt-main">
<div class="tt-head">
<h3>{{ $view==='salle' ? __('Emploi du temps des salles') : __('Grille') }}</h3>
@if($usedCats->isNotEmpty())
<div class="tt-legend">@foreach(\App\Http\Controllers\TimetableController::CATEGORIES as $k => $label)@if($usedCats->contains($k))<span class="tt-chip cat-{{ $k }}">{{ $label }}</span>@endif @endforeach</div>
@endif
</div>

@if($view==='salle')
@if($slots->isEmpty())<p class="muted">{{ __('Aucun créneau pour le moment. Ajoutez le premier avec le formulaire.') }}</p>@endif
<div class="table-wrap"><table class="tt-grid tt-rooms"><thead><tr><th class="tt-day">{{ __('Jour') }}</th>@foreach($roomCols as $r)<th>{{ $r !== '' ? $r : __('Sans salle') }}</th>@endforeach</tr></thead>
<tbody>
@foreach($jours as $j)
@php $daySlots = $slots->where('jour', $j); @endphp
<tr class="{{ $daySlots->isEmpty() ? 'tt-empty-day' : '' }}"><th class="tt-day">{{ __($j) }}</th>
@foreach($roomCols as $r)
<td>@foreach($daySlots->filter(fn ($s) => trim((string) $s->salle) === $r)->sortBy('debut') as $slot)@include('timetable.slot', ['slot' => $slot, 'showRoom' => false])@endforeach</td>
@endforeach
</tr>
@endforeach
</tbody></table></div>
@else
<div class="table-wrap"><table class="tt-grid"><thead><tr><th class="tt-day">{{ __('HEURE') }}</th>@foreach($jours as $j)<th>{{ __($j) }}</th>@endforeach</tr></thead>
<tbody>
@php $hours = $slots->map(fn ($s) => $hm($s->debut))->unique()->sort()->values(); @endphp
@forelse($hours as $h)
<tr><th class="tt-day">{{ $h }}</th>
@foreach($jours as $j)
<td>@foreach($slots->where('jour',$j)->filter(fn ($s) => $hm($s->debut) === $h) as $slot)@include('timetable.slot', ['slot' => $slot, 'showRoom' => true])@endforeach</td>
@endforeach
</tr>
@empty
<tr><td colspan="{{ count($jours) + 1 }}" class="muted">{{ __('Aucun créneau pour le moment. Ajoutez le premier avec le formulaire.') }}</td></tr>
@endforelse
</tbody></table></div>
@endif
</div>
@endsection
