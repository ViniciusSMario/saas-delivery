<div class="space-y-4 pb-24 xl:pb-0">
    <x-ui.page-header :title="'Alterar pedido #'.$order->number" :back="$back" :back-label="$order->command_id ? 'Comanda' : 'Pedido'"
                      :subtitle="collect([$order->fulfillment->label(), $order->customer_name, $order->status->label()])->filter()->implode(' · ')">
        @include('partials.shortcuts-button')
    </x-ui.page-header>

    @error('status') <div class="alert-error"><x-icon name="alert" class="mt-0.5 size-4" /> {{ $message }}</div> @enderror

    @if ($pix)
        {{-- O código Pix que o cliente tem leva o valor antigo: melhor saber antes se ele já pagou. --}}
        <div class="alert-warning flex-wrap">
            <x-icon name="alert" class="mt-0.5 size-4" />
            <span class="min-w-0 flex-1 basis-60">O Pix de {{ $pix->amount_cents->format() }} ainda não foi confirmado. Se o cliente já pagou, confirme antes de alterar: assim ele paga só a diferença.</span>
            <button type="button" wire:click="confirmPix" wire:confirm="Confirmar o Pix de {{ $pix->amount_cents->format() }}? Veja antes no app do banco se o valor caiu na conta: comprovante pode ser falso ou de um Pix só agendado." data-confirm-button="Já caiu, confirmar" class="btn-secondary btn-sm">Pix recebido</button>
        </div>
    @endif

    <div class="grid gap-6 xl:grid-cols-[1fr_25rem]">
        {{-- Celular: primeiro o que está no pedido, depois o cardápio. --}}
        <section class="order-last min-w-0 space-y-3 xl:order-first" aria-labelledby="add-title">
            <h2 id="add-title" class="section-title">Incluir itens</h2>
            @include('livewire.tenant.partials.product-picker')
        </section>

        <form wire:submit="save" class="card flex h-fit flex-col overflow-hidden xl:sticky xl:top-6">
            <div class="card-header">
                <h2 class="section-title flex items-center gap-2"><x-icon name="bag" class="size-5 text-ink" /> No pedido</h2>
            </div>

            <div class="space-y-4 p-5">
                <ul class="-mx-1 divide-y divide-line px-1 text-sm">
                    @foreach ($order->items as $item)
                        @php($quantity = $quantities[$item->id] ?? $item->quantity)
                        @php($was = $seen[$item->id] ?? $item->quantity)
                        <li wire:key="item-{{ $item->id }}" class="flex items-center gap-3 py-2.5">
                            <div class="min-w-0 flex-1">
                                <p @class(['font-extrabold', 'text-muted line-through' => $quantity === 0])>{{ $item->name }}</p>
                                @if ($item->addons->isNotEmpty())<p class="text-xs text-muted">{{ $item->addons->pluck('name')->implode(', ') }}</p>@endif
                                @if ($item->notes)<p class="text-xs font-medium text-warning-ink">Obs.: {{ $item->notes }}</p>@endif
                                <p class="mt-0.5 flex flex-wrap items-center gap-x-2">
                                    @if ($quantity === 0)
                                        <span class="font-bold text-accent-deep">Sai do pedido</span>
                                    @else
                                        <span class="font-bold tabular-nums">{{ $this->lineTotal($item)->format() }}</span>
                                        @if ($quantity !== $was)<span class="text-xs font-medium text-warning-ink">{{ $was === 1 ? 'era' : 'eram' }} {{ $was }}</span>@endif
                                    @endif
                                </p>
                            </div>
                            @if ($quantity === 0)
                                <button type="button" wire:click="setItem({{ $item->id }}, {{ $was }})" class="btn-secondary btn-sm shrink-0">Desfazer</button>
                            @else
                                <div class="flex h-11 items-center rounded-full border-[1.5px] border-line text-ink sm:h-9">
                                    <button type="button" wire:click="setItem({{ $item->id }}, {{ $quantity - 1 }})" @disabled(! $canRemove && $quantity <= $was) class="flex size-11 items-center justify-center disabled:text-faint sm:size-9" aria-label="{{ $quantity === 1 ? 'Tirar' : 'Diminuir' }} {{ $item->name }}">
                                        <x-icon :name="$quantity === 1 ? 'trash' : 'minus'" class="size-4 sm:size-3.5" stroke="2.2" />
                                    </button>
                                    <span class="w-6 text-center font-bold text-ink">{{ $quantity }}</span>
                                    <button type="button" wire:click="setItem({{ $item->id }}, {{ $quantity + 1 }})" class="flex size-11 items-center justify-center sm:size-9" aria-label="Aumentar {{ $item->name }}">
                                        <x-icon name="plus" class="size-4 sm:size-3.5" stroke="2.2" />
                                    </button>
                                </div>
                            @endif
                        </li>
                    @endforeach
                </ul>
                @unless ($canRemove)
                    <p class="hint">Você pode incluir itens. Para tirar, peça a quem pode cancelar pedidos.</p>
                @endunless

                @if ($cart)
                    <div class="rounded-xl bg-primary-tint px-4 py-3">
                        <h3 class="text-sm font-extrabold">Vai entrar</h3>
                        @include('livewire.tenant.partials.cart-lines')
                    </div>
                @endif
            </div>

            <div class="space-y-1.5 border-t border-line bg-surface p-5 text-sm">
                <div class="flex justify-between text-muted"><span>Subtotal</span><span class="tabular-nums">{{ $subtotal->format() }}</span></div>
                @unless ($quote['discount']->isZero())
                    <div class="flex justify-between text-success-ink"><span>{{ $order->coupon_code ? 'Cupom '.$order->coupon_code : 'Desconto' }}</span><span class="tabular-nums">- {{ $quote['discount']->format() }}</span></div>
                @endunless
                @if ($order->fulfillment === \App\Modules\Orders\Enums\Fulfillment::Delivery)
                    <div class="flex justify-between text-muted"><span>Entrega</span><span class="tabular-nums">{{ $order->delivery_fee_cents->format() }}</span></div>
                @endif
                <div class="flex items-baseline justify-between gap-3 pt-1">
                    <span class="font-semibold">Total</span>
                    <span class="text-right">
                        @if ($quote['total']->cents !== $order->total_cents->cents)<span class="mr-1.5 text-muted line-through tabular-nums">{{ $order->total_cents->format() }}</span>@endif
                        <span class="text-2xl font-extrabold tracking-[-0.018em] whitespace-nowrap tabular-nums">{{ $quote['total']->format() }}</span>
                    </span>
                </div>

                @if ($changed && ! $empty)
                    <ul class="space-y-1.5 pt-2 font-medium text-ink">
                        @unless ($quote['paid']->isZero())
                            <li class="flex items-start gap-1.5">
                                <x-icon name="cash" class="mt-0.5 size-4 shrink-0" />
                                <span>
                                    O cliente já pagou <span class="whitespace-nowrap">{{ $quote['paid']->format() }}</span>.
                                    @if (! $quote['refund']->isZero())
                                        <strong class="whitespace-nowrap">Devolver {{ $quote['refund']->format() }}.</strong>
                                        {{ $canRefund ? 'O valor sai do caixa.' : 'Só quem opera o caixa pode salvar esta alteração.' }}
                                    @elseif (! $quote['due']->isZero())
                                        <strong class="whitespace-nowrap">Falta receber {{ $quote['due']->format() }}.</strong>
                                    @endif
                                </span>
                            </li>
                        @endunless
                        @if ($quote['lost_coupon'])
                            <li class="flex items-start gap-1.5"><x-icon name="ticket" class="mt-0.5 size-4 shrink-0" /> <span>O cupom {{ $quote['lost_coupon'] }} vale a partir de {{ $quote['coupon_minimum']->format() }} e sai do pedido.</span></li>
                        @endif
                        @if ($backToKitchen)
                            <li class="flex items-start gap-1.5"><x-icon name="flame" class="mt-0.5 size-4 shrink-0" /> <span>O pedido já estava pronto: com item novo, ele volta para "Em preparo".</span></li>
                        @endif
                    </ul>
                @endif
                @if ($empty)
                    <p class="pt-2 font-medium text-accent-deep">O pedido ficaria sem itens. Para isso, cancele o pedido.</p>
                @endif

                <button type="submit" class="btn-primary btn-lg mt-3 hidden w-full xl:inline-flex" @disabled(! $changed || $empty) wire:loading.attr="disabled" data-hotkey="F9 ctrl+enter" data-hotkey-label="Salvar alteração">
                    <x-icon name="check" class="size-5" /> Salvar alteração <span class="kbd">F9</span>
                </button>
            </div>
        </form>
    </div>

    {{-- Celular e tablet: total e salvar sempre à mão, mesmo no fim do cardápio. --}}
    <div class="fixed inset-x-0 bottom-0 z-30 flex items-center gap-4 border-t border-line bg-white px-4 pt-3 pb-[max(0.75rem,env(safe-area-inset-bottom))] shadow-sheet lg:left-(--menu) xl:hidden">
        <p class="min-w-0 flex-1">
            <span class="block truncate text-xs text-muted">{{ $changed ? 'Novo total' : 'Total' }}</span>
            <span class="block text-lg leading-tight font-extrabold whitespace-nowrap tabular-nums">{{ $quote['total']->format() }}</span>
            @if ($changed && ! $empty && ! $quote['paid']->isZero())
                @if (! $quote['refund']->isZero())<span class="block truncate text-xs font-bold text-warning-ink">Devolver {{ $quote['refund']->format() }}</span>
                @elseif (! $quote['due']->isZero())<span class="block truncate text-xs font-bold text-warning-ink">Receber {{ $quote['due']->format() }}</span>@endif
            @endif
        </p>
        <button type="button" wire:click="save" wire:loading.attr="disabled" class="btn-primary h-12 px-5" @disabled(! $changed || $empty)>Salvar alteração</button>
    </div>

    @include('livewire.tenant.partials.addon-modal')
</div>
