@extends('layouts.app')
@section('title',__('Emploi du temps'))
@section('content')
<div class="page-head"><div><h1>{{ __('Emploi du temps') }}</h1></div>
<div class="actions"><button class="btn btn-ghost" onclick="window.print()">{{ __('Imprimer') }}</button></div></div>
<div class="card muted" style="padding:8px 12px;margin-bottom:10px;font-size:13px">{{ __('Le tarif des séances suit l\'emploi du temps réellement tenu : la version de chaque semaine est figée à sa fin ; vos modifications s\'appliquent à la semaine en cours et aux suivantes.') }}</div>
<form class="filters card" method="GET">
<select name="vue" onchange="this.form.submit()">
<option value="classe" @selected($view==='classe')>{{ __('Vue par classe') }}</option>
<option value="enseignant" @selected($view==='enseignant')>{{ __('Vue par enseignant') }}</option>
<option value="salle" @selected($view==='salle')>{{ __('Vue par salle') }}</option>
</select>
@if($view==='enseignant')
<select name="teacher_id"><option value="">{{ __('Enseignant…') }}</option>@foreach($teachers as $t)<option value="{{ $t->id }}" @selected($teacherId==$t->id)>{{ $t->full_name }}</option>@endforeach</select>
<button class="btn btn-gold">{{ __('Afficher') }}</button>
@elseif($view==='classe')
<select name="class_id"><option value="">{{ __('Classe…') }}</option>@foreach($classes as $c)<option value="{{ $c->id }}" @selected($classId==$c->id)>{{ $c->nom }}</option>@endforeach</select>
<button class="btn btn-gold">{{ __('Afficher') }}</button>
@endif
</form>

@php $hm = fn ($t) => substr((string) $t, 0, 5); @endphp

<div class="tt-layout">
<div class="card tt-main">
@if($view==='salle')
<h3>{{ __('Emploi du temps des salles') }}</h3>
@if($slots->isEmpty())
<p class="muted">{{ __('Aucun créneau pour le moment. Ajoutez le premier avec le formulaire.') }}</p>
@endif
<div class="table-wrap"><table class="tt-grid tt-rooms"><thead><tr><th>{{ __('Jour') }}</th>@foreach($roomCols as $r)<th>{{ $r !== '' ? $r : __('Sans salle') }}</th>@endforeach</tr></thead>
<tbody>
@foreach($jours as $j)
@php $daySlots = $slots->where('jour', $j); @endphp
<tr class="{{ $daySlots->isEmpty() ? 'tt-empty-day' : '' }}"><th>{{ __($j) }}</th>
@foreach($roomCols as $r)
<td>@foreach($daySlots->filter(fn ($s) => trim((string) $s->salle) === $r)->sortBy('debut') as $slot)@include('timetable.slot', ['slot' => $slot, 'showRoom' => false])@endforeach</td>
@endforeach
</tr>
@endforeach
</tbody></table></div>
@else
<h3>{{ __('Grille') }}</h3>
<div class="table-wrap"><table class="tt-grid"><thead><tr><th>{{ __('HEURE') }}</th>@foreach($jours as $j)<th>{{ __($j) }}</th>@endforeach</tr></thead>
<tbody>
@php $hours = $slots->map(fn ($s) => $hm($s->debut))->unique()->sort()->values(); @endphp
@forelse($hours as $h)
<tr><th>{{ $h }}</th>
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

<div class="card tt-form">
<h3>{{ __('Ajouter un créneau') }}</h3>
@if($errors->any())<div class="alert alert-error" style="margin-bottom:10px">@foreach($errors->all() as $e)<div>{{ $e }}</div>@endforeach</div>@endif
<form method="POST" action="{{ route('timetable.store') }}">@csrf
<div class="form-group"><label>{{ __('Classe') }} <span class="req">*</span></label><select class="form-select" style="width:100%" name="class_id" required>@foreach($classes as $c)<option value="{{ $c->id }}" @selected(old('class_id', $view==='classe' ? $classId : null)==$c->id)>{{ $c->nom }}</option>@endforeach</select></div>
<div class="form-group"><label>{{ __('Matières') }}</label><select class="form-select" style="width:100%" name="subject_id"><option value="">—</option>@foreach($subjects as $s)<option value="{{ $s->id }}" @selected(old('subject_id')==$s->id)>{{ $s->nom }}</option>@endforeach</select></div>
<div class="form-group"><label>{{ __('Enseignant') }}</label><select class="form-select" style="width:100%" name="teacher_id"><option value="">—</option>@foreach($teachers as $t)<option value="{{ $t->id }}" @selected(old('teacher_id', $view==='enseignant' ? $teacherId : null)==$t->id)>{{ $t->full_name }}</option>@endforeach</select></div>
<div class="form-group"><label>{{ __('Jour') }} <span class="req">*</span></label><select class="form-select" style="width:100%" name="jour" required>@foreach(\App\Http\Controllers\TimetableController::JOURS as $j)<option value="{{ $j }}" @selected(old('jour')===$j)>{{ __($j) }}</option>@endforeach</select></div>
<div class="form-row"><div class="form-group"><label>{{ __('Début') }} <span class="req">*</span></label><input class="form-input" style="width:100%" type="time" name="debut" value="{{ old('debut','18:30') }}" required></div>
<div class="form-group"><label>{{ __('Fin') }} <span class="req">*</span></label><input class="form-input" style="width:100%" type="time" name="fin" value="{{ old('fin','20:00') }}" required></div></div>
<div class="form-group"><label>{{ __('Salle') }}</label><input class="form-input" style="width:100%" name="salle" list="tt-rooms" value="{{ old('salle') }}" autocomplete="off">
<datalist id="tt-rooms">@foreach($rooms as $r)<option value="{{ $r }}">@endforeach</datalist></div>
<button class="btn btn-gold" type="submit">{{ __('Ajouter un créneau') }}</button>
</form>
</div>
</div>
@endsection
