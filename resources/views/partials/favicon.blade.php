{{-- Ícone da aba. No restaurante, o ícone da tela do celular é o dele (partials/pwa-head e public-menu/partials/app-head). --}}
<link rel="icon" href="/favicon.ico" sizes="32x32">
<link rel="icon" href="/marca/icone.svg" type="image/svg+xml">
@unless (tenant())
    <link rel="apple-touch-icon" href="/marca/icone-180.png">
@endunless
