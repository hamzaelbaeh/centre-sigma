{{-- What the drawer must hold now (App\Models\CashMove). --}}
@php $m = fn ($v) => number_format((float) $v, 2, ',', '.'); @endphp
<div class="card" dir="rtl" style="margin-bottom:14px">
 <h3 style="margin-top:0">شحال خاصو يكون فالصندوق دبا</h3>
 @if($balance)
 <div class="stat-num" style="font-size:28px"><span class="ltr-num">{{ $m($balance['total']) }}</span> درهم</div>
 <p class="muted" style="margin:6px 0 0;line-height:1.9">آخر حساب نهار <span class="ltr-num">{{ $balance['count']->date->format('d/m/Y') }}</span>: <b class="ltr-num">{{ $m($balance['count']->montant) }}</b> درهم · تقبض من بعد: <b class="ltr-num">{{ $m($balance['in']) }}</b> درهم · خرج من بعد: <b class="ltr-num">{{ $m($balance['out']) }}</b> درهم</p>
 @else<p class="muted">باقي ما تسجل حتى حساب. حسب الفلوس اللي كاينين وسجلهم، ومن بعد كيتزاد كل خلاص نقدي بوحدو.</p>@endif
 @if($isAdmin)
 <form method="POST" action="{{ route('cash.moves.store') }}" class="form-row" style="gap:10px;align-items:flex-end;flex-wrap:wrap;margin-top:12px">@csrf
  <input type="hidden" name="user_id" value="{{ $userId }}">
  <div class="form-group"><label>شنو درتي</label><select class="form-select" name="kind"><option value="count">حسبت الصندوق، ولقيت فيه</option><option value="out">خرجت منو فلوس</option></select></div>
  <div class="form-group"><label>المبلغ (درهم)</label><input class="form-input" type="number" name="montant" step="0.01" min="0" inputmode="decimal" required></div>
  <div class="form-group"><label>التاريخ</label><input class="form-input" type="date" name="date" value="{{ today()->toDateString() }}" max="{{ today()->toDateString() }}" required></div>
  <div class="form-group"><label>ملاحظة (ماشي ضروري)</label><input class="form-input" name="note" maxlength="150"></div>
  <button class="btn btn-gold" type="submit">سجل</button>
 </form>
 @endif
 @if($moves->isNotEmpty())
 <div class="table-wrap"><table class="data" style="margin-top:10px"><thead><tr><th>التاريخ</th><th>شنو</th><th>المبلغ</th><th>ملاحظة</th><th></th></tr></thead><tbody>
 @foreach($moves as $x)<tr><td>{{ $x->date->format('d/m/Y') }}</td><td>{{ $x->kind === 'count' ? 'حساب الصندوق' : 'خرجو' }}</td><td><span class="ltr-num">{{ $m($x->montant) }}</span></td><td>{{ $x->note }}</td>
 <td>@if($isAdmin)<form method="POST" action="{{ route('cash.moves.destroy', $x) }}" onsubmit="return confirm('نحيدو هاد السطر؟')">@csrf @method('DELETE')<button class="btn btn-sm btn-ghost" type="submit">حيد</button></form>@endif</td></tr>@endforeach
 </tbody></table></div>
 @endif
</div>
