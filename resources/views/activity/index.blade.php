@extends('layouts.app')
@section('title', 'حركات المستخدمين')
@section('content')
@php
    $actions = ['created' => 'زاد', 'updated' => 'بدّل', 'deleted' => 'مسح', 'login' => 'دخل', 'logout' => 'خرج', 'login_failed' => 'محاولة دخول فاشلة'];
    $badges = ['created' => 'badge-green', 'updated' => 'badge-blue', 'deleted' => 'badge-red', 'login' => 'badge-gray', 'logout' => 'badge-gray', 'login_failed' => 'badge-red'];
    $typeNames = ['Student' => 'تلميذ', 'ParentGuardian' => 'ولي أمر', 'Payment' => 'فاتورة', 'PaymentTransaction' => 'خلاص', 'CashMove' => 'صندوق', 'Teacher' => 'أستاذ',
        'SchoolClass' => 'قسم', 'Subject' => 'مادة', 'ClassSession' => 'حصة', 'TimetableSlot' => 'استعمال الزمن', 'Expense' => 'مصروف', 'Fee' => 'ثمن',
        'TeacherPayroll' => 'أجرة أستاذ', 'Staff' => 'موظف', 'StaffPayroll' => 'أجرة موظف', 'User' => 'مستخدم', 'Departure' => 'خروج تلميذ',
        'StudentPriceOverride' => 'ثمن خاص بتلميذ', 'SubjectSwitch' => 'تبديل مادة', 'StudentMonthEdit' => 'تعديل شهر ديال تلميذ', 'SessionAdjustment' => 'تصحيح عدد الحصص', 'Setting' => 'الإعدادات'];
    $fields = ['statut' => 'الحالة', 'montant' => 'المبلغ', 'paye' => 'المؤدى', 'periode' => 'الشهر', 'nom' => 'النسب', 'prenom' => 'الاسم',
        'telephone' => 'الهاتف', 'class_id' => 'القسم', 'teacher_id' => 'الأستاذ', 'student_id' => 'التلميذ', 'date' => 'التاريخ', 'mode' => 'الطريقة',
        'debut' => 'البداية', 'fin' => 'النهاية', 'salle' => 'القاعة', 'jour' => 'النهار', 'prix' => 'الثمن', 'remise' => 'التخفيض', 'note' => 'ملاحظة',
        'motif' => 'السبب', 'role' => 'الدور', 'is_active' => 'مفعّل', 'credit_in' => 'رصيد مستعمل', 'credit_out' => 'رصيد', 'full_amount' => 'المبلغ الكامل',
        'old_subject_id' => 'المادة القديمة', 'new_subject_id' => 'المادة الجديدة', 'old_class_id' => 'القسم القديم', 'new_class_id' => 'القسم الجديد', 'old_prix' => 'الثمن القديم', 'new_prix' => 'الثمن الجديد', 'stop_on' => 'آخر نهار', 'start_on' => 'أول نهار',
        'categorie' => 'الصنف', 'description' => 'الوصف', 'reference' => 'المرجع', 'user_id' => 'المستخدم', 'payment_id' => 'الفاتورة'];
    $days = ['Lundi','Mardi','Mercredi','Jeudi','Vendredi','Samedi','Dimanche'];
    $show = function ($v, $f = null) use ($names, $days) {
        if ($v === null || $v === '') return '—';
        if ($f && isset($names[$f][(int) $v]) && is_numeric($v)) return $names[$f][(int) $v];
        if (in_array($v, $days, true)) return __($v);
        if (in_array($f, ['debut', 'fin'], true) && is_string($v) && preg_match('/^\d{2}:\d{2}:00$/', $v)) return substr($v, 0, 5);
        return (string) $v;
    };
@endphp
<div class="page-head"><div><h1>حركات المستخدمين</h1>
<div class="sub">كل تبديل فالنظام: شكون دارو، فوقاش، وشنو تبدل. التسجيل بدا من نهار تزادت هاد الصفحة.</div></div></div>
<form class="filters card" method="GET">
  <label>من <input type="date" name="du" value="{{ $from }}"></label>
  <label>حتى <input type="date" name="au" value="{{ $to }}"></label>
  <select name="user"><option value="">كل المستخدمين</option>@foreach($users as $u)<option value="{{ $u->id }}" @selected($userId === $u->id)>{{ $u->name }} ({{ $u->username }})</option>@endforeach</select>
  <select name="type"><option value="">كل الأنواع</option>@foreach($types as $t)<option value="{{ $t }}" @selected($type === $t)>{{ $typeNames[$t] ?? $t }}</option>@endforeach</select>
  <select name="action"><option value="">كل الحركات</option>@foreach($actions as $k => $v)<option value="{{ $k }}" @selected($action === $k)>{{ $v }}</option>@endforeach</select>
  <button class="btn btn-gold">{{ __('Filtrer') }}</button>
</form>
@unless($ready)<div class="alert alert-error">ما قدرناش نجهزو الجدول ديال الحركات فقاعدة البيانات.</div>@endunless
<div class="card table-wrap"><table class="data activity">
<thead><tr><th>الوقت</th><th>المستخدم</th><th>الحركة</th><th>على</th><th>التفاصيل</th></tr></thead>
<tbody>
@forelse($logs as $l)
<tr>
  <td class="nowrap"><span class="ltr-num">{{ $l->created_at?->format('d/m/Y H:i') }}</span></td>
  <td>{{ $l->user?->name ?? '—' }}</td>
  <td><span class="badge {{ $badges[$l->action] ?? 'badge-gray' }}">{{ $actions[$l->action] ?? $l->action }}</span></td>
  <td><strong>{{ $typeNames[$l->subject_type] ?? $l->subject_type }}</strong>@if($l->label)<br><span class="muted">{{ $l->label }}</span>@endif</td>
  <td class="activity-changes">
    @if($l->changes)
      @foreach($l->changes as $f => $pair)
        @php [$old, $new] = array_pad((array) $pair, 2, null); @endphp
        <div><span class="muted">{{ $fields[$f] ?? $f }}:</span>
        @if($l->action === 'updated')<span class="old">{{ $show($old, $f) }}</span> ← <strong>{{ $show($new, $f) }}</strong>@else{{ $show($new, $f) }}@endif</div>
      @endforeach
    @endif
  </td>
</tr>
@empty
<tr><td colspan="5" class="muted">ما كاين حتى حركة فهاد المدة.</td></tr>
@endforelse
</tbody></table>
@if($logs instanceof \Illuminate\Contracts\Pagination\Paginator)<div style="margin-top:10px">{{ $logs->links() }}</div>@endif
</div>
@endsection
