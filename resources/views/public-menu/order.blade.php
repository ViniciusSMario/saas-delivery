@php
    use App\Modules\Orders\Enums\Fulfillment;
    use App\Modules\Orders\Enums\OrderStatus;

    $steps = $order->fulfillment === Fulfillment::Delivery
        ? [OrderStatus::Received, OrderStatus::Preparing, OrderStatus::Ready, OrderStatus::Dispatched, OrderStatus::Completed]
        : [OrderStatus::Received, OrderStatus::Preparing, OrderStatus::Ready, OrderStatus::Completed];
    // Hora em que cada etapa aconteceu (a primeira vez).
    $reachedAt = $order->history->groupBy(fn ($h) => $h->to_status->value)->map(fn ($list) => $list->first()->created_at->timezone($timezone));
    // Voltou para a cozinha (item incluído depois de pronto): a etapa "pronto" ainda não vale.
    $reached = array_search($order->status, $steps, true);
    $reachedAt = $reached === false ? $reachedAt : $reachedAt->only(array_map(fn ($step) => $step->value, array_slice($steps, 0, $reached + 1)));
    $cancelled = $order->status === OrderStatus::Cancelled;
    $final = $order->status->isFinal();
    $later = $order->isForLater();
    $stepIcons = ['received' => 'check', 'preparing' => 'flame', 'ready' => 'bag', 'dispatched' => 'truck', 'completed' => 'home'];
    $stepHints = [
        'received' => $later ? ($order->schedule_confirmed_at ? 'Horário confirmado. O preparo começa mais perto da hora.' : 'Esperando o restaurante confirmar o horário') : ($order->status === OrderStatus::Received ? 'Esperando o restaurante aceitar' : 'O restaurante recebeu seu pedido'),
        'preparing' => 'Aceito e na cozinha',
        'ready' => $order->fulfillment === Fulfillment::Pickup ? 'Pode vir buscar' : 'Embalado, esperando o entregador',
        'dispatched' => $courierName ? "A caminho com {$courierName}" : 'A caminho',
        'completed' => $order->fulfillment === Fulfillment::Delivery ? 'Bom apetite!' : 'Obrigado pela preferência',
    ];
    $orderUrl = rtrim(request()->url(), '/');
    $placedAt = $order->created_at->timezone($timezone);
    $digits = preg_replace('/\D/', '', (string) $establishment->phone);
    $whatsapp = strlen($digits) >= 10
        ? 'https://wa.me/'.(strlen($digits) <= 11 ? '55' : '').$digits.'?text='.rawurlencode("Olá! Sobre o meu pedido #{$order->number}")
        : null;
@endphp
<x-layouts.public :title="'Pedido #'.$order->number.' · '.$establishment->trade_name">
    <x-slot:head>
        @include('public-menu.partials.app-head', ['base' => $menuUrl])
        @vite('resources/js/order-push.js')
    </x-slot:head>

    <header class="sticky top-0 z-20 flex items-center gap-2 border-b border-line bg-white px-2 py-2">
        <a href="{{ $menuUrl }}#pedidos" class="btn-icon btn-ghost" aria-label="Voltar aos pedidos">
            <x-icon name="chevron-left" class="size-6" />
        </a>
        <div class="min-w-0">
            <p class="font-bold leading-tight">Pedido #{{ $order->number }}</p>
            <p class="truncate text-xs text-muted">{{ $establishment->trade_name }}</p>
        </div>
    </header>

    <main class="space-y-4 px-4 pt-4 pb-28"
          x-data="orderTracking({ url: @js($orderUrl), statusUrl: @js($orderUrl.'/status'), token: @js($order->public_token), orderId: {{ $order->id }}, status: @js($order->trackingStatus()), paid: @js($order->isPaid()), edit: {{ (int) $order->lastEdit?->id }}, final: @js($final) })"
          x-init="$store.orders.remember({
              url: @js($orderUrl), number: {{ $order->number }}, status: @js($order->status->value), final: @js($final),
              label: @js($order->customerLabel()), total: @js($order->total_cents->format()),
              placed_at: @js($placedAt->format('d/m \à\s H:i')),
          })">
        @if (session('order_repeated'))
            <div class="alert-warning">
                <x-icon name="check" class="mt-0.5 size-4" />
                <span>Este pedido já tinha chegado ao restaurante na primeira tentativa, então não criamos outro. Se você mudou algo antes de enviar de novo, fale com o restaurante.</span>
            </div>
        @elseif (request()->boolean('novo'))
            <div class="alert-success">
                <x-icon name="check" class="mt-0.5 size-4" />
                <span>Pedido enviado! Ele fica salvo na aba <strong>Pedidos</strong> deste aparelho.</span>
            </div>
        @endif

        @if ($order->lastEdit && ! $final)
            <div class="alert-warning">
                <x-icon name="edit" class="mt-0.5 size-4" />
                <span>
                    <strong>O restaurante alterou este pedido às {{ $order->lastEdit->created_at->timezone($timezone)->format('H:i') }}.</strong>
                    @foreach ($order->lastEdit->lines() as $line)<span class="block">{{ $line['added'] ? 'Entrou' : 'Saiu' }}: {{ $line['text'] }}</span>@endforeach
                    <span class="block">Novo total: <span class="whitespace-nowrap">{{ $order->total_cents->format() }}</span>.</span>
                </span>
            </div>
        @endif

        @if ($pix)
            @include('public-menu.partials.pix')
        @elseif ($pixConfirmed)
            <div class="alert-success">
                <x-icon name="check" class="mt-0.5 size-4" />
                <span><strong>Pix confirmado.</strong> {{ $establishment->trade_name }} recebeu <span class="whitespace-nowrap">{{ $pixConfirmed->amount_cents->format() }}</span>.</span>
            </div>
        @endif

        {{-- Convite para os avisos: em cima, porque é a hora em que o cliente quer saber do pedido --}}
        @unless ($final)
            <section class="card p-4" x-cloak x-show="ready && canInvite">
                <div class="flex items-start gap-3">
                    <span class="flex size-10 shrink-0 items-center justify-center rounded-full bg-primary-tint text-ink"><x-icon name="bell" class="size-5" /></span>
                    <p class="min-w-0 flex-1 text-sm">
                        <span class="block text-base font-extrabold">Quer ser avisado?</span>
                        <span class="text-muted">{{ $order->fulfillment === Fulfillment::Delivery ? 'O celular avisa quando o pedido for aceito, sair e chegar.' : 'O celular avisa quando o pedido for aceito e quando ficar pronto.' }}</span>
                    </p>
                </div>
                <button type="button" @click="enable()" :disabled="busy" class="btn-primary mt-3 w-full"><x-icon name="bell" class="size-4" /> Receber avisos</button>
                <p x-show="error" x-text="error" class="field-error mt-2"></p>
            </section>
        @endunless

        {{-- Ninguém aceitou depois de alguns minutos: em cima, com quem falar. --}}
        @if ($order->status === OrderStatus::Received && ! $later && $order->source === \App\Modules\Orders\Enums\OrderSource::Online)
            <section class="card p-4 text-sm" x-data="waitingOrder({ url: @js($orderUrl), lateIn: {{ $lateIn }} })" x-show="late" @if ($lateIn > 0) x-cloak @endif>
                <p class="flex items-start gap-3" role="status">
                    <span class="flex size-10 shrink-0 items-center justify-center rounded-full bg-primary-tint text-ink"><x-icon name="clock" class="size-5" /></span>
                    <span class="min-w-0 flex-1">
                        <span class="block text-base font-extrabold">Está demorando mais que o normal</span>
                        <span class="text-muted">O pedido chegou, mas o restaurante ainda não aceitou.{{ $digits ? ' Vale falar com ele.' : '' }}</span>
                    </span>
                </p>
                @if ($digits)
                    <div class="mt-3 flex gap-2">
                        @if ($whatsapp)<a href="{{ $whatsapp }}" target="_blank" rel="noopener" class="btn-primary flex-1">Chamar no WhatsApp</a>@endif
                        <a href="tel:{{ $digits }}" @class(['btn-secondary' => $whatsapp, 'btn-primary flex-1' => ! $whatsapp])>Ligar</a>
                    </div>
                @endif
            </section>
        @endif

        {{-- Situação --}}
        <section class="card overflow-hidden">
            <div @class([
                'px-5 py-6 text-center',
                'bg-accent text-white' => $cancelled,
                'bg-success-strong text-white' => in_array($order->status, [OrderStatus::Ready, OrderStatus::Completed], true),
                'bg-primary text-on-primary' => ! $final && $order->status !== OrderStatus::Ready,
            ])>
                <span class="relative mx-auto flex size-14 items-center justify-center rounded-full bg-white text-ink">
                    @unless ($final)<span class="absolute inset-0 -z-0 animate-ping rounded-full bg-white/50 [animation-duration:2.5s]"></span>@endunless
                    <x-icon :name="$cancelled ? 'x' : ($stepIcons[$order->status->value] ?? 'check')" class="size-7" stroke="2.2" />
                </span>
                <p class="mt-3 text-sm font-bold">Pedido #{{ $order->number }}</p>
                <p class="mt-1 text-2xl font-black tracking-[-0.018em]">{{ $later ? ($order->schedule_confirmed_at ? 'Horário confirmado' : 'Pedido agendado') : $order->customerLabel() }}</p>
                @if ($order->status === OrderStatus::Dispatched && $courierName)
                    <p class="mt-1 text-sm">Com {{ $courierName }}</p>
                @endif
                @if ($order->cancelledByCustomer())
                    <p class="mt-1 text-sm">Você cancelou antes de o restaurante aceitar.</p>
                @elseif ($cancelled && $order->cancel_reason)
                    <p class="mt-1 text-sm">Motivo: {{ $order->cancel_reason }}</p>
                @endif
                {{-- Retirada já pronta: não precisa mais de previsão. --}}
                @if ($eta && ! ($order->fulfillment === Fulfillment::Pickup && $order->status === OrderStatus::Ready))
                    <p class="mx-auto mt-4 w-fit rounded-xl bg-white px-5 py-2.5 text-ink">
                        <span class="block text-xs font-bold text-muted">{{ $order->scheduled_for ? ($order->fulfillment === Fulfillment::Delivery ? 'Entrega marcada para' : 'Retirada marcada para') : ($order->fulfillment === Fulfillment::Delivery ? 'Previsão de entrega' : 'Previsão para retirar') }}</span>
                        <span class="block font-black tabular-nums {{ $order->scheduled_for ? 'text-lg' : 'text-2xl' }}">{{ $order->scheduled_for ? \App\Modules\Orders\OrderSchedule::label($eta) : $eta->timezone($timezone)->format('H:i') }}</span>
                    </p>
                @endif
                @unless ($final)
                    <p class="mt-3 inline-flex items-center gap-1.5 px-3 py-1 text-xs font-bold">
                        <span class="size-1.5 animate-pulse rounded-full bg-current"></span> Atualiza sozinho
                    </p>
                @endunless
            </div>

            @unless ($cancelled)
                <ol class="space-y-0 p-5">
                    @foreach ($steps as $step)
                        @php($at = $reachedAt->get($step->value))
                        @php($done = (bool) $at)
                        @php($current = $order->status === $step)
                        <li class="relative flex gap-3 pb-5 last:pb-0">
                            @unless ($loop->last)
                                @php($nextDone = $reachedAt->has($steps[$loop->index + 1]->value))
                                <span @class(['absolute top-8 left-[15px] h-[calc(100%-2rem)] w-0.5', 'bg-primary' => $nextDone, 'bg-surface-2' => ! $nextDone])></span>
                            @endunless
                            <span @class([
                                'relative flex size-8 shrink-0 items-center justify-center rounded-full',
                                'bg-primary text-on-primary' => $done,
                                'ring-4 ring-primary/40' => $current,
                                'bg-surface text-muted' => ! $done,
                            ])>
                                <x-icon :name="$stepIcons[$step->value]" class="size-4" stroke="2.2" />
                            </span>
                            <span class="min-w-0 flex-1 pt-1">
                                <span class="flex items-baseline justify-between gap-2">
                                    <span @class(['text-sm', 'font-extrabold text-ink' => $current, 'font-semibold text-ink' => $done && ! $current, 'text-muted' => ! $done])>{{ $step === OrderStatus::Received ? 'Enviado' : $step->label() }}</span>
                                    @if ($at)<span class="text-xs tabular-nums text-muted">{{ $at->format('H:i') }}</span>@endif
                                </span>
                                @if ($current || $done)
                                    <span @class(['block text-xs', 'text-ink' => $current, 'text-muted' => ! $current])>{{ $stepHints[$step->value] }}</span>
                                @endif
                            </span>
                        </li>
                    @endforeach
                </ol>
            @endunless
        </section>

        {{-- Ninguém aceitou ainda: o cliente pode desistir. --}}
        @if ($order->status === OrderStatus::Received && $order->source === \App\Modules\Orders\Enums\OrderSource::Online)
            <section class="card p-4 text-sm" x-data="waitingOrder({ url: @js($orderUrl), lateIn: {{ $lateIn }} })">
                @if ($order->customerCancelProblem())
                    <p class="text-muted">{{ $order->customerCancelProblem() }}</p>
                @else
                    <div x-show="! asking" class="flex items-center justify-between gap-3">
                        <p class="text-muted">Mudou de ideia? {{ $later ? 'Dá para cancelar até começar o preparo.' : 'Dá para cancelar até o restaurante aceitar.' }}</p>
                        <button type="button" @click="asking = true" class="btn-ghost btn-sm shrink-0 text-accent-deep">Cancelar pedido</button>
                    </div>
                    <div x-show="asking" x-cloak>
                        <p class="text-base font-extrabold">Cancelar o pedido #{{ $order->number }}?</p>
                        @if ($order->pendingPix())<p class="mt-1 text-muted">Já pagou o Pix? Então não cancele por aqui: fale com o restaurante para receber de volta.</p>@endif
                        <div class="mt-3 flex gap-2">
                            <button type="button" @click="asking = false" :disabled="busy" class="btn-secondary flex-1">Manter pedido</button>
                            <button type="button" @click="cancel()" :disabled="busy" class="btn-danger flex-1" x-text="busy ? 'Cancelando...' : 'Sim, cancelar'">Sim, cancelar</button>
                        </div>
                    </div>
                @endif
                <p x-show="error" x-cloak x-text="error" class="field-error mt-3" role="alert"></p>
            </section>
        @endif

        {{-- Avisos no celular do cliente: já ligados, iPhone fora da Tela de Início, sem suporte ou bloqueados --}}
        @unless ($final)
            <section class="card p-4" x-cloak x-show="ready && ! canInvite">
                <template x-if="subscribed">
                    <div class="flex items-center gap-3">
                        <span class="flex size-10 shrink-0 items-center justify-center rounded-full bg-success-tint text-success-ink"><x-icon name="bell" class="size-5" /></span>
                        <p class="min-w-0 flex-1 text-sm"><span class="block font-semibold">Avisos ligados</span><span class="text-muted">O celular avisa a cada etapa, neste e nos próximos pedidos.</span></p>
                        <button type="button" @click="disable()" :disabled="busy" class="btn-ghost btn-sm text-muted">Desligar</button>
                    </div>
                </template>
                <template x-if="! subscribed && ! pushSupported && ($store.device.needsHomeScreen || $store.device.needsBrowser)">
                    <div class="flex items-start gap-3">
                        <span class="flex size-10 shrink-0 items-center justify-center rounded-full bg-primary-tint text-ink"><x-icon name="bell" class="size-5" /></span>
                        <div class="min-w-0 flex-1 text-sm">
                            <span class="block font-semibold" x-text="$store.device.needsBrowser ? 'Abra no navegador para ser avisado' : 'Quer que o iPhone avise nos próximos?'"></span>
                            <span class="text-muted" x-text="$store.device.needsBrowser ? 'Ou deixe esta página aberta: ela se atualiza sozinha.' : 'Este pedido você acompanha aqui: a página se atualiza sozinha.'"></span>
                            <button type="button" @click="$store.device.guide = true" class="btn-secondary btn-sm mt-2.5">Como fazer</button>
                        </div>
                    </div>
                </template>
                <template x-if="! subscribed && ! pushSupported && ! $store.device.needsHomeScreen && ! $store.device.needsBrowser">
                    <p class="flex items-start gap-2 text-sm text-muted"><x-icon name="info" class="mt-0.5 size-4 shrink-0 text-ink" /> Deixe esta página aberta: ela se atualiza sozinha a cada etapa.</p>
                </template>
                {{-- Já avisa; falta o ícone na tela (Android). --}}
                <template x-if="subscribed && $store.device.canInstall && ! $store.device.installed">
                    <div class="mt-4 flex items-center gap-3 border-t border-line pt-4">
                        <span class="flex size-10 shrink-0 items-center justify-center rounded-full bg-primary-tint text-ink"><x-icon name="download" class="size-5" /></span>
                        <p class="min-w-0 flex-1 text-sm"><span class="block font-semibold">Cardápio na tela do celular</span><span class="text-muted">No próximo pedido, abra direto pelo ícone.</span></p>
                        <button type="button" @click="$store.device.install()" class="btn-secondary btn-sm shrink-0">Instalar</button>
                    </div>
                </template>
                <template x-if="! subscribed && pushSupported && permission === 'denied'">
                    <p class="flex items-start gap-2 text-sm text-muted"><x-icon name="info" class="mt-0.5 size-4 shrink-0 text-ink" /> As notificações estão bloqueadas neste navegador. A página continua se atualizando sozinha.</p>
                </template>
            </section>
        @endunless

        {{-- Avaliação: depois de entregue (até 7 dias), uma vez --}}
        @if ($order->review)
            <section class="card p-5 text-center">
                <p class="text-sm font-semibold text-muted">Sua avaliação</p>
                <p class="mt-1 text-3xl tracking-widest text-warning" aria-label="{{ $order->review->rating }} de 5 estrelas">{{ $order->review->stars() }}</p>
                @if ($order->review->tags)
                    <p class="mt-2 flex flex-wrap justify-center gap-1.5">
                        @foreach ($order->review->tagLabels() as $label)<span class="chip">{{ $label }}</span>@endforeach
                    </p>
                @endif
                @if ($order->review->comment)<p class="mt-2 text-sm text-muted">“{{ $order->review->comment }}”</p>@endif
                <p class="mt-2 text-sm font-medium text-success-ink">Obrigado por avaliar!</p>
            </section>
        @elseif ($order->canBeReviewed())
            <section class="card p-5" x-cloak
                     x-data="{
                         rating: 0, tags: [], comment: '', sending: false, error: '', done: false,
                         labels: ['Péssimo', 'Ruim', 'Regular', 'Bom', 'Excelente'],
                         negative: @js(\App\Modules\Orders\Models\OrderReview::NEGATIVE_TAGS),
                         positive: @js(\App\Modules\Orders\Models\OrderReview::POSITIVE_TAGS),
                         get options() { return this.rating === 0 ? {} : (this.rating <= 3 ? this.negative : this.positive) },
                         pick(n) { if ((n <= 3) !== (this.rating <= 3)) this.tags = []; this.rating = n },
                         toggle(tag) { this.tags = this.tags.includes(tag) ? this.tags.filter((t) => t !== tag) : [...this.tags, tag] },
                         async send() {
                             this.sending = true; this.error = '';
                             try {
                                 const response = await fetch(@js($orderUrl.'/avaliacao'), {
                                     method: 'POST',
                                     headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': document.querySelector('meta[name=csrf-token]').content },
                                     body: JSON.stringify({ rating: this.rating, tags: this.tags, comment: this.comment }),
                                 });
                                 const data = await response.json().catch(() => ({}));
                                 if (response.ok) this.done = true; else this.error = data.message || 'Não foi possível enviar agora.';
                             } catch (e) { this.error = 'Sem conexão. Tente de novo.'; }
                             this.sending = false;
                         },
                     }">
                <template x-if="! done">
                    <div class="space-y-4">
                        <div class="text-center">
                            <h2 class="section-title">Como foi seu pedido?</h2>
                            <p class="text-sm text-muted">Sua opinião ajuda {{ $establishment->trade_name ?: 'o restaurante' }} a melhorar.</p>
                        </div>
                        <div class="flex justify-center gap-1" role="radiogroup" aria-label="Nota de 1 a 5">
                            <template x-for="n in 5" :key="n">
                                <button type="button" role="radio" :aria-checked="rating === n" :aria-label="n + ' estrela' + (n > 1 ? 's' : '') + ': ' + labels[n - 1]" @click="pick(n)"
                                        class="p-1 text-4xl leading-none transition active:scale-90" :class="n <= rating ? 'text-warning' : 'text-faint'">★</button>
                            </template>
                        </div>
                        <p class="text-center text-sm font-semibold text-ink" x-show="rating" x-text="labels[rating - 1]"></p>
                        <div x-show="rating" class="space-y-3">
                            <p class="text-center text-sm text-muted" x-text="rating <= 3 ? 'O que deu errado?' : 'O que você mais gostou?'"></p>
                            <div class="flex flex-wrap justify-center gap-2">
                                <template x-for="(label, tag) in options" :key="tag">
                                    <button type="button" class="chip" :class="tags.includes(tag) && 'chip-active'" @click="toggle(tag)" x-text="label"></button>
                                </template>
                            </div>
                            <textarea x-model="comment" maxlength="500" rows="2" class="input" placeholder="Quer contar mais? (opcional)"></textarea>
                            <button type="button" class="btn-primary btn-lg w-full" @click="send()" :disabled="sending" x-text="sending ? 'Enviando...' : 'Enviar avaliação'"></button>
                            <p x-show="error" x-text="error" class="field-error text-center"></p>
                        </div>
                    </div>
                </template>
                <template x-if="done">
                    <div class="text-center">
                        <p class="text-3xl tracking-widest text-warning" x-text="'★'.repeat(rating) + '☆'.repeat(5 - rating)"></p>
                        <p class="mt-2 font-semibold text-success-ink">Obrigado por avaliar!</p>
                    </div>
                </template>
            </section>
        @endif

        {{-- Pedir de novo: os mesmos itens no carrinho, com o preço de hoje --}}
        @if ($final && ! $returnCoupon)
            <button type="button" class="btn-secondary btn-lg w-full" @click="reorder(@js($orderUrl), @js($menuUrl.'/pedido'))">
                <x-icon name="refresh" class="size-5" /> Pedir de novo
            </button>
        @endif

        {{-- "Volte e ganhe": cupom para o próximo pedido, oferecido quando este foi entregue. --}}
        @if ($returnCoupon)
            <section class="card overflow-hidden border-[1.5px] border-dashed border-primary" x-data="{ copied: false }">
                <div class="flex items-center gap-3 bg-primary-tint p-4">
                    <span class="flex size-11 shrink-0 items-center justify-center rounded-full bg-primary text-on-primary"><x-icon name="ticket" class="size-6" /></span>
                    <div class="min-w-0 flex-1">
                        <p class="text-sm font-semibold text-ink">Volte e ganhe</p>
                        <p class="font-bold">{{ $returnCoupon->benefit() }} no próximo pedido</p>
                        @if ($conditions = $returnCoupon->conditions($timezone))<p class="text-xs text-muted">{{ ucfirst($conditions) }}</p>@endif
                    </div>
                </div>
                <div class="flex items-center gap-2 p-3">
                    <span class="flex-1 rounded-xl bg-surface px-3 py-2 text-center font-mono text-lg font-bold tracking-widest">{{ $returnCoupon->code }}</span>
                    <button type="button" class="btn-secondary h-11" @click="navigator.clipboard?.writeText(@js($returnCoupon->code)); copied = true; setTimeout(() => copied = false, 2000)">
                        <x-icon name="copy" class="size-4" /> <span x-text="copied ? 'Copiado' : 'Copiar'">Copiar</span>
                    </button>
                    <button type="button" class="btn-primary h-11" @click="reorder(@js($orderUrl), @js($menuUrl.'/pedido'), @js($returnCoupon->code))">Pedir de novo</button>
                </div>
            </section>
        @endif

        {{-- Cartão fidelidade: selos do cliente e prêmio disponível --}}
        @if ($loyalty)
            <section class="card overflow-hidden">
                @foreach ($loyalty['rewards'] as $reward)
                    <div class="border-b-2 border-dashed border-primary bg-primary-tint p-4" x-data="{ copied: false }">
                        <p class="flex items-center gap-2 font-bold text-ink"><x-icon name="gift" class="size-5" /> Você ganhou {{ $reward->benefitInline() }}!</p>
                        <p class="mt-0.5 text-sm text-muted">Prêmio do cartão fidelidade, só para você. Vale uma vez{{ $reward->ends_at ? ', até '.$reward->ends_at->timezone($timezone)->format('d/m') : '' }}{{ $reward->type->value === 'free_delivery' ? ', em pedido com entrega' : '' }}.</p>
                        <div class="mt-3 flex items-center gap-2">
                            <span class="min-w-0 flex-1 truncate rounded-xl bg-white px-2 py-2 text-center font-mono text-base font-bold tracking-wider whitespace-nowrap ring-1 ring-primary">{{ $reward->code }}</span>
                            <button type="button" class="btn-secondary h-11" @click="navigator.clipboard?.writeText(@js($reward->code)); copied = true; setTimeout(() => copied = false, 2000)">
                                <x-icon name="copy" class="size-4" /> <span x-text="copied ? 'Copiado' : 'Copiar'">Copiar</span>
                            </button>
                            <a href="{{ $menuUrl }}?cupom={{ $reward->code }}" class="btn-primary h-11">Usar</a>
                        </div>
                    </div>
                @endforeach
                <div class="p-4">
                    <p class="flex items-center gap-2 font-bold"><x-icon name="star" class="size-5 text-ink" /> Cartão fidelidade</p>
                    <p class="mt-0.5 text-sm text-muted">{{ $loyaltyHeadline }}.</p>
                    <x-loyalty-stamps :stamps="$loyalty['stamps']" :goal="$loyalty['goal']" class="mt-3" />
                    <p class="mt-2 text-sm font-semibold">
                        @if (! $final && $loyaltyCounts)
                            {{ $loyalty['stamps'] }} de {{ $loyalty['goal'] }}. Este pedido entra no cartão quando for concluído.
                        @elseif ($loyalty['missing'] === 1)
                            Falta só 1 pedido para o seu prêmio!
                        @else
                            Faltam {{ $loyalty['missing'] }} pedidos para o seu prêmio.
                        @endif
                    </p>
                </div>
            </section>
        @endif

        {{-- Itens --}}
        <section class="card">
            <div class="card-header"><h2 class="section-title">Itens</h2><span class="text-xs text-muted">{{ $placedAt->format('d/m/Y \à\s H:i') }}</span></div>
            <ul class="divide-y divide-line">
                @foreach ($order->items as $item)
                    <li class="flex justify-between gap-3 px-5 py-3 text-sm">
                        <div class="min-w-0">
                            <p class="font-semibold"><span class="text-ink">{{ $item->quantity }}×</span> {{ $item->name }}</p>
                            @if ($item->description)<p class="text-xs text-muted">{{ $item->description }}</p>@endif
                            @if ($item->addons->isNotEmpty())<p class="text-xs text-muted">{{ $item->addons->pluck('name')->implode(', ') }}</p>@endif
                            @if ($item->notes)<p class="text-xs text-muted">Obs.: {{ $item->notes }}</p>@endif
                        </div>
                        <p class="font-medium whitespace-nowrap">{{ $item->total_cents->format() }}</p>
                    </li>
                @endforeach
            </ul>
            <div class="space-y-1.5 border-t border-line px-5 py-4 text-sm">
                <div class="flex justify-between text-muted"><span>Subtotal</span><span>{{ $order->subtotal_cents->format() }}</span></div>
                @unless ($order->discount_cents->isZero())
                    <div class="flex justify-between text-success-ink"><span>{{ $order->coupon_code ? "Cupom {$order->coupon_code}" : 'Desconto' }}</span><span>- {{ $order->discount_cents->format() }}</span></div>
                @endunless
                @if ($order->fulfillment === Fulfillment::Delivery)
                    <div class="flex justify-between text-muted"><span>Entrega</span><span>{{ $order->delivery_fee_cents->isZero() ? 'Grátis' : $order->delivery_fee_cents->format() }}</span></div>
                @endif
                <div class="flex justify-between pt-1 text-base font-bold"><span>Total</span><span>{{ $order->total_cents->format() }}</span></div>
            </div>
        </section>

        {{-- Entrega e pagamento --}}
        <section class="card divide-y divide-line text-sm">
            <div class="flex gap-3 p-5">
                <x-icon :name="$order->fulfillment === Fulfillment::Delivery ? 'truck' : 'store'" class="mt-0.5 size-5 text-ink" />
                <div>
                    <p class="font-semibold">{{ $order->fulfillment->label() }}</p>
                    @if ($order->fulfillment === Fulfillment::Delivery)
                        <p class="text-muted">{{ $order->address() }}</p>
                        @if ($order->address_reference)<p class="text-xs text-muted">Ref.: {{ $order->address_reference }}</p>@endif
                    @else
                        <p class="text-muted">{{ $establishment->address() ?: 'No restaurante' }}</p>
                    @endif
                </div>
            </div>
            <div class="flex gap-3 p-5">
                <x-icon name="wallet" class="mt-0.5 size-5 text-ink" />
                <div>
                    <p class="font-semibold">Pagamento</p>
                    @foreach ($order->payments as $payment)
                    <p class="text-muted">{{ $payment->method->name }}{{ $order->payments->count() > 1 ? ' · '.$payment->amount_cents->format() : '' }} · {{ $payment->status->label() }}</p>
                    @if ($payment->change())
                        <p class="text-xs text-muted">Troco para {{ $payment->change_for_cents->format() }} ({{ $payment->change()->format() }} de troco)</p>
                    @endif
                    @endforeach
                </div>
            </div>
            @if ($establishment->phone)
                <div class="flex flex-wrap items-center gap-3 p-5">
                    <x-icon name="phone" class="size-5 text-ink" />
                    <p class="min-w-0 flex-1">Dúvidas? {{ $establishment->phone }}</p>
                    <div class="flex gap-2">
                        @if ($whatsapp)
                            <a href="{{ $whatsapp }}" target="_blank" rel="noopener" class="btn-success btn-sm">WhatsApp</a>
                        @endif
                        <a href="tel:{{ $digits }}" class="btn-secondary btn-sm">Ligar</a>
                    </div>
                </div>
            @endif
        </section>
    </main>

    {{-- Aviso rápido (ex.: "Pedir de novo" sem itens disponíveis) --}}
    <div x-data x-cloak x-show="$store.cart.toast" x-transition
         class="fixed inset-x-0 top-4 z-[60] mx-auto flex w-fit max-w-[90%] items-center gap-2 rounded-full bg-ink px-4 py-2.5 text-sm font-medium text-white shadow-lifted">
        <x-icon name="info" class="size-4 text-primary" />
        <span x-text="$store.cart.toast"></span>
    </div>

    @include('public-menu.partials.app-guide')

    @include('public-menu.partials.bottom-nav', ['menuUrl' => $menuUrl, 'current' => 'pedidos'])

    @if (request()->boolean('novo'))
        <script>
            try {
                localStorage.removeItem('cart:{{ tenant()->getKey() }}');
                localStorage.removeItem('envio:cart:{{ tenant()->getKey() }}');
                localStorage.removeItem('cupom:{{ tenant()->getKey() }}');
                localStorage.removeItem('rascunho:cart:{{ tenant()->getKey() }}');
            } catch (e) {}
        </script>
    @endif
    @include('public-menu.partials.cart-script')
</x-layouts.public>
