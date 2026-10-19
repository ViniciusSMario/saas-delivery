@props(['items' => []])
@foreach ($items as $label => $value)
{{ $label }}: {{ $value }}
@endforeach
