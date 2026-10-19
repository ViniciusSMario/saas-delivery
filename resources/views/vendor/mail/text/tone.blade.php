@props(['level' => null])
@if ($level === 'error')
[Atenção]
@elseif ($level === 'success')
[Tudo certo]
@endif
