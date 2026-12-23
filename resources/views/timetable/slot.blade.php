<div class="slot">
<span class="slot-time">{{ $hm($slot->debut) }} - {{ $hm($slot->fin) }}</span>
@if($view !== 'classe')<strong>{{ $slot->schoolClass?->nom }}</strong>@else<strong>{{ $slot->subject?->nom ?: __('Cours') }}</strong>@endif
@if($slot->teacher)<span class="slot-line">{{ $slot->teacher->full_name }}</span>@endif
@if($showRoom && $slot->salle)<span class="slot-line muted">{{ $slot->salle }}</span>@endif
<form method="POST" action="{{ route('timetable.destroy',$slot) }}" onsubmit="return confirm(@js(__('Supprimer ce créneau ?')))">@csrf @method('DELETE')<button class="btn btn-sm btn-danger" type="submit">{{ __('Supprimer') }}</button></form>
</div>
