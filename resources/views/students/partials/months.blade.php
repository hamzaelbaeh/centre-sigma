{{-- Month cards inside the student's card (App\Services\StudentMonths). Needs $cards, $classes, $rulePrice. --}}
@php $money = fn ($v) => rtrim(rtrim(number_format((float) $v, 2, ',', '.'), '0'), ','); @endphp
@include('students.partials.months-style')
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
        if (j.credit.before !== j.credit.after) out.push('الرصيد الزايد: من ' + fmt(j.credit.before) + ' درهم لـ ' + fmt(j.credit.after) + ' درهم');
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
