@extends('layouts.app')
@section('title', 'الحصص')
@section('content')
@php
    $days = ['الاثنين','الثلاثاء','الأربعاء','الخميس','الجمعة','السبت','الأحد'];
    $prev = $week->copy()->subWeek()->toDateString();
    $next = $week->copy()->addWeek()->toDateString();
    $isTeacher = auth()->user()->isTeacher();
@endphp
<div class="page-head">
    <div><h1>الحصص</h1><p class="muted">سيمانة {{ $week->format('d/m') }} → {{ $week->copy()->addDays(6)->format('d/m/Y') }}</p></div>
    <div class="actions">
        <a class="btn btn-ghost" href="{{ route('sessions.index', ['class_id' => $classId, 'semaine' => $prev]) }}">→ السيمانة اللي فاتت</a>
        <a class="btn btn-ghost" href="{{ route('sessions.index', ['class_id' => $classId]) }}">هاد السيمانة</a>
        <a class="btn btn-ghost" href="{{ route('sessions.index', ['class_id' => $classId, 'semaine' => $next]) }}">السيمانة الجاية ←</a>
    </div>
</div>

@include('push._button')
<form class="filters card" method="GET">
    <input type="hidden" name="semaine" value="{{ $week->toDateString() }}">
    <select name="class_id" onchange="this.form.submit()">
        <option value="">جميع الأقسام</option>
        @foreach($classes as $c)<option value="{{ $c->id }}" @selected($classId == $c->id)>{{ $c->nom }}</option>@endforeach
    </select>
</form>

<div class="grid grid-2">
<div class="card">
    <h3>حصص السيمانة</h3>
    @if($sessions->isEmpty())
        <p class="muted">ما كاين حتى حصة مبرمجة فهاد السيمانة.</p>
    @else
    <div class="table-wrap"><table class="data">
        <thead><tr><th>النهار</th><th>الساعة</th><th>القسم</th><th>الأستاذ</th><th>الحالة</th><th></th></tr></thead>
        <tbody>
        @foreach($sessions as $s)
            @php
                if ($s->isCancelled()) { $badge = ['badge-gray', 'ملغاة']; }
                elseif ($s->attendance_taken_at) { $badge = ['badge-green', 'تسجل الغياب']; }
                elseif ($s->isOver($now)) { $badge = ['badge-red', 'فاتت — خاص الغياب']; }
                else { $badge = ['badge-blue', 'مبرمجة']; }
            @endphp
            <tr>
                <td>{{ $days[$s->date->dayOfWeekIso - 1] }} {{ $s->date->format('d/m') }}</td>
                <td>{{ substr($s->debut,0,5) }} - {{ substr($s->fin,0,5) }}</td>
                <td>{{ $s->schoolClass?->nom }}</td>
                <td>{{ $s->teacher?->full_name ?? '—' }}</td>
                <td><span class="badge {{ $badge[0] }}">{{ $badge[1] }}</span></td>
                <td style="white-space:nowrap">
                    @unless($s->isCancelled())
                        <a class="btn btn-sm btn-gold" href="{{ route('sessions.attendance', $s) }}">الغياب</a>
                    @endunless
                    <form method="POST" action="{{ route('sessions.cancel', $s) }}" style="display:inline">@csrf
                        <button class="btn btn-sm btn-ghost" type="submit">{{ $s->isCancelled() ? 'رجعها' : 'ألغي' }}</button>
                    </form>
                    @if(! $s->attendance_taken_at)
                    <form method="POST" action="{{ route('sessions.destroy', $s) }}" style="display:inline" onsubmit="return confirm('تمسح هاد الحصة؟')">@csrf @method('DELETE')
                        <button class="btn btn-sm btn-danger" type="submit">مسح</button>
                    </form>
                    @endif
                </td>
            </tr>
        @endforeach
        </tbody>
    </table></div>
    @endif

    <form method="POST" action="{{ route('sessions.from_timetable') }}" style="margin-top:12px">@csrf
        <input type="hidden" name="semaine" value="{{ $week->toDateString() }}">
        <input type="hidden" name="class_id" value="{{ $classId }}">
        <button class="btn btn-outline" type="submit">زيد حصص هاد السيمانة من الجدول الأسبوعي</button>
    </form>
</div>

<div class="card">
    <h3>زيد حصة</h3>
    <form method="POST" action="{{ route('sessions.store') }}">@csrf
        <div class="form-group"><label>القسم <span class="req">*</span></label>
            <select class="form-select" style="width:100%" name="class_id" required>
                @foreach($classes as $c)<option value="{{ $c->id }}" @selected(old('class_id', $classId) == $c->id)>{{ $c->nom }}</option>@endforeach
            </select></div>
        <div class="form-group"><label>التاريخ <span class="req">*</span></label>
            <input class="form-input" style="width:100%" type="date" name="date" value="{{ old('date', $now->toDateString()) }}" required></div>
        <div class="form-row">
            <div class="form-group"><label>من <span class="req">*</span></label><input class="form-input" style="width:100%" type="time" name="debut" value="{{ old('debut', '18:00') }}" required></div>
            <div class="form-group"><label>حتى <span class="req">*</span></label><input class="form-input" style="width:100%" type="time" name="fin" value="{{ old('fin', '19:00') }}" required></div>
        </div>
        @unless($isTeacher)
        <div class="form-group"><label>الأستاذ</label>
            <select class="form-select" style="width:100%" name="teacher_id">
                <option value="">الأستاذ ديال القسم</option>
                @foreach($teachers as $t)<option value="{{ $t->id }}" @selected(old('teacher_id') == $t->id)>{{ $t->full_name }}</option>@endforeach
            </select></div>
        @endunless
        <div class="form-group"><label>القاعة</label><input class="form-input" style="width:100%" name="salle" value="{{ old('salle') }}"></div>
        <p class="muted" style="font-size:12.5px">إلا كان التاريخ والساعة فاتو، غادي يطلب منك النظام تسجل الغياب ديال الحصة نيت.</p>
        <button class="btn btn-gold" type="submit">زيد الحصة</button>
    </form>
</div>
</div>

<div class="card" style="margin-top:16px">
    <h3>برمج حصص كل سيمانة</h3>
    <form method="POST" action="{{ route('sessions.recurring') }}">@csrf
        <div class="form-row">
            <div class="form-group"><label>القسم <span class="req">*</span></label>
                <select class="form-select" style="width:100%" name="class_id" required>
                    @foreach($classes as $c)<option value="{{ $c->id }}" @selected(old('class_id', $classId) == $c->id)>{{ $c->nom }}{{ $c->date_debut ? ' (من '.$c->date_debut->format('d/m').')' : '' }}</option>@endforeach
                </select></div>
            <div class="form-group"><label>من <span class="req">*</span></label><input class="form-input" style="width:100%" type="time" name="debut" value="{{ old('debut', '18:30') }}" required></div>
            <div class="form-group"><label>حتى <span class="req">*</span></label><input class="form-input" style="width:100%" type="time" name="fin" value="{{ old('fin', '20:00') }}" required></div>
        </div>
        <div class="form-group"><label>الأيام <span class="req">*</span></label>
            <div style="display:flex;gap:12px;flex-wrap:wrap">
                @foreach($days as $i => $d)<label style="display:flex;gap:4px;align-items:center"><input type="checkbox" name="jours[]" value="{{ $i + 1 }}" @checked(in_array($i + 1, old('jours', [])))> {{ $d }}</label>@endforeach
            </div></div>
        <div class="form-row">
            <div class="form-group"><label>من نهار <span class="req">*</span></label><input class="form-input" style="width:100%" type="date" name="du" value="{{ old('du', $week->toDateString()) }}" required></div>
            <div class="form-group"><label>حتى نهار <span class="req">*</span></label><input class="form-input" style="width:100%" type="date" name="au" value="{{ old('au', $week->copy()->addDays(27)->toDateString()) }}" required></div>
        </div>
        <label style="display:flex;gap:8px;align-items:center;margin-bottom:12px"><input type="checkbox" name="passees_faites" value="1" @checked(old('passees_faites'))> الحصص اللي فاتو نحسبوهم مسجلين (ما يطلعوش فالجرس)</label>
        <p class="muted" style="font-size:12.5px">ما كيتزادش اللي ديجا كاين، وما كيبداش قبل تاريخ بداية القسم.</p>
        <button class="btn btn-gold" type="submit">برمج</button>
    </form>
</div>
@endsection
