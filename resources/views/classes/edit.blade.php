@extends('layouts.app')
@section('title',__('Modifier classe'))
@section('content')
<div class="page-head"><div><h1>{{ __('Modifier classe') }}</h1></div><a class="btn btn-ghost" href="{{ route('classes.index') }}">{{ __('Retour') }}</a></div>
<form class="card" method="POST" action="{{ route('classes.update',$class) }}">@csrf @method('PUT')

<div class="form-group"><label>{{ __('Classe') }} <span class="req">*</span></label><input class="form-input" style="width:100%" name="nom" value="{{ old('nom',$class->nom ?? '') }}" required></div>
@include('classes.partials.niveaux-fields', ['selectedNiveaux' => $selectedNiveaux ?? $class->levelList()])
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

<div class="card" style="margin-top:16px">
  <form method="POST" action="{{ route('classes.students.sync', $class) }}">@csrf
    <div style="display:flex;align-items:flex-start;justify-content:space-between;gap:12px;flex-wrap:wrap">
      <details class="acc-students" style="flex:1 1 240px;margin-top:0">
        <summary>
          <div class="acc-summary-row">
            <span class="acc-arrow" aria-hidden="true"></span>
            <span>{{ __('Élèves de la classe') }} ({{ $members->count() }})</span>
          </div>
        </summary>
        <p class="sub acc-body-help">{{ __('Décochez pour retirer un élève de cette classe uniquement ; il reste dans ses autres classes.') }}</p>
        <div class="checkboxes" style="max-height:320px">
      @forelse($members as $s)
        <label>
          <input type="checkbox" name="students[]" value="{{ $s->id }}" @checked(collect(old('students', $members->pluck('id')->all()))->contains($s->id))>
          {{ $s->full_name }}
          @if($s->niveau_scolaire)
            <span class="muted">· {{ __($s->niveau_scolaire) }}</span>
          @endif
          @if($s->statut && $s->statut !== 'Actif')
            <span class="badge badge-amber">{{ __($s->statut) }}</span>
          @endif
          @php $other = $s->relationLoaded('schoolClasses') ? $s->schoolClasses->where('id','!=',$class->id) : collect(); @endphp
          @if($other->isNotEmpty())
            <span class="muted">({{ $other->pluck('nom')->join('، ') }})</span>
          @endif
        </label>
      @empty
        <div class="muted">{{ __('Aucun élève') }}</div>
      @endforelse
        </div>
      </details>
      <button type="button" class="btn btn-ghost" id="add-student-btn" aria-expanded="false" style="flex:0 0 auto">+ تلميذ</button>
    </div>

    <div id="add-student-panel" hidden style="margin-top:12px;border:1px solid #cbd5e1;border-radius:8px;padding:10px;background:#fff">
      <div class="muted" style="margin-bottom:8px;font-weight:700">{{ __('Élèves correspondant aux niveaux choisis') }}</div>
      <div class="checkboxes" style="max-height:280px">
        @foreach($addableStudents as $s)
          <label class="add-student-row" data-niveau="{{ $s->niveau_scolaire }}">
            <input type="checkbox" name="students[]" value="{{ $s->id }}" @checked(collect(old('students', []))->contains($s->id))>
            {{ $s->full_name }}
            @if($s->niveau_scolaire)
              <span class="muted">· {{ __($s->niveau_scolaire) }}</span>
            @endif
            @if($s->statut && $s->statut !== 'Actif')
              <span class="badge badge-amber">{{ __($s->statut) }}</span>
            @endif
            @php $other = $s->relationLoaded('schoolClasses') ? $s->schoolClasses : collect(); @endphp
            @if($other->isNotEmpty())
              <span class="muted">({{ $other->pluck('nom')->join('، ') }})</span>
            @elseif(!$s->class_id)
              <span class="muted">({{ __('Non affecté') }})</span>
            @endif
          </label>
        @endforeach
      </div>
      <div class="muted" id="add-student-empty" style="display:none;margin-top:6px">{{ __('Aucun élève correspondant à ces niveaux') }}</div>
    </div>

    <button class="btn btn-gold" type="submit" style="margin-top:12px">{{ __('Enregistrer l\'affectation') }}</button>
  </form>
</div>
@endsection
@push('scripts')
<script>
(function () {
  var btn = document.getElementById('add-student-btn');
  var panel = document.getElementById('add-student-panel');
  var empty = document.getElementById('add-student-empty');
  var rows = document.querySelectorAll('.add-student-row');
  function selectedLevels() {
    return Array.prototype.map.call(document.querySelectorAll('input[name="niveaux[]"]:checked'), function (el) { return el.value; });
  }
  function filterAddable() {
    var levels = selectedLevels();
    var shown = 0;
    rows.forEach(function (row) {
      var ok = levels.indexOf(row.getAttribute('data-niveau')) !== -1;
      row.style.display = ok ? '' : 'none';
      if (ok) shown++;
    });
    if (empty) empty.style.display = shown ? 'none' : '';
  }
  if (btn && panel) {
    btn.addEventListener('click', function () {
      var open = panel.hasAttribute('hidden');
      if (open) { panel.removeAttribute('hidden'); } else { panel.setAttribute('hidden', ''); }
      btn.setAttribute('aria-expanded', open ? 'true' : 'false');
      filterAddable();
    });
  }
  document.querySelectorAll('input[name="niveaux[]"]').forEach(function (el) {
    el.addEventListener('change', filterAddable);
  });
  filterAddable();
})();
</script>
@endpush
