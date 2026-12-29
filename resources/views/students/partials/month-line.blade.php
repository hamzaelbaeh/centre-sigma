{{-- One subject of a month card. $l = line (null = the empty row cloned by «زيد مادة»), $open = month can be edited. --}}
@php $n = $l['periods'] ?? 0; @endphp
<div class="ml @if($l && $l['skip']) is-skip @endif" data-line @if($l) data-subject="{{ $l['subject_id'] }}" @endif>
 <div class="ml-name">
  @if($l)<strong>{{ $l['subject'] }}</strong>
  @else
  <label><span class="ml-l">المادة</span>
  <select class="form-select" data-f="class_id">
   <option value="">اختار المادة</option>
   @foreach($classes as $c)<option value="{{ $c->id }}" data-subject="{{ $c->subjects->first()->id }}" data-start="{{ $c->date_debut?->toDateString() }}" data-prix="{{ (float) ($rulePrice ?? $c->subjects->first()->prix) }}">{{ $c->subjects->first()->nom }} ({{ $c->nom }})</option>@endforeach
  </select></label>
  @endif
 </div>
 <label class="ml-f"><span class="ml-l">تاريخ البداية</span><input autocomplete="off" class="form-input" type="date" data-f="start_on" value="{{ $l['start_on'] ?? '' }}" @disabled(!$open)><small data-say="start_on"></small></label>
 <label class="ml-f"><span class="ml-l">تاريخ النهاية</span><input autocomplete="off" class="form-input" type="date" data-f="stop_on" value="{{ $l['stop_on'] ?? '' }}" @disabled(!$open)><small data-say="stop_on" data-empty="مستمرة"></small></label>
 <label class="ml-f"><span class="ml-l">الثمن فالشهر (درهم)</span><input autocomplete="off" class="form-input" type="number" step="0.01" min="0" inputmode="decimal" data-f="prix" value="{{ $l['monthly'] ?? '' }}" @disabled(!$open)></label>
 <div class="ml-f ml-a"><span class="ml-l">خاصو يخلص</span><strong><span data-amount class="ltr-num">{{ $l ? $money($l['skip'] ? 0 : $l['amount']) : '0' }}</span> درهم</strong>
  <small><i class="six" data-six="{{ $n }}" aria-hidden="true">@for($i = 1; $i <= 6; $i++)<b></b>@endfor</i> <span data-periods>{{ $n === 6 ? 'الشهر كامل' : $n.' من 6 فترات' }}</span></small></div>
 <div class="ml-x">
  @if($open && $l)<label class="ml-skip"><input autocomplete="off" type="checkbox" data-f="skip" @checked($l['skip'])> <span>معفي هاد الشهر<small>ما كتدخلش فالفاتورة ديالو</small></span></label>
  @elseif($open)<button class="btn btn-ghost" type="button" data-remove>حيد</button>@endif
 </div>
</div>
