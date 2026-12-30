@php
    use App\Modules\Customers\Models\Customer;
    use App\Modules\Orders\Enums\Fulfillment;
    use App\Modules\Orders\Enums\OrderStatus;
    use App\Modules\Orders\Enums\PaymentStatus;
    use App\Support\TaxId;
@endphp

<div class="space-y-6">
    <div class="flex flex-wrap items-center justify-between gap-3 print:hidden">
        <div>
            <a href="{{ route('orders.board') }}" class="inline-flex items-center gap-1 text-sm font-medium text-muted hover:text-ink" wire:navigate><x-icon name="chevron-left" class="size-4" /> Painel</a>
            <h1 class="page-title mt-1">Pedido #{{ $order->number }} <span class="ml-2 text-base font-medium text-muted">{{ $order->isForLater() ? 'Agendado' : $order->status->label() }}</span></h1>
        </div>
        <div class="flex flex-wrap gap-2">
            <button type="button" wire:click="printOrder" class="btn-secondary"><x-icon name="printer" class="size-4" /> Imprimir</button>
            <button type="button" wire:click="reprint" class="btn-secondary"><x-icon name="flame" class="size-4" /> Reimprimir nos setores</button>
            @if ($whatsapp && $waLink = \App\Modules\Messaging\OrderMessages::link($order))
                <a href="{{ $waLink }}" target="_blank" rel="noopener" class="btn-secondary text-success-ink"><x-icon name="phone" class="size-4" /> Avisar no WhatsApp</a>
            @endif
            @if (\App\Modules\Fiscal\FiscalFeature::enabled() && ! $order->command_id && $order->status !== OrderStatus::Cancelled && auth()->user()->can('fiscal.manage'))
                <a href="{{ route('fiscal.preview', ['pedido', $order->id]) }}" class="btn-secondary" wire:navigate><x-icon name="file" class="size-4" /> Prévia da nota</a>
            @endif
            @can('orders.manage')
                @if ($canEdit)
                    <a href="{{ route('orders.edit', $order) }}" class="btn-secondary" wire:navigate><x-icon name="edit" class="size-4" /> Alterar itens</a>
                @endif
                @if ($pix)
                    <button type="button" wire:click="markPaid" wire:confirm="Confirmar o Pix de {{ $pix->amount_cents->format() }}? Veja antes no app do banco se o valor caiu na conta: comprovante pode ser falso ou de um Pix só agendado." data-confirm-button="Já caiu, confirmar" class="btn-secondary">Pix recebido</button>
                @elseif ($order->payments->contains('status', PaymentStatus::Pending) && $order->status !== OrderStatus::Cancelled)
                    <button type="button" wire:click="markPaid" class="btn-secondary">Marcar como pago</button>
                @endif
                @if ($next)
                    <button type="button" wire:click="advance" class="btn-primary">{{ $next === OrderStatus::Completed && $order->fulfillment === Fulfillment::Delivery ? 'Entregue' : ($order->isForLater() ? 'Preparar agora' : $next->label()) }}</button>
                @endif
            @endcan
            @can('orders.cancel')
                @if ($canCancel)
                    <button type="button" wire:click="startCancelling" class="btn-secondary text-accent-deep">Cancelar pedido</button>
                @endif
            @endcan
        </div>
    </div>

    @error('status') <div class="alert-error">{{ $message }}</div> @enderror
    @if ($order->scheduled_for && ! $order->status->isFinal())
        <div class="alert-warning print:hidden">
            <x-icon name="clock" class="mt-0.5 size-4" />
            <span class="min-w-0 flex-1"><strong>Agendado para {{ \App\Modules\Orders\OrderSchedule::label($order->scheduled_for) }}.</strong>
                @if ($order->isForLater()) Entra na cozinha {{ \App\Modules\Orders\OrderSchedule::label($order->prepare_at) }}.{{ $order->schedule_confirmed_at ? ' O cliente já sabe que está confirmado.' : '' }} @endif
            </span>
            @if ($order->isForLater() && ! $order->schedule_confirmed_at && auth()->user()->can('orders.manage'))
                <button type="button" wire:click="confirmSchedule" class="btn-primary btn-sm shrink-0">Confirmar horário</button>
            @endif
        </div>
    @endif
    @if ($notice)<div class="alert-warning print:hidden"><x-icon name="alert" class="mt-0.5 size-4" /> <span>{{ $notice }}</span></div>@endif

    @if ($cancelling)
        <form wire:submit="cancel" class="card card-body flex flex-wrap items-end gap-3 print:hidden">
            @if ($cancellingCompleted)
                <p class="basis-full text-sm text-ink">Este pedido já foi concluído. Ao cancelar, o valor recebido sai do caixa aberto como estorno e a venda deixa de contar nos relatórios. O cliente não recebe aviso.</p>
            @endif
            <div class="min-w-64 flex-1">
                <label for="reason" class="label">Motivo do cancelamento</label>
                <input wire:model="cancelReason" id="reason" type="text" class="input" maxlength="255">
                @error('cancelReason') <p class="field-error">{{ $message }}</p> @enderror
            </div>
            <button type="button" wire:click="stopCancelling" class="btn-secondary">Voltar</button>
            <button type="submit" class="btn-danger">Confirmar cancelamento</button>
        </form>
    @endif

    @if ($order->status === OrderStatus::Cancelled)
        <div class="alert-error">Cancelado em {{ $order->cancelled_at?->timezone($timezone)->format('d/m H:i') }}: {{ $order->cancel_reason }}</div>
    @endif

    <div class="grid gap-6 lg:grid-cols-3">
        <section class="card lg:col-span-2">
            <ul class="divide-y divide-line">
                @foreach ($order->items as $item)
                    <li class="flex justify-between gap-3 p-4 text-sm">
                        <div>
                            <p class="font-medium">{{ $item->quantity }}× {{ $item->name }} <span class="font-normal text-muted">({{ $item->unit_price_cents->format() }})</span></p>
                            @if ($item->description)<p class="text-xs text-muted">{{ $item->description }}</p>@endif
                            @foreach ($item->addons as $addon)
                                <p class="text-xs text-muted">+ {{ $addon->group_name }}: {{ $addon->name }} {{ $addon->unit_price_cents->isZero() ? '' : '('.$addon->unit_price_cents->format().')' }}</p>
                            @endforeach
                            @if ($item->notes)<p class="text-xs font-medium text-warning-ink">Obs.: {{ $item->notes }}</p>@endif
                        </div>
                        <p class="whitespace-nowrap font-medium">{{ $item->total_cents->format() }}</p>
                    </li>
                @endforeach
            </ul>
            <div class="space-y-1 border-t border-line p-4 text-sm">
                <div class="flex justify-between"><span>Subtotal</span><span>{{ $order->subtotal_cents->format() }}</span></div>
                @unless ($order->discount_cents->isZero())
                    <div class="flex justify-between text-success-ink"><span>{{ $order->coupon_code ? 'Cupom '.$order->coupon_code : 'Desconto' }}</span><span>- {{ $order->discount_cents->format() }}</span></div>
                @endunless
                @if ($order->fulfillment === Fulfillment::Delivery)
                    <div class="flex justify-between"><span>Taxa de entrega</span><span>{{ $order->delivery_fee_cents->format() }}</span></div>
                @endif
                <div class="flex justify-between pt-1 text-base font-semibold"><span>Total</span><span>{{ $order->total_cents->format() }}</span></div>
            </div>
            @if ($order->notes)
                <p class="border-t border-line p-4 text-sm"><span class="font-medium">Observações:</span> {{ $order->notes }}</p>
            @endif
        </section>

        <div class="space-y-6">
            <section class="card card-body space-y-1 text-sm">
                <h2 class="section-title">{{ $order->fulfillment->label() }} · {{ $order->source->label() }}</h2>
                <p>{{ $order->customer_name ?? 'Sem identificação' }}</p>
                @if ($order->customer_phone)
                    <p><a href="{{ $whatsapp ? 'https://wa.me/55'.$order->customer_phone : 'tel:'.$order->customer_phone }}" @if ($whatsapp) target="_blank" rel="noopener" @endif class="btn-link">{{ Customer::formatPhone($order->customer_phone) }}</a></p>
                @endif
                {{-- CPF só para quem cobra ou cuida da nota; nunca no papel que vai com a entrega. --}}
                @if ($order->customer_cpf && auth()->user()->canAny(['pos.use', 'fiscal.manage']))
                    <p class="print:hidden">CPF para a nota: {{ TaxId::format($order->customer_cpf) }}</p>
                @endif
                @if ($order->fulfillment === Fulfillment::Delivery)
                    <p class="pt-1 text-ink">{{ $order->address() }}</p>
                    @if ($order->address_reference)<p class="text-xs text-muted">Ref.: {{ $order->address_reference }}</p>@endif
                @endif
                @if (($getsPush = $order->customerGetsPush()) !== null)
                    <p @class(['flex items-start gap-1.5 pt-1 print:hidden', 'font-medium text-success-ink' => $getsPush || $whatsappSends, 'text-muted' => ! $getsPush && ! $whatsappSends])>
                        <x-icon :name="$getsPush || $whatsappSends ? 'bell' : 'phone'" class="mt-0.5 size-4 shrink-0" />
                        {{ $getsPush ? 'Recebe os avisos no celular' : ($whatsappSends ? 'Recebe os avisos pelo WhatsApp' : 'Sem avisos no celular: se precisar, ligue') }}
                    </p>
                @endif
                <p class="pt-1 text-xs text-muted">Feito em {{ $order->created_at->timezone($timezone)->format('d/m/Y H:i') }}{{ $order->createdBy ? ' por '.$order->createdBy->name : '' }}</p>
            </section>

            <section class="card card-body space-y-1 text-sm">
                <h2 class="section-title">Pagamento</h2>
                @foreach ($order->payments as $payment)
                    <p>{{ $payment->method->name }} · {{ $payment->amount_cents->format() }} · <span @class(['font-medium', 'text-success-ink' => $payment->status === PaymentStatus::Paid, 'text-warning-ink' => $payment->status === PaymentStatus::Pending])>{{ $payment->status->label() }}</span></p>
                    @if ($payment->change())
                        <p class="text-warning-ink">Levar troco: {{ $payment->change()->format() }} (para {{ $payment->change_for_cents->format() }})</p>
                    @endif
                    @if ($changingPayment === $payment->id)
                        <form wire:submit="changePayment" class="space-y-2 pt-2 print:hidden">
                            <label for="new-method" class="label">Nova forma de pagamento</label>
                            <select wire:model="newMethod" id="new-method" class="input">
                                <option value="">Escolha</option>
                                @foreach ($methods->where('id', '!=', $payment->payment_method_id) as $method)
                                    <option value="{{ $method->code }}">{{ $method->name }}</option>
                                @endforeach
                            </select>
                            @error('newMethod') <p class="field-error">{{ $message }}</p> @enderror
                            @if ($payment->status === PaymentStatus::Paid)
                                <p class="hint">O caixa é acertado junto: o valor sai de {{ $payment->method->name }} e entra na forma nova.</p>
                            @endif
                            <div class="flex flex-wrap justify-end gap-2">
                                <button type="button" wire:click="stopChangingPayment" class="btn-secondary btn-sm">Voltar</button>
                                <button type="submit" class="btn-primary btn-sm">Trocar</button>
                            </div>
                        </form>
                    @elseif (in_array($payment->id, $changeable, true))
                        <button type="button" wire:click="startChangingPayment({{ $payment->id }})" class="btn-link print:hidden">Trocar forma de pagamento</button>
                    @endif
                @endforeach
            </section>

            @if ($review = $order->review)
                <section @class(['card card-body space-y-1.5 text-sm print:hidden', 'border-accent bg-accent-tint' => $review->rating <= 2])>
                    <h2 class="section-title">Avaliação do cliente</h2>
                    <p @class(['text-xl tracking-wider', 'text-accent' => $review->rating <= 2, 'text-warning' => $review->rating === 3, 'text-success-ink' => $review->rating >= 4])>{{ $review->stars() }}</p>
                    @if ($review->tags)<p class="flex flex-wrap gap-1">@foreach ($review->tagLabels() as $label)<span class="badge-gray">{{ $label }}</span>@endforeach</p>@endif
                    @if ($review->comment)<p class="text-ink">“{{ $review->comment }}”</p>@endif
                    <p class="text-xs text-muted">{{ $review->created_at->timezone($timezone)->format('d/m H:i') }}</p>
                </section>
            @endif

            @if ($order->edits->isNotEmpty())
                <section class="card card-body text-sm print:hidden">
                    <h2 class="section-title">Alterações</h2>
                    <ol class="mt-2 space-y-2.5">
                        @foreach ($order->edits as $edit)
                            <li>
                                <p class="flex justify-between gap-2 text-muted"><span>{{ $edit->user?->name ?? 'Equipe' }}</span><span>{{ $edit->created_at->timezone($timezone)->format('H:i') }}</span></p>
                                @foreach ($edit->lines() as $line)
                                    <p class="font-medium">{{ $line['added'] ? '+' : '−' }} {{ $line['text'] }}</p>
                                @endforeach
                                <p class="text-xs text-muted">Total: {{ $edit->total_before_cents->format() }} → {{ $edit->total_after_cents->format() }}</p>
                            </li>
                        @endforeach
                    </ol>
                </section>
            @endif

            <section class="card card-body text-sm print:hidden">
                <h2 class="section-title">Histórico</h2>
                <ol class="mt-2 space-y-1">
                    @foreach ($order->history as $entry)
                        <li class="flex justify-between gap-2">
                            <span>{{ $entry->to_status->label() }}{{ $entry->user ? ' · '.$entry->user->name : '' }}{{ $entry->note ? ' · '.$entry->note : '' }}</span>
                            <span class="text-muted">{{ $entry->created_at->timezone($timezone)->format('H:i') }}</span>
                        </li>
                    @endforeach
                </ol>
            </section>
        </div>
    </div>
</div>
