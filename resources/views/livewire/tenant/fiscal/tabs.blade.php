{{-- Abas das telas fiscais. --}}
<nav class="flex flex-wrap gap-1 border-b border-stone-200">
    @foreach (['fiscal.index' => 'Situação', 'fiscal.profiles' => 'Grupos fiscais', 'fiscal.menu' => 'Cardápio', 'fiscal.previews' => 'Prévia da nota'] as $route => $label)
        <a href="{{ route($route) }}" wire:navigate @class(['tab', 'tab-active' => $current === $route])>{{ $label }}</a>
    @endforeach
</nav>
