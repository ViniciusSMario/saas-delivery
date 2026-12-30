@props(['title' => null, 'head' => null])
<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <meta name="theme-color" content="#ffc72c">
    <meta name="mobile-web-app-capable" content="yes">
    <meta name="apple-mobile-web-app-capable" content="yes">
    <meta name="apple-mobile-web-app-status-bar-style" content="default">
    <title>{{ $title ?? config('app.name') }}</title>
    <link rel="preload" href="{{ Vite::asset('resources/fonts/archivo-ui.woff2') }}" as="font" type="font/woff2" crossorigin>
    {{ $head }}
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
{{-- Casca de app: no celular ocupa a tela; no computador vira uma coluna centralizada. --}}
<body class="min-h-screen bg-surface">
    <div class="relative mx-auto min-h-screen max-w-xl border-line bg-white sm:border-x">
        {{ $slot }}
    </div>

    <x-ui.offline>Sem internet. O que você escolheu continua guardado.</x-ui.offline>

    {{-- Só para ter o Alpine (vem junto do Livewire). As páginas públicas não fazem
         requisições Livewire: funcionam também em meusistema.com/cardapio/{slug}. --}}
    @livewireScripts
</body>
</html>
