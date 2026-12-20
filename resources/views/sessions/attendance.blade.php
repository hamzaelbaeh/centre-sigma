@extends('layouts.app')
@section('title', 'الغياب — '.$session->schoolClass?->nom)
@section('content')
@php $isTeacher = auth()->user()->isTeacher(); @endphp
<div class="page-head">
    <div>
        <h1>الغياب: {{ $session->schoolClass?->nom }}</h1>
        <p class="muted">حصة {{ $session->label() }} @if($session->subject) · {{ $session->subject->nom }} @endif @if($session->teacher) · {{ $session->teacher->full_name }} @endif</p>
    </div>
    <div class="actions"><a class="btn btn-ghost" href="{{ route('sessions.index', ['class_id' => $session->class_id, 'semaine' => $session->date->toDateString()]) }}">رجوع للحصص</a></div>
</div>

@if($session->isCancelled())
    <div class="alert alert-error">هاد الحصة ملغاة.</div>
@elseif($session->attendance_taken_at)
    <div class="alert alert-success">الغياب تسجل نهار {{ $session->attendance_taken_at->timezone(\App\Models\ClassSession::TZ)->format('d/m/Y H:i') }}. تقدر تبدلو وتعاود تسجلو.</div>
@elseif($over)
    <div class="alert alert-error">هاد الحصة فاتت وما تسجلش فيها الغياب. سجلو دابا.</div>
@endif

<div class="card">
@if($students->isEmpty())
    <p class="muted">ما كاين حتى تلميذ فهاد القسم.</p>
@else
<form method="POST" action="{{ route('sessions.attendance.store', $session) }}">@csrf
<div class="table-wrap"><table class="data">
<thead><tr><th>التلميذ</th><th>حاضر</th><th>غائب</th><th>متأخر</th><th>مبرر</th><th>السبب</th>@unless($isTeacher)<th>الواتساب للأب</th>@endunless</tr></thead>
<tbody>
@foreach($students as $st)
@php $ex = $existing->get($st->id); $susp = $st->statut === \App\Services\SessionBilling::SUSPENDED; $stt = $ex->status ?? ($susp ? 'absent' : 'present'); @endphp
<tr @if($susp) style="background:#fef2f2" @endif>
<td>{{ $st->full_name }} @if($susp)<span class="badge badge-red">موقوف مؤقتاً — خاصو يخلّص</span>@endif</td>
<td><input type="radio" name="records[{{ $st->id }}][status]" value="present" @checked($stt==='present') @disabled($susp)></td>
<td><input type="radio" name="records[{{ $st->id }}][status]" value="absent" @checked($stt==='absent')></td>
<td><input type="radio" name="records[{{ $st->id }}][status]" value="retard" @checked($stt==='retard') @disabled($susp)></td>
<td><input type="checkbox" name="records[{{ $st->id }}][justifie]" value="1" @checked($ex->justifie ?? false)></td>
<td><input class="form-input" name="records[{{ $st->id }}][motif]" value="{{ $ex->motif ?? '' }}"></td>
@unless($isTeacher)
<td>@if($ex && $ex->status==='absent')@php $ex->setRelation('student', $st); @endphp @include('partials.wa', \App\Services\WhatsApp::absenceButtons($ex) + ['sent' => $waSent[$ex->id] ?? null])@endif</td>
@endunless
</tr>
@endforeach
</tbody></table></div>
@unless($session->isCancelled())
<button class="btn btn-gold" style="margin-top:12px" type="submit">سجل الغياب</button>
@endunless
</form>
@endif
</div>
@endsection
