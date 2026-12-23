<div class="slot cat-{{ $classCat[$slot->class_id] ?? 'autre' }}">
<span class="slot-time">{{ $hm($slot->debut) }} - {{ $hm($slot->fin) }}</span>
@if($view !== 'classe')<strong>{{ $slot->schoolClass?->nom }}</strong>@else<strong>{{ $slot->subject?->nom ?: ($slot->schoolClass?->subject?->nom ?: __('Cours')) }}</strong>@endif
@if($slot->teacher)<span class="slot-line">{{ $slot->teacher->full_name }}</span>@endif
@if($showRoom && $slot->salle)<span class="slot-line slot-room">{{ $slot->salle }}</span>@endif
<form method="POST" action="{{ route('timetable.destroy',$slot) }}" onsubmit="return confirm(@js(__('Supprimer ce créneau ?')))">@csrf @method('DELETE')<button class="slot-del" type="submit" title="{{ __('Supprimer') }}" aria-label="{{ __('Supprimer') }}">✕</button></form>
</div>
