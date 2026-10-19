@props(['level' => null])
{{-- Etiqueta no alto do texto: "Atenção" (error) ou "Tudo certo" (success). --}}
@if ($level === 'error')
<span class="tone-label tone-label-error">Atenção</span>
@elseif ($level === 'success')
<span class="tone-label tone-label-success">Tudo certo</span>
@endif
