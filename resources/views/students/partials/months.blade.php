{{-- Month cards inside the student's card (App\Services\StudentMonths). Needs $cards, $classes, $rulePrice. --}}
@php $money = fn ($v) => rtrim(rtrim(number_format((float) $v, 2, ',', '.'), '0'), ','); @endphp
@push('styles')
<link href="https://fonts.googleapis.com/css2?family=Alexandria:wght@400;500;600;700&display=swap" rel="stylesheet">
<style>
.months-block { --navy:#081f52; margin-top:28px; scroll-margin-top:76px; font-family:Alexandria, Inter, sans-serif; text-align:right; }
.months-block .btn, .months-block input, .months-block select { font-family:inherit; }
.months-block .ltr-num { font-variant-numeric:tabular-nums; }
.months-block > h2 { margin:0 0 14px; font-size:21px; font-weight:700; color:var(--navy); }
/* two cards a row, always filled: with an odd number of months the newest one takes the whole row */
.months { display:grid; gap:18px; grid-template-columns:repeat(2,minmax(0,1fr)); }
.mc:first-child:nth-last-child(odd) { grid-column:1 / -1; }
.mc { container-type:inline-size; display:flex; flex-direction:column; }
.mc { padding:0; overflow:hidden; scroll-margin-top:76px; border-radius:16px; }
.mc-head { display:flex; flex-wrap:wrap; justify-content:space-between; align-items:center; gap:14px 24px; padding:16px 22px; background:var(--navy); }
.mc h3 { margin:0; font-size:19px; font-weight:700; color:#fff; }
.months-fold { grid-template-columns:minmax(0,1fr); gap:10px; }
.months + .months-fold { margin-top:18px; }
.months-fold .mc { display:block; }
.months-fold .mc-head { cursor:pointer; list-style:none; background:#fff; flex-wrap:nowrap; }
.months-fold .mc-head::-webkit-details-marker { display:none; }
.months-fold .mc-head:hover { background:#f8fafc; }
.months-fold .mc-head:focus-visible { outline:3px solid #93c5fd; outline-offset:-3px; }
.months-fold .mc-title { flex:1; }
.months-fold .mc-sum strong { color:var(--text); } .months-fold .mc-sum div { color:#64748b; } .months-fold h3 { color:var(--navy); }
.months-fold .mc[open] .mc-head { border-bottom:1px solid var(--border); }
.mc-arrow { flex:none; width:10px; height:10px; margin:0 6px; border:solid var(--navy); border-width:0 2.5px 2.5px 0; transform:rotate(45deg); }
.mc[open] .mc-arrow { transform:rotate(-135deg); }
.mc-title { display:flex; gap:8px 10px; flex-wrap:wrap; align-items:center; }
.mc-sum { display:flex; gap:26px; }
.mc-sum div { font-size:12.5px; color:#bfd3f7; }
.mc-sum strong { display:block; margin-top:3px; font-size:18px; font-weight:700; color:#fff; white-space:nowrap; }
.mc-sum .left strong { color:var(--gold); }
.tag { display:inline-block; padding:4px 11px; border-radius:999px; font-size:12px; font-weight:600; white-space:nowrap; }
.tag-on { background:#dcfce7; color:#166534; } .tag-stop { background:#ffedd5; color:#9a3412; } .tag-off { background:#e2e8f0; color:#334155; }
.tag-due { background:#fee2e2; color:#991b1b; } .tag-part { background:#fef3c7; color:#92400e; } .tag-hand { background:#dbeafe; color:#1e40af; }
.mc-body { padding:4px 22px 20px; display:flex; flex-direction:column; flex:1; }
.ml { display:grid; grid-template-columns:minmax(130px,1fr) repeat(2,minmax(140px,1fr)) minmax(100px,.7fr) minmax(150px,1fr) 185px; gap:16px; align-items:start; padding:18px 0; border-bottom:1px solid #e8edf4; font-size:14.5px; }
.ml-name, .ml-x { align-self:center; }
.ml-name { font-size:16px; } .ml-name strong { font-weight:700; }
.ml-l { display:block; font-size:12px; color:#64748b; margin-bottom:6px; }
.ml .form-input, .ml .form-select { width:100%; min-width:0; min-height:44px; font-size:14px; border-color:#94a3b8; }
.ml .form-input:disabled { background:#f8fafc; color:var(--text); opacity:1; }
.ml small.is-on { color:#15803d; font-weight:600; } .ml small.is-stop { color:#b45309; font-weight:600; }
.ml .btn { min-height:44px; }
.ml small { display:block; margin-top:5px; font-size:12px; color:#64748b; }
.ml-a strong { font-size:17px; font-weight:700; color:var(--navy); white-space:nowrap; }
.six { display:inline-flex; gap:3px; vertical-align:middle; }
.six b { width:9px; height:9px; border-radius:3px; background:#dbe3ee; }
.six[data-six="6"] b, .six[data-six="5"] b:nth-child(-n+5), .six[data-six="4"] b:nth-child(-n+4), .six[data-six="3"] b:nth-child(-n+3), .six[data-six="2"] b:nth-child(-n+2), .six[data-six="1"] b:first-child { background:#2563eb; }
.ml-skip { display:flex; gap:8px; align-items:center; font-size:13px; cursor:pointer; min-height:44px; }
.ml-skip input { width:18px; height:18px; flex:none; } .ml-skip small { margin-top:2px; font-size:11.5px; }
.ml.is-skip .ml-name, .ml.is-skip .ml-f { opacity:.55; } .ml.is-skip .six b { background:#dbe3ee !important; }
.months-block [hidden] { display:none !important; }
.mc-none { color:#64748b; padding:18px 0 4px; margin:0; }
.mc-note, .mc-pre { margin:16px 0 0; padding:14px 16px; border-radius:12px; font-size:14px; line-height:1.9; }
.mc-note { background:#fef9e7; color:#713f12; }
.mc-pre { background:#eff6ff; color:#1e3a8a; } .mc-pre div:first-child { font-size:16px; font-weight:700; }
.mc-pre.err { background:#fee2e2; color:#991b1b; }
.mc-act { display:flex; gap:10px; flex-wrap:wrap; margin-top:auto; padding-top:18px; align-items:center; }
.mc-act .btn { min-height:46px; padding-inline:20px; font-size:14px; }
.mc-total { display:flex; gap:10px; align-items:center; min-height:46px; padding:0 18px; border-radius:10px; background:#eef3fb; color:var(--navy); font-size:14px; }
.mc-total strong { font-size:18px; font-weight:700; white-space:nowrap; }
.mc-act form { margin:0; margin-inline-start:auto; }
@container (max-width:820px) {
 .ml { grid-template-columns:repeat(2,minmax(0,1fr)); gap:14px 16px; }
 .ml-name { grid-column:1; } .ml-x { grid-column:2; grid-row:1; justify-self:end; }
 .ml-name:has(select) { grid-column:1 / -1; } .ml-name:has(select) ~ .ml-x { grid-column:1 / -1; grid-row:auto; }
 .ml-skip { min-height:32px; font-size:12.5px; }
}
@container (max-width:640px) { .mc-sum { width:100%; justify-content:space-between; gap:10px; } }
@container (max-width:480px) {
 .mc-head, .mc-body { padding-inline:16px; }
 .mc-sum strong { font-size:16px; }
 .months-fold .mc-head { flex-wrap:wrap; } .months-fold .mc-sum { order:3; }
 .mc-total { flex:1 1 100%; justify-content:space-between; }
 .mc-act .btn, .mc-act form { flex:1 1 100%; justify-content:center; } .mc-act form .btn { width:100%; }
}
@media (max-width:1100px) { .months { grid-template-columns:minmax(0,1fr); } }
</style>
@endpush
<div dir="rtl" id="months" class="months-block">
<h2>حساب الشهور</h2>
@php
  // nothing left to pay and nothing to compute again: the month is folded under an arrow, below the others
  [$settled, $unsettled] = collect($cards)->partition(fn ($c) => $c['due'] - $c['paid'] <= 0.004 && abs($c['total'] - $c['due']) <= 0.05);
@endphp
@foreach(['months' => $unsettled, 'months months-fold' => $settled] as $group => $list)
@continue($list->isEmpty())
<div class="{{ $group }}">
@foreach($list as $p => $c)
@php $rest = max(0, $c['due'] - $c['paid']); $open = $c['open']; $fold = $list === $settled; @endphp
<{{ $fold ? 'details' : 'section' }} class="card mc" id="m-{{ $p }}" data-card data-url="{{ route('students.months.store', [$student, $p]) }}" data-first="{{ $p }}-01" data-last="{{ \Carbon\Carbon::parse($p.'-01')->endOfMonth()->toDateString() }}">
 <{{ $fold ? 'summary' : 'div' }} class="mc-head">
  <div class="mc-title">
   <h3>{{ $c['label'] }}</h3>
   @if(!$c['invoice'])<span class="tag tag-off">بلا فاتورة</span>
   @elseif($rest <= 0)<span class="tag tag-on">خلص كلشي</span>
   @elseif($c['paid'] > 0)<span class="tag tag-part">خلص شوية</span>
   @else<span class="tag tag-due">ما خلصش</span>@endif
   @if($c['edit'])<span class="tag tag-hand">معدل بيدك</span>@endif
  </div>
  <div class="mc-sum">
   <div>المستحق<strong><span class="ltr-num">{{ $money($c['due']) }}</span> درهم</strong></div>
   <div>خلص<strong><span class="ltr-num">{{ $money($c['paid']) }}</span> درهم</strong></div>
   <div @class(['left' => $rest > 0])>باقي عليه<strong><span class="ltr-num">{{ $money($rest) }}</span> درهم</strong></div>
  </div>
  @if($fold)<span class="mc-arrow" aria-hidden="true"></span>@endif
 </{{ $fold ? 'summary' : 'div' }}>
 <div class="mc-body">
  <div data-lines>
  @foreach($c['lines'] as $l)@include('students.partials.month-line')@endforeach
  </div>
  @if(!$c['lines'])<p class="mc-none" data-none>ما كاين حتى مادة فهاد الشهر.</p>@endif
  @if(abs($c['total'] - $c['due']) > 0.05)
  <p class="mc-note">@if($c['invoice'])الفاتورة فيها <span class="ltr-num">{{ $money($c['due']) }}</span> درهم، والمواد كيعطيو <span class="ltr-num">{{ $money($c['total']) }}</span> درهم.@else المواد كيعطيو <span class="ltr-num">{{ $money($c['total']) }}</span> درهم، والفاتورة باقي ما خرجاتش.@endif @if($open)كليكي على «إعادة الحساب» باش تولي الفاتورة بهاد المبلغ.@endif</p>
  @endif
  <div class="mc-pre" data-preview role="status" aria-live="polite" hidden></div>
  @if($open)
  <div class="mc-act">
   <button class="btn btn-gold" type="button" data-save>إعادة الحساب</button>
   <button class="btn btn-outline" type="button" data-add>+ زيد مادة</button>
   <div class="mc-total">المجموع <strong><span class="ltr-num" data-total>{{ $money($c['total']) }}</span> درهم</strong></div>
   <button class="btn btn-ghost" type="button" data-cancel hidden>خليه كيفما هو</button>
   @if($c['edit'])
   <form method="POST" action="{{ route('students.months.reset', [$student, $p]) }}" onsubmit="return confirm('نرجعو هاد الشهر كيفما كان قبل التعديل؟')">@csrf
    <button class="btn btn-ghost" type="submit">رجعو كيفما كان: <span class="ltr-num">{{ $money($c["before"]) }}</span> درهم</button></form>
   @endif
  </div>
  @else<p class="mc-none">هاد الشهر باقي ما بداش. كيتحل للتعديل ملي يبدا.</p>@endif
 </div>
</{{ $fold ? 'details' : 'section' }}>
@endforeach
</div>
@endforeach
<template id="line-template">@include('students.partials.month-line', ['l' => null, 'open' => true])</template>
</div>
@push('scripts')
<script>
(function(){
  const token = @json(csrf_token()), today = @json(today()->toDateString());
  const fmt = v => new Intl.NumberFormat('de-DE', {maximumFractionDigits: 2}).format(v);
  const months = @json(\App\Services\MonthlyReport::MONTHS);
  const inWords = v => { const [y, m, d] = v.split('-'); return v ? Number(d) + ' ' + months[m - 1] + ' ' + y : ''; };
  // a folded month that was just saved or put back stays open after the reload
  const here = location.hash.startsWith('#m-') && document.getElementById(location.hash.slice(1));
  if (here) { here.open = true; here.scrollIntoView(); }
  document.querySelectorAll('[data-card]').forEach(card => {
    const add = card.querySelector('[data-add]'), save = card.querySelector('[data-save]'); if (!save) return;
    const box = card.querySelector('[data-preview]'), list = card.querySelector('[data-lines]');
    const f = (row, n) => row.querySelector('[data-f="' + n + '"]');
    const rows = () => [...list.querySelectorAll('[data-line]')];
    const first = JSON.stringify(read());
    let timer, turn = 0, touched = false;
    const say = row => row.querySelectorAll('[data-say]').forEach(e => {
      const v = f(row, e.dataset.say).value, end = e.dataset.say === 'stop_on';
      e.textContent = inWords(v) || e.dataset.empty || '';
      e.classList.toggle('is-on', end && !v); e.classList.toggle('is-stop', end && !!v);
    });
    rows().forEach(say);
    const cancel = card.querySelector('[data-cancel]');
    cancel.addEventListener('click', () => { location.hash = card.id; location.reload(); });
    function read(){
      return rows().map(r => ({
        subject_id: r.dataset.subject || null, class_id: f(r, 'class_id')?.value || null,
        start_on: f(r, 'start_on').value || null, stop_on: f(r, 'stop_on').value || null,
        prix: f(r, 'prix').value, skip: !!f(r, 'skip')?.checked,
      }));
    }
    function show(texts, error){
      box.replaceChildren(...texts.map(t => { const d = document.createElement('div'); d.textContent = t; return d; }));
      box.classList.toggle('err', !!error); box.hidden = !texts.length;
    }
    async function send(url){
      const r = await fetch(url, {method: 'POST', headers: {'Accept': 'application/json', 'Content-Type': 'application/json', 'X-CSRF-TOKEN': token}, body: JSON.stringify({lines: read()})});
      const j = await r.json().catch(() => ({}));
      if (!r.ok) throw new Error(Object.values(j.errors || {}).flat()[0] || 'وقع مشكل. عاود حل الصفحة وجرب.');
      return j;
    }
    // date boxes being typed or a subject not chosen yet: wait
    const ready = () => rows().every(r => (r.dataset.subject || f(r, 'class_id').value) && f(r, 'prix').value !== '' && ['start_on', 'stop_on'].every(n => !f(r, n).validity.badInput));
    async function preview(){
      const mine = ++turn;
      const same = JSON.stringify(read()) === first;
      if ((same && !touched) || !ready()) return show([]);
      touched = true;
      try {
        const j = await send(card.dataset.url + '/preview'); if (mine !== turn) return;
        j.lines.forEach(l => {
          const row = rows().find(r => (r.dataset.subject || f(r, 'class_id')?.selectedOptions[0]?.dataset.subject) == l.subject_id); if (!row) return;
          row.querySelector('[data-amount]').textContent = fmt(l.amount);
          row.querySelector('[data-periods]').textContent = l.periods === 6 ? 'الشهر كامل' : l.periods + ' من 6 فترات';
          row.querySelector('[data-six]').dataset.six = l.periods;
        });
        card.querySelector('[data-total]').textContent = fmt(j.months[0].after);
        if (same) return show([]);
        const out = j.months.map(m => m.label + ': ' + (m.before === m.after ? 'كيبقى ' + fmt(m.after) + ' درهم، غير المواد اللي تبدلو' : 'من ' + fmt(m.before) + ' درهم لـ ' + fmt(m.after) + ' درهم'));
        if (j.ended.length) out.push('كتوقف من بعد هاد الشهر: ' + j.ended.join('، '));
        if (j.begun.length) out.push('كتزاد للتلميذ وكتكمل فالشهور الجاية: ' + j.begun.join('، '));
        show(out);
      } catch (e) { if (mine === turn) show([e.message], true); }
    }
    card.addEventListener('input', e => {
      const row = e.target.closest('[data-line]'); if (!row) return;
      if (e.target.dataset.f === 'skip') row.classList.toggle('is-skip', e.target.checked);
      if (e.target.dataset.f === 'class_id') {
        const o = e.target.selectedOptions[0], begin = card.dataset.last < today ? card.dataset.first : today;
        f(row, 'prix').value = o.dataset.prix || '';
        f(row, 'start_on').value = o.dataset.start && o.dataset.start > begin && o.dataset.start <= card.dataset.last ? o.dataset.start : begin;
      }
      cancel.hidden = false; say(row); clearTimeout(timer); timer = setTimeout(preview, 350);
    });
    add.addEventListener('click', () => {
      cancel.hidden = false;
      const row = document.getElementById('line-template').content.firstElementChild.cloneNode(true);
      const have = rows().map(r => r.dataset.subject);
      f(row, 'class_id').querySelectorAll('option[data-subject]').forEach(o => { if (have.includes(o.dataset.subject)) o.remove(); });
      row.querySelector('[data-remove]').addEventListener('click', () => { row.remove(); preview(); });
      card.querySelector('[data-none]')?.remove();
      list.append(row); f(row, 'class_id').focus();
    });
    save.addEventListener('click', async () => {
      if (!ready()) return show(['كمل المادة، الثمن والتاريخ هو الأول.'], true);
      clearTimeout(timer); turn++; save.disabled = true; save.textContent = 'كيتحسب...';
      try { await send(card.dataset.url); location.hash = card.id; location.reload(); }
      catch (e) { show([e.message], true); save.disabled = false; save.textContent = 'إعادة الحساب'; }
    });
  });
})();
</script>
@endpush
