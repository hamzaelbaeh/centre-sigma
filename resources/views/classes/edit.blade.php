@extends('layouts.app')
@section('title',__('Modifier classe'))
@section('content')
<div class="page-head"><div><h1>{{ __('Modifier classe') }}</h1></div><a class="btn btn-ghost" href="{{ route('classes.index') }}">{{ __('Retour') }}</a></div>
<form class="card" method="POST" action="{{ route('classes.update',$class) }}">@csrf @method('PUT')

<div class="form-group"><label>{{ __('Classe') }} <span class="req">*</span></label><input class="form-input" style="width:100%" name="nom" value="{{ old('nom',$class->nom ?? '') }}" required></div>
<div class="form-row">
<div class="form-group"><label>{{ __('Niveau') }}</label>
  @php
    $niveauOptions = ['', 'Maternelle', 'Primaire', 'Collège', 'Lycée', 'Formation'];
    $currentNiveau = old('niveau', $class->niveau ?? '');
    if ($currentNiveau !== '' && !in_array($currentNiveau, $niveauOptions, true)) {
        $niveauOptions[] = $currentNiveau;
    }
  @endphp
  <select class="form-select" style="width:100%;color:#1e293b;background:#fff" name="niveau">
    @foreach($niveauOptions as $n)
      <option value="{{ $n }}" @selected($currentNiveau==$n)>{{ $n ? __($n) : '—' }}</option>
    @endforeach
  </select>
</div>
<div class="form-group">
  <label>{{ __('Salle') }}</label>
  <select class="form-select" style="width:100%" name="room_id">
    <option value="">—</option>
    @foreach($rooms as $room)
      <option value="{{ $room->id }}" @selected(old('room_id', $class->room_id ?? '')==$room->id)>{{ $room->nom }}</option>
    @endforeach
  </select>
</div>
</div>
<div class="form-row">
<div class="form-group"><label>{{ __('Enseignant principal') }}</label><select class="form-select" style="width:100%" name="teacher_id"><option value="">—</option>@foreach($teachers as $t)<option value="{{ $t->id }}" @selected(old('teacher_id',$class->teacher_id ?? '')==$t->id)>{{ $t->full_name }}</option>@endforeach</select></div>
<div class="form-group"><label>{{ __('Capacité') }}</label><input class="form-input" style="width:100%" type="number" name="capacite" value="{{ old('capacite',$class->capacite ?? 30) }}"></div>
</div>
<div class="form-group"><label>{{ __('Date de début du groupe') }}</label><input class="form-input" style="width:100%" type="date" name="date_debut" value="{{ old('date_debut', optional($class->date_debut ?? null)->format('Y-m-d')) }}">
<div class="sub">{{ __('Facturation par périodes : aucune facture pour les élèves de ce groupe tant que la date de début est vide ou pas encore atteinte. Le mois de début est facturé à partir de la période de cette date (1-5, 6-10, 11-15, 16-20, 21-25, 26-fin).') }}</div></div>
<button class="btn btn-gold" type="submit">{{ __('Enregistrer') }}</button></form>

<div class="card" style="margin-top:16px">
  <h3>{{ __('Affecter des élèves') }} <span class="muted" id="assign-filter-count"></span></h3>
  <p class="sub" style="margin-bottom:10px">{{ __('Cochez les élèves à affecter à cette classe. Décochez pour retirer un élève de cette classe uniquement ; il reste dans ses autres classes.') }}</p>
  <div class="filters" style="align-items:flex-end;margin-bottom:12px">
    <div class="form-group" style="margin:0;min-width:240px;flex:1 1 240px">
      <label for="filter-niveau">{{ __('Niveau') }}</label>
      <select id="filter-niveau" class="form-select" style="width:100%;min-width:240px;color:#1e293b;background:#fff">
        <option value="all">{{ __('Tous') }}</option>
        @foreach($niveaux as $niv)
          <option value="{{ $niv }}">{{ __($niv) }}</option>
        @endforeach
      </select>
    </div>
    <div class="form-group" style="margin:0;min-width:240px;flex:1 1 240px">
      <label for="filter-matiere">{{ __('Matière') }}</label>
      <select id="filter-matiere" class="form-select" style="width:100%;min-width:240px;color:#1e293b;background:#fff">
        <option value="all">{{ __('Toutes') }}</option>
        @foreach($subjects as $sub)
          <option value="{{ $sub->id }}">{{ $sub->nom }}</option>
        @endforeach
      </select>
    </div>
  </div>
  <form method="POST" action="{{ route('classes.students.sync', $class) }}">@csrf
    <div class="checkboxes" style="max-height:320px">
      @foreach($assignableStudents as $s)
        <label class="assign-row" data-niveau="{{ $s->niveau_scolaire }}" data-subjects="{{ $s->relationLoaded('subjects') ? $s->subjects->pluck('id')->join(',') : '' }}">
          <input type="checkbox" name="students[]" value="{{ $s->id }}" @checked(collect(old('students', $class->students->pluck('id')->all()))->contains($s->id))>
          {{ $s->full_name }}
          @if($s->niveau_scolaire)
            <span class="muted">· {{ __($s->niveau_scolaire) }}</span>
          @endif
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
@endsection
@push('scripts')
<script>
(function () {
  var niveau = document.getElementById('filter-niveau');
  var matiere = document.getElementById('filter-matiere');
  var rows = document.querySelectorAll('.assign-row');
  var countEl = document.getElementById('assign-filter-count');
  function apply() {
    var n = niveau ? niveau.value : 'all';
    var s = matiere ? matiere.value : 'all';
    var shown = 0;
    rows.forEach(function (row) {
      var okN = (n === 'all' || n === '' || row.getAttribute('data-niveau') === n);
      var subs = (row.getAttribute('data-subjects') || '').split(',');
      var okS = (s === 'all' || s === '' || subs.indexOf(s) !== -1);
      var ok = okN && okS;
      row.style.display = ok ? '' : 'none';
      if (ok) shown++;
    });
    if (countEl) countEl.textContent = '(' + shown + ' / ' + rows.length + ')';
  }
  if (niveau) niveau.addEventListener('change', apply);
  if (matiere) matiere.addEventListener('change', apply);
  apply();
})();
</script>
@endpush
