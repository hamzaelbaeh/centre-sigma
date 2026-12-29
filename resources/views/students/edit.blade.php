@extends('layouts.app')
@section('title',__('Modifier élève'))
@section('content')
<div class="page-head">
 <div><h1>{{ __('Modifier —') }} {{ $student->full_name }}</h1></div>
 <div class="actions">
  <a class="btn btn-gold" href="#paiement" id="pay-jump">دفع / Paiement</a>
  <a class="btn btn-outline" href="{{ route('students.show', $student) }}#months">حساب الشهور</a>
  <a class="btn btn-ghost" href="{{ route('students.index') }}">{{ __('Retour') }}</a>
 </div>
</div>

<div id="paiement" class="card" style="margin-bottom:14px">
 <h3>دفع / Paiement</h3>
 @if(($availableCredit ?? 0) > 0)
  <p style="margin:0 0 10px;padding:8px 10px;background:#ecfdf5;border:1px solid #86efac;border-radius:8px;color:#166534;font-weight:600">
    {{ __('Crédit disponible') }} : <span class="ltr-num">{{ number_format($availableCredit, 2, ',', ' ') }} DH</span>
    <span class="muted" style="font-weight:500"> — {{ __('Il sera déduit des prochaines factures.') }}</span>
  </p>
 @endif
 @if($unpaidPayments->isEmpty())
  <p class="muted">{{ __('Aucune facture non payée.') }}</p>
 @else
  <style>
    #paiement .money-green { background:#dcfce7; color:#166534; padding:3px 8px; border-radius:8px; font-weight:700; font-size:12px; }
    #paiement .money-neutral { padding:3px 8px; border-radius:8px; font-weight:600; font-size:12px; background:#f1f5f9; color:#334155; }
    #paiement .pay-form-row td { background:#f8fafc; padding:12px; border-bottom:1px solid #e2e8f0; }
    #paiement table.data tr:hover + .pay-form-row td { background:#f8fafc; }
    #paiement .pay-form-inline { display:flex; flex-wrap:wrap; align-items:flex-end; gap:10px 12px; }
    #paiement .pay-form-inline .form-group { margin:0; flex:1 1 150px; min-width:130px; }
    #paiement .pay-form-inline .form-group.pay-submit { flex:0 0 auto; min-width:auto; }
    #paiement .pay-form-inline .form-input,
    #paiement .pay-form-inline .form-select { width:100%; }
    #paiement .pay-form-inline .pay-hint { flex:1 1 100%; margin:0; }
    html[dir="rtl"] #paiement .money-green,
    html[dir="rtl"] #paiement .money-neutral { direction:ltr; unicode-bidi:isolate; }
    @media (max-width: 700px) {
      #paiement .pay-form-inline .form-group { flex:1 1 100%; min-width:0; }
      #paiement .pay-form-inline .form-group.pay-submit { flex:1 1 100%; }
      #paiement .pay-form-inline .pay-submit .btn { width:100%; }
    }
  </style>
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
    @php
      $st = $p->statut;
      $stBadge = in_array($st, ['Soldé','Payé'], true) ? 'badge-green' : ($st === 'Partiel' ? 'badge-amber' : 'badge-red');
    @endphp
    <tr>
     <td>{{ $p->type }}</td>
     <td>{{ $p->periode }}</td>
     <td><span class="ltr-num money-neutral">{{ number_format($p->montant,2,',',' ') }}</span></td>
     <td><span class="ltr-num money-green">{{ number_format($p->paye,2,',',' ') }}</span></td>
     <td><span class="ltr-num money-red">{{ number_format($p->restant,2,',',' ') }}</span></td>
     <td><span class="badge {{ $stBadge }}">{{ __($st) }}</span></td>
     <td>
      @if($p->restant>0)
      <button type="button" class="btn btn-sm btn-gold pay-toggle" data-target="pay-form-{{ $p->id }}" aria-expanded="false">{{ __('Encaisser') }}</button>
      @endif
     </td>
    </tr>
    @if($p->restant>0)
    <tr id="pay-form-{{ $p->id }}" class="pay-form-row" hidden>
     <td colspan="7">
      <form method="POST" action="{{ route('payments.encaisser',$p) }}" class="pay-form-inline">@csrf
        <div class="form-group"><label>{{ __('Date') }} <span class="req">*</span></label><input class="form-input" type="date" name="date" value="{{ date('Y-m-d') }}" required></div>
        <div class="form-group"><label>{{ __('Montant (DH)') }} <span class="req">*</span></label><input class="form-input" type="number" step="0.01" name="montant" value="{{ $p->restant }}" required></div>
        <div class="form-group"><label>{{ __('Mode de paiement') }}</label><select class="form-select" name="mode">@foreach(['Espèces','Virement','Chèque','Carte'] as $m)<option value="{{ $m }}">{{ __($m) }}</option>@endforeach</select></div>
        <div class="form-group"><label>{{ __('Référence') }}</label><input class="form-input" name="reference"></div>
        <div class="form-group pay-submit"><button class="btn btn-gold" type="submit">{{ __('Valider') }}</button></div>
        <div class="muted pay-hint">{{ __('Paiement partiel autorisé.') }}</div>
      </form>
     </td>
    </tr>
    @endif
   @endforeach
   </tbody>
  </table>
  </div>
  <script>
  (function(){
    const box = document.getElementById('paiement');
    if (!box) return;
    function openPay(btn){
      if (!btn) return;
      const row = document.getElementById(btn.getAttribute('data-target'));
      if (!row) return;
      box.querySelectorAll('.pay-form-row').forEach(r => r.setAttribute('hidden',''));
      box.querySelectorAll('.pay-toggle').forEach(b => b.setAttribute('aria-expanded','false'));
      row.removeAttribute('hidden');
      btn.setAttribute('aria-expanded','true');
      const amt = row.querySelector('input[name="montant"]');
      if (amt) { amt.focus(); amt.select(); }
      return row;
    }
    box.addEventListener('click', function(e){
      const btn = e.target.closest('.pay-toggle');
      if (!btn) return;
      const row = document.getElementById(btn.getAttribute('data-target'));
      if (!row) return;
      if (row.hasAttribute('hidden')) openPay(btn);
      else {
        row.setAttribute('hidden','');
        btn.setAttribute('aria-expanded','false');
      }
    });
    const first = box.querySelector('.pay-toggle');
    if (first) openPay(first);
    const jump = document.getElementById('pay-jump');
    if (jump){
      jump.addEventListener('click', function(e){
        e.preventDefault();
        const btn = box.querySelector('.pay-toggle');
        if (btn) openPay(btn);
        box.scrollIntoView({behavior:'smooth', block:'start'});
      });
    }
  })();
  </script>
 @endif
 @if($unpaidPayments->isEmpty())
  <script>
  (function(){
    const jump = document.getElementById('pay-jump');
    const box = document.getElementById('paiement');
    if (jump && box){
      jump.addEventListener('click', function(e){
        e.preventDefault();
        box.scrollIntoView({behavior:'smooth', block:'start'});
      });
    }
  })();
  </script>
 @endif
</div>

@include('students.partials.subject-switch')

@include('students.partials.manage')

<form id="student-edit-form" class="card" method="POST" action="{{ route('students.update', $student) }}" enctype="multipart/form-data">@csrf @method('PUT')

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
    $currentClasses = ($student->relationLoaded('schoolClasses') && $student->schoolClasses->isNotEmpty())
      ? $student->schoolClasses
      : collect($student->schoolClass ? [$student->schoolClass] : []);
  @endphp
  <input type="hidden" name="class_ids_sync" value="1">
  @forelse($currentClasses as $c)
    <input type="hidden" name="class_ids[]" value="{{ $c->id }}">
    <span style="display:inline-block;margin:0 6px 6px 0;padding:6px 12px;border:1px solid #cbd5e1;background:#f8fafc;border-radius:8px;font-weight:600">{{ $c->nom }}</span>
  @empty
    <div class="muted">{{ __('Aucune classe') }}</div>
  @endforelse
  <div class="sub">{{ __('يتم توزيع التلاميذ على الأقسام يدوياً من صفحة الأقسام') }}</div>
</div>
<div class="form-row">
 <div class="form-group"><label>{{ __('Statut') }}</label><select class="form-select" style="width:100%" name="statut">@foreach(['Actif','Suspendu','Transféré','Abandonné','Diplômé','Exclu'] as $s)<option value="{{ $s }}" @selected(old('statut', $student->statut ?? 'Actif')==$s)>{{ __($s) }}</option>@endforeach</select></div>
 <div class="form-group"><label>{{ __('Code Massar') }}</label><input class="form-input" style="width:100%" name="code_massar" value="{{ old('code_massar', $student->code_massar ?? '') }}"></div>
</div>
<div class="form-group"><label>{{ __('Photo') }}</label><input class="form-input" style="width:100%" type="file" name="photo" accept="image/*"></div>
<style>#student-parent-section [hidden]{display:none!important}</style>
<div class="form-group" id="student-parent-section">
  <label>{{ __('Parent / Tuteur') }}</label>
  @forelse($student->parents as $p)
    <input type="hidden" name="parents[]" value="{{ $p->id }}">
    <div class="parent-row" data-parent-id="{{ $p->id }}" data-nom="{{ $p->nom }}" data-prenom="{{ $p->prenom }}" data-telephone="{{ $p->telephone }}" data-lien="{{ $p->lien }}">
      <div class="parent-row-display" style="padding:8px 10px;border:1px solid #e2e8f0;background:#f8fafc;border-radius:8px;margin-bottom:6px;display:flex;align-items:center;gap:8px;flex-wrap:wrap">
        <div style="flex:1">
          <strong>{{ $p->full_name }}</strong>
          @if($p->telephone)
            <span class="muted" dir="ltr" style="margin-inline-start:8px">{{ $p->telephone }}</span>
          @endif
          @if($p->lien)
            <span class="muted" style="margin-inline-start:8px">({{ $p->lien }})</span>
          @endif
        </div>
        <button type="button" class="btn btn-sm btn-ghost parent-btn-edit">{{ __('Modifier (parent)') }}</button>
        <button type="button" class="btn btn-sm btn-ghost parent-btn-swap">{{ __('Remplacer le parent') }}</button>
      </div>
      <div class="parent-edit-panel" hidden style="margin:0 0 10px;padding:12px;border:1px solid #e2e8f0;border-radius:8px;background:#fff">
        <p class="muted" style="margin:0 0 10px;font-size:12px">{{ __('Ce parent peut être lié à plusieurs élèves : la modification de son nom ou de son téléphone s\'applique à tous ses enfants.') }}</p>
        <div class="grid grid-2">
          <div class="form-group"><label>{{ __('Nom') }}</label><input class="form-input pe-nom" style="width:100%" autocomplete="off"></div>
          <div class="form-group"><label>{{ __('Prénom') }}</label><input class="form-input pe-prenom" style="width:100%" autocomplete="off"></div>
        </div>
        <div class="form-group"><label>{{ __('Téléphone') }}</label><input class="form-input pe-tel" style="width:100%" dir="ltr" autocomplete="off"></div>
        <div class="form-group"><label>{{ __('Lien de parenté') }}</label>
          <select class="form-input pe-lien" style="width:100%">
            <option value="">—</option>
            @foreach(\App\Models\ParentGuardian::LIENS as $lien)
              <option value="{{ $lien }}">{{ $lien }}</option>
            @endforeach
          </select>
        </div>
        <p class="parent-err" hidden style="color:#b91c1c;font-size:13px;margin:0 0 8px"></p>
        <button type="button" class="btn btn-sm btn-gold parent-save-edit">{{ __('Enregistrer le parent') }}</button>
        <button type="button" class="btn btn-sm btn-ghost parent-cancel">{{ __('Annuler') }}</button>
      </div>
      <div class="parent-swap-panel" hidden style="margin:0 0 10px;padding:12px;border:1px solid #e2e8f0;border-radius:8px;background:#fff;position:relative">
        <div class="form-group" style="margin-bottom:8px">
          <label>{{ __('Remplacer le parent') }}</label>
          <input class="form-input parent-swap-q" style="width:100%" placeholder="{{ __('Nom, téléphone ou numéro') }}" autocomplete="off">
        </div>
        <div class="parent-swap-res" style="display:none;border:1px solid #e2e8f0;border-radius:8px;max-height:220px;overflow:auto;background:#fff;margin-bottom:8px"></div>
        <p class="parent-swap-pick muted" hidden style="margin:0 0 8px;font-size:13px"></p>
        <p class="parent-err" hidden style="color:#b91c1c;font-size:13px;margin:0 0 8px"></p>
        <button type="button" class="btn btn-sm btn-gold parent-confirm-swap" hidden>{{ __('Confirmer le remplacement') }}</button>
        <button type="button" class="btn btn-sm btn-ghost parent-cancel">{{ __('Annuler') }}</button>
      </div>
    </div>
  @empty
    <div class="muted" style="margin-bottom:8px">{{ __('Aucun parent') }}</div>
    <button type="button" class="btn btn-sm btn-gold" id="parent-btn-add">{{ __('+ Parent') }}</button>
    <div id="parent-add-panel" hidden style="margin-top:10px;padding:12px;border:1px solid #e2e8f0;border-radius:8px;background:#fff">
      <div class="grid grid-2">
        <div class="form-group"><label>{{ __('Nom') }}</label><input class="form-input" id="pa-nom" style="width:100%" autocomplete="off"></div>
        <div class="form-group"><label>{{ __('Téléphone') }}</label><input class="form-input" id="pa-tel" style="width:100%" dir="ltr" autocomplete="off"></div>
      </div>
      <div class="form-group"><label>{{ __('Lien de parenté') }}</label>
        <select class="form-input" id="pa-lien" style="width:100%">
          <option value="">—</option>
          @foreach(\App\Models\ParentGuardian::LIENS as $lien)
            <option value="{{ $lien }}">{{ $lien }}</option>
          @endforeach
        </select>
      </div>
      <p class="parent-err" hidden style="color:#b91c1c;font-size:13px;margin:0 0 8px"></p>
      <button type="button" class="btn btn-sm btn-gold" id="parent-save-add">{{ __('Enregistrer le parent') }}</button>
      <button type="button" class="btn btn-sm btn-ghost parent-cancel-add">{{ __('Annuler') }}</button>
    </div>
  @endforelse
</div>

@php
    $enrolledIds = collect(old('subjects', $student->subjects->pluck('id')->all()))->map(fn($id)=>(int)$id);
    $oldPrix = old('subject_prix', []);
@endphp
<div class="form-group" id="student-subjects-section">
  <label>{{ __('Matières') }}</label>
  <div id="enrolled-subjects" style="display:flex;flex-direction:column;gap:8px">
    @foreach($subjects as $sub)
      @if(!$enrolledIds->contains((int)$sub->id)) @continue @endif
      @php
        $pivotPrix = $student->subjects->firstWhere('id', $sub->id)?->pivot?->prix;
        $defaultPrix = $oldPrix[$sub->id] ?? $oldPrix[(string)$sub->id] ?? ($pivotPrix !== null && $pivotPrix !== '' ? $pivotPrix : $sub->prix);
      @endphp
      <div class="subject-enroll-row" style="display:flex;flex-wrap:wrap;align-items:center;gap:10px;padding:6px 0;border-bottom:1px solid #eee" data-subject-id="{{ $sub->id }}">
        <label style="display:flex;align-items:center;gap:8px;min-width:220px;margin:0">
          <input type="checkbox" class="subject-check" name="subjects[]" value="{{ $sub->id }}" data-default-prix="{{ $sub->prix }}" data-spm="{{ $sub->sessions_per_month }}" @checked(true)>
          <span>{{ $sub->nom }} <span class="muted">({{ number_format((float)$sub->prix, 2, ',', ' ') }} DH)</span></span>
        </label>
        <label style="display:flex;align-items:center;gap:6px;margin:0">
          <span class="muted">{{ __('Prix facturé') }}</span>
          <input class="form-input subject-prix" style="width:110px" type="number" step="0.01" min="0"
                 name="subject_prix[{{ $sub->id }}]" value="{{ $defaultPrix }}"
                 data-subject-id="{{ $sub->id }}">
          <span class="muted">DH</span>
        </label>
      </div>
    @endforeach
  </div>
  <div style="margin-top:10px">
    <button type="button" class="btn btn-ghost" id="add-subject-btn" aria-expanded="false">+</button>
    <div id="add-subject-list" hidden style="margin-top:8px;border:1px solid #cbd5e1;border-radius:8px;padding:8px;background:#fff">
      <div class="sub" style="margin-bottom:6px">{{ __('Choisir une matière à ajouter') }}</div>
      <div id="add-subject-options">
        @foreach($subjects as $sub)
          <button type="button" class="btn btn-sm btn-ghost add-subject-option" data-id="{{ $sub->id }}" data-nom="{{ $sub->nom }}" data-prix="{{ $sub->prix }}" data-spm="{{ $sub->sessions_per_month }}" style="display:{{ $enrolledIds->contains((int)$sub->id) ? 'none' : 'block' }};width:100%;text-align:start;margin:2px 0">
            {{ $sub->nom }} <span class="muted">({{ number_format((float)$sub->prix, 2, ',', ' ') }} DH)</span>
          </button>
        @endforeach
      </div>
      <div class="muted" id="add-subject-empty" style="display:none">{{ __('Aucune matière restante') }}</div>
    </div>
  </div>
  <div style="margin-top:10px;font-weight:600">{{ __('Total mensuel estimé') }} : <span id="subjects-total">0,00</span> DH</div>
</div>
<script>
(function(){
  const section = document.getElementById('student-subjects-section');
  if (!section) return;
  const totalEl = document.getElementById('subjects-total');
  const enrolled = document.getElementById('enrolled-subjects');
  const addBtn = document.getElementById('add-subject-btn');
  const list = document.getElementById('add-subject-list');
  const empty = document.getElementById('add-subject-empty');
  const esc = s => String(s ?? '').replace(/[&<>"']/g, c => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]));
  function fmt(n){
    return n.toLocaleString(undefined, {minimumFractionDigits:2, maximumFractionDigits:2});
  }
  function enrolledIds(){
    return new Set(Array.from(section.querySelectorAll('.subject-enroll-row .subject-check')).map(c => c.value));
  }
  function refreshOptions(){
    const ids = enrolledIds();
    let left = 0;
    section.querySelectorAll('.add-subject-option').forEach(btn => {
      const show = !ids.has(btn.dataset.id);
      btn.style.display = show ? 'block' : 'none';
      if (show) left++;
    });
    if (empty) empty.style.display = left ? 'none' : 'block';
  }
  function recalc(){
    let sum = 0;
    section.querySelectorAll('.subject-enroll-row').forEach(row => {
      const check = row.querySelector('.subject-check');
      const prixInput = row.querySelector('.subject-prix');
      if (!check || !prixInput) return;
      prixInput.disabled = !check.checked;
      if (check.checked) {
        const v = parseFloat(prixInput.value);
        if (!isNaN(v)) sum += v;
      }
    });
    if (totalEl) totalEl.textContent = fmt(sum);
    refreshOptions();
  }
  function addSubject(id, nom, prix, spm){
    if (enrolledIds().has(String(id))) {
      const row = section.querySelector('.subject-enroll-row[data-subject-id="'+id+'"]');
      const check = row && row.querySelector('.subject-check');
      if (check && !check.checked) { check.checked = true; recalc(); }
      return;
    }
    const prixFmt = Number(prix).toLocaleString(undefined, {minimumFractionDigits:2, maximumFractionDigits:2});
    const wrap = document.createElement('div');
    wrap.className = 'subject-enroll-row';
    wrap.dataset.subjectId = id;
    wrap.style.cssText = 'display:flex;flex-wrap:wrap;align-items:center;gap:10px;padding:6px 0;border-bottom:1px solid #eee';
    wrap.innerHTML = '<label style="display:flex;align-items:center;gap:8px;min-width:220px;margin:0">'
      + '<input type="checkbox" class="subject-check" name="subjects[]" value="'+esc(id)+'" data-default-prix="'+esc(prix)+'" data-spm="'+esc(spm)+'" checked>'
      + '<span>'+esc(nom)+' <span class="muted">('+esc(prixFmt)+' DH)</span></span></label>'
      + '<label style="display:flex;align-items:center;gap:6px;margin:0"><span class="muted">{{ __("Prix facturé") }}</span>'
      + '<input class="form-input subject-prix" style="width:110px" type="number" step="0.01" min="0" name="subject_prix['+esc(id)+']" value="'+esc(prix)+'" data-subject-id="'+esc(id)+'">'
      + '<span class="muted">DH</span></label>';
    enrolled.appendChild(wrap);
    recalc();
  }
  addBtn.addEventListener('click', function(){
    const open = list.hasAttribute('hidden');
    if (open) list.removeAttribute('hidden'); else list.setAttribute('hidden','');
    addBtn.setAttribute('aria-expanded', open ? 'true' : 'false');
    refreshOptions();
  });
  section.addEventListener('click', function(e){
    const btn = e.target.closest('.add-subject-option');
    if (!btn) return;
    addSubject(btn.dataset.id, btn.dataset.nom, btn.dataset.prix, btn.dataset.spm);
  });
  section.addEventListener('change', function(e){
    if (e.target.classList.contains('subject-check')) {
      const row = e.target.closest('.subject-enroll-row');
      const prixInput = row && row.querySelector('.subject-prix');
      if (prixInput && e.target.checked && (prixInput.value === '' || prixInput.disabled)) {
        prixInput.value = e.target.dataset.defaultPrix || '0';
      }
    }
    recalc();
  });
  section.addEventListener('input', function(e){
    if (e.target.classList.contains('subject-prix')) recalc();
  });
  recalc();
})();
</script>
@include('students.partials.pricing')


<script>
(function(){
  const section = document.getElementById('student-parent-section');
  if (!section) return;
  const token = document.querySelector('#student-edit-form input[name="_token"]')
    || document.querySelector('input[name="_token"]');
  const csrf = token ? token.value : '';
  const urls = {
    store: @json(route('students.parents.store', $student)),
    updateBase: @json(url('/students/'.$student->id.'/parents')),
    replace: @json(route('students.parents.replace', $student)),
    search: @json(route('parents.search')),
  };
  const linkedIds = new Set([@foreach($student->parents as $p){{ (int) $p->id }},@endforeach]);

  function showErr(panel, msg){
    const el = panel && panel.querySelector('.parent-err');
    if (!el) { alert(msg); return; }
    el.hidden = !msg;
    el.textContent = msg || '';
  }
  function payloadErrors(data){
    if (!data) return '{{ __("Une erreur est survenue.") }}';
    if (data.message && !data.errors) return data.message;
    if (data.errors) {
      return Object.values(data.errors).flat().join(' ');
    }
    return '{{ __("Une erreur est survenue.") }}';
  }
  async function postJson(url, body, method){
    const res = await fetch(url, {
      method: method || 'POST',
      headers: {
        'Content-Type': 'application/json',
        'Accept': 'application/json',
        'X-CSRF-TOKEN': csrf,
        'X-Requested-With': 'XMLHttpRequest'
      },
      credentials: 'same-origin',
      body: JSON.stringify(body)
    });
    let data = null;
    try { data = await res.json(); } catch (e) {}
    if (!res.ok) throw new Error(payloadErrors(data));
    return data;
  }
  function closePanels(row){
    const root = row || section;
    root.querySelectorAll('.parent-edit-panel, .parent-swap-panel, #parent-add-panel').forEach(p => p.hidden = true);
    const addBtn = document.getElementById('parent-btn-add');
    if (addBtn) addBtn.hidden = false;
  }

  const addBtn = document.getElementById('parent-btn-add');
  const addPanel = document.getElementById('parent-add-panel');
  if (addBtn && addPanel) {
    addBtn.addEventListener('click', function(){
      addPanel.hidden = false;
      addBtn.hidden = true;
      showErr(addPanel, '');
      const nom = document.getElementById('pa-nom');
      if (nom) nom.focus();
    });
    addPanel.querySelector('.parent-cancel-add').addEventListener('click', function(){
      addPanel.hidden = true;
      addBtn.hidden = false;
    });
    document.getElementById('parent-save-add').addEventListener('click', async function(){
      showErr(addPanel, '');
      const nom = (document.getElementById('pa-nom').value || '').trim();
      const telephone = (document.getElementById('pa-tel').value || '').trim();
      const lien = document.getElementById('pa-lien').value || '';
      if (!nom || !telephone) { showErr(addPanel, '{{ __("Nom") }} / {{ __("Téléphone") }}'); return; }
      this.disabled = true;
      try {
        await postJson(urls.store, {nom, telephone, lien});
        window.location.reload();
      } catch (err) {
        showErr(addPanel, err.message);
        this.disabled = false;
      }
    });
  }

  section.addEventListener('click', function(e){
    const row = e.target.closest('.parent-row');
    if (e.target.closest('.parent-cancel')) {
      if (row) closePanels(row);
      return;
    }
    if (e.target.closest('.parent-btn-edit') && row) {
      closePanels(row);
      const panel = row.querySelector('.parent-edit-panel');
      panel.querySelector('.pe-nom').value = row.dataset.nom || '';
      panel.querySelector('.pe-prenom').value = row.dataset.prenom || '';
      panel.querySelector('.pe-tel').value = row.dataset.telephone || '';
      panel.querySelector('.pe-lien').value = row.dataset.lien || '';
      showErr(panel, '');
      panel.hidden = false;
      panel.querySelector('.pe-nom').focus();
      return;
    }
    if (e.target.closest('.parent-btn-swap') && row) {
      closePanels(row);
      const panel = row.querySelector('.parent-swap-panel');
      panel.querySelector('.parent-swap-q').value = '';
      panel.querySelector('.parent-swap-res').style.display = 'none';
      panel.querySelector('.parent-swap-res').innerHTML = '';
      panel.querySelector('.parent-swap-pick').hidden = true;
      panel.querySelector('.parent-confirm-swap').hidden = true;
      panel.querySelector('.parent-confirm-swap').dataset.parentId = '';
      showErr(panel, '');
      panel.hidden = false;
      panel.querySelector('.parent-swap-q').focus();
      return;
    }
    const pick = e.target.closest('.parent-swap-item');
    if (pick && row) {
      const panel = row.querySelector('.parent-swap-panel');
      const btn = panel.querySelector('.parent-confirm-swap');
      const label = panel.querySelector('.parent-swap-pick');
      btn.dataset.parentId = pick.dataset.id;
      label.hidden = false;
      label.textContent = pick.dataset.label || '';
      btn.hidden = false;
      panel.querySelector('.parent-swap-res').style.display = 'none';
      return;
    }
    if (e.target.closest('.parent-save-edit') && row) {
      const panel = row.querySelector('.parent-edit-panel');
      const btn = e.target.closest('.parent-save-edit');
      const nom = (panel.querySelector('.pe-nom').value || '').trim();
      const prenom = (panel.querySelector('.pe-prenom').value || '').trim();
      const telephone = (panel.querySelector('.pe-tel').value || '').trim();
      const lien = panel.querySelector('.pe-lien').value || '';
      showErr(panel, '');
      if (!nom) { showErr(panel, '{{ __("Nom") }}'); return; }
      btn.disabled = true;
      postJson(urls.updateBase + '/' + row.dataset.parentId, {nom, prenom, telephone, lien}, 'PUT')
        .then(() => window.location.reload())
        .catch(err => { showErr(panel, err.message); btn.disabled = false; });
      return;
    }
    if (e.target.closest('.parent-confirm-swap') && row) {
      const panel = row.querySelector('.parent-swap-panel');
      const btn = e.target.closest('.parent-confirm-swap');
      const parentId = parseInt(btn.dataset.parentId || '0', 10);
      showErr(panel, '');
      if (!parentId) return;
      btn.disabled = true;
      postJson(urls.replace, {current_parent_id: parseInt(row.dataset.parentId, 10), parent_id: parentId})
        .then(() => window.location.reload())
        .catch(err => { showErr(panel, err.message); btn.disabled = false; });
    }
  });

  let timer = null;
  section.addEventListener('input', function(e){
    const inp = e.target.closest('.parent-swap-q');
    if (!inp) return;
    const panel = inp.closest('.parent-swap-panel');
    const res = panel.querySelector('.parent-swap-res');
    const q = inp.value.trim();
    clearTimeout(timer);
    if (q.length < 2) { res.style.display = 'none'; res.innerHTML = ''; return; }
    timer = setTimeout(function(){
      fetch(urls.search + '?q=' + encodeURIComponent(q), {headers:{'Accept':'application/json'}, credentials:'same-origin'})
        .then(r => r.json())
        .then(list => {
          const currentId = parseInt(inp.closest('.parent-row').dataset.parentId, 10);
          const items = (list || []).filter(p => p.id !== currentId && !linkedIds.has(p.id));
          if (!items.length) {
            res.innerHTML = '<div class="muted" style="padding:8px 10px">{{ __("Aucun résultat") }}</div>';
          } else {
            res.innerHTML = items.map(p => {
              const label = (p.display_id ? p.display_id + ' · ' : '') + p.nom + (p.telephone ? ' · ' + p.telephone : '');
              const kids = p.children ? ' (' + p.children + ')' : '';
              return '<button type="button" class="btn btn-ghost parent-swap-item" data-id="'+p.id+'" data-label="'+label.replace(/"/g,'&quot;')+'" style="display:block;width:100%;text-align:start;padding:8px 10px;border:0;border-bottom:1px solid #f1f5f9">'+label+kids+'</button>';
            }).join('');
          }
          res.style.display = 'block';
        })
        .catch(() => { res.style.display = 'none'; });
    }, 200);
  });
})();
</script>

<button class="btn btn-gold" type="submit">{{ __('Enregistrer') }}</button>
</form>
@endsection
