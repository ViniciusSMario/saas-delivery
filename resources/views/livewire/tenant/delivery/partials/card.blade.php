{{-- Cartão de entrega (botões grandes, para usar com uma mão). Espera: $order, $mode (ready | mine | other), $city, $manager, $couriers. --}}
@php
    $payment = $order->duePayment();
    $toCollect = $payment !== null;
    $mapUrl = 'https://www.google.com/maps/search/?api=1&query='.urlencode(\App\Livewire\Tenant\Delivery\Board::mapAddress($order, $city));
    $digits = preg_replace('/\D/', '', (string) $order->customer_phone);
    $since = $mode === 'ready' ? $order->updated_at : $order->dispatched_at;
    $change = $toCollect ? $payment->change() : null;
@endphp
<article wire:key="dl-{{ $mode }}-{{ $order->id }}" class="card overflow-hidden">
    <div class="space-y-3 p-4">
        <div>
            <div class="flex items-center gap-2">
                <p class="shrink-0 text-2xl leading-none font-black tracking-[-0.018em]">#{{ $order->number }}</p>
                @if ($order->address_district)<span class="badge-gray block min-w-0 truncate text-sm normal-case">{{ $order->address_district }}</span>@endif
                @if ($since)<p class="ml-auto shrink-0 text-xs text-muted">{{ $mode === 'ready' ? 'pronto' : 'saiu' }} {{ $since->locale('pt_BR')->diffForHumans(short: true) }}</p>@endif
            </div>
            <p class="mt-1.5 font-medium text-ink">{{ $order->customer_name }}</p>
        </div>

        <a href="{{ $mapUrl }}" target="_blank" rel="noopener" class="flex items-start gap-3 rounded-xl bg-surface p-3 transition duration-150 hover:bg-surface-2">
            <x-icon name="pin" class="mt-0.5 size-5 shrink-0 text-ink" />
            <span class="min-w-0 flex-1">
                <span class="block font-semibold">{{ $order->address() }}</span>
                @if ($order->address_reference)<span class="block text-sm text-muted">Ref.: {{ $order->address_reference }}</span>@endif
            </span>
            <x-icon name="external" class="mt-0.5 size-4 shrink-0 text-faint" />
        </a>

        @if ($toCollect)
            <div class="rounded-xl border-[1.5px] border-primary bg-primary-tint px-3 py-2.5">
                <p class="flex items-baseline justify-between gap-2">
                    <span class="text-sm font-semibold text-ink">Cobrar · {{ $payment->method?->name }}</span>
                    <span class="text-xl font-black whitespace-nowrap text-ink tabular-nums">{{ $payment->amount_cents->format() }}</span>
                </p>
                @if ($order->isPartlyPaid())
                    <p class="mt-0.5 text-sm text-ink">É só a diferença: {{ $order->amountPaid()->format() }} já foram pagos.</p>
                @endif
                @if ($pixAhead && $order->pendingPix())
                    <p class="mt-0.5 text-sm text-ink">O cliente pode já ter pago pelo celular. Confira com a loja antes de cobrar.</p>
                @endif
                @if ($change)
                    <p class="mt-0.5 text-sm text-ink">Cliente paga com {{ $payment->change_for_cents->format() }}: <strong>levar {{ $change->format() }} de troco</strong></p>
                @endif
            </div>
        @else
            <p class="flex items-center gap-2 rounded-xl bg-success-tint px-3 py-2.5 text-sm font-semibold text-success-ink"><x-icon name="check" class="size-4" stroke="2.6" /> Pago. Não precisa cobrar.</p>
        @endif

        <div class="flex flex-wrap items-center gap-2 text-sm text-muted">
            <span>{{ \App\Support\Plural::of((int) $order->items->sum('quantity'), 'item', 'itens') }}</span>
            @if ($order->customerGetsPush())<span class="badge-gray normal-case" title="O cliente recebe os avisos no celular"><x-icon name="bell" class="size-3.5" /> com avisos</span>@endif
            @if ($mode === 'other' && $order->courier)<span class="badge-gray normal-case">{{ $order->courier->name }}</span>@endif
        </div>
        @if ($order->notes)
            <p class="rounded-lg bg-primary-tint px-2.5 py-1.5 text-sm font-medium text-ink">Obs.: {{ $order->notes }}</p>
        @endif
    </div>

    <div class="space-y-2 border-t border-line p-3">
        @if ($mode !== 'ready')
            <div @class(['grid gap-2', 'grid-cols-3' => $whatsapp || ! $digits, 'grid-cols-2' => ! $whatsapp && $digits])>
                <a href="{{ $mapUrl }}" target="_blank" rel="noopener" class="btn-secondary h-12 flex-col gap-0.5 text-xs"><x-icon name="pin" class="size-5" /> Mapa</a>
                @if ($digits)
                    <a href="tel:{{ $digits }}" class="btn-secondary h-12 flex-col gap-0.5 text-xs"><x-icon name="phone" class="size-5" /> Ligar</a>
                    @if ($whatsapp)<a href="{{ \App\Modules\Messaging\OrderMessages::link($order, 'dispatched') }}" target="_blank" rel="noopener" class="btn-secondary h-12 flex-col gap-0.5 text-xs text-success-ink"><x-icon name="share" class="size-5" /> WhatsApp</a>@endif
                @else
                    <span class="col-span-2 flex items-center justify-center rounded-xl border border-dashed border-line text-xs text-muted">Sem telefone</span>
                @endif
            </div>
        @endif

        @if ($mode === 'ready')
            @if ($manager && $couriers->isNotEmpty())
                <select class="input h-12" aria-label="Escolher entregador"
                        x-data @change="if ($event.target.value) $wire.assign({{ $order->id }}, parseInt($event.target.value)); $event.target.value = ''">
                    <option value="">Mandar com outro entregador…</option>
                    @foreach ($couriers as $courier)
                        <option value="{{ $courier->id }}">{{ $courier->name }}</option>
                    @endforeach
                </select>
            @endif
            @can('deliveries.operate')
                <button type="button" wire:click="take({{ $order->id }})" wire:loading.attr="disabled" class="btn-primary btn-xl"><x-icon name="truck" class="size-6" /> Pegar entrega</button>
            @endcan
        @elseif ($mode === 'mine')
            <button type="button" wire:click="complete({{ $order->id }})" wire:loading.attr="disabled"
                    wire:confirm="Confirmar a entrega do pedido #{{ $order->number }}{{ $toCollect ? ' e que você recebeu '.$payment->amount_cents->format() : '' }}?"
                    class="btn-success btn-xl">
                <x-icon name="check" class="size-6" stroke="2.4" /> {{ $toCollect ? 'Entregue e recebi' : 'Entregue' }}
            </button>
        @else
            <div class="grid grid-cols-[1fr_auto] gap-2">
                @if ($couriers->isNotEmpty())
                    <select class="input h-12" aria-label="Trocar entregador"
                            x-data @change="if ($event.target.value) $wire.assign({{ $order->id }}, parseInt($event.target.value)); $event.target.value = ''">
                        <option value="">Trocar entregador…</option>
                        @foreach ($couriers as $courier)
                            <option value="{{ $courier->id }}">{{ $courier->name }}</option>
                        @endforeach
                    </select>
                @endif
                <button type="button" wire:click="complete({{ $order->id }})" wire:confirm="Marcar o pedido #{{ $order->number }} como entregue?" class="btn-secondary h-12">Entregue</button>
            </div>
        @endif
    </div>
</article>
