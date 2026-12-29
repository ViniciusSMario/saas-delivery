@props(['cta' => 'Testar grátis', 'plans' => collect()])
{{-- Moldura do site do sistema. Não carrega Tailwind, Livewire nem Alpine: a página abre leve no celular. --}}
@php
    $title = 'Delivery próprio para restaurante, sem comissão';
    $description = 'Cardápio online, cozinha, mesas, entregas e caixa num sistema só, por mensalidade fixa e sem comissão por pedido. Teste grátis, sem cartão.';
    $data = [
        '@context' => 'https://schema.org',
        '@type' => 'SoftwareApplication',
        'name' => config('app.name'),
        'applicationCategory' => 'BusinessApplication',
        'operatingSystem' => 'Web',
        'inLanguage' => 'pt-BR',
        'url' => route('home'),
        'image' => url('/marca/icone-512.png'),
        'description' => $description,
        'offers' => $plans->map(fn ($plan) => [
            '@type' => 'Offer',
            'name' => $plan->name,
            'price' => number_format($plan->price_cents / 100, 2, '.', ''),
            'priceCurrency' => 'BRL',
            'url' => route('signup.create', ['plano' => $plan->slug]),
        ])->values()->all(),
    ];
@endphp
<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="theme-color" content="#ee5729">
    <title>{{ $title }} | {{ config('app.name') }}</title>
    <meta name="description" content="{{ $description }}">
    @include('partials.favicon')
    <link rel="canonical" href="{{ route('home') }}">
    <meta property="og:type" content="website">
    <meta property="og:locale" content="pt_BR">
    <meta property="og:site_name" content="{{ config('app.name') }}">
    <meta property="og:title" content="Receba pedidos sem pagar comissão.">
    <meta property="og:description" content="{{ $description }}">
    <meta property="og:url" content="{{ route('home') }}">
    <meta property="og:image" content="{{ url('/site/compartilhar.jpg') }}">
    <meta property="og:image:width" content="1200">
    <meta property="og:image:height" content="630">
    <meta name="twitter:card" content="summary_large_image">
    <link rel="preload" href="{{ Vite::asset('resources/fonts/archivo.woff2') }}" as="font" type="font/woff2" crossorigin>
    <script type="application/ld+json">{!! json_encode($data, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG) !!}</script>
    @vite(['resources/css/landing.css', 'resources/js/landing.js'])
</head>
<body>
    <a href="#conteudo" class="pula">Pular para o conteúdo</a>
    @include('partials.site-topo', ['planos' => $plans->isNotEmpty()])
    <main>{{ $slot }}</main>
    {{-- No celular, depois do topo, a ação fica ao alcance do polegar. --}}
    <div class="barra" data-barra hidden><a href="{{ route('signup.create') }}" class="botao botao-acao" data-cta>{{ $cta }}</a></div>
</body>
</html>
