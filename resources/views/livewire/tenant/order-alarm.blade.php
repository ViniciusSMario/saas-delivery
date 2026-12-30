<div wire:poll.10s.keep-alive x-data="orderAlarm" @order-alarm.window="update($event.detail)" class="print:hidden">
    @if ($count || $billCount || $stuck->isNotEmpty())
        <div x-data="{ expanded: false, compact: {{ $compact ? 'true' : 'false' }} }"
             @class(['pointer-events-none fixed inset-x-3 z-40 sm:w-96', 'bottom-3 sm:bottom-6' => ! $raised, 'bottom-24 xl:bottom-6' => $raised, 'sm:inset-x-auto sm:right-6' => ! $compact, 'sm:inset-x-0 sm:mx-auto' => $compact])>
            {{-- Silenciado (ou numa tela de cobrança): vira uma pílula, que abre o cartão de novo. --}}
            <button type="button" x-show="(silenced || compact) && ! expanded" x-cloak @click="expanded = true"
                    @class(['pointer-events-auto flex items-center gap-2 rounded-full bg-primary px-4 py-2.5 text-sm font-bold text-on-primary shadow-order', 'ml-auto' => ! $compact, 'mx-auto' => $compact])>
                <span class="relative flex size-4 items-center justify-center">
                    <span x-show="! silenced" class="absolute inset-0 animate-ping rounded-full bg-accent"></span>
                    <x-icon name="bell" class="relative size-4" />
                </span>
                {{ $pill }}
            </button>

            <section x-show="! (silenced || compact) || expanded" @if ($compact) x-cloak @endif role="alert" aria-live="assertive"
                     class="pointer-events-auto overflow-hidden rounded-2xl bg-white shadow-lifted ring-1 ring-primary">
                @include('partials.alarm-header', ['title' => $title])

                <ul class="max-h-[60vh] divide-y divide-line overflow-y-auto">
                    {{-- Cupom parado: a cozinha não está vendo esses pedidos no papel. --}}
                    @foreach ($stuck as $printer)
                        @php($minutes = (int) abs($printer['since']->diffInMinutes(now())))
                        @php($network = $printer['station']->isNetwork())
                        <li wire:key="stuck-{{ $printer['station']->id }}" class="flex items-center gap-3 px-4 py-3">
                            <span class="flex size-9 shrink-0 items-center justify-center rounded-full bg-primary-tint text-ink"><x-icon name="printer" class="size-5" /></span>
                            <span class="min-w-0 flex-1">
                                <span class="flex items-baseline gap-2">
                                    <span class="truncate font-extrabold tracking-[-0.018em]">{{ \App\Support\Plural::of($printer['count'], 'cupom parado', 'cupons parados') }}</span>
                                    <span class="ml-auto shrink-0 text-xs font-bold tabular-nums text-accent">há {{ $minutes }} min</span>
                                </span>
                                <span class="block text-xs text-muted"><strong>{{ $printer['station']->name }}</strong>: {{ $network ? 'a impressora não respondeu. Confira se está ligada e com papel.' : 'a estação de impressão está fechada ou parou. Deixe ela aberta no computador da impressora.' }}</span>
                            </span>
                            @if (! $network)
                                <a href="{{ route('printing.station', ['setores' => [$printer['station']->id]]) }}" class="btn-primary btn-sm shrink-0">Abrir</a>
                            @endif
                        </li>
                    @endforeach

                    {{-- Conta pedida: a mesa está esperando para pagar. --}}
                    @foreach ($bills as $bill)
                        @php($minutes = (int) abs($bill['at']->diffInMinutes(now())))
                        <li wire:key="bill-{{ $bill['key'] }}" class="flex items-center gap-3 px-4 py-3">
                            <span class="flex size-9 shrink-0 items-center justify-center rounded-full bg-accent text-white"><x-icon name="file" class="size-5" /></span>
                            <a href="{{ route('tables.command', $bill['command']) }}" wire:navigate @click="seen('bill', '{{ $bill['key'] }}')" class="min-w-0 flex-1">
                                <span class="flex items-baseline gap-2">
                                    <span class="truncate font-extrabold tracking-[-0.018em]">{{ $bill['command']->displayName() }}</span>
                                    <span @class(['ml-auto shrink-0 text-xs font-bold tabular-nums', 'text-muted' => $minutes < 5, 'text-accent' => $minutes >= 5])>{{ $minutes < 1 ? 'agora' : "há {$minutes} min" }}</span>
                                </span>
                                <span class="block truncate text-xs text-muted">Pediu a conta{{ $bill['by'] ? ' · '.$bill['by'] : '' }}</span>
                            </a>
                            <a href="{{ route('tables.command', $bill['command']) }}" wire:navigate @click="seen('bill', '{{ $bill['key'] }}')" class="btn-primary btn-sm shrink-0">Receber</a>
                        </li>
                    @endforeach

                    @foreach ($orders as $order)
                        @php($minutes = (int) abs($order->waitingSince()->diffInMinutes(now())))
                        @php($items = (int) $order->items_count.' '.((int) $order->items_count === 1 ? 'item' : 'itens'))
                        <li wire:key="alarm-{{ $order->id }}" class="flex items-center gap-3 px-4 py-3">
                            <a href="{{ route('orders.show', $order) }}" wire:navigate class="min-w-0 flex-1">
                                <span class="flex items-baseline gap-2">
                                    <span class="text-lg font-extrabold tracking-[-0.018em]">#{{ $order->number }}</span>
                                    <span class="font-semibold tabular-nums">{{ $order->total_cents->format() }}</span>
                                    <span @class(['ml-auto text-xs font-bold tabular-nums', 'text-muted' => $minutes < 5, 'text-accent' => $minutes >= 5])>
                                        {{ $minutes < 1 ? 'agora' : "há {$minutes} min" }}
                                    </span>
                                </span>
                                <span class="block truncate text-xs text-muted">
                                    @if ($order->source === \App\Modules\Orders\Enums\OrderSource::Table)
                                        {{ $order->customer_name }} · {{ $order->createdBy ? 'lançado por '.\Illuminate\Support\Str::before($order->createdBy->name, ' ') : 'pelo celular' }} · {{ $items }}
                                    @else
                                        {{ $order->fulfillment->label() }}{{ $order->fulfillment->value === 'delivery' && $order->address_district ? ' · '.$order->address_district : '' }} · {{ $order->customer_name }} · {{ $items }}
                                    @endif
                                </span>
                                @if ($order->scheduled_for)<span class="flex items-center gap-1 text-xs font-bold text-ink"><x-icon name="clock" class="size-3.5" /> {{ $order->isForLater() ? 'Agendado para' : 'Preparar para' }} {{ \App\Modules\Orders\OrderSchedule::label($order->scheduled_for) }}</span>@endif
                                @if ($pixAhead && $order->pendingPix())<span class="block text-xs font-bold text-warning-ink">Pix a conferir</span>@endif
                            </a>
                            <button type="button" wire:click="accept({{ $order->id }})" wire:loading.attr="disabled" wire:target="accept({{ $order->id }})"
                                    class="btn-primary btn-sm shrink-0">
                                <x-icon name="check" class="size-4" stroke="2.4" /> {{ $order->isForLater() ? 'Confirmar' : 'Aceitar' }}
                            </button>
                        </li>
                    @endforeach
                </ul>

                <footer class="flex items-center gap-3 border-t border-line bg-surface px-4 py-2 text-xs text-muted">
                    <span class="flex-1">
                        @if ($orders->contains(fn ($order) => $order->isForLater())) O agendado volta a tocar na hora de preparar. @elseif ($count) Aceitar inicia o preparo. @endif
                        @if ($count > count($orders))
                            <a href="{{ route('orders.board') }}" wire:navigate class="font-semibold text-accent hover:underline">Ver todos ({{ $count }})</a>
                        @endif
                    </span>
                    <button type="button" x-show="! silenced" @click="silence(); expanded = false" class="font-semibold text-muted hover:text-ink">Silenciar</button>
                    <button type="button" x-show="silenced || compact" x-cloak @click="expanded = false" class="font-semibold text-muted hover:text-ink">Minimizar</button>
                </footer>
            </section>
        </div>
    @endif
</div>
