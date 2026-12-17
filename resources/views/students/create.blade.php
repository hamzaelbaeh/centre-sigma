@extends('layouts.app')
@section('title',__('Nouvel élève'))
@section('content')
@php
    $student = $student ?? null;
    $oldParent = old('parent_id') ? \App\Models\ParentGuardian::find(old('parent_id')) : null;
@endphp
<div class="page-head"><div><h1>{{ __('Nouvel élève') }}</h1></div><a class="btn btn-ghost" href="{{ route('students.index') }}">{{ __('Retour') }}</a></div>
<form class="card" method="POST" action="{{ route('students.store') }}" enctype="multipart/form-data" id="student-create-form">@csrf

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
 <div class="form-group"><label>{{ __("Date d'inscription") }}</label><input class="form-input" style="width:100%" type="date" name="date_inscription" required value="{{ old('date_inscription', optional($student->date_inscription ?? null)->format('Y-m-d') ?: now()->toDateString()) }}">
  <div class="sub">{{ __('الفوترة كتبدا من هاد التاريخ (ماشي من النهار اللي كتدخل فيه التلميذ).') }}</div></div>
</div>
<div class="form-group">
  <label>{{ __('Classe') }} <span class="muted">({{ __('optionnel') }})</span></label>
  @php
  $selectedClassIds = collect(old('class_ids', old('class_id') ? [old('class_id')] : []))->map(fn($id)=>(int)$id);
@endphp
<input type="hidden" name="class_ids_sync" value="1">
<div id="class-picker" style="display:flex;flex-direction:column;gap:6px;max-height:260px;overflow:auto;padding:8px;border:1px solid #cbd5e1;border-radius:8px;background:#fff">
  @foreach($classes as $c)
    @php $lv = $c->levelList(); @endphp
    <label class="class-pick" data-levels='@json($lv)' style="display:flex;align-items:center;gap:8px;cursor:pointer">
      <input type="checkbox" class="class-check" name="class_ids[]" value="{{ $c->id }}" @checked($selectedClassIds->contains((int)$c->id))>
      <span>{{ $c->nom }}@if($c->subject) <span class="muted">· {{ $c->subject->nom }}</span>@endif</span>
    </label>
  @endforeach
  <div class="muted" id="class-none" style="display:none">{{ __('حتى قسم ما فيه هاد المستوى.') }}</div>
</div>
<div class="muted" style="margin-top:4px">{{ __('Vous pouvez choisir plusieurs classes.') }} {{ __('ملي كتختار المستوى، كيبانو غير الأقسام ديال داك المستوى.') }}</div>
<script>
(function(){
  const niv = document.querySelector('select[name=niveau_scolaire]');
  const rows = [...document.querySelectorAll('#class-picker .class-pick')];
  const none = document.getElementById('class-none');
  function filter(){
    const v = niv ? niv.value : '';
    let shown = 0;
    rows.forEach(r => {
      const lv = JSON.parse(r.dataset.levels || '[]');
      const ok = !v || lv.length === 0 || lv.includes(v);
      const cb = r.querySelector('input');
      if (!ok && cb.checked){ cb.checked = false; cb.dispatchEvent(new Event('change', {bubbles:true})); }
      r.style.display = ok ? 'flex' : 'none';
      if (ok) shown++;
    });
    if (none) none.style.display = shown ? 'none' : 'block';
  }
  if (niv) niv.addEventListener('change', filter);
  filter();
})();
</script>
  <div class="sub">{{ __('يتم توزيع التلاميذ على الأقسام يدوياً من صفحة الأقسام') }}</div>
</div>
<div class="form-row">
 <div class="form-group"><label>{{ __('Statut') }}</label><select class="form-select" style="width:100%" name="statut">@foreach(['Actif','Suspendu temporairement','Retiré','Suspendu','Transféré','Abandonné','Diplômé','Exclu'] as $s)<option value="{{ $s }}" @selected(old('statut', $student->statut ?? 'Actif')==$s)>{{ __($s) }}</option>@endforeach</select></div>
 <div class="form-group"><label>{{ __('Code Massar') }}</label><input class="form-input" style="width:100%" name="code_massar" value="{{ old('code_massar', $student->code_massar ?? '') }}"></div>
</div>
<div class="form-group"><label>{{ __('Photo') }}</label><input class="form-input" style="width:100%" type="file" name="photo" accept="image/*"></div>
<div class="form-group" id="parent-field">
  <label>{{ __('Parent / Tuteur') }}</label>
  <input type="hidden" name="parent_id" id="parent_id" value="{{ old('parent_id') }}">
  <div id="parent-picked" style="display:none;align-items:center;gap:10px;padding:8px 10px;border:1px solid #16a34a;background:#f0fdf4;border-radius:8px">
    <span id="parent-picked-label" style="font-weight:600"></span>
    <button type="button" class="btn btn-sm btn-ghost" id="parent-clear">{{ __('Changer') }}</button>
  </div>
  <div id="parent-search-box" style="position:relative">
    <input class="form-input" style="width:100%" type="text" id="parent_search" autocomplete="off" placeholder="{{ __('Rechercher un parent par téléphone ou nom...') }}">
    <div id="parent-results" style="display:none;position:absolute;z-index:50;inset-inline:0;background:#fff;border:1px solid #cbd5e1;border-radius:8px;max-height:220px;overflow:auto;box-shadow:0 6px 18px rgba(0,0,0,.12)"></div>
    <div class="sub" id="parent-hint">{{ __('Si le parent est introuvable, remplissez les champs ci-dessous : il sera créé et lié automatiquement.') }}</div>
  </div>
  <div id="new-parent-box" style="margin-top:10px;padding:10px;border:1px dashed #cbd5e1;border-radius:8px">
    <div class="sub" style="margin-bottom:6px"><strong>{{ __('Nouveau parent') }}</strong></div>
    <div class="form-row">
      <div class="form-group"><label>{{ __('Nom') }}</label><input class="form-input" style="width:100%" name="new_parent[nom]" value="{{ old('new_parent.nom') }}"></div>
      <div class="form-group"><label>{{ __('Prénom') }}</label><input class="form-input" style="width:100%" name="new_parent[prenom]" value="{{ old('new_parent.prenom') }}"></div>
      <div class="form-group"><label>{{ __('Téléphone') }}</label><input class="form-input" style="width:100%" name="new_parent[telephone]" value="{{ old('new_parent.telephone') }}"></div>
    </div>
  </div>
</div>
<script>
(function(){
  const hid = document.getElementById('parent_id'), inp = document.getElementById('parent_search'), res = document.getElementById('parent-results');
  const picked = document.getElementById('parent-picked'), lbl = document.getElementById('parent-picked-label');
  const searchBox = document.getElementById('parent-search-box'), newBox = document.getElementById('new-parent-box');
  const esc = s => String(s ?? '').replace(/[&<>"']/g, c => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]));
  let t;
  function pick(p){
    hid.value = p.id;
    lbl.innerHTML = '<span dir="ltr">' + esc(p.display_id) + '</span> — ' + esc(p.nom) + ' — <span dir="ltr">' + esc(p.telephone || '') + '</span>';
    picked.style.display = 'flex'; searchBox.style.display = 'none'; newBox.style.display = 'none'; res.style.display = 'none';
    document.dispatchEvent(new CustomEvent('sigma:siblings', {detail: p.siblings || []}));
    newBox.querySelectorAll('input').forEach(i => i.value = '');
  }
  document.getElementById('parent-clear').addEventListener('click', () => {
    hid.value = ''; picked.style.display = 'none'; searchBox.style.display = 'block'; newBox.style.display = 'block'; inp.value = ''; inp.focus();
    document.dispatchEvent(new CustomEvent('sigma:siblings', {detail: []}));
  });
  inp.addEventListener('input', () => {
    clearTimeout(t);
    const q = inp.value.trim();
    if (q.length < 2) { res.style.display = 'none'; return; }
    t = setTimeout(() => {
      fetch('{{ route('parents.search') }}?q=' + encodeURIComponent(q), {headers:{'Accept':'application/json'}}).then(r => r.json()).then(list => {
        if (!list.length) { res.innerHTML = '<div style="padding:8px 10px" class="muted">{{ __('Aucun parent trouvé — remplissez les champs « Nouveau parent ».') }}</div>'; res.style.display = 'block'; return; }
        res.innerHTML = list.map((p, i) => '<div class="parent-opt" data-i="' + i + '" style="padding:8px 10px;cursor:pointer;border-bottom:1px solid #f1f5f9"><strong dir="ltr">' + esc(p.display_id) + '</strong> — ' + esc(p.nom) + ' — <span dir="ltr">' + esc(p.telephone || '') + '</span></div>').join('');
        res.style.display = 'block';
        res.querySelectorAll('.parent-opt').forEach(el => el.addEventListener('click', () => pick(list[+el.dataset.i])));
      });
    }, 250);
  });
  document.addEventListener('click', e => { if (!e.target.closest('#parent-search-box')) res.style.display = 'none'; });
  @if($oldParent)
  pick({!! json_encode(['id'=>$oldParent->id,'display_id'=>$oldParent->display_id,'nom'=>$oldParent->full_name,'telephone'=>$oldParent->telephone,'siblings'=>\App\Services\PricingRules::siblingsPayload([$oldParent->id])], JSON_UNESCAPED_UNICODE) !!});
  @endif
})();
</script>

@include('students.partials.subjects')
@include('students.partials.pricing')

<style>
#initial-payment-section { margin-top:16px;padding:16px;border:1px solid #e2e8f0;border-radius:14px;background:#fff; }
#initial-payment-section > .sec-title { font-weight:800;font-size:16px;margin-bottom:6px; }
#initial-payment-section .pay-help { color:#64748b;font-size:13px;margin-bottom:12px;line-height:1.55; }
#initial-payment-section .pay-due { padding:14px 16px;background:#f8fafc;border:1px solid #e2e8f0;border-radius:12px;margin-bottom:14px; }
#initial-payment-section .pay-due .lbl { color:#64748b;font-size:13px; }
#initial-payment-section .pay-due .big { font-size:28px;font-weight:800;color:#0f172a;direction:ltr;unicode-bidi:isolate;margin:2px 0 8px; }
#initial-payment-section .pay-split { display:flex;gap:12px;flex-wrap:wrap;margin-top:4px; }
#initial-payment-section .pay-split > div { flex:1; min-width:140px; background:#fff; border:1px solid #e2e8f0; border-radius:10px; padding:8px 10px; }
#initial-payment-section .pay-due .num { font-size:18px;font-weight:800;direction:ltr;unicode-bidi:isolate;margin-top:2px; }
#initial-payment-section .pay-due .num.due { color:#b91c1c; }
#initial-payment-section .pay-due .num.credit { color:#166534; }
#initial-payment-section .pay-due .lines { color:#475569;font-size:13px;margin-top:8px; }
#initial-payment-section .pay-choices { display:flex;gap:8px;flex-wrap:wrap; }
#initial-payment-section .pay-choice {
  flex:1; min-width:130px; text-align:center; padding:12px 8px;
  border:2px solid #e2e8f0; border-radius:12px; background:#fff;
  cursor:pointer; font-weight:800; font-size:15px; color:#334155;
}
#initial-payment-section .pay-choice[data-on="1"] { border-color:#d97706; background:#fffbeb; color:#92400e; }
#initial-payment-section .pay-extra { display:none; margin-top:14px; }
#initial-payment-section.is-cash .pay-extra { display:block; }
#initial-payment-section .pay-note { display:none; color:#166534; background:#ecfdf5; border:1px solid #86efac; padding:8px 10px; border-radius:8px; margin:0 0 10px; font-size:13px; }
#initial-payment-section.is-cash .pay-note { display:block; }
#initial-payment-section .pay-warn { color:#b45309; background:#fffbeb; border:1px solid #fde68a; padding:8px 10px; border-radius:8px; margin:0 0 10px; font-size:13px; display:none; }
#initial-payment-section .pay-remain { display:none; margin-top:6px; color:#b45309; font-weight:700; font-size:13px; }
#initial-payment-section .pay-status-badge { display:inline-block; margin-top:8px; padding:4px 10px; border-radius:999px; font-weight:800; font-size:13px; background:#f1f5f9; color:#334155; }
#initial-payment-section .pay-status-badge.is-full { background:#dcfce7; color:#166534; }
#initial-payment-section .pay-status-badge.is-part { background:#ffedd5; color:#9a3412; }
#initial-payment-section .pay-status-badge.is-none { background:#f1f5f9; color:#64748b; }
</style>
<div id="initial-payment-section">
  <div class="sec-title">{{ __('Paiement à l\'inscription') }}</div>
  <div class="pay-help">{{ __('À l\'inscription on encaisse le montant mensuel complet des matières. La facture du mois est calculée par périodes (1-5, 6-10, 11-15, 16-20, 21-25, 26-fin) ; la différence reste un crédit pour le mois suivant.') }}</div>
  <div class="pay-warn" id="pay-inactive">{{ __('Aucune facture pour l\'instant (pas de groupe, ou le groupe n\'a pas commencé). Le paiement sera tout de même enregistré comme crédit.') }}</div>
  <div class="pay-due" id="pay-due-box">
    <div class="lbl">{{ __('Montant mensuel') }}</div>
    <div class="big" id="pay-full-big">—</div>
    <div class="pay-split">
      <div>
        <div class="lbl">{{ __('À payer ce mois (périodes)') }}</div>
        <div class="num due" id="pay-due-big">—</div>
      </div>
      <div>
        <div class="lbl">{{ __('Crédit pour le mois suivant') }}</div>
        <div class="num credit" id="pay-credit-big">—</div>
      </div>
    </div>
    <div class="lines" id="pay-lines">{{ __('Cochez des matières pour voir le calcul.') }}</div>
  </div>
  <input type="hidden" name="payment_statut" id="payment_statut" value="{{ old('payment_statut', 'Soldé') }}">
  <input type="hidden" id="payment_due_value" value="0">
  <input type="hidden" id="payment_full_value" value="0">
  <div class="pay-choices" role="group" aria-label="{{ __('Statut du paiement') }}">
    <button type="button" class="pay-choice" data-val="Soldé" id="ch-full">{{ __('Paiement complet') }}</button>
    <button type="button" class="pay-choice" data-val="Non payé" id="ch-none">{{ __('Non payé') }}</button>
    <button type="button" class="pay-choice" data-val="Partiel" id="ch-part">{{ __('Partiel') }}</button>
  </div>
  <div class="pay-note">{{ __('Ce montant sera enregistré comme paiement (crédit) et appliqué aux factures.') }}</div>
  <div class="pay-extra" id="pay-extra">
    <div class="form-row">
      <div class="form-group">
        <label>{{ __('Montant payé (DH)') }} <span class="req" id="paye-req">*</span></label>
        <input class="form-input" style="width:100%" type="number" step="0.01" min="0" name="payment_paye" id="payment_paye" value="{{ old('payment_paye') }}">
        <div class="pay-remain" id="pay-remain"></div>
      </div>
      <div class="form-group">
        <label>{{ __('Mode de paiement') }}</label>
        <select class="form-select" style="width:100%" name="payment_mode" id="payment_mode">
          @foreach(['Espèces'=>'نقداً','Virement'=>'تحويل','Chèque'=>'شيك','Carte'=>'بطاقة'] as $m=>$ar)
            <option value="{{ $m }}" @selected(old('payment_mode','Espèces')===$m)>{{ __($m) }}</option>
          @endforeach
        </select>
      </div>
    </div>
  </div>
</div>

<button class="btn btn-gold" type="submit" style="margin-top:14px">{{ __('Enregistrer') }}</button>
</form>
@unless(isset($student))
<script>
(function(){
  const box = document.getElementById('initial-payment-section');
  const statut = document.getElementById('payment_statut');
  const paye = document.getElementById('payment_paye');
  const dueVal = document.getElementById('payment_due_value');
  const fullVal = document.getElementById('payment_full_value');
  const inactive = document.getElementById('pay-inactive');
  const sec = document.getElementById('student-subjects-section');
  const cls = document.getElementById('class-picker');
  const dateInp = document.querySelector('input[name=date_inscription]');
  const choices = box ? [...box.querySelectorAll('.pay-choice')] : [];
  const fmt = n => Number(n).toLocaleString('en-US', {minimumFractionDigits:2, maximumFractionDigits:2, useGrouping:false}) + ' DH';
  const L = {
    pick:@json(__('Cochez des matières pour voir le calcul.')),
    periods:@json(__('périodes')),
    remain:@json(__('Reste : :amount')),
    unpaid:@json(__('Non payé')),
    full:@json(__('Paiement complet')),
    part:@json(__('Partiel')),
  };
  let lastAutoFull = '';

  function fullAmount(){
    return parseFloat(fullVal.value || '0') || 0;
  }
  function typedAmount(){
    if (!paye || paye.value === '') return 0;
    return parseFloat(paye.value) || 0;
  }
  function updateRemain(){
    const el = document.getElementById('pay-remain');
    if (!el) return;
    if (!statut || statut.value !== 'Partiel'){
      el.style.display = 'none';
      el.textContent = '';
      return;
    }
    const full = fullAmount();
    const paid = typedAmount();
    const left = Math.max(0, Math.round((full - paid) * 100) / 100);
    el.textContent = L.remain.replace(':amount', fmt(left));
    el.style.display = 'block';
  }
  function syncPayeField(force){
    if (!paye || !statut) return;
    paye.readOnly = false;
    const amt = fullAmount();
    if (statut.value === 'Non payé'){
      paye.value = '';
      paye.required = false;
      paye.min = '0';
    } else {
      paye.required = true;
      paye.min = '0.01';
      if (force || paye.value === '' || paye.value === lastAutoFull){
        paye.value = amt ? amt.toFixed(2) : '';
        lastAutoFull = paye.value;
      }
    }
    if (box) box.classList.toggle('is-cash', statut.value !== 'Non payé');
    updateRemain();
  }
  function setChoice(val, fill){
    if (!statut) return;
    statut.value = val;
    choices.forEach(b => b.setAttribute('data-on', b.dataset.val === val ? '1' : '0'));
    syncPayeField(fill !== false);
  }
  function applyPreview(d, any){
    const dueEl = document.getElementById('pay-due-big');
    const fullEl = document.getElementById('pay-full-big');
    const creditEl = document.getElementById('pay-credit-big');
    const linesEl = document.getElementById('pay-lines');
    if (!any){
      dueEl.textContent = '—';
      fullEl.textContent = '—';
      creditEl.textContent = '—';
      linesEl.textContent = L.pick;
      dueVal.value = '0';
      fullVal.value = '0';
      if (inactive) inactive.style.display = 'none';
      syncPayeField(false);
      return;
    }
    const active = !!(d && d.active && Number(d.total) > 0);
    const due = d ? Number(d.total || 0) : 0;
    const full = d ? Number(d.full || 0) : 0;
    const credit = Math.max(0, Math.round((full - due) * 100) / 100);
    let lines = '';
    if (d && d.lines){
      d.lines.forEach(l => {
        lines += '<div>' + l.subject + ': ' + fmt(l.monthly) + ' × ' + l.periods + '/' + l.periods_month + ' ' + L.periods + ' = ' + fmt(l.amount) + '</div>';
      });
    }
    fullEl.textContent = fmt(full);
    dueEl.textContent = fmt(due);
    creditEl.textContent = fmt(credit);
    linesEl.innerHTML = lines || L.pick;
    dueVal.value = due.toFixed(2);
    fullVal.value = full.toFixed(2);
    if (inactive) inactive.style.display = active ? 'none' : 'block';
    syncPayeField(false);
  }
  let timer;
  function load(){
    const p = new URLSearchParams(); let any = false;
    if (cls){
      cls.querySelectorAll('.class-check:checked').forEach(c => p.append('class_ids[]', c.value));
    }
    if (dateInp && dateInp.value) p.append('date', dateInp.value);
    if (sec){
      sec.querySelectorAll('.subject-enroll-row').forEach(r => {
        const c = r.querySelector('.subject-check'), i = r.querySelector('.subject-prix');
        if (c && c.checked){ any = true; p.append('subjects['+c.value+']', i.value || 0); }
      });
    }
    if (!any){ applyPreview(null, false); return; }
    fetch('{{ route('students.billing_preview') }}?' + p.toString(), {headers:{'Accept':'application/json'}})
      .then(r => r.json())
      .then(d => applyPreview(d, true))
      .catch(() => applyPreview(null, any));
  }
  function q(){ clearTimeout(timer); timer = setTimeout(load, 300); }
  choices.forEach(b => b.addEventListener('click', () => setChoice(b.dataset.val)));
  if (sec){ sec.addEventListener('change', q); sec.addEventListener('input', q); }
  if (cls) cls.addEventListener('change', q);
  if (dateInp) dateInp.addEventListener('change', q);
  if (paye) paye.addEventListener('input', updateRemain);
  setChoice(statut && statut.value ? statut.value : 'Soldé', false);
  q();
})();
</script>
@endunless
@endsection
