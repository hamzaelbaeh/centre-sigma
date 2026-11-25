@php
  $selectedNiveaux = collect(old('niveaux', $selectedNiveaux ?? []))->map(fn ($n) => (string) $n)->all();
@endphp
<div class="form-group">
  <label>{{ __('Niveaux') }}</label>
  <div class="sub">{{ __('Vous pouvez choisir un ou plusieurs niveaux. Le bouton + élève proposera uniquement les élèves de ces niveaux.') }}</div>
  @foreach(\App\Services\ClassNiveaux::groups() as $group => $items)
    <div style="margin-top:8px">
      <div class="muted" style="font-weight:700;margin-bottom:2px">{{ __($group) }}</div>
      <div class="checkboxes niveau-checks" style="max-height:none;border:1px solid var(--border);display:flex;flex-wrap:wrap;gap:0 12px">
        @foreach($items as $niv)
          <label style="min-width:200px;flex:0 1 240px">
            <input type="checkbox" name="niveaux[]" value="{{ $niv }}" @checked(in_array($niv, $selectedNiveaux, true))>
            {{ __($niv) }}
          </label>
        @endforeach
      </div>
    </div>
  @endforeach
</div>
