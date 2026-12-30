@props(['title', 'heading' => null, 'lead' => null, 'mascot' => false])
{{-- Páginas do site fora da inicial (cadastro, conta criada, termos, privacidade). Visual em resources/css/site.css. --}}
<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <meta name="theme-color" content="#ee5729">
    <title>{{ $title }} · {{ config('app.name') }}</title>
    @include('partials.favicon')
    <link rel="preload" href="{{ Vite::asset('resources/fonts/archivo.woff2') }}" as="font" type="font/woff2" crossorigin>
    @vite(['resources/css/app.css', 'resources/css/site.css', 'resources/js/app.js'])
</head>
<body class="site">
    <a href="#conteudo" class="pula">Pular para o conteúdo</a>
    @include('partials.site-topo')

    <main>
        <div class="capa">
            <div class="miolo">
                <h1>{{ $heading ?? $title }}</h1>
                @if ($lead)<p class="chamada">{{ $lead }}</p>@endif
            </div>
            @if ($mascot)<div class="pouso"><img class="tomate comemora" src="/site/tomate-feliz.webp" width="320" height="339" alt=""></div>@endif
            <div class="trilho" aria-hidden="true"></div>
        </div>
        <div class="pendurado" id="conteudo">
            {{ $slot }}
        </div>
    </main>

    <footer class="miolo rodape-pe">
        <a href="{{ route('home') }}"><x-marca class="marca-logo" /></a>
        <p>© {{ now()->year }} {{ config('app.name') }}. Sistema para restaurantes, pizzarias e lanchonetes.</p>
        <nav aria-label="Rodapé">
            <a href="{{ route('legal.terms') }}">Termos de uso</a>
            <a href="{{ route('legal.privacy') }}">Privacidade</a>
        </nav>
    </footer>

    @livewireScripts
</body>
</html>
