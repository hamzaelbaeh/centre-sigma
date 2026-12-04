{{-- WhatsApp buttons: $ar / $fr = links (null = nothing to send), $sent = Carbon|null (last click) --}}
@if(empty($ar) && empty($fr))
  <span class="muted" style="font-size:12px">{{ __('Pas de numéro') }}</span>
@else
  <span class="wa-btns" style="display:inline-flex;gap:4px;align-items:center;flex-wrap:wrap;white-space:nowrap">
    <a href="{{ $ar }}" target="_blank" rel="noopener" title="{{ __('Message WhatsApp en darija') }}"
       style="background:#dcfce7;border:1px solid #bbf7d0;color:#166534;border-radius:8px;padding:3px 8px;font-size:12px;font-weight:700;text-decoration:none">واتساب · دارجة</a>
    <a href="{{ $fr }}" target="_blank" rel="noopener" title="{{ __('Message WhatsApp en français') }}"
       style="background:#dcfce7;border:1px solid #bbf7d0;color:#166534;border-radius:8px;padding:3px 8px;font-size:12px;font-weight:700;text-decoration:none">واتساب · فرنسية</a>
    @if(!empty($sent))<span style="font-size:11px;color:#64748b">{{ __('envoyé le') }} {{ $sent->format('d/m') }}</span>@endif
  </span>
@endif
