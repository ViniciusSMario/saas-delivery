@props(['items' => []])
{{-- Caixa "campo · valor" (plano, vencimento, prazo...). --}}
<table class="details" width="100%" cellpadding="0" cellspacing="0" role="presentation">
@foreach ($items as $label => $value)
<tr>
<td class="details-label">{{ $label }}</td>
<td class="details-value">{{ $value }}</td>
</tr>
@endforeach
</table>
