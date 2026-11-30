@php
  $selectedNiveaux = collect(old('niveaux', $selectedNiveaux ?? []))->map(fn ($n) => (string) $n)->all();
  $groupTitles = [
    'Maternelle' => __('Maternelle'),
    'Primaire' => __('Primaire'),
    'Collège' => __('Collège'),
    'Lycée' => __('Lycée / Baccalauréat'),
    'Autre' => __('Non scolarisé'),
  ];
@endphp
<style>
  .acc-group, .acc-students { margin-top:8px; border:1px solid var(--border); border-radius:10px; background:#fff; }
  .acc-group > summary, .acc-students > summary {
    cursor:pointer; list-style:none; padding:0; font-weight:700; user-select:none; color:#0f172a;
  }
  .acc-summary-row {
    display:flex; align-items:center; gap:8px; width:100%;
    padding:8px 12px; box-sizing:border-box;
  }
  .acc-group > summary::-webkit-details-marker,
  .acc-students > summary::-webkit-details-marker,
  .acc-group > summary::marker,
  .acc-students > summary::marker { display:none; content:""; }
  .acc-arrow { font-size:12px; line-height:1; color:#475569; min-width:1em; text-align:center; }
  .acc-arrow::before { content:"▸"; }
  [dir="rtl"] .acc-arrow::before { content:"◂"; }
  .acc-group[open] > summary .acc-arrow::before,
  .acc-students[open] > summary .acc-arrow::before,
  [dir="rtl"] .acc-group[open] > summary .acc-arrow::before,
  [dir="rtl"] .acc-students[open] > summary .acc-arrow::before { content:"▾"; }
  .acc-count { margin-inline-start:auto; font-weight:600; font-size:12px; color:#64748b; background:#f1f5f9; border-radius:999px; padding:1px 8px; white-space:nowrap; }
  .acc-group .niveau-checks { max-height:none; border:0; border-top:1px solid var(--border); border-radius:0 0 10px 10px; display:flex; flex-wrap:wrap; gap:0 12px; padding:8px 10px; }
  .acc-students .checkboxes { max-height:320px; border:0; border-top:1px solid var(--border); border-radius:0 0 10px 10px; }
  .acc-students .acc-body-help { margin:0; padding:8px 12px 0; }
</style>
<div class="form-group">
  <label>{{ __('Niveaux') }}</label>
  <div class="sub">{{ __('Vous pouvez choisir un ou plusieurs niveaux. Le bouton + élève proposera uniquement les élèves de ces niveaux.') }}</div>
  @foreach(\App\Services\ClassNiveaux::groups() as $group => $items)
    @php $nSel = count(array_intersect($items, $selectedNiveaux)); @endphp
    <details class="acc-group">
      <summary>
        <div class="acc-summary-row">
          <span class="acc-arrow" aria-hidden="true"></span>
          <span>{{ $groupTitles[$group] ?? __($group) }}</span>
          <span class="acc-count" data-tpl="{{ __(':n sélectionné(s)') }}" @if($nSel === 0) hidden @endif>
            @if($nSel){{ __(':n sélectionné(s)', ['n' => $nSel]) }}@endif
          </span>
        </div>
      </summary>
      <div class="checkboxes niveau-checks">
        @foreach($items as $niv)
          <label style="min-width:200px;flex:0 1 240px">
            <input type="checkbox" name="niveaux[]" value="{{ $niv }}" @checked(in_array($niv, $selectedNiveaux, true))>
            {{ __($niv) }}
          </label>
        @endforeach
      </div>
    </details>
  @endforeach
</div>
<script>
(function () {
  function updateGroupCounts() {
    document.querySelectorAll('details.acc-group').forEach(function (box) {
      var n = box.querySelectorAll('input[name="niveaux[]"]:checked').length;
      var el = box.querySelector('.acc-count');
      if (!el) return;
      if (n) {
        el.textContent = (el.getAttribute('data-tpl') || ':n').replace(':n', String(n));
        el.hidden = false;
      } else {
        el.textContent = '';
        el.hidden = true;
      }
    });
  }
  document.querySelectorAll('input[name="niveaux[]"]').forEach(function (el) {
    el.addEventListener('change', updateGroupCounts);
  });
  updateGroupCounts();
})();
</script>
