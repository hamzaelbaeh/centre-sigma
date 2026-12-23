@php $isSession = $slot instanceof \App\Models\ClassSession; $cancelled = $isSession && $slot->isCancelled(); @endphp
<div class="slot cat-{{ $classCat[$slot->class_id] ?? 'autre' }} @if($cancelled) slot-cancelled @endif">
<span class="slot-time">{{ $hm($slot->debut) }} - {{ $hm($slot->fin) }}</span>
<strong>{{ $slot->schoolClass?->nom }}</strong>
@if($slot->teacher)<span class="slot-line">{{ $slot->teacher->full_name }}</span>@endif
@if($showRoom && $slot->salle)<span class="slot-line slot-room">{{ $slot->salle }}</span>@endif
@if($cancelled)<span class="slot-flag">{{ __('Annulée') }}</span>@endif
@unless($isSession)
<form method="POST" action="{{ route('timetable.destroy',$slot) }}" onsubmit="return confirm(@js(__('Supprimer ce créneau ?')))">@csrf @method('DELETE')<button class="slot-del" type="submit" title="{{ __('Supprimer') }}" aria-label="{{ __('Supprimer') }}">✕</button></form>
@endunless
</div>
