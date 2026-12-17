@extends('layouts.app')
@section('title', 'صندوقي')
@section('content')
<div class="page-head"><div><h1>صندوق {{ $viewed?->name ?? '' }}</h1>
<div class="sub">كل درهم تسجّل فالنظام كيتسجّل معاه شكون اللي قبضو. هنا كتلقى غير اللي قبض هاد الحساب.</div></div></div>
<form class="filters card" method="GET">
  <input type="month" name="mois" value="{{ $month }}">
  @if($canPick)
  <select name="user">
    @foreach($users as $u)<option value="{{ $u->id }}" @selected($u->id === $userId)>{{ $u->name }} ({{ $u->username }})</option>@endforeach
  </select>
  @endif
  <button class="btn btn-gold">{{ __('Filtrer') }}</button>
</form>
<div class="grid grid-4" style="margin-bottom:14px">
  <div class="card"><div class="stat-num" style="font-size:20px">{!! money_ltr($today) !!}</div><div class="stat-label">قبض اليوم</div></div>
  <div class="card"><div class="stat-num" style="font-size:20px">{!! money_ltr($monthTotal) !!}</div><div class="stat-label">قبض فهاد الشهر</div></div>
</div>
@unless($ready)<div class="alert alert-error">ما قدرناش نجهزو الخانة ديال «شكون قبض» فقاعدة البيانات.</div>@endunless
<div class="card table-wrap"><table class="data">
<thead><tr><th>التاريخ</th><th>التلميذ</th><th>الشهر</th><th>المبلغ</th><th>الطريقة</th></tr></thead>
<tbody>
@forelse($rows as $t)
<tr><td>{{ $t->date?->format('d/m/Y') }}</td><td>{{ $t->payment?->student?->full_name }}</td><td>{{ $t->payment?->periode }}</td>
<td><span class="ltr-num">{{ number_format($t->montant, 2, ',', '.') }}</span></td><td>{{ __($t->mode) }}</td></tr>
@empty
<tr><td colspan="5" class="muted">ما كاين حتى خلاص مسجّل فهاد الشهر.</td></tr>
@endforelse
</tbody></table></div>
@endsection
