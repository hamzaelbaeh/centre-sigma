{{-- Top of the Fiche: identity, subjects, parents and invoices, in the same card style as the month cards. Arabic and RTL in both languages, like them. --}}
@php
  $inAr = fn ($t) => $t ? __($t, [], 'ar') : null;
  $dh = fn ($v) => rtrim(rtrim(number_format((float) $v, 2, ',', '.'), '0'), ',');
  $facts = [
    'المستوى' => $inAr($student->niveau_scolaire),
    'القسم' => $student->schoolClasses->pluck('nom')->join('، ') ?: $student->schoolClass?->nom,
    'تاريخ التسجيل' => optional($student->date_inscription)->format('d/m/Y'),
    'التيليفون' => $student->telephone,
    'تاريخ الازدياد' => optional($student->date_naissance)->format('d/m/Y'),
    'مكان الازدياد' => $student->lieu_naissance,
    'الجنس' => $student->sexe,
    'رقم مسار' => $student->code_massar,
    'البطاقة الوطنية' => $student->cin,
    'البريد الإلكتروني' => $student->email,
    'العنوان' => $student->adresse,
  ];
  $latin = ['تاريخ التسجيل', 'التيليفون', 'تاريخ الازدياد', 'رقم مسار', 'البطاقة الوطنية', 'البريد الإلكتروني'];
  $filled = array_filter($facts, fn ($v) => filled($v)); $missing = array_keys(array_diff_key($facts, $filled));
  [$cancelled, $invoices] = $student->payments->sortByDesc('periode')->partition(fn ($p) => $p->statut === 'Annulé');
  $period = fn ($p) => preg_match('/^\d{4}-\d{2}$/', (string) $p->periode) ? \App\Services\MonthlyReport::monthLabel($p->periode) : ($p->periode ?: '—');
  $state = fn ($p) => match ($p->statut) { 'Soldé' => ['tag-on', 'خلص كلشي'], 'Partiel' => ['tag-part', 'خلص شوية'], 'Annulé' => ['tag-off', 'ملغاة'], default => ['tag-due', 'ما خلصش'] };
@endphp
@push('styles')
<style>
.months-block.sc { display:grid; gap:18px; grid-template-columns:repeat(2,minmax(0,1fr)); margin-top:0; max-width:none; }
.sc-card { padding:0; overflow:hidden; border-radius:16px; display:flex; flex-direction:column; min-width:0; }
.sc-wide { grid-column:1 / -1; }
.sc-h { background:var(--navy); color:#fff; padding:14px 22px; display:flex; flex-wrap:wrap; gap:10px 20px; justify-content:space-between; align-items:center; min-height:62px; }
.sc-h h2 { margin:0; font-size:18px; font-weight:700; color:#fff; }
.sc-h h1 { margin:0; font-size:23px; font-weight:700; color:#fff; }
.sc-id { display:flex; flex-wrap:wrap; gap:8px 12px; align-items:center; } .sc-id > span:not(.tag) { color:#bfd3f7; font-size:14px; }
.sc-b { padding:18px 22px; flex:1; display:flex; flex-direction:column; }
.sc-act { display:flex; flex-wrap:wrap; gap:10px; }
.sc-act .btn { min-height:44px; }
.sc-due { display:flex; flex-wrap:wrap; gap:10px 14px; align-items:center; font-size:14px; color:#bfd3f7; }
.sc-due strong { font-size:21px; color:var(--gold); white-space:nowrap; } .sc-due .muted { color:#bfd3f7; }
.sc-due .wa-btns a { padding:10px 14px !important; }
.sc-due .wa-btns > span { color:#bfd3f7 !important; }
.sc-facts { margin:0; display:grid; grid-template-columns:repeat(2,minmax(0,1fr)); gap:18px 20px; padding-bottom:18px; }
.sc dt, .sc-l { font-size:12.5px; color:#64748b; margin-bottom:4px; }
.sc dd { margin:0; font-size:15px; font-weight:600; color:var(--text); overflow-wrap:anywhere; }
.sc bdi { unicode-bidi:isolate; }
.sc-miss { margin:auto 0 0; padding:10px 14px; border-radius:10px; background:#f1f5f9; color:#475569; font-size:13px; line-height:1.8; }
.sc-miss a { color:#1d4ed8; }
.sc h3 { margin:22px 0 4px; font-size:15px; font-weight:700; color:var(--navy); }
.sc-row { display:flex; flex-wrap:wrap; gap:6px 16px; justify-content:space-between; align-items:center; padding:14px 0; border-bottom:1px solid #e8edf4; font-size:15px; }
.sc-row:first-child { padding-top:4px; } .sc-row strong { font-weight:700; }
.sc-row b { font-size:16px; color:var(--navy); white-space:nowrap; }
.sc-note { margin:10px 0 0; font-size:13px; color:#475569; line-height:1.8; }
.sc-sw { margin-top:14px; }
.sc-row a { color:#1d4ed8; font-size:14px; }
.sc-credit { margin:14px 0 0; padding:12px 16px; border-radius:10px; background:#dcfce7; color:#166534; font-weight:600; }
.sc-inv { width:100%; border-collapse:collapse; font-size:14.5px; }
.sc-inv th { text-align:right; font-size:12.5px; font-weight:500; color:#64748b; padding:4px 0 10px; }
.sc-inv td { padding:13px 0; border-top:1px solid #e8edf4; } .sc-inv th, .sc-inv td { padding-inline-end:12px; }
.sc-inv th:last-child, .sc-inv td:last-child { text-align:left; padding-inline-end:0; }
.sc details { margin-top:14px; } .sc summary { cursor:pointer; color:#475569; font-size:13.5px; padding:8px 0; }
@media (max-width:1100px) { .months-block.sc { grid-template-columns:minmax(0,1fr); } }
@media (max-width:560px) {
 .sc-h, .sc-b { padding-inline:16px; }
 .sc-act .btn { flex:1 1 calc(50% - 5px); justify-content:center; text-align:center; }
 .sc-inv thead { display:none; }
 .sc-inv tr { display:grid; grid-template-columns:1fr auto; gap:6px 12px; padding:12px 0; border-top:1px solid #e8edf4; }
 .sc-inv td { padding:0; border:0; } .sc-inv td:last-child { text-align:right; } .sc-inv td[data-l]::before { content:attr(data-l) ': '; color:#64748b; font-size:12.5px; }
}
</style>
@endpush
<div dir="rtl" class="months-block sc">
<section class="card sc-card sc-wide">
 <div class="sc-h">
  <div class="sc-id"><h1>{{ $student->full_name }}</h1><span class="tag {{ $student->statut === 'Actif' ? 'tag-on' : 'tag-off' }}">{{ $inAr($student->statut) }}</span><span class="ltr-num">{{ $student->matricule }}</span></div>
  <div class="sc-due">
  @if(($waDue ?? 0) > 0)<span>باقي عليه</span> <strong><span class="ltr-num">{{ $dh($waDue) }}</span> درهم</strong> @include('partials.wa', \App\Services\WhatsApp::unpaidButtons($student) + ['sent' => $waSent])
  @else<span class="tag tag-on">ما باقي عليه والو</span>@endif
  </div>
 </div>
 <div class="sc-b"><div class="sc-act">
  <a class="btn btn-gold" href="#months">حساب الشهور</a>
  <a class="btn btn-outline" href="{{ route('students.edit', $student) }}">بدل المعلومات</a>
  <a class="btn btn-ghost" href="{{ route('students.receipt', $student) }}" target="_blank" rel="noopener">طبع وصل التسجيل</a>
  <a class="btn btn-ghost" href="{{ route('students.receipt.download', $student) }}">نزل الوصل</a>
  <a class="btn btn-ghost" href="{{ route('students.index') }}">رجوع للائحة</a>
 </div></div>
</section>

<section class="card sc-card">
 <div class="sc-h"><h2>معلومات التلميذ</h2></div>
 <div class="sc-b">
  <dl class="sc-facts">
  @foreach($filled as $label => $value)<div><dt>{{ $label }}</dt><dd>@if(in_array($label, $latin, true))<span class="ltr-num">{{ $value }}</span>@else<bdi>{{ $value }}</bdi>@endif</dd></div>@endforeach
  </dl>
  @if($missing)<p class="sc-miss">ما معمرش: {{ implode('، ', $missing) }}. <a href="{{ route('students.edit', $student) }}">عمرهم</a></p>@endif
 </div>
</section>

<section class="card sc-card">
 <div class="sc-h"><h2>المواد والوالدين</h2><div class="sc-due"><span>المجموع فالشهر</span><strong><span class="ltr-num">{{ $dh($student->monthlyFeeAmount()) }}</span> درهم</strong></div></div>
 <div class="sc-b">
  @forelse($student->subjects as $sub)
  @php $prix = $sub->pivot->prix !== null && $sub->pivot->prix !== '' ? (float) $sub->pivot->prix : (float) $sub->prix; @endphp
  <div class="sc-row"><strong>{{ $sub->nom }}</strong><b><span class="ltr-num">{{ $dh($prix) }}</span> درهم</b></div>
  @empty<p class="sc-note">ما مسجل فحتى مادة.</p>@endforelse
  @foreach(\App\Services\SubjectSwitches::of($student) as $sw)
  <p class="sc-note">{{ $sw->oldSubject?->nom }} حتى <span class="ltr-num">{{ $sw->stop_on->format('d/m/Y') }}</span>، و{{ $sw->newSubject?->nom }} من <span class="ltr-num">{{ $sw->start_on->format('d/m/Y') }}</span></p>
  @endforeach
  @if($student->subjects->isNotEmpty())<div class="sc-sw"><a class="btn btn-outline" href="{{ route('students.edit', $student) }}#subject-switch">تبديل مادة</a></div>@endif
  <h3>الوالدين / ولي الأمر</h3>
  @forelse($student->parents as $p)
  <div class="sc-row"><strong>{{ $p->full_name }}</strong><span class="ltr-num">{{ $p->telephone }}</span><span>رقم <span class="ltr-num">{{ $p->numero_pad }}</span></span><a href="#" class="js-children" data-url="{{ route('parents.children', $p) }}">الولاد ديالو (<span class="ltr-num">{{ $p->children_count }}</span>)</a></div>
  @empty<p class="sc-note">ما مسجل حتى ولي أمر.</p>@endforelse
 </div>
</section>

<section class="card sc-card sc-wide">
 <div class="sc-h"><h2>الفواتير</h2></div>
 <div class="sc-b">
  @if($invoices->isEmpty())<p class="sc-note">ما كاينة حتى فاتورة.</p>@endif
  @foreach([$invoices, $cancelled] as $i => $list)
  @continue($list->isEmpty())
  @if($i)<details><summary>الفواتير الملغاة ({{ $list->count() }})</summary>@endif
  <table class="sc-inv"><thead><tr><th>الشهر</th><th>النوع</th><th>المستحق</th><th>خلص</th><th>الحالة</th></tr></thead><tbody>
  @foreach($list as $pay)
  @php [$cls, $txt] = $state($pay); @endphp
  <tr><td><strong>{{ $period($pay) }}</strong></td><td><bdi>{{ $pay->type === 'Mensualité' ? 'واجب الشهر' : $inAr($pay->type) }}</bdi></td><td data-l="المستحق"><span class="ltr-num">{{ $dh($pay->montant) }}</span> درهم</td><td data-l="خلص"><span class="ltr-num">{{ $dh($pay->paye) }}</span> درهم</td><td><span class="tag {{ $cls }}">{{ $txt }}</span></td></tr>
  @endforeach
  </tbody></table>
  @if($i)</details>@endif
  @endforeach
  @if(($availableCredit ?? 0) > 0)<p class="sc-credit">عندو رصيد زايد: <span class="ltr-num">{{ $dh($availableCredit) }}</span> درهم</p>@endif
 </div>
</section>
</div>
