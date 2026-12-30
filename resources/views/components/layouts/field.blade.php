{{--
    "Modo app" do garçom e do entregador: feito para o celular, com abas grandes
    embaixo e nada além do que eles usam. Telas de detalhe (comanda) escondem as abas
    e têm a própria barra de ações.
--}}
@php
    $user = auth()->user();
    $establishment = \App\Modules\Establishment\Models\Establishment::current();
    $detail = request()->routeIs('tables.command', 'orders.edit');
@endphp
<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>{{ $title ?? 'Início' }} · {{ tenant()->name }}</title>
    @include('partials.favicon')
    @include('partials.js-guard')
    <link rel="preload" href="{{ Vite::asset('resources/fonts/archivo-ui.woff2') }}" as="font" type="font/woff2" crossorigin>
    @vite(['resources/css/app.css', 'resources/js/app.js', 'resources/js/alarm.js'])
    @include('partials.pwa-head')
</head>
<body class="min-h-screen">
    @unless ($detail)
        <header class="print:hidden sticky top-0 z-20 border-b border-line bg-white pt-[env(safe-area-inset-top)]">
            <div class="mx-auto flex max-w-5xl items-center gap-3 px-4 py-2.5">
                @if ($establishment->logo_path)
                    <img src="{{ route('establishment.logo') }}" alt="" class="size-9 rounded-xl bg-white object-contain ring-1 ring-line">
                @else
                    <span class="flex size-9 items-center justify-center rounded-full bg-primary font-bold text-on-primary">{{ mb_strtoupper(mb_substr(tenant()->name, 0, 1)) }}</span>
                @endif
                <div class="min-w-0 flex-1">
                    <p class="truncate text-lg leading-tight font-extrabold tracking-[-0.015em]">{{ $title ?? 'Início' }}</p>
                    <p class="truncate text-xs text-muted">{{ $establishment->trade_name ?: tenant()->name }}</p>
                </div>
                <div class="relative" x-data="{ open: false }" @keydown.escape.window="open = false">
                    <button type="button" @click="open = ! open" class="flex size-11 items-center justify-center rounded-full bg-surface text-sm font-extrabold text-ink hover:bg-surface-2" aria-label="Minha conta">
                        {{ $user->initials() }}
                    </button>
                    <div x-show="open" x-cloak x-transition.origin.top.right @click.outside="open = false" class="absolute right-0 z-30 mt-2 w-60 overflow-hidden rounded-2xl border border-line bg-white shadow-sheet">
                        <div class="border-b border-line px-4 py-3">
                            <p class="truncate font-extrabold">{{ $user->name }}</p>
                            <p class="truncate text-xs text-muted">{{ $user->roles->pluck('name')->implode(', ') }}</p>
                        </div>
                        <a href="{{ route('profile') }}" wire:navigate class="flex items-center gap-3 px-4 py-3 text-sm font-medium hover:bg-surface"><x-icon name="user" class="size-5 text-faint" /> Minha conta</a>
                        <form method="POST" action="{{ route('logout') }}">
                            @csrf
                            <button type="submit" class="flex w-full items-center gap-3 px-4 py-3 text-sm font-medium text-accent-deep hover:bg-accent-tint"><x-icon name="logout" class="size-5" /> Sair</button>
                        </form>
                    </div>
                </div>
            </div>
        </header>
    @endunless

    @if ($support = session('support_access'))
        <div class="print:hidden flex flex-wrap items-center justify-center gap-x-3 gap-y-1 bg-night-1 px-4 py-2 text-sm text-white">
            <x-icon name="shield" class="size-4" />
            <span>Modo suporte: <strong>{{ $support['email'] }}</strong> usando a conta de {{ $support['user'] }}.</span>
            <form method="POST" action="{{ route('support.leave') }}">
                @csrf
                <button type="submit" class="rounded-full bg-white px-3.5 py-1.5 font-extrabold text-ink hover:bg-surface-2">Sair do modo suporte</button>
            </form>
        </div>
    @endif

    <main @class(['mx-auto max-w-5xl px-4', 'pt-4 pb-28' => ! $detail, 'pb-6' => $detail])>
        @include('partials.toasts-flash')

        @if (! $detail && ! request()->routeIs('profile') && \App\Modules\Push\StaffAlerts::receivesAlerts($user))
            @include('partials.push-banner', ['what' => \App\Modules\Push\StaffAlerts::summaryFor($user), 'auto' => true])
        @endif

        {{ $slot }}
    </main>

    {{-- Pedido pronto ou entrega esperando: cartão, som e vibração, também com a comanda aberta. --}}
    <livewire:tenant.field-alarm />

    @unless ($detail)
        <livewire:tenant.field-nav />
    @endunless
    <x-ui.offline>Sem internet. Espere a conexão voltar para salvar ou lançar.</x-ui.offline>
</body>
</html>
