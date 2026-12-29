{{-- «شكون قبض»: an admin can record money received by someone else. $keep = who has it now: nothing moves unless someone is chosen. --}}
@if(($receivers ?? collect())->count() > 1)
<label><span class="ml-l">شكون قبض الفلوس</span><select class="form-select" name="recu_par" autocomplete="off">
@isset($keep)<option value="">{{ $keep }} (بلا تبديل)</option>@endisset
@foreach($receivers as $u)<option value="{{ $u->id }}" @selected(!isset($keep) && $u->id === auth()->id())>{{ $u->name }}</option>@endforeach
</select></label>
@endif
