{{-- One block per student: every month in the month-card style, paid month by month or all at once. Needs $students, $periode. --}}
@php
  $money = fn ($v) => rtrim(rtrim(number_format((float) $v, 2, ',', '.'), '0'), ',');
  $name = fn ($p) => preg_match('/^\d{4}-\d{2}$/', (string) $p) ? \App\Services\MonthlyReport::monthLabel($p) : 'بلا شهر';
@endphp
@include('students.partials.months-style')
@push('styles')
<style>
.pay-list { margin-top:18px; display:grid; gap:22px; grid-template-columns:minmax(0,1fr); }
.ps { padding:0; overflow:hidden; border-radius:16px; scroll-margin-top:76px; }
.ps-h { background:var(--navy); color:#fff; padding:16px 22px; display:flex; flex-wrap:wrap; gap:10px 24px; justify-content:space-between; align-items:center; }
.ps-h h2 { margin:0; font-size:19px; font-weight:700; } .ps-h h2 a { color:#fff; text-decoration:none; } .ps-h h2 a:hover { text-decoration:underline; }
.ps-c { font-size:13px; color:#bfd3f7; margin-top:4px; }
.ps-r { font-size:13px; color:#bfd3f7; } .ps-r strong { font-size:21px; color:var(--gold); margin-inline-start:6px; white-space:nowrap; }
.ps-r { display:flex; flex-wrap:wrap; gap:8px 14px; align-items:center; }
.ps-b { padding:16px 22px 20px; }
.ps-all { border:1px solid #cbd5e1; border-radius:12px; margin-bottom:14px; background:#f8fafc; }
.ps-all > summary { cursor:pointer; list-style:none; padding:10px 14px; display:flex; flex-wrap:wrap; gap:10px 16px; align-items:center; font-size:14px; color:#475569; }
.ps summary::-webkit-details-marker { display:none; }
.ps summary:focus-visible { outline:3px solid #93c5fd; outline-offset:-3px; }
.ps-all .pf { padding:4px 14px 16px; }
.ps .btn-like { display:inline-flex; align-items:center; min-height:44px; }
.ps .mc { box-shadow:none; border:1px solid #dbe3ee; }
.ps .mc-sum { margin-inline-start:auto; }
.ps .mc-sum .left strong { color:#b91c1c; }
.ps .months-fold .mc-head { padding:12px 18px; } .ps h3 { font-size:16px; } .ps .mc-sum strong { font-size:16px; }
.ps .mc-body { padding:12px 18px 16px; }
.ps-l { display:flex; justify-content:space-between; gap:14px; padding:9px 0; border-bottom:1px solid #e8edf4; font-size:14.5px; }
.ps-l b { white-space:nowrap; color:var(--navy); }
.pf { display:grid; gap:12px 14px; grid-template-columns:repeat(auto-fit,minmax(150px,1fr)); align-items:end; margin:14px 0 0; }
.pf .form-input, .pf .form-select { width:100%; min-height:44px; border-color:#94a3b8; font-size:15px; }
.pf .btn { min-height:44px; justify-content:center; }
.pf-n { grid-column:1 / -1; margin:0; font-size:13px; color:#475569; }
.ps-old > summary { cursor:pointer; padding:12px 0 4px; font-size:14px; color:#475569; } .ps-old .months-fold { margin-top:8px; }
@media (max-width:560px) { .ps-h, .ps-b { padding-inline:14px; } .ps .months-fold .mc-head { padding-inline:14px; } .ps .mc-sum { width:100%; } .ps .btn-like { order:4; width:100%; justify-content:center; } }
</style>
@endpush
<div dir="rtl" class="months-block pay-list">
@forelse($students as $s)
@php
  $all = $s->payments; $rest = round($all->sum(fn ($p) => $p->restant), 2);
  $list = $periode ? $all->where('periode', $periode) : $all;
  [$open, $done] = $list->partition(fn ($p) => $p->restant > 0);
  $n = $all->filter(fn ($p) => $p->restant > 0)->count();
@endphp
<section class="card ps" id="s-{{ $s->id }}">
 <div class="ps-h">
  <div><h2><a href="{{ route('students.show', $s) }}">{{ $s->full_name }}</a></h2><div class="ps-c">{{ $s->schoolClasses->pluck('nom')->join('، ') ?: $s->schoolClass?->nom }}</div></div>
  <div class="ps-r">@if($rest > 0)باقي عليه <strong><span class="ltr-num">{{ $money($rest) }}</span> درهم</strong>@else<span class="tag {{ $all->isEmpty() ? 'tag-off' : 'tag-on' }}">{{ $all->isEmpty() ? 'بلا فاتورة' : 'خلص كلشي' }}</span>@endif
   @if($s->credit > 0.004)<span class="tag tag-hand">رصيد زايد: <span class="ltr-num">{{ $money($s->credit) }}</span> درهم</span>@endif
   <a class="btn btn-gold btn-like" href="{{ route('payments.student', $s) }}">بدل فالحساب</a></div>
 </div>
 @if($list->isNotEmpty())<div class="ps-b">
  @if($n > 1)
  <details class="ps-all"><summary><span class="btn btn-gold btn-like">خلص كلشي: <span class="ltr-num" style="margin-inline:5px">{{ $money($rest) }}</span> درهم</span><span>{{ $n === 2 ? 'جوج شهور مجموعين' : $n.' شهور مجموعين' }}</span></summary>
   @include('payments.partials.pay-form', ['action' => route('payments.encaisser_tout', $s), 'rest' => $rest, 'all' => true])
  </details>
  @endif
  @foreach([$open, $done] as $i => $group)
  @continue($group->isEmpty())
  @if($i && $open->isNotEmpty())<details class="ps-old"><summary>الشهور المخلصة ({{ $group->count() }})</summary>@endif
  <div class="months months-fold">
  @foreach($group as $p)
  <details class="card mc">
   <summary class="mc-head">
    <div class="mc-title"><h3>{{ $name($p->periode) }}</h3>
     @if($p->restant <= 0)<span class="tag tag-on">خلص كلشي</span>@elseif((float) $p->paye > 0)<span class="tag tag-part">خلص شوية</span>@else<span class="tag tag-due">ما خلصش</span>@endif
     @if($p->type !== 'Mensualité')<span class="tag tag-off">{{ __($p->type, [], 'ar') }}</span>@endif
    </div>
    <div class="mc-sum">
     <div>المستحق<strong><span class="ltr-num">{{ $money($p->montant) }}</span> درهم</strong></div>
     <div>خلص<strong><span class="ltr-num">{{ $money($p->paye) }}</span> درهم</strong></div>
     <div @class(['left' => $p->restant > 0])>باقي عليه<strong><span class="ltr-num">{{ $money($p->restant) }}</span> درهم</strong></div>
    </div>
    @if($p->restant > 0)<span class="btn {{ $n > 1 ? 'btn-outline' : 'btn-gold' }} btn-like">خلص هاد الشهر</span>@else<span class="mc-arrow" aria-hidden="true"></span>@endif
   </summary>
   <div class="mc-body">
    @foreach(collect($p->details ?? [])->filter(fn ($l) => is_array($l) && !empty($l['subject'])) as $l)
    <div class="ps-l"><span>{{ $l['subject'] }}</span><b>@if(!empty($l['skip']))معفي هاد الشهر@else<span class="ltr-num">{{ $money($l['amount'] ?? 0) }}</span> درهم@endif</b></div>
    @endforeach
    @if($p->restant > 0)@include('payments.partials.pay-form', ['action' => route('payments.encaisser', $p), 'rest' => $p->restant, 'all' => false])@endif
   </div>
  </details>
  @endforeach
  </div>
  @if($i && $open->isNotEmpty())</details>@endif
  @endforeach
 </div>@endif
</section>
@empty<div class="card empty">ما كاين حتى تلميذ(ة) بهاد البحث.</div>@endforelse
</div>
{{ $students->links() }}
@push('scripts')
<script>
document.querySelectorAll('[data-pay]').forEach(f => f.addEventListener('submit', () => { const b = f.querySelector('button[type=submit]'); b.disabled = true; b.textContent = 'كيتسجل...'; }));
</script>
@endpush
