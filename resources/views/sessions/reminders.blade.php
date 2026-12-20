@extends('layouts.app')
@section('title', 'الإشعارات')
@section('content')
<div class="page-head"><div><h1>الإشعارات</h1></div>
<div class="actions"><a class="btn btn-ghost" href="{{ route('sessions.index') }}">الحصص</a></div></div>

@include('push._button')
<div class="card">
@if($reminders->isEmpty())
    <p class="muted">ما كاين حتى إشعار. جميع الحصص مبرمجة والغياب مسجل.</p>
@else
    <ul style="list-style:none;margin:0;padding:0">
    @foreach($reminders as $r)
        <li style="display:flex;justify-content:space-between;align-items:center;gap:10px;padding:10px 0;border-bottom:1px solid #e2e8f0">
            <span><span class="badge {{ $r['type'] === 'attendance' ? 'badge-red' : 'badge-amber' }}">{{ $r['type'] === 'attendance' ? 'الغياب' : 'الحصص' }}</span> {{ $r['text'] }}</span>
            <a class="btn btn-sm btn-gold" href="{{ $r['url'] }}">{{ $r['type'] === 'attendance' ? 'سجل الغياب' : 'دخل الحصص' }}</a>
        </li>
    @endforeach
    </ul>
@endif
</div>

@if(auth()->user()->seesTotals())
@php $alertCount = \Illuminate\Support\Facades\Schema::hasTable('student_alerts') ? \App\Models\StudentAlert::whereNull('read_at')->count() : 0; @endphp
@if($alertCount)
<div class="card"><a href="{{ route('payments.stats') }}#alerts">إشعارات الأداء: {{ $alertCount }}</a></div>
@endif
@endif
@endsection
