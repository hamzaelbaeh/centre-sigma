{{-- $action, $rest (what is left), $all = true: the amount covers every open month, oldest first. --}}
<form method="POST" action="{{ $action }}" class="pf" data-pay>@csrf
 <input type="hidden" name="liste" value="1">
 @if($all)<input type="hidden" name="reste" value="{{ $rest }}">@endif
 <label><span class="ml-l">المبلغ (درهم)</span><input class="form-input" type="number" step="0.01" min="0.01" data-rest="{{ $rest }}" inputmode="decimal" name="montant" value="{{ $rest }}" autocomplete="off" required></label>
 <label><span class="ml-l">تاريخ الخلاص</span><input class="form-input" type="date" name="date" value="{{ today()->toDateString() }}" autocomplete="off" required></label>
 <label><span class="ml-l">كيفاش خلص</span><select class="form-select" name="mode">@foreach(['Espèces', 'Virement', 'Chèque', 'Carte'] as $m)<option value="{{ $m }}">{{ __($m, [], 'ar') }}</option>@endforeach</select></label>
 <label><span class="ml-l">المرجع (ماشي ضروري)</span><input class="form-input" name="reference" autocomplete="off"></label>
 @include('payments.partials.receiver')
 <p class="pf-n" data-extra role="status" hidden></p>
 <button class="btn btn-gold" type="submit">سجل الخلاص</button>
 @if($all)<p class="pf-n">كيتخلص الشهر القديم هو الأول. إلا عطاو قل من المجموع، بدل المبلغ.</p>@endif
</form>
