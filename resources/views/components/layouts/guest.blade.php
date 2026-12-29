{{-- Entrar, senha e verificação: painel de tomate, com o formulário pendurado no trilho. Visual em resources/css/site.css. --}}
@php($name = $brand ?? tenant()?->name ?? config('app.name'))
<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>{{ $title ?? 'Entrar' }} · {{ $name }}</title>
    <link rel="preload" href="{{ Vite::asset('resources/fonts/archivo.woff2') }}" as="font" type="font/woff2" crossorigin>
    @vite(['resources/css/app.css', 'resources/css/site.css', 'resources/js/app.js'])
    @include('partials.pwa-head')
</head>
<body class="site acesso">
    <main class="capa">
        <p class="sobre">{{ $eyebrow ?? 'Sistema do estabelecimento' }}</p>
        <h1>{{ $name }}</h1>
        <div class="pouso" aria-hidden="true">
            <img class="tomate" src="/site/tomate.webp" width="320" height="339" alt="">
            <img class="tomate" src="/site/tomate-feliz.webp" width="320" height="339" alt="">
        </div>
        <div class="trilho" aria-hidden="true"></div>
        <div class="papel-saida">
            <div class="papel ficha">
                {{ $slot }}
            </div>
        </div>
    </main>
</body>
</html>
