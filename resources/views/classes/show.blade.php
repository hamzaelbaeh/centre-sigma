@extends('layouts.app')
@section('title',__('Détails classe'))
@section('content')
<div class="page-head"><div><h1>{{ $class->nom }}</h1><div class="sub">{{ $class->niveau }} · {{ __('Salle') }} {{ $class->room?->nom ?? ($class->salle ?: '—') }} · {{ __('Début') }} : @if($class->date_debut)<span dir="ltr">{{ $class->date_debut->format('d/m/Y') }}</span>@else{{ __('pas encore commencé (aucune facture)') }}@endif</div></div>
<div class="actions">
  <a class="btn btn-ghost" href="{{ route('classes.edit',$class) }}">{{ __('Modifier') }}</a>
  <a class="btn btn-ghost" href="{{ route('classes.index') }}">{{ __('Retour') }}</a>
</div></div>

<form class="filters card" method="GET" action="{{ route('classes.show', $class) }}" style="align-items:flex-end">
  <div class="form-group" style="margin:0;min-width:240px;flex:1 1 240px">
    <label for="filter-niveau">{{ __('Niveau') }}</label>
    <select id="filter-niveau" class="form-select" name="niveau" onchange="this.form.submit()" style="width:100%;min-width:240px;color:#1e293b;background:#fff">
      <option value="all">{{ __('Tous') }}</option>
      @foreach($niveaux as $niv)
        <option value="{{ $niv }}" @selected($filterNiveau === $niv)>{{ __($niv) }}</option>
      @endforeach
    </select>
  </div>
  <div class="form-group" style="margin:0;min-width:240px;flex:1 1 240px">
    <label for="filter-matiere">{{ __('Matière') }}</label>
    <select id="filter-matiere" class="form-select" name="matiere" onchange="this.form.submit()" style="width:100%;min-width:240px;color:#1e293b;background:#fff">
      <option value="all">{{ __('Toutes') }}</option>
      @foreach($subjects as $sub)
        <option value="{{ $sub->id }}" @selected($filterSubjectId === (int) $sub->id)>{{ $sub->nom }}</option>
      @endforeach
    </select>
  </div>
  <button class="btn btn-gold" type="submit">{{ __('Filtrer') }}</button>
</form>
<div class="grid grid-2">
<div class="card">
  <h3>{{ __('Élèves') }} ({{ ($filterNiveau !== '' || $filterSubjectId > 0) ? $filteredCount.' / '.$totalCount : $totalCount }})</h3>
  <ul>
    @forelse($students as $s)
      <li>
        {{ $s->full_name }}
        @if($s->niveau_scolaire)
          <span class="muted">· {{ __($s->niveau_scolaire) }}</span>
        @endif
        @if($s->relationLoaded('subjects') && $s->subjects->isNotEmpty())
          <span class="muted">· {{ $s->subjects->pluck('nom')->join('، ') }}</span>
        @endif
      </li>
    @empty
      <li class="muted">{{ __('Aucun élève') }}</li>
    @endforelse
  </ul>

  <h3 style="margin-top:16px">{{ __('Affecter des élèves') }}</h3>
  <p class="sub" style="margin-bottom:10px">{{ __('Cochez les élèves à affecter à cette classe. Décochez pour retirer un élève de cette classe uniquement ; il reste dans ses autres classes.') }}</p>
  <form method="POST" action="{{ route('classes.students.sync', $class) }}">@csrf
    <div class="checkboxes" style="max-height:320px">
      @foreach($assignableStudents as $s)
        <label>
          <input type="checkbox" name="students[]" value="{{ $s->id }}" @checked(collect(old('students', $class->students->pluck('id')->all()))->contains($s->id))>
          {{ $s->full_name }}
          @php $other = $s->relationLoaded('schoolClasses') ? $s->schoolClasses->where('id','!=',$class->id) : collect(); @endphp
          @if($other->isNotEmpty())
            <span class="muted">({{ $other->pluck('nom')->join('، ') }})</span>
          @elseif($s->relationLoaded('schoolClasses') ? $s->schoolClasses->isEmpty() : !$s->class_id)
            <span class="muted">({{ __('Non affecté') }})</span>
          @endif
        </label>
      @endforeach
    </div>
    <button class="btn btn-gold" type="submit" style="margin-top:12px">{{ __('Enregistrer l\'affectation') }}</button>
  </form>
</div>
<div>
<div class="card"><h3>{{ __('Enseignant') }}</h3><p>{{ $class->teacher?->full_name ?: '—' }}</p>
<a class="btn btn-gold" href="{{ route('timetable.index',['class_id'=>$class->id]) }}">{{ __('Emploi du temps') }}</a></div>
<div class="card" style="margin-top:16px">
  <h3>ورقة الغياب</h3>
  <form method="GET" action="{{ route('classes.attendance_sheet', $class) }}" style="display:flex;gap:10px;flex-wrap:wrap;align-items:flex-end">
    <div class="form-group" style="margin:0;min-width:160px;flex:1 1 160px">
      <label for="att-month">الشهر</label>
      <input id="att-month" class="form-input" type="month" name="month" value="{{ now()->format('Y-m') }}" required style="width:100%">
    </div>
    <button class="btn btn-gold" type="submit">تحميل PDF</button>
  </form>
</div>
</div>
</div>
@endsection
