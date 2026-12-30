{{--
    Cardápio instalável na tela do celular. Vai em todas as páginas do cliente: o iPhone usa o
    manifesto da página em que a pessoa tocou em "Adicionar à Tela de Início" (sem ele, o ícone
    abriria sempre aquela página, e não o cardápio). $base: endereço do cardápio.
--}}
<link rel="manifest" href="{{ $base }}/manifest.webmanifest">
@php($iconVersion = app(\App\Modules\Establishment\AppIcon::class)->version())
<link rel="icon" type="image/png" sizes="192x192" href="{{ $base }}/app-icon/192.png?v={{ $iconVersion }}">
<link rel="apple-touch-icon" href="{{ $base }}/app-icon/apple.png?v={{ $iconVersion }}">
<meta name="apple-mobile-web-app-title" content="{{ \App\Modules\Establishment\Models\Establishment::current()->trade_name ?: tenant()->name }}">
<meta name="menu-app" content="{{ tenant()->getKey() }}">
<meta name="push-key" content="{{ config('push.vapid.public_key') }}">
@vite('resources/js/menu-app.js')
