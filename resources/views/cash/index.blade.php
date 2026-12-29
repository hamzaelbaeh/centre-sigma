@extends('layouts.app')
@section('title', 'صندوقي')
@section('content')
<div class="page-head"><div><h1>صندوق {{ $viewed?->name ?? '' }}</h1>
<div class="sub">كل درهم تسجّل فالنظام كيتسجّل معاه شكون اللي قبضو. هنا كتلقى غير اللي قبض هاد الحساب.</div></div></div>
<form class="filters card" method="GET">
  <label>من <input type="date" name="du" value="{{ $from }}"></label>
  <label>حتى <input type="date" name="au" value="{{ $to }}"></label>
  @if($canPick)
  <select name="user">
    @foreach($users as $u)<option value="{{ $u->id }}" @selected($u->id === $userId)>{{ $u->name }} ({{ $u->username }})</option>@endforeach
  </select>
  @endif
  <button class="btn btn-gold">{{ __('Filtrer') }}</button>
</form>
<div class="grid grid-4" style="margin-bottom:14px">
  <div class="card"><div class="stat-num" style="font-size:20px">{!! money_ltr($today) !!}</div><div class="stat-label">قبض اليوم</div></div>
  <div class="card"><div class="stat-num" style="font-size:20px">{!! money_ltr($periodTotal) !!}</div><div class="stat-label">قبض فهاد المدة</div></div>
  <div class="card"><div class="stat-num" style="font-size:20px">{{ $byStudent->count() }}</div><div class="stat-label">عدد التلاميذ اللي خلصو عندو</div></div>
</div>
@include('cash.partials.drawer')
@unless($ready)<div class="alert alert-error">ما قدرناش نجهزو الخانة ديال «شكون قبض» فقاعدة البيانات.</div>@endunless

@if($canPick && $perUser->isNotEmpty())
<div class="card table-wrap" style="margin-bottom:14px"><h3>شحال قبض كل مستخدم فهاد المدة</h3><table class="data">
<thead><tr><th>المستخدم</th><th>عدد الخلاصات</th><th>المجموع</th><th></th></tr></thead>
<tbody>
@foreach($perUser as $r)
<tr @if($r['user'] && $r['user']->id === $userId) style="background:#fffbeb" @endif>
<td>{{ $r['user'] ? $r['user']->name.' ('.$r['user']->username.')' : 'قبل ما يتسجل شكون قبض' }}</td>
<td>{{ $r['count'] }}</td>
<td><span class="ltr-num">{{ number_format($r['total'], 2, ',', '.') }}</span></td>
<td>@if($r['user'])<a class="btn btn-sm btn-ghost" href="{{ route('cash.index', ['user' => $r['user']->id, 'du' => $from, 'au' => $to]) }}">شوف الصندوق</a>@endif</td>
</tr>
@endforeach
</tbody></table></div>
@endif

<div class="card table-wrap" style="margin-bottom:14px"><h3>حسب التلميذ</h3><table class="data">
<thead><tr><th>التلميذ</th><th>الشهور</th><th>عدد الخلاصات</th><th>المجموع</th></tr></thead>
<tbody>
@forelse($byStudent as $s)
<tr><td>{{ $s['name'] }}</td><td>{{ $s['months'] }}</td><td>{{ $s['count'] }}</td><td><span class="ltr-num">{{ number_format($s['total'], 2, ',', '.') }}</span></td></tr>
@empty
<tr><td colspan="4" class="muted">ما كاين حتى خلاص مسجّل فهاد المدة.</td></tr>
@endforelse
</tbody></table></div>

<div class="card table-wrap"><h3>كل الخلاصات</h3><table class="data">
<thead><tr><th>التاريخ</th><th>التلميذ</th><th>الشهر</th><th>المبلغ</th><th>الطريقة</th></tr></thead>
<tbody>
@forelse($rows as $t)
<tr><td>{{ $t->date?->format('d/m/Y') }}</td><td>{{ $t->payment?->student?->full_name }}</td><td>{{ $t->payment?->periode }}</td>
<td><span class="ltr-num">{{ number_format($t->montant, 2, ',', '.') }}</span></td><td>{{ __($t->mode) }}</td></tr>
@empty
<tr><td colspan="5" class="muted">ما كاين حتى خلاص مسجّل فهاد المدة.</td></tr>
@endforelse
</tbody></table></div>
@endsection
