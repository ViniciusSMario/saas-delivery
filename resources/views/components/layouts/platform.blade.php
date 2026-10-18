@php
    $platformUser = auth('platform')->user();
    $menu = \App\Platform\PlatformMenu::itemsFor($platformUser);
@endphp
<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>{{ $title ?? 'Admin' }} · {{ config('app.name') }} Admin</title>
    <link rel="preconnect" href="https://fonts.bunny.net">
    <link href="https://fonts.bunny.net/css?family=inter:400,500,600,700&display=swap" rel="stylesheet">
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="min-h-screen text-stone-900 antialiased" x-data="{ menu: false }" @keydown.escape.window="menu = false">
    <header class="sticky top-0 z-20 border-b border-white/10 bg-stone-950 text-white print:hidden">
        <div class="mx-auto flex max-w-7xl items-center gap-3 px-4 py-3 sm:px-6 lg:px-8">
            <a href="{{ route('platform.dashboard') }}" wire:navigate class="flex shrink-0 items-center gap-3">
                <span class="flex size-9 items-center justify-center rounded-xl bg-brand-600">
                    <x-icon name="building" class="size-5" />
                </span>
                <span class="hidden font-semibold sm:inline">{{ config('app.name') }}</span>
                <span class="badge bg-white/10 text-brand-300">Admin</span>
            </a>

            {{-- Menu: no celular vira uma linha rolável abaixo do topo --}}
            <nav class="mr-auto hidden gap-0.5 text-sm xl:flex">
                @foreach ($menu as $route => [$label, $match])
                    <a href="{{ route($route) }}" wire:navigate @class(['rounded-lg px-2.5 py-1.5 whitespace-nowrap font-medium transition', 'bg-white/10 text-white' => request()->routeIs(...$match), 'text-stone-400 hover:text-white' => ! request()->routeIs(...$match)])>{{ $label }}</a>
                @endforeach
            </nav>

            <button type="button" @click="$dispatch('open-palette')" class="ml-auto flex items-center gap-2 rounded-xl border border-white/10 bg-white/5 px-3 py-1.5 text-sm text-stone-400 transition hover:border-white/20 hover:text-stone-200 xl:ml-0" aria-label="Buscar">
                <x-icon name="search" class="size-4" />
                <span class="hidden 2xl:inline">Buscar estabelecimento</span>
                <span class="kbd">Ctrl K</span>
            </button>

            <div class="flex items-center gap-3 text-sm">
                <span class="hidden text-right 2xl:block">
                    <span class="block font-medium">{{ $platformUser->name }}</span>
                    <span class="block text-xs text-stone-400">{{ $platformUser->role }}</span>
                </span>
                <form method="POST" action="{{ route('platform.logout') }}">
                    @csrf
                    <button type="submit" class="btn btn-sm border border-white/15 text-stone-200 hover:bg-white/10" aria-label="Sair">
                        <x-icon name="logout" class="size-4" /> <span class="hidden sm:inline">Sair</span>
                    </button>
                </form>
            </div>
        </div>
        <nav class="flex gap-1 overflow-x-auto border-t border-white/10 px-3 py-2 text-sm scrollbar-none xl:hidden">
            @foreach ($menu as $route => [$label, $match])
                <a href="{{ route($route) }}" wire:navigate @class(['shrink-0 rounded-lg px-3 py-1.5 font-medium', 'bg-white/10 text-white' => request()->routeIs(...$match), 'text-stone-400' => ! request()->routeIs(...$match)])>{{ $label }}</a>
            @endforeach
        </nav>
    </header>

    <main class="mx-auto max-w-7xl px-4 py-6 sm:px-6 lg:px-8 lg:py-8">
        @include('partials.toasts-flash')

        {{ $slot }}
    </main>

    @include('partials.command-palette', ['palette' => \App\Platform\PlatformMenu::palette($platformUser)])
</body>
</html>
