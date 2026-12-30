@php
    $nav = \App\Support\PanelMenu::items();
    $user = auth()->user();
    $establishment = \App\Modules\Establishment\Models\Establishment::current();
    $tenant = tenant();
    $isOwner = $user->can('billing.manage');
    $locked = fn (array $item) => \App\Support\PanelMenu::locked($user, $item);
    $collapsed = request()->cookie('menu_recolhido') === '1';
    $isActive = fn (array $item) => request()->routeIs(...($item['match'] ?? [$item['route'], str_replace('.index', '.*', $item['route'])]));
@endphp
<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>{{ $title ?? 'Início' }} · {{ tenant()->name }}</title>
    @include('partials.favicon')
    @include('partials.js-guard')
    <link rel="preload" href="{{ Vite::asset('resources/fonts/archivo-ui.woff2') }}" as="font" type="font/woff2" crossorigin>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    @include('partials.pwa-head')
    @if ($user->canAny(['orders.view', 'orders.manage', 'cash.operate']))
        @vite('resources/js/alarm.js')
    @endif
</head>
<body class="min-h-screen" x-data="{ menu: false }" @keydown.escape.window="menu = false">
    <div class="lg:flex">
        {{-- Barra lateral --}}
        <aside data-sidebar id="menu-painel" @if ($collapsed) data-collapsed @endif class="group/menu print:hidden fixed inset-y-0 left-0 z-40 flex w-72 -translate-x-full flex-col border-r border-line bg-white text-muted transition-[translate,width] duration-200 lg:sticky lg:top-0 lg:h-screen lg:w-(--menu) lg:shrink-0 lg:translate-x-0"
               :class="menu && 'translate-x-0'">
            {{-- Recolher (computador): fica só a coluna de ícones, com o nome ao passar o mouse. --}}
            <button type="button" data-menu-toggle data-tip="{{ $collapsed ? 'Abrir menu' : 'Recolher menu' }}" aria-label="{{ $collapsed ? 'Abrir menu' : 'Recolher menu' }}" aria-expanded="{{ $collapsed ? 'false' : 'true' }}" aria-controls="menu-painel"
                    class="absolute top-[1.625rem] -right-3.5 z-10 hidden size-7 items-center justify-center rounded-full border border-line bg-white text-ink transition duration-150 hover:bg-primary hover:text-on-primary lg:flex">
                <x-icon name="chevron-left" class="size-4 group-data-collapsed/menu:rotate-180" />
            </button>
            <div class="flex items-center gap-3 px-5 py-5 lg:group-data-collapsed/menu:justify-center lg:group-data-collapsed/menu:px-0">
                @if ($establishment->logo_path)
                    <img src="{{ route('establishment.logo') }}" alt="" class="size-10 rounded-xl bg-white object-contain p-0.5">
                @else
                    <span class="flex size-10 items-center justify-center rounded-full bg-primary font-bold text-on-primary">{{ mb_strtoupper(mb_substr(tenant()->name, 0, 1)) }}</span>
                @endif
                <div class="min-w-0 lg:group-data-collapsed/menu:hidden">
                    <p class="truncate text-base leading-tight font-extrabold text-ink">{{ $establishment->trade_name ?: tenant()->name }}</p>
                    <p class="text-xs text-muted">Painel do estabelecimento</p>
                </div>
                <button type="button" class="btn-icon -mr-2 ml-auto lg:hidden" @click="menu = false" aria-label="Fechar menu">
                    <x-icon name="x" class="size-5" />
                </button>
            </div>

            <div class="px-3 pb-1">
                <button type="button" @click="menu = false; $dispatch('open-palette')" data-tip="Buscar (Ctrl K)" class="relative flex h-11 w-full items-center gap-3 rounded-full bg-surface px-4 lg:group-data-collapsed/menu:justify-center lg:group-data-collapsed/menu:px-0 text-sm text-muted transition duration-150 hover:bg-surface-2 hover:text-ink">
                    <x-icon name="search" class="size-[18px]" />
                    <span class="flex-1 text-left lg:group-data-collapsed/menu:sr-only">Buscar</span>
                    <span class="kbd lg:group-data-collapsed/menu:hidden!">Ctrl K</span>
                </button>
            </div>

            <nav data-keep-scroll="painel" class="flex-1 space-y-0.5 overflow-y-auto px-3 pb-4 scrollbar-none">
                @foreach ($nav as $item)
                    @if (isset($item['section']))
                        @if (! $item['can'] || $user->canAny((array) $item['can']) || $locked($item))
                            <p class="px-3 pt-5 pb-1.5 text-2xs font-extrabold tracking-[0.02em] text-muted uppercase lg:group-data-collapsed/menu:mx-3 lg:group-data-collapsed/menu:my-2.5 lg:group-data-collapsed/menu:h-px lg:group-data-collapsed/menu:overflow-hidden lg:group-data-collapsed/menu:bg-line lg:group-data-collapsed/menu:p-0">{{ $item['section'] }}</p>
                        @endif
                    @elseif ($locked($item))
                        <a href="{{ route('subscription') }}" wire:navigate title="Disponível em outro plano" data-tip="{{ $item['label'] }} (outro plano)" class="relative flex items-center gap-3 rounded-xl px-3 lg:group-data-collapsed/menu:justify-center lg:group-data-collapsed/menu:px-0 py-2.5 text-sm font-bold text-muted hover:bg-surface lg:py-2">
                            <x-icon :name="$item['icon']" class="size-[18px]" />
                            <span class="lg:group-data-collapsed/menu:sr-only">{{ $item['label'] }}</span>
                            <x-icon name="lock" class="ml-auto size-3.5 lg:group-data-collapsed/menu:hidden" />
                        </a>
                    @elseif (! $item['can'] || $user->canAny((array) $item['can']))
                        <a href="{{ route($item['route']) }}" wire:navigate @if ($isActive($item)) aria-current="page" @endif data-tip="{{ $item['label'] }}"
                           @class([
                               'relative flex items-center gap-3 rounded-xl px-3 py-2.5 text-sm transition duration-150 lg:py-2 lg:group-data-collapsed/menu:justify-center lg:group-data-collapsed/menu:px-0 lg:group-data-collapsed/menu:py-2.5',
                               'bg-primary font-extrabold text-on-primary' => $isActive($item),
                               'font-bold text-ink hover:bg-surface' => ! $isActive($item),
                           ])>
                            <x-icon :name="$item['icon']" class="size-[18px]" />
                            <span class="lg:group-data-collapsed/menu:sr-only">{{ $item['label'] }}</span>
                        </a>
                    @endif
                @endforeach
            </nav>

            <div class="border-t border-line p-3">
                <a href="{{ route('profile') }}" wire:navigate data-tip="Minha conta" class="relative flex items-center gap-3 rounded-xl px-2 py-2 hover:bg-surface lg:group-data-collapsed/menu:justify-center lg:group-data-collapsed/menu:px-0">
                    <span class="flex size-9 items-center justify-center rounded-full bg-surface-2 text-xs font-extrabold text-ink">{{ $user->initials() }}</span>
                    <span class="min-w-0 lg:group-data-collapsed/menu:sr-only">
                        <span class="block truncate text-sm font-bold text-ink">{{ $user->name }}</span>
                        <span class="block truncate text-xs text-muted">{{ $user->roles->pluck('name')->implode(', ') }}</span>
                    </span>
                </a>
                <div class="mt-1 flex items-center gap-2">
                    <form method="POST" action="{{ route('logout') }}" class="flex-1">
                        @csrf
                        <button type="submit" data-tip="Sair" class="relative flex w-full items-center gap-3 rounded-xl px-3 py-2.5 text-sm font-bold text-ink hover:bg-surface lg:py-2 lg:group-data-collapsed/menu:justify-center lg:group-data-collapsed/menu:px-0">
                            <x-icon name="logout" class="size-[18px]" /> <span class="lg:group-data-collapsed/menu:sr-only">Sair</span>
                        </button>
                    </form>
                    <x-marca class="mr-2 h-7 w-auto shrink-0 lg:group-data-collapsed/menu:hidden" />
                </div>
            </div>
        </aside>

        <div class="fixed inset-0 z-30 bg-ink/50 lg:hidden" x-show="menu" x-transition.opacity x-cloak @click="menu = false"></div>

        <div class="min-w-0 flex-1">
            {{-- Topo (celular): menu, nome e atalho para o cardápio --}}
            <header class="print:hidden sticky top-0 z-20 flex items-center gap-3 border-b border-line bg-white px-4 py-2 lg:hidden">
                <button type="button" class="btn-icon btn-ghost -ml-2" @click="menu = true" aria-label="Abrir menu">
                    <x-icon name="menu" class="size-6" />
                </button>
                <p class="truncate text-lg font-extrabold tracking-[-0.015em]">{{ $title ?? 'Início' }}</p>
                <button type="button" class="btn-icon btn-ghost ml-auto" @click="$dispatch('open-palette')" aria-label="Buscar">
                    <x-icon name="search" class="size-5" />
                </button>
                <a href="{{ url('/cardapio') }}" target="_blank" class="btn-icon btn-ghost -mr-2" aria-label="Ver cardápio público">
                    <x-icon name="external" class="size-5" />
                </a>
            </header>

            {{-- Modo suporte: a equipe do SaaS está usando a conta de alguém daqui. --}}
            @if ($support = session('support_access'))
                <div class="print:hidden sticky top-0 z-30 flex flex-wrap items-center justify-center gap-x-3 gap-y-1 bg-night-1 px-4 py-2 text-sm text-white">
                    <x-icon name="shield" class="size-4" />
                    <span>Modo suporte: <strong>{{ $support['email'] }}</strong> está usando a conta de {{ $support['user'] }}. Tudo fica registrado na auditoria.</span>
                    <form method="POST" action="{{ route('support.leave') }}">
                        @csrf
                        <button type="submit" class="rounded-full bg-white px-3.5 py-1.5 font-extrabold text-ink hover:bg-surface-2">Sair do modo suporte</button>
                    </form>
                </div>
            @endif

            <main @class(['mx-auto px-4 py-6 sm:px-6 lg:px-8 lg:py-8', 'max-w-7xl' => ! ($wide ?? false)])>
                {{-- Cadastro self-service: cardápio fora do ar até confirmar o e-mail. --}}
                @if ($isOwner && ! $tenant->email_verified_at)
                    <div class="print:hidden mb-6 flex flex-wrap items-center gap-3 rounded-2xl border border-primary bg-primary-tint px-4 py-3 text-sm text-ink">
                        <x-icon name="alert" class="size-5 text-warning-ink" />
                        <span class="flex-1">Confirme seu e-mail (<strong>{{ $tenant->billing_email }}</strong>) para colocar o cardápio online no ar. Enquanto isso, você já pode montar o cardápio.</span>
                        <form method="POST" action="{{ route('verification.resend') }}">
                            @csrf
                            <button type="submit" class="btn-secondary btn-sm">Reenviar e-mail</button>
                        </form>
                    </div>
                @endif

                {{-- Assinatura: aviso só para o dono --}}
                @if ($isOwner && ! request()->routeIs('subscription'))
                    @php
                        $payDeadline = $tenant->billingDeadline();
                        $trialEndsToday = $tenant->trial_ends_at?->isFuture() && $tenant->trial_ends_at->timezone('America/Sao_Paulo')->isToday();
                    @endphp
                    @if ($tenant->subscription_status === 'trialing' && ! $tenant->billing_subscription_id && $tenant->trial_ends_at?->isFuture())
                        <div class="print:hidden mb-6 flex flex-wrap items-center gap-3 rounded-2xl bg-info-tint px-4 py-3 text-sm text-ink">
                            <x-icon name="clock" class="size-5 text-info" />
                            <span class="flex-1">
                                @if ($trialEndsToday)
                                    Seu teste grátis termina <strong>hoje, às {{ $tenant->trial_ends_at->timezone('America/Sao_Paulo')->format('H:i') }}</strong>. Escolha um plano para continuar sem interrupção.
                                @else
                                    Teste grátis: {{ $tenant->trialDaysLeft() === 1 ? 'falta' : 'faltam' }} <strong>{{ $tenant->trialDaysLeft() }} {{ $tenant->trialDaysLeft() === 1 ? 'dia' : 'dias' }}</strong> (até {{ $tenant->trial_ends_at->timezone('America/Sao_Paulo')->format('d/m') }}). Escolha um plano para continuar sem interrupção.
                                @endif
                            </span>
                            <a href="{{ route('subscription') }}" wire:navigate class="btn-primary btn-sm">Escolher plano</a>
                        </div>
                    @elseif ($payDeadline)
                        {{-- Devendo: teste acabou sem plano ou fatura vencida. Mostra até quando dá para pagar. --}}
                        <div class="print:hidden mb-6 flex flex-wrap items-center gap-3 rounded-2xl bg-accent-tint px-4 py-3 text-sm text-accent-deep">
                            <x-icon name="alert" class="size-5 text-accent" />
                            <span class="flex-1">
                                @if (! $tenant->billing_subscription_id)
                                    <strong>Seu teste grátis terminou.</strong> Escolha um plano até <strong>{{ $payDeadline->timezone('America/Sao_Paulo')->format('d/m') }}</strong> para não perder o acesso; depois disso, o painel e o cardápio online ficam bloqueados (nenhum dado é apagado).
                                @else
                                    <strong>Fatura em aberto.</strong> Pague até <strong>{{ $payDeadline->timezone('America/Sao_Paulo')->format('d/m') }}</strong> para evitar a suspensão do painel e do cardápio online.
                                @endif
                            </span>
                            @if ($payUrl = $tenant->openInvoiceUrl())
                                <a href="{{ $payUrl }}" target="_blank" class="btn-danger btn-sm">Pagar fatura</a>
                            @else
                                <a href="{{ route('subscription') }}" wire:navigate class="btn-danger btn-sm">Escolher plano</a>
                            @endif
                        </div>
                    @endif

                    {{-- Limite brando de pedidos do mês: só avisa, nunca bloqueia. --}}
                    @if (\App\Modules\Orders\MonthlyOrders::limit())
                        @php($ordersCount = \App\Modules\Orders\MonthlyOrders::count())
                        @php($ordersPercent = \App\Modules\Orders\MonthlyOrders::percent($ordersCount))
                        @if ($ordersPercent >= 80)
                            <div @class(['print:hidden mb-6 flex flex-wrap items-center gap-3 rounded-2xl border px-4 py-3 text-sm', 'border-accent bg-accent-tint text-accent-deep' => $ordersPercent >= 100, 'border-primary bg-primary-tint text-ink' => $ordersPercent < 100])>
                                <x-icon name="trending" class="size-5" />
                                <span class="flex-1">
                                    {{ $ordersCount }} de {{ \App\Modules\Orders\MonthlyOrders::limit() }} pedidos do mês ({{ $ordersPercent }}%).
                                    {{ $ordersPercent >= 100 ? 'Você passou do limite do plano; os pedidos continuam entrando.' : 'Você está perto do limite do plano.' }}
                                </span>
                                <a href="{{ route('subscription') }}" wire:navigate class="btn-secondary btn-sm">Ver planos</a>
                            </div>
                        @endif
                    @endif
                @endif

                @include('partials.toasts-flash')

                {{-- Avisos da equipe da plataforma (manutenção, novidades) --}}
                <livewire:shared.announcements />

                @if (! request()->routeIs('profile', 'onboarding') && \App\Modules\Push\StaffAlerts::receivesAlerts($user))
                    @include('partials.push-banner', ['what' => 'quando chegar um pedido pelo cardápio online', 'class' => 'mb-6'])
                @endif

                {{ $slot }}
            </main>
        </div>
    </div>

    @include('partials.command-palette')

    {{-- Pedido esperando aceite e conta pedida: cartão e som em qualquer tela do painel. --}}
    @canany(['orders.manage', 'cash.operate'])
        <livewire:tenant.order-alarm />
    @endcanany
    <x-ui.offline>Sem internet. Espere a conexão voltar para salvar ou lançar.</x-ui.offline>
</body>
</html>
