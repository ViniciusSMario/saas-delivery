@props(['url', 'brand' => null])
{{-- No alto do e-mail: o nome do restaurante, quando a mensagem é dele, ou a logo do sistema (PNG: o Gmail não mostra SVG). --}}
<tr>
<td class="header">
<a href="{{ $url }}" style="display: inline-block;">
@if ($brand)
<span class="brand-mark">{{ mb_strtoupper(mb_substr(trim($brand), 0, 1)) }}</span><span class="brand-name">{{ $brand }}</span>
@else
<img src="{{ rtrim(config('app.url'), '/') }}/marca/commy-email.png" class="brand-logo" width="152" height="50" alt="{{ config('app.name') }}">
@endif
</a>
</td>
</tr>
