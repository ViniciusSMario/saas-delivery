<div wire:poll.10s.keep-alive x-data="orderAlarm" @order-alarm.window="update($event.detail)" class="print:hidden">
    @if ($serve->isNotEmpty() || $deliver->isNotEmpty())
        {{-- Acima das abas (ou da barra da comanda), ao alcance do polegar. --}}
        <div x-show="! silenced" class="fixed inset-x-3 bottom-24 z-20 mx-auto mb-[env(safe-area-inset-bottom)] max-w-lg">
            <section role="alert" aria-live="assertive" class="overflow-hidden rounded-2xl bg-white shadow-lifted ring-1 ring-primary">
                @include('partials.alarm-header', ['title' => $title])

                <ul class="divide-y divide-line">
                    @foreach ($serve->take(\App\Livewire\Tenant\FieldAlarm::SHOWN) as $order)
                        <li wire:key="serve-{{ $order->id }}" class="flex items-center gap-3 px-4 py-3">
                            <div class="min-w-0 flex-1">
                                <p class="truncate text-lg leading-tight font-extrabold tracking-[-0.018em]">{{ $commands->get($order->command_id)?->displayName() ?? 'Mesa' }}</p>
                                <p class="truncate text-xs text-muted">#{{ $order->number }} · {{ $order->items->map(fn ($item) => "{$item->quantity}× {$item->name}")->implode(', ') }}</p>
                            </div>
                            @can('orders.manage')
                                <button type="button" wire:click="claim({{ $order->id }})" wire:loading.attr="disabled" wire:target="claim({{ $order->id }})" class="btn-primary shrink-0 px-4">Vou levar</button>
                            @endcan
                        </li>
                    @endforeach

                    @foreach ($deliver->take(\App\Livewire\Tenant\FieldAlarm::SHOWN) as $order)
                        <li wire:key="deliver-{{ $order->id }}" class="flex items-center gap-3 px-4 py-3">
                            <div class="min-w-0 flex-1">
                                <p class="truncate text-lg leading-tight font-extrabold tracking-[-0.018em]">#{{ $order->number }}{{ $order->address_district ? ' · '.$order->address_district : '' }}</p>
                                <p class="truncate text-xs text-muted">{{ $order->customer_name }} · {{ (int) $order->items_count }} {{ (int) $order->items_count === 1 ? 'item' : 'itens' }}</p>
                            </div>
                            <button type="button" wire:click="take({{ $order->id }})" wire:loading.attr="disabled" wire:target="take({{ $order->id }})" class="btn-primary shrink-0 px-4">Pegar</button>
                        </li>
                    @endforeach
                </ul>

                <footer class="flex items-center gap-3 border-t border-line bg-surface px-4 text-sm">
                    <span class="flex flex-1 gap-4">
                        @if ($serve->isNotEmpty())<a href="{{ route('tables.ready') }}" wire:navigate class="py-3 font-bold text-accent">Ver prontos ({{ $serve->count() }})</a>@endif
                        @if ($deliver->isNotEmpty())<a href="{{ route('delivery.board') }}" wire:navigate class="py-3 font-bold text-accent">Ver entregas ({{ $deliver->count() }})</a>@endif
                    </span>
                    <button type="button" @click="silence()" class="py-3 font-semibold text-muted">Silenciar</button>
                </footer>
            </section>
        </div>
    @endif
</div>
