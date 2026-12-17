{{-- Price rule hint for the student form (create: fills the prices; edit: shows them with an apply button). --}}
  @php
    $pricingEdit = isset($student) && $student->exists;
    $pricingSiblings = $pricingEdit ? \App\Services\PricingRules::siblingsPayload($student->parents->pluck('id')->all(), $student->id) : [];
  @endphp
  <div id="pricing-note" dir="rtl" style="display:none;margin-top:10px;padding:10px 12px;border-radius:10px;background:#eff6ff;border:1px solid #bfdbfe;color:#1e3a8a;font-size:13px;line-height:1.7"></div>
  <script type="application/json" id="pricing-data">{!! json_encode(['rules' => \App\Services\PricingRules::RULES, 'familyFrom' => \App\Services\PricingRules::FAMILY_NOTE_FROM, 'edit' => $pricingEdit, 'siblings' => $pricingSiblings], JSON_UNESCAPED_UNICODE) !!}</script>
<script>
(function(){
  const section = document.getElementById('student-subjects-section');
  if (!section) return;
  section.appendChild(document.getElementById('pricing-note'));
  section.addEventListener('input', e => { if (e.target.classList.contains('subject-prix') && e.isTrusted) e.target.dataset.manual = '1'; });

  // Price rule (owner, 2026-12): primary 150 for one subject, 100 each from two subjects or with a brother/sister;
  // collège 150 / 130. A new registration gets the rule price; an edit only shows it with an "apply" button.
  const data = JSON.parse(document.getElementById('pricing-data').textContent);
  const note = document.getElementById('pricing-note');
  const niv = document.querySelector('select[name=niveau_scolaire]');
  let siblings = data.siblings || [];
  const esc = s => String(s ?? '').replace(/[&<>"']/g, c => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]));
  function group(n){ n = String(n || '').toLowerCase(); return n.includes('primaire') ? 'primaire' : ((n.includes('collège') || n.includes('college')) ? 'college' : null); }
  function checkedRows(){ return [...section.querySelectorAll('.subject-enroll-row')].filter(r => r.querySelector('.subject-check')?.checked); }
  function rulePrice(){
    const g = group(niv && niv.value); if (!g) return null;
    const r = data.rules[g], n = checkedRows().length;
    return (n >= 2 || siblings.length) ? r.multi : r.single;
  }
  function setPrices(p){ checkedRows().forEach(r => { const i = r.querySelector('.subject-prix'); i.value = p; delete i.dataset.manual; }); section.dispatchEvent(new Event('change')); }
  function render(auto){
    const p = rulePrice(), n = checkedRows().length, lines = [];
    if (p !== null && n){
      const g = group(niv.value) === 'primaire' ? 'الابتدائي' : 'الإعدادي';
      const why = siblings.length ? 'عندو خو ولا أخت فالمركز' : (n >= 2 ? n + ' مواد' : 'مادة وحدة');
      lines.push('الثمن حسب القاعدة (' + g + '، ' + why + '): <b>' + p + ' درهم</b> للمادة.');
      if (auto && !data.edit) checkedRows().forEach(r => { const i = r.querySelector('.subject-prix'); if (!i.dataset.manual) i.value = p; });
      if (data.edit && checkedRows().some(r => parseFloat(r.querySelector('.subject-prix').value) !== p)) {
        lines.push('<button type="button" class="btn btn-sm btn-outline" id="pricing-apply">طبّق ' + p + ' درهم على المواد</button>');
      }
    }
    if (siblings.length){
      lines.push('هاد ولي الأمر عندو فالمركز: ' + siblings.map(s => esc(s.nom) + ' (' + s.subjects + ' مواد)').join('، ') + '.');
    }
    const fam = n + siblings.reduce((a, s) => a + (s.subjects || 0), 0);
    if (siblings.length && fam >= data.familyFrom){
      lines.push('<b style="color:#b45309">العائلة فيها ' + fam + ' مواد: حدّد التخفيض ديالها بيدك فالثمن.</b>');
    }
    note.innerHTML = lines.join('<br>'); note.style.display = lines.length ? 'block' : 'none';
    const btn = document.getElementById('pricing-apply'); if (btn) btn.onclick = () => { setPrices(p); render(false); };
    section.dispatchEvent(new Event('change'));
  }
  section.addEventListener('change', e => { if (e.target.classList.contains('subject-check')) render(true); });
  section.addEventListener('input', e => { if (e.target.classList.contains('subject-prix')) render(false); });
  if (niv) niv.addEventListener('change', () => render(true));
  document.addEventListener('sigma:siblings', e => { siblings = e.detail || []; render(true); });
  render(!data.edit);
  new MutationObserver(() => render(true)).observe(section.querySelector('#enrolled-subjects') || section, {childList: true});
})();
</script>
