@extends('layouts.app')
@section('title', 'حساب الشهور')
@php $money = fn ($v) => rtrim(rtrim(number_format((float) $v, 2, ',', '.'), '0'), ','); @endphp
@push('styles')
<style>
.months { display:grid; gap:18px; max-width:1080px; }
.mc { padding:0; overflow:hidden; scroll-margin-top:76px; }
.mc.is-edited { border-color:var(--gold); }
.mc-head { display:flex; justify-content:space-between; align-items:center; gap:12px; flex-wrap:wrap; padding:14px 18px; background:#f8fafc; border-bottom:1px solid var(--border); }
.mc-head h2 { margin:0; font-size:19px; display:flex; gap:8px; align-items:center; flex-wrap:wrap; }
.mc-sum { display:flex; gap:22px; }
.mc-sum div { font-size:12.5px; color:var(--muted); }
.mc-sum strong { display:block; font-size:18px; color:var(--text); }
.mc-sum .left strong { color:#991b1b; }
.mc-body { padding:4px 18px 16px; }
.ml { display:grid; grid-template-columns:minmax(130px,1.3fr) 150px 150px 100px 110px 160px; gap:12px; align-items:center; padding:12px 0; border-bottom:1px solid #f1f5f9; }
.ml-name { font-size:15px; }
.ml .form-input, .ml .form-select { width:100%; min-height:40px; }
.ml .form-input:disabled { background:#f8fafc; color:var(--text); opacity:1; }
.ml-l { display:block; font-size:12px; color:var(--muted); margin-bottom:4px; font-weight:500; }
.ml-a small { display:block; color:var(--muted); font-size:12px; }
.ml-skip { display:flex; gap:6px; align-items:center; font-size:12.5px; cursor:pointer; min-height:40px; }
.ml.is-skip .ml-name, .ml.is-skip .ml-a strong { color:var(--muted); text-decoration:line-through; }
.mc-none { color:var(--muted); padding:14px 0 6px; margin:0; }
.mc-note { margin:12px 0 0; padding:10px 12px; border-radius:10px; font-size:13.5px; line-height:1.8; background:#fef9e7; color:#713f12; }
.mc-pre { margin:12px 0 0; padding:10px 14px; border-radius:10px; background:#eff6ff; color:#1e3a8a; line-height:1.9; font-size:14px; }
.mc-pre.err { background:#fee2e2; color:#991b1b; }
.mc-act { display:flex; gap:10px; flex-wrap:wrap; margin-top:14px; align-items:center; }
.mc-act .btn { min-height:42px; }
.mc-act form { margin:0; margin-inline-start:auto; }
@media (max-width:900px) {
 .ml { grid-template-columns:repeat(2,minmax(0,1fr)); gap:10px 12px; }
 .ml .form-input { min-width:0; padding-inline:8px; }
 .ml-name, .ml-x { grid-column:1 / -1; }
 .mc-head, .mc-body { padding-inline:14px; }
 .mc-act form { margin-inline-start:0; }
}
</style>
@endpush
@section('content')
<div dir="rtl">
<div class="page-head">
 <div><h1>حساب الشهور: {{ $student->full_name }}</h1><div class="sub">بدل التاريخ ولا زيد مادة، ومن بعد كليكي على «إعادة الحساب». التعديل ديالك هو اللي كيبقى معتمد.</div></div>
 <div class="actions"><a class="btn btn-ghost" href="{{ route('students.show', $student) }}">{{ __('Fiche') }}</a><a class="btn btn-ghost" href="{{ route('students.edit', $student) }}">{{ __('Modifier') }}</a><a class="btn btn-ghost" href="{{ route('students.index') }}">{{ __('Retour') }}</a></div>
</div>
@if($credit > 0)<div class="alert alert-success">عندو رصيد زايد: <span class="ltr-num">{{ $money($credit) }}</span> درهم. كيتنقص من الفواتير الجاية.</div>@endif
<div class="months">
@foreach($cards as $p => $c)
@php $rest = max(0, $c['due'] - $c['paid']); $open = $c['open']; @endphp
<section class="card mc @if($c['edit']) is-edited @endif" id="m-{{ $p }}" data-card data-url="{{ route('students.months.store', [$student, $p]) }}" data-first="{{ $p }}-01" data-last="{{ \Carbon\Carbon::parse($p.'-01')->endOfMonth()->toDateString() }}">
 <div class="mc-head">
  <h2>{{ $c['label'] }}
   @if(!$c['invoice'])<span class="badge badge-gray">بلا فاتورة</span>
   @elseif($rest <= 0)<span class="badge badge-green">مخلصة</span>
   @elseif($c['paid'] > 0)<span class="badge badge-amber">مخلصة شوية</span>
   @else<span class="badge badge-red">ما مخلصاش</span>@endif
   @if($c['edit'])<span class="badge badge-blue">معدل بيدك</span>@endif
  </h2>
  <div class="mc-sum">
   <div>المستحق<strong><span class="ltr-num">{{ $money($c['due']) }}</span> درهم</strong></div>
   <div>المؤدى<strong><span class="ltr-num">{{ $money($c['paid']) }}</span> درهم</strong></div>
   <div @class(['left' => $rest > 0])>الباقي<strong><span class="ltr-num">{{ $money($rest) }}</span> درهم</strong></div>
  </div>
 </div>
 <div class="mc-body">
  <div data-lines>
  @foreach($c['lines'] as $l)@include('students.partials.month-line')@endforeach
  </div>
  @if(!$c['lines'])<p class="mc-none" data-none>ما كاين حتى مادة فهاد الشهر.</p>@endif
  @if(abs($c['total'] - $c['due']) > 0.004)
  <p class="mc-note">@if($c['invoice'])الفاتورة فيها <span class="ltr-num">{{ $money($c['due']) }}</span> درهم، والمواد كيعطيو <span class="ltr-num">{{ $money($c['total']) }}</span> درهم.@else المواد كيعطيو <span class="ltr-num">{{ $money($c['total']) }}</span> درهم، والفاتورة باقي ما خرجاتش.@endif كليكي على «إعادة الحساب» باش تولي الفاتورة بهاد المبلغ.</p>
  @endif
  <div class="mc-pre" data-preview role="status" aria-live="polite" hidden></div>
  @if($open)
  <div class="mc-act">
   <button class="btn btn-gold" type="button" data-save>إعادة الحساب</button>
   <button class="btn btn-outline" type="button" data-add>+ زيد مادة</button>
   @if($c['edit'])
   <form method="POST" action="{{ route('students.months.reset', [$student, $p]) }}" onsubmit="return confirm('نرجعو هاد الشهر كيفما كان قبل التعديل؟')">@csrf
    <button class="btn btn-ghost" type="submit">رجعو كيفما كان: <span class="ltr-num">{{ $money($c["before"]) }}</span> درهم</button></form>
   @endif
  </div>
  @else<p class="mc-none">هاد الشهر باقي ما بداش. كيتحل للتعديل ملي يبدا.</p>@endif
 </div>
</section>
@endforeach
</div>
<template id="line-template">@include('students.partials.month-line', ['l' => null, 'open' => true])</template>
</div>
@endsection
@push('scripts')
<script>
(function(){
  const token = @json(csrf_token()), today = @json(today()->toDateString());
  const fmt = v => new Intl.NumberFormat('de-DE', {maximumFractionDigits: 2}).format(v);
  document.querySelectorAll('[data-card]').forEach(card => {
    const add = card.querySelector('[data-add]'), save = card.querySelector('[data-save]'); if (!save) return;
    const box = card.querySelector('[data-preview]'), list = card.querySelector('[data-lines]');
    const f = (row, n) => row.querySelector('[data-f="' + n + '"]');
    const rows = () => [...list.querySelectorAll('[data-line]')];
    const first = JSON.stringify(read());
    let timer, turn = 0;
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
      if (JSON.stringify(read()) === first || !ready()) return show([]);
      try {
        const j = await send(card.dataset.url + '/preview'); if (mine !== turn) return;
        j.lines.forEach(l => {
          const row = rows().find(r => (r.dataset.subject || f(r, 'class_id')?.selectedOptions[0]?.dataset.subject) == l.subject_id); if (!row) return;
          row.querySelector('[data-amount]').textContent = fmt(l.amount);
          row.querySelector('[data-periods]').textContent = l.periods + ' من 6 فترات';
        });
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
      clearTimeout(timer); timer = setTimeout(preview, 350);
    });
    add.addEventListener('click', () => {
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
