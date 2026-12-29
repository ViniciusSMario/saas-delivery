{{-- Cabeçalho do site: na página inicial os links rolam a página; nas outras, voltam para ela. --}}
@php($base = request()->routeIs('home') ? '' : route('home'))
<header class="topo miolo">
    <a href="{{ route('home') }}" class="marca"><x-marca negativo class="marca-logo" /></a>
    <nav aria-label="Principal">
        <a href="{{ $base }}#noite" class="topo-link so-largo">Como funciona</a>
        @if ($planos ?? true)<a href="{{ $base }}#planos" class="topo-link">Planos</a>@endif
        @unless (request()->routeIs('signup.*'))<a href="{{ route('signup.create') }}" class="botao botao-contorno so-largo" data-cta>Testar grátis</a>@endunless
    </nav>
</header>
