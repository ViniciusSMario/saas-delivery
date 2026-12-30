{{-- Pedidos agendados: esperam aqui, sem ocupar as colunas, até a hora de preparar. --}}
@if ($scheduled->isNotEmpty())
    @php($toConfirm = $scheduled->whereNull('schedule_confirmed_at')->count())
    <section class="rounded-2xl bg-surface p-2.5" x-data="{ open: {{ $toConfirm ? 'true' : 'false' }} }" wire:key="scheduled-{{ $toConfirm ? 'confirm' : 'quiet' }}">
        <button type="button" class="flex w-full items-center gap-2 px-1.5 py-1 text-left" @click="open = ! open" :aria-expanded="open">
            <span class="flex size-8 shrink-0 items-center justify-center rounded-full bg-white text-ink"><x-icon name="clock" class="size-4" stroke="2.2" /></span>
            <span class="min-w-0 flex-1">
                <span class="text-lg font-extrabold tracking-[-0.015em]">Agendados</span>
                <span class="ml-1.5 text-sm text-muted">próximo: #{{ $scheduled[0]->number }}, {{ \App\Modules\Orders\OrderSchedule::label($scheduled[0]->scheduled_for) }}</span>
            </span>
            @if ($toConfirm)<span class="badge-amber shrink-0 normal-case">{{ $toConfirm }} a confirmar</span>@endif
            <span class="shrink-0 rounded-full bg-white px-2.5 py-0.5 text-xs font-bold text-ink">{{ $scheduled->count() }}</span>
            <span class="shrink-0 transition" :class="open && 'rotate-90'"><x-icon name="chevron-right" class="size-4" /></span>
        </button>
        <ul x-show="open" class="mt-2 grid gap-2.5 md:grid-cols-2 xl:grid-cols-4">
            @foreach ($scheduled as $order)
                <li wire:key="scheduled-{{ $order->id }}" class="flex flex-col gap-2 rounded-xl border-[1.5px] border-line bg-white p-3.5 text-sm">
                    <p class="flex items-baseline justify-between gap-2">
                        <span class="font-extrabold">{{ \Illuminate\Support\Str::ucfirst(\App\Modules\Orders\OrderSchedule::label($order->scheduled_for)) }}</span>
                        <a href="{{ route('orders.show', $order) }}" wire:navigate class="font-bold hover:underline">#{{ $order->number }}</a>
                    </p>
                    <p class="text-muted">{{ $order->fulfillment->label() }} · {{ $order->customer_name }} · {{ $order->total_cents->format() }}
                        @if ($pixAhead && $order->pendingPix())<span class="font-semibold text-warning-ink">· Pix a conferir</span>@endif
                    </p>
                    <p class="line-clamp-2">{{ $order->items->map(fn ($item) => $item->quantity.'× '.$item->name)->implode(', ') }}</p>
                    <p class="text-xs text-muted">Entra na cozinha {{ \App\Modules\Orders\OrderSchedule::label($order->prepare_at) }}.</p>
                    @can('orders.manage')
                        <div class="mt-auto flex flex-wrap gap-2 pt-1">
                            @if (! $order->schedule_confirmed_at)
                                <button type="button" wire:click="confirmSchedule({{ $order->id }})" wire:loading.attr="disabled" class="btn-primary btn-sm flex-1">Confirmar</button>
                            @else
                                <span class="flex flex-1 items-center gap-1 text-xs font-bold text-success-ink"><x-icon name="check" class="size-4" stroke="2.4" /> Confirmado</span>
                            @endif
                            <button type="button" wire:click="advance({{ $order->id }})" wire:confirm="Começar agora o pedido #{{ $order->number }}? Ele está marcado para {{ \App\Modules\Orders\OrderSchedule::label($order->scheduled_for) }}." data-confirm-button="Preparar agora" class="btn-secondary btn-sm flex-1 whitespace-nowrap">Preparar agora</button>
                        </div>
                    @endcan
                </li>
            @endforeach
        </ul>
    </section>
@endif
