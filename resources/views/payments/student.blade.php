@extends('layouts.app')
@section('title', 'الحساب ديال '.$student->full_name)
@section('content')
@php
  $money = fn ($v) => rtrim(rtrim(number_format((float) $v, 2, ',', '.'), '0'), ',');
  $label = fn ($p) => $p ? \App\Services\MonthlyReport::monthLabel($p) : 'بلا شهر';
  $admin = auth()->user()->isAdmin(); $stopped = !in_array($student->statut, ['Actif', \App\Services\SessionBilling::SUSPENDED], true);
@endphp
@include('students.partials.months-style')
@push('styles')
<style>
.ac { --navy:#081f52; font-family:Alexandria, Inter, sans-serif; text-align:right; scroll-margin-top:76px; }
.ac .btn, .ac input, .ac select { font-family:inherit; }
.ac-top { background:var(--navy); color:#fff; border-radius:16px; padding:18px 22px; display:flex; flex-wrap:wrap; gap:14px 34px; align-items:center; }
.ac-top h1 { margin:0; font-size:22px; color:#fff; } .ac-top .who { margin-inline-end:auto; } .ac-top small { display:block; color:#bfd3f7; font-size:13px; margin-top:5px; }
.ac-n { font-size:13px; color:#bfd3f7; } .ac-n strong { display:block; margin-top:3px; font-size:21px; color:#fff; white-space:nowrap; } .ac-n.due strong { color:var(--gold); } .ac-n.plus strong { color:#86efac; }
.ac-grid { display:grid; gap:18px; margin-top:18px; grid-template-columns:repeat(2,minmax(0,1fr)); align-items:start; }
.ac .card h2 { margin:0 0 4px; font-size:18px; color:var(--navy); } .ac .help { margin:0; font-size:13.5px; line-height:1.9; color:#475569; }
.pf { display:grid; gap:12px 14px; grid-template-columns:repeat(auto-fit,minmax(150px,1fr)); align-items:end; margin:14px 0 0; }
.pf .form-input, .pf .form-select { width:100%; min-height:44px; border-color:#94a3b8; font-size:15px; } .pf .btn, .ac .big { min-height:44px; justify-content:center; }
.pf-n { grid-column:1 / -1; margin:0; font-size:13px; color:#475569; }
.ln { border-top:1px solid #e8edf4; } .ln summary { list-style:none; cursor:pointer; display:flex; flex-wrap:wrap; gap:6px 18px; align-items:center; padding:12px 0; font-size:14.5px; min-height:44px; }
.ln summary::-webkit-details-marker { display:none; } .ln summary:focus-visible, .ac summary:focus-visible { outline:3px solid #93c5fd; outline-offset:2px; }
.ln b { min-width:110px; color:var(--navy); font-size:16px; } .ln .go { margin-inline-start:auto; color:#1d4ed8; font-weight:600; font-size:13.5px; } .ln .pf { margin:0 0 16px; }
.inv-m { display:flex; flex-wrap:wrap; gap:6px 16px; margin:10px 0; } .inv-m label { display:flex; gap:8px; align-items:center; min-height:44px; cursor:pointer; font-size:14.5px; } .inv-m input { width:18px; height:18px; }
.inv-b { display:flex; flex-wrap:wrap; gap:10px; margin-bottom:14px; }
#inv { display:block; width:100%; max-width:430px; height:auto; border:1px solid #dbe3ee; border-radius:12px; margin:auto; }
.stop label.ck { display:flex; gap:10px; align-items:center; min-height:44px; cursor:pointer; margin:8px 0; } .stop .ck input { width:18px; height:18px; flex:none; } .ac .red { color:#b91c1c; border-color:#b91c1c; }
@media (max-width:900px) { .ac-grid { grid-template-columns:minmax(0,1fr); } }
</style>
@endpush
<div class="ac" dir="rtl" id="s-{{ $student->id }}">
<p style="margin:0 0 12px"><a href="{{ route('payments.index') }}">رجوع لخلاص التلاميذ</a></p>
<header class="ac-top">
 <div class="who"><h1>{{ $student->full_name }}</h1><small>{{ $student->schoolClasses->pluck('nom')->join('، ') }}@if($stopped) · موقف(ة)@endif · <a style="color:#fff" href="{{ route('students.show', $student) }}">البطاقة</a></small></div>
 <div class="ac-n due">باقي عليه<strong><span class="ltr-num">{{ $money($rest) }}</span> درهم</strong></div>
 <div class="ac-n plus">رصيد زايد<strong><span class="ltr-num">{{ $money($credit) }}</span> درهم</strong></div>
</header>

<div class="ac-grid">
<section class="card">
 <h2>سجل خلاص</h2>
 @if($rest > 0)
 <form method="POST" action="{{ route('payments.encaisser_tout', $student) }}" class="pf" data-pay>@csrf
  <input type="hidden" name="liste" value="1"><input type="hidden" name="reste" value="{{ $rest }}">
  <label style="grid-column:1 / -1"><span class="ml-l">شنو كيخلص</span><select class="form-select" data-what autocomplete="off">
   <option data-url="{{ route('payments.encaisser_tout', $student) }}" data-rest="{{ $rest }}">كلشي، القديم هو الأول ({{ $money($rest) }} درهم)</option>
   @foreach($open as $p)<option data-url="{{ route('payments.encaisser', $p) }}" data-rest="{{ $p->restant }}">{{ $label($p->periode) }} ({{ $money($p->restant) }} درهم)</option>@endforeach
  </select></label>
  <label><span class="ml-l">المبلغ (درهم)</span><input class="form-input" type="number" step="0.01" min="0.01" max="{{ $rest }}" inputmode="decimal" name="montant" value="{{ $rest }}" autocomplete="off" required></label>
  <label><span class="ml-l">تاريخ الخلاص</span><input class="form-input" type="date" name="date" value="{{ today()->toDateString() }}" autocomplete="off" required></label>
  <label><span class="ml-l">كيفاش خلص</span><select class="form-select" name="mode">@foreach(['Espèces', 'Virement', 'Chèque', 'Carte'] as $m)<option value="{{ $m }}">{{ __($m, [], 'ar') }}</option>@endforeach</select></label>
  @include('payments.partials.receiver')
  <button class="btn btn-gold" type="submit">سجل الخلاص</button>
 </form>
 @if($admin && $credit > 0.004)
 <form method="POST" action="{{ route('students.credit.rebalance', $student) }}" style="margin-top:14px" onsubmit="return confirm('نخلصو الشهور من الرصيد الزايد، القديم هو الأول؟')">@csrf
  <button class="btn btn-outline big" type="submit">خلص الشهور من الرصيد الزايد</button></form>
 @endif
 @else<p class="help">ما باقي عليه والو. إلا عطاو فلوس للشهر الجاي، سجلها كتسبيق.</p>@endif
</section>
<section class="card" id="credit">
 <h2>التسبيق والرصيد الزايد</h2>
 <p class="help">الرصيد كينقص بوحدو من الفاتورة الجاية.</p>
 <form method="POST" action="{{ route('students.advance', $student) }}" class="pf" data-pay>@csrf
  <label><span class="ml-l">تسبيق جديد (درهم)</span><input class="form-input" type="number" step="0.01" min="0.01" inputmode="decimal" name="montant" autocomplete="off" required></label>
  <label><span class="ml-l">التاريخ</span><input class="form-input" type="date" name="date" value="{{ today()->toDateString() }}" autocomplete="off" required></label>
  <label><span class="ml-l">كيفاش خلص</span><select class="form-select" name="mode">@foreach(['Espèces', 'Virement', 'Chèque', 'Carte'] as $m)<option value="{{ $m }}">{{ __($m, [], 'ar') }}</option>@endforeach</select></label>
  @include('payments.partials.receiver')
  <button class="btn btn-gold" type="submit">زيد التسبيق</button>
 </form>
</section>
</div>

@include('students.partials.months')

<div class="ac-grid">
<section class="card" id="lines">
 <h2>الفلوس اللي تقبضات</h2>
 <p class="help">@if($admin)كليكي على سطر إلا كان المبلغ غالط، ولا تسجل على شخص آخر.@else إلا كان شي سطر غالط، قولها للإدارة.@endif</p>
 @forelse($lines as $l)
 @php $t = $l['t']; $can = $admin && $l['fixable']; @endphp
 <{{ $can ? 'details' : 'div' }} class="ln"><summary><b><span class="ltr-num">{{ $money($l['montant']) }}</span> درهم</b><span class="ltr-num">{{ $t->date->format('d/m/Y') }}</span><span>{{ $l['user']?->name ?? 'ما معروفش شكون قبض' }}</span><span>{{ $t->payment->type === 'Mensualité' ? $label($t->payment->periode) : 'تسبيق' }}</span>@if($l['fixed'])<span class="tag tag-hand">مصلح</span>@endif @if($can)<span class="go">صلح</span>@endif</summary>
 @if($can)
 <form method="POST" action="{{ route('payments.lines.fix', $t) }}" class="pf" data-pay>@csrf
  <label><span class="ml-l">المبلغ الصحيح (درهم)</span><input class="form-input" type="number" step="0.01" min="0" inputmode="decimal" name="montant" value="{{ $l['montant'] }}" autocomplete="off" required></label>
  @include('payments.partials.receiver', ['keep' => $l['user']?->name ?? 'ما معروفش'])
  <label><span class="ml-l">السبب</span><input class="form-input" name="raison" maxlength="120" autocomplete="off" required></label>
  <button class="btn btn-gold" type="submit">صلح</button>
 </form>
 @endif
 </{{ $can ? 'details' : 'div' }}>
 @empty<p class="help">باقي ما تقبض والو.</p>@endforelse
</section>
<section class="card" id="invoice">
 <h2>تصويرة الفاتورة للواتساب</h2>
 @if($invoice['months'])
 <p class="help">اختار الشهور اللي بغيتي يبانو.</p>
 @php $anyOpen = collect($invoice['months'])->contains('open', true); @endphp
 <div class="inv-m">@foreach($invoice['months'] as $i => $m)<label><input type="checkbox" data-month="{{ $i }}" autocomplete="off" @checked($m['open'] || !$anyOpen)> {{ $m['label'] }}</label>@endforeach</div>
 <div class="inv-b">
  <button class="btn btn-gold big" type="button" data-inv="copy">نسخ التصويرة</button>
  <button class="btn btn-outline big" type="button" data-inv="save">نزلها</button>
  <button class="btn btn-outline big" type="button" data-inv="share" hidden>صيفطها</button>
  @if($waLink)<a class="btn btn-outline big" href="{{ $waLink }}" target="_blank" rel="noopener">حل واتساب ولي الأمر</a>@endif
 </div>
 <p class="help" data-inv-say role="status" aria-live="polite"></p>
 <canvas id="inv" width="1080" height="1200" role="img" aria-label="فاتورة {{ $student->full_name }}"></canvas>
 @else<p class="help">ما عندو حتى فاتورة دبا.</p>@endif
</section>
</div>

<section class="card stop" id="stop" style="margin-top:18px">
 <h2>وقف التلميذ(ة)</h2>
 @if($stopped)<p class="help">هاد التلميذ(ة) ديجا موقف(ة)@if($student->retire_at) من <span class="ltr-num">{{ $student->retire_at->format('d/m/Y') }}</span>@endif. ما كتخرجش ليه فواتير جديدة.</p>@endif
 @if(!$stopped || $rest > 0)
 @unless($stopped)<p class="help">إلا قرا جزء من الشهر، بدل «تاريخ النهاية» فبطاقة الشهر هو الأول، باش يتحسب غير اللي قرا.</p>@endunless
 <form method="POST" action="{{ route('students.withdraw', $student) }}" onsubmit="return confirm(this.annuler?.checked ? 'نوقفوه ونلغيو الفواتير اللي ما تخلصوش؟' : 'نوقفو هاد التلميذ(ة)؟ الفواتير كيبقاو.')">@csrf
  @if($rest > 0)<label class="ck"><input type="checkbox" name="annuler" value="1" autocomplete="off" @required($stopped)> لغي حتى الفواتير اللي ما تخلصوش (<span class="ltr-num">{{ $money($rest) }}</span> درهم): ما حضر حتى حصة</label>@endif
  <button class="btn btn-outline red big" type="submit">{{ $stopped ? 'لغي الفواتير' : 'وقف التلميذ(ة)' }}</button>
 </form>
 @endif
</section>
</div>
@endsection
@push('scripts')
<script>
document.querySelectorAll('[data-pay]').forEach(f => f.addEventListener('submit', () => { const b = f.querySelector('button[type=submit]'); b.disabled = true; b.textContent = 'كيتسجل...'; }));
document.querySelector('[data-what]')?.addEventListener('change', e => {
  const o = e.target.selectedOptions[0], f = e.target.form;
  f.action = o.dataset.url; f.montant.max = f.montant.value = o.dataset.rest;
});
(function(){
  const cv = document.getElementById('inv'); if (!cv) return;
  const D = @json($invoice), logo = new Image(), c = cv.getContext('2d');
  const F = (w, s) => { c.font = w + ' ' + s + 'px Alexandria, sans-serif'; };
  const num = v => new Intl.NumberFormat('de-DE', {maximumFractionDigits: 2}).format(v);
  const dh = v => { const r = Math.round(v * 100) / 100, n = r % 100; return num(r) + ' ' + (!Number.isInteger(r) ? 'درهم' : n >= 3 && n <= 10 ? 'دراهم' : n >= 11 ? 'درهما' : 'درهم'); };
  const say = t => { document.querySelector('[data-inv-say]').textContent = t; };
  const R = 1024, L = 56;
  // right-to-left text starting at x (right edge), or ending at x (left edge)
  const right = (t, x, y, col) => { c.direction = 'rtl'; c.textAlign = 'right'; c.fillStyle = col; c.fillText(t, x, y); };
  const left = (t, x, y, col) => { c.direction = 'rtl'; c.textAlign = 'left'; c.fillStyle = col; c.fillText(t, x, y); };
  const box = (y, h, fill, line) => { c.beginPath(); c.roundRect(L, y, R - L, h, 20); if (fill) { c.fillStyle = fill; c.fill(); } if (line) { c.strokeStyle = '#d5dcf0'; c.lineWidth = 2; c.stroke(); } };
  function draw(){
    const months = [...document.querySelectorAll('[data-month]:checked')].map(i => D.months[i.dataset.month]);
    const H = 390 + months.reduce((h, m) => h + 70 + 77 * m.rows.length + 22, 0) + 154 + 30 + 110 + 90;
    cv.width = 1080; cv.height = H; c.textBaseline = 'middle';
    c.fillStyle = '#fff'; c.fillRect(0, 0, 1080, H);
    c.fillStyle = '#10235c'; c.fillRect(0, 0, 1080, 200);
    c.save(); c.beginPath(); c.arc(R - 64, 100, 64, 0, 7); c.fillStyle = '#fff'; c.fill(); c.clip();
    if (logo.naturalWidth) { const k = 124 / logo.naturalWidth, h = logo.naturalHeight * k; c.drawImage(logo, R - 126, 100 - h / 2, 124, h); } c.restore();
    F(700, 52); right('فاتورة', 868, 74, '#fff'); F(500, 32); right('سيغما أكاديمي، مزوضة', 868, 134, '#fff');
    F(500, 28); left('التاريخ', L, 82, '#fff'); left(D.date, L, 118, '#fff');
    [['التلميذ(ة)', D.name], ['الرقم', D.matricule], ['المستوى', D.level]].forEach(([k, v], i) => {
      F(500, 32); right(k, R, 252 + i * 51, '#5a648a'); F(700, 33); c.direction = 'rtl'; right((k === 'الرقم' ? '\u2066' + v + '\u2069' : v) || '-', 804, 252 + i * 51, '#14204a');
    });
    let y = 390;
    months.forEach(m => {
      const h = 70 + 77 * m.rows.length;
      c.save(); box(y, h); c.clip(); c.fillStyle = '#e8eefc'; c.fillRect(L, y, R - L, 70); c.restore(); box(y, h, null, true);
      F(700, 36); right(m.label, R - 26, y + 36, '#10235c');
      m.rows.forEach((r, i) => {
        const t = y + 70 + 77 * i;
        if (i) { c.fillStyle = '#d5dcf0'; c.fillRect(L, t, R - L, 2); }
        F(500, 32); right(r.name, R - 26, t + 39, '#14204a'); const w = c.measureText(r.name).width;
        F(500, 32); left(dh(r.amount), L + 26, t + 39, '#14204a');
        if (r.note) { F(500, 26); right('(' + r.note + ')', R - 26 - w - 12, t + 40, '#5a648a'); }
      });
      y += h + 22;
    });
    const due = months.reduce((s, m) => s + m.due, 0), paid = months.reduce((s, m) => s + m.paid, 0);
    box(y, 154, '#f7f9ff', true); c.fillStyle = '#d5dcf0'; c.fillRect(L, y + 77, R - L, 2); F(700, 32);
    right('المجموع', R - 26, y + 39, '#14204a'); left(dh(due), L + 26, y + 39, '#14204a');
    right('المؤدى', R - 26, y + 117, '#14204a'); left(dh(paid), L + 26, y + 117, '#14204a');
    y += 184; box(y, 110, '#f5b921'); F(700, 44); right('الباقي', R - 34, y + 57, '#14204a'); left(dh(Math.max(0, due - paid)), L + 34, y + 57, '#14204a');
    F(500, 27); right('يتم الأداء بإدارة المركز. للاستفسار: \u20660628509031\u2069', R, y + 152, '#5a648a');
  }
  const blob = () => new Promise(ok => cv.toBlob(ok, 'image/png'));
  const file = async () => new File([await blob()], 'فاتورة ' + D.name + '.png', {type: 'image/png'});
  const act = {
    copy: async () => { await navigator.clipboard.write([new ClipboardItem({'image/png': blob()})]); say('تنسخات. حل الواتساب ودير لصق.'); },
    save: async () => { const a = document.createElement('a'); a.href = URL.createObjectURL(await blob()); a.download = 'فاتورة ' + D.name + '.png'; a.click(); setTimeout(() => URL.revokeObjectURL(a.href), 5000); say('نزلات التصويرة.'); },
    share: async () => navigator.share({files: [await file()]}),
  };
  document.querySelectorAll('[data-inv]').forEach(b => b.addEventListener('click', () => act[b.dataset.inv]().catch(e => { if (e.name !== 'AbortError') say('ما خدمتش هنا. جرب «نزلها».'); })));
  document.querySelectorAll('[data-month]').forEach(i => i.addEventListener('change', draw));
  try { if (navigator.canShare?.({files: [new File(['x'], 'x.png', {type: 'image/png'})]})) document.querySelector('[data-inv=share]').hidden = false; } catch (e) {}
  logo.onload = draw; logo.src = @json(asset('images/sigma-emblem.png'));
  Promise.all([500, 700].map(w => document.fonts.load(w + ' 32px Alexandria', 'فاتورة 0123'))).finally(draw); draw();
})();
</script>
@endpush
