@extends('layouts.app')
@section('title',__('Paiements élèves'))
@section('content')
@php $month1 = $periode ?? now()->format('Y-m'); @endphp
<div class="page-head"><div><h1>{{ __('Paiements élèves') }}</h1></div>
<div class="actions">
<a class="btn btn-outline" href="{{ route('payments.impayes') }}">{{ __('État des impayés') }}</a>
@if($seesTotals)<a class="btn btn-ghost" href="{{ route('payments.export', ['periode' => $periode ?? '', 'q' => request('q'), 'niveau' => request('niveau')]) }}">{{ __('Excel') }}</a>@endif
<form method="POST" action="{{ route('payments.generate') }}">@csrf
<input type="hidden" name="periode" value="{{ $month1 }}">
<button class="btn btn-gold" type="submit" onclick="return confirm({{ \Illuminate\Support\Js::from(__('Générer les factures du mois :m ? (seulement pour les élèves dont le groupe a commencé)', ['m' => $month1])) }})">{{ __('Générer les mensualités') }}</button>
</form>
@if($seesTotals)
<a class="btn btn-ghost" href="{{ route('reports.monthly', ['periode' => $month1]) }}" target="_blank" rel="noopener">{{ __('Rapport mensuel (PDF) — imprimer') }}</a>
<a class="btn btn-ghost" href="{{ route('reports.monthly.download', ['periode' => $month1]) }}">{{ __('Télécharger le rapport') }}</a>
@endif
</div></div>
@if($lateAlert)
<div class="alert" style="background:#fff7ed;border:1px solid #fdba74;color:#9a3412;padding:10px 14px;border-radius:10px;margin-bottom:12px">
فات اليوم 7 من الشهر: الخلاص ديال {{ $lateAlert['mois'] }} كان خاصو يكون من 1 حتى 7.
@if($seesTotals) باقي <b>{{ $lateAlert['count'] }}</b> فاتورة ما تخلصاتش كاملة. @endif
<a href="{{ route('payments.impayes', ['periode' => $lateAlert['periode']]) }}">شوف لائحة المتأخرين وصيفط ليهم الواتساب</a>
</div>
@endif
@if($seesTotals)
<div class="grid grid-4" style="margin-bottom:14px">
<div class="card"><div class="stat-num" style="font-size:20px">{!! money_ltr($today) !!}</div><div class="stat-label">{{ __("Encaissé aujourd'hui") }}</div></div>
<div class="card"><div class="stat-num" style="font-size:20px">{!! money_ltr($month) !!}</div><div class="stat-label">{{ __('Encaissé ce mois') }}</div></div>
<div class="card"><div class="stat-num" style="font-size:20px">{!! money_ltr($total) !!}</div><div class="stat-label">{{ __('Total encaissé') }}</div></div>
<div class="card"><div class="stat-num" style="font-size:20px">{!! money_ltr($remaining) !!}</div><div class="stat-label">{{ __('Restant') }}</div></div>
</div>
@else
<div style="margin-bottom:12px"><a class="btn btn-outline" href="{{ route('cash.index') }}">صندوقي: شنو قبضت</a></div>
@endif
<form class="filters card" method="GET" dir="rtl">
<input name="q" value="{{ request('q') }}" placeholder="سمية التلميذ(ة)" aria-label="سمية التلميذ(ة)">
<select name="niveau" aria-label="المستوى" onchange="this.form.submit()">
<option value="">كل المستويات</option>
@foreach(\App\Services\ClassNiveaux::groups() as $cycle => $levels)
@php $cycleAr = ['Primaire' => 'الابتدائي', 'Collège' => 'الإعدادي', 'Lycée' => 'الثانوي'][$cycle] ?? null; @endphp
@if($cycleAr)<optgroup label="{{ $cycleAr }}"><option value="{{ $cycle }}" @selected(request('niveau') === $cycle)>{{ $cycleAr }} كامل</option>@endif
@foreach($levels as $lv)<option value="{{ $lv }}" @selected(request('niveau') === $lv)>{{ \App\Http\Controllers\DashboardController::LEVELS_AR[$lv] ?? $lv }}</option>@endforeach
@if($cycleAr)</optgroup>@endif
@endforeach
@if($noLevel)<option value="-" @selected(request('niveau') === '-')>بلا مستوى</option>@endif
</select>
<label>الشهر <input type="month" name="periode" value="{{ $periode }}"></label>
<button class="btn btn-gold">قلب</button>
@if($periode || request('q') || request('niveau'))<a class="btn btn-ghost" href="{{ route('payments.index') }}">كل التلاميذ وكل الشهور</a>@endif
</form>
@include('payments.partials.students')
@endsection
