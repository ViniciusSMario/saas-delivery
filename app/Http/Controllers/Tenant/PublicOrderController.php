<?php

namespace App\Http\Controllers\Tenant;

use App\Modules\Customers\Models\Customer;
use App\Modules\Delivery\DeliveryCity;
use App\Modules\Delivery\DeliveryFees;
use App\Modules\Delivery\Models\DeliveryZone;
use App\Modules\Establishment\Models\Establishment;
use App\Modules\Establishment\Models\Setting;
use App\Modules\Establishment\OpeningSchedule;
use App\Modules\Fiscal\CheckoutCpf;
use App\Modules\Menu\ItemChoice;
use App\Modules\Orders\Actions\ChangeOrderStatus;
use App\Modules\Orders\Actions\PlaceOrder;
use App\Modules\Orders\Actions\ReviewOrder;
use App\Modules\Orders\Enums\Fulfillment;
use App\Modules\Orders\Enums\OrderSource;
use App\Modules\Orders\Enums\OrderStatus;
use App\Modules\Orders\Models\Order;
use App\Modules\Orders\Models\PaymentMethod;
use App\Modules\Orders\OrderEta;
use App\Modules\Orders\OrderSchedule;
use App\Modules\Orders\PixAccount;
use App\Modules\Orders\Reorder;
use App\Modules\Orders\RushMode;
use App\Modules\Promotions\CouponRules;
use App\Modules\Promotions\Loyalty;
use App\Modules\Promotions\Models\Coupon;
use App\Modules\Push\StaffAlerts;
use App\Support\Money;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * Pedido online pelo cardápio público. Funciona nos dois formatos de URL
 * (subdomínio e /cardapio/{slug}): os links partem da raiz do cardápio da requisição.
 */
class PublicOrderController
{
    public const MAX_ORDERS_PER_WINDOW = 10;

    /** Sem aceite por este tempo, a página avisa o cliente (quando o restaurante desligou o próprio aviso). */
    private const LATE_MINUTES = 10;

    public function checkout(Request $request): View
    {
        $timezone = Setting::read('timezone', 'America/Sao_Paulo');
        $now = CarbonImmutable::now($timezone);
        $schedule = OpeningSchedule::load();

        return view('public-menu.checkout', [
            'establishment' => Establishment::current(),
            'base' => $this->base($request, '/pedido'),
            'isOpen' => $schedule->isOpenAt($now),
            'closedDetail' => $schedule->closedDetail($now),
            'acceptsOnline' => (bool) Setting::read('accepts_online_orders', true),
            'pausedUntil' => RushMode::pausedUntil(),
            'timezone' => $timezone,
            'slots' => self::slots(),
            'acceptsDelivery' => (bool) Setting::read('accepts_delivery', true),
            'acceptsPickup' => (bool) Setting::read('accepts_pickup', true),
            'deliveryFee' => app(DeliveryFees::class)->cheapest(),
            'zones' => DeliveryFees::byZone() ? app(DeliveryFees::class)->zones() : collect(),
            'fees' => $this->fees(),
            'paymentMethods' => PaymentMethod::active()->get(),
            'pixAhead' => PixAccount::current() !== null,
            'cpfMode' => CheckoutCpf::current(),
            'homeCity' => DeliveryCity::home(),
            'asksState' => DeliveryCity::asksState(),
            'states' => DeliveryCity::states(),
        ]);
    }

    /** Envio do pedido. A sacola manda por JSON, para mostrar o resultado na hora; sem isso, redireciona. */
    public function store(Request $request, PlaceOrder $placeOrder): RedirectResponse|JsonResponse
    {
        $base = $this->base($request, '/pedido');
        $key = 'online-order:'.tenant()->getKey().'|'.$request->ip();

        // Reenvio do mesmo pedido: leva ao que já existe, sem contar no limite.
        if ($repeated = PlaceOrder::repeated(PlaceOrder::requestKey($request->input('request_key')))) {
            return $this->toOrder($request, $base, $repeated);
        }

        if (RateLimiter::tooManyAttempts($key, self::MAX_ORDERS_PER_WINDOW)) {
            return $this->refused($request, $base, ['lines' => ['Muitos pedidos em pouco tempo. Aguarde alguns minutos.']]);
        }

        $lines = self::cartLines($request);

        $changeFor = null;

        // O campo do troco fica escondido (mas é enviado) quando a forma de pagamento não é dinheiro.
        if ($request->filled('change_for') && PaymentMethod::active()->where('code', (string) $request->input('payment_method'))->value('accepts_change')) {
            if (! Money::isValid($request->input('change_for'))) {
                return $this->refused($request, $base, ['change_for' => ['Não entendi o valor do troco. Digite só o número, ex.: 100,00.']]);
            }

            $changeFor = Money::parse($request->input('change_for'));
        }

        try {
            $order = $placeOrder->handle([
                'lines' => $lines,
                'fulfillment' => (string) $request->input('fulfillment'),
                'customer' => [
                    'name' => $request->input('name'),
                    'phone' => $request->input('phone'),
                    'cpf' => is_string($request->input('cpf')) ? $request->input('cpf') : null,
                ],
                'address' => array_filter((array) $request->input('address', []), 'is_string'),
                'payment_method' => (string) $request->input('payment_method'),
                'change_for' => $changeFor,
                'coupon' => is_string($request->input('coupon')) ? $request->input('coupon') : null,
                'notes' => $request->input('notes'),
                'scheduled_for' => $request->input('scheduled_for'),
                'request_key' => $request->input('request_key'),
                'seen_subtotal' => self::seenCents($request, 'seen_subtotal'),
                'seen_fee' => self::seenCents($request, 'seen_fee'),
            ], OrderSource::Online);
        } catch (ValidationException $e) {
            return $this->refused($request, $base, $e->errors());
        }

        if ($order->wasRecentlyCreated) {
            RateLimiter::hit($key, 600);
        }

        return $this->toOrder($request, $base, $order);
    }

    private function toOrder(Request $request, string $base, Order $order): RedirectResponse|JsonResponse
    {
        $url = $base.'/'.$order->public_token.'?novo=1';
        // Toque duplo chega junto e não precisa de explicação; reenvio depois de um tempo, sim.
        $repeated = ! $order->wasRecentlyCreated && $order->created_at->lt(now()->subSeconds(15));
        $request->session()->flash('order_repeated', $repeated);

        return $request->expectsJson()
            ? response()->json([
                'url' => $url, 'number' => $order->number, 'repeated' => $repeated,
                'pix' => PixAccount::current() !== null && $order->loadMissing('payments.method')->pendingPix() !== null,
            ], $order->wasRecentlyCreated ? 201 : 200)
            : redirect($url);
    }

    /**
     * Dias e horários para marcar o pedido, por forma de receber; vazio quando não dá para agendar.
     *
     * @return array<string, list<array{date: string, label: string, times: list<string>}>>
     */
    private static function slots(): array
    {
        return collect([Fulfillment::Delivery, Fulfillment::Pickup])
            ->filter(fn (Fulfillment $type) => Setting::read($type === Fulfillment::Delivery ? 'accepts_delivery' : 'accepts_pickup', true))
            ->mapWithKeys(fn (Fulfillment $type) => [$type->value => OrderSchedule::days($type)])
            ->filter()
            ->all();
    }

    /** @param  array<string, list<string>>  $errors */
    private function refused(Request $request, string $base, array $errors): RedirectResponse|JsonResponse
    {
        return $request->expectsJson()
            ? response()->json(['errors' => $errors, 'fees' => $this->fees(), 'slots' => self::slots()], 422)
            : redirect($base)->withInput($request->except('cart'))->withErrors($errors);
    }

    /**
     * Taxas e pedido mínimo de agora, em centavos, para a conta da sacola. Sem bairros = taxa única.
     *
     * @return array{base: int, zones: array<string, array{fee: int, min: int|null}>, minimum: int}
     */
    private function fees(): array
    {
        $fees = app(DeliveryFees::class);

        return [
            'base' => $fees->cheapest()->cents,
            'zones' => DeliveryFees::byZone()
                ? $fees->zones()->mapWithKeys(fn (DeliveryZone $zone) => [$zone->name => ['fee' => $zone->fee_cents->cents, 'min' => $zone->min_order_cents?->cents]])->all()
                : [],
            'minimum' => (int) Setting::read('min_order_cents', 0),
        ];
    }

    /** Itens do carrinho do navegador (JSON no campo "cart"); preços e regras são conferidos no PlaceOrder. */
    public static function cartLines(Request $request): array
    {
        $cart = json_decode((string) $request->input('cart'), true);

        return collect(is_array($cart) ? $cart : [])
            ->filter(fn ($line) => is_array($line))
            ->map(fn ($line) => [
                'type' => ($line['type'] ?? '') === 'combo' ? 'combo' : 'product',
                'id' => (int) ($line['id'] ?? 0),
                'quantity' => (int) ($line['quantity'] ?? 0),
                'addons' => array_map('intval', (array) ($line['addons'] ?? [])),
                'notes' => is_string($line['notes'] ?? null) ? $line['notes'] : null,
                ...ItemChoice::read($line),
            ])
            ->values()
            ->all();
    }

    /** Valor que o cliente viu na tela ao enviar; nulo quando a página não mandou (aba antiga). */
    public static function seenCents(Request $request, string $field): ?int
    {
        return filter_var($request->input($field), FILTER_VALIDATE_INT, ['options' => ['min_range' => 0], 'flags' => FILTER_NULL_ON_FAILURE]);
    }

    /** A sacola conferida com o cardápio de agora (site e mesa): preço que mudou, item que esgotou. */
    public function check(Request $request, PlaceOrder $placeOrder): JsonResponse
    {
        return response()->json(['lines' => $placeOrder->checkCart(self::cartLines($request), OrderSchedule::moment($request->input('scheduled_for')))]);
    }

    public function show(Request $request, string $token, Loyalty $loyalty): View
    {
        abort_unless(preg_match('/^[A-Za-z0-9]{32}$/', $token), 404);

        // Busca no schema do tenant atual: token de outro estabelecimento não existe aqui.
        $order = Order::where('public_token', $token)->with(['items.addons', 'payments.method', 'history', 'courier', 'review', 'lastEdit'])->firstOrFail();

        $pix = PixAccount::current();

        return view('public-menu.order', [
            'order' => $order,
            'pix' => $pix?->charge($order),
            'pixConfirmed' => $pix ? $order->confirmedPix() : null,
            'establishment' => Establishment::current(),
            'menuUrl' => Str::beforeLast($this->base($request, '/pedido/'.$token), '/pedido'),
            'timezone' => Setting::read('timezone', 'America/Sao_Paulo'),
            'eta' => $order->status->isFinal() ? null : OrderEta::for($order),
            // Segundos até a página dizer que está demorando para alguém aceitar.
            'lateIn' => (StaffAlerts::waitingMinutes() ?: self::LATE_MINUTES) * 60 - (int) abs($order->waitingSince()->diffInSeconds(now())),
            // Só o primeiro nome do entregador aparece para o cliente.
            'courierName' => $order->courier ? Str::before($order->courier->name, ' ') : null,
            // Pedido entregue: "volte e ganhe" (se o restaurante tiver um cupom para isso e o cliente ainda puder usar).
            'returnCoupon' => $order->status === OrderStatus::Completed ? app(CouponRules::class)->returnOffer($order->customer_phone) : null,
            // Cartão fidelidade do cliente (pedidos do cardápio e do balcão com telefone).
            'loyalty' => $order->customer_id && $order->source !== OrderSource::Table && $order->status !== OrderStatus::Cancelled
                ? $loyalty->status(Customer::find($order->customer_id))
                : null,
            'loyaltyHeadline' => $loyalty->headline(),
            'loyaltyCounts' => $order->subtotal_cents->cents >= (int) $loyalty->config()['min_cents'],
        ]);
    }

    /** O cliente cancela enquanto o restaurante ainda não aceitou (quem tem o link do pedido). */
    public function cancel(string $token, ChangeOrderStatus $change): JsonResponse
    {
        abort_unless(preg_match('/^[A-Za-z0-9]{32}$/', $token), 404);

        try {
            $order = $change->cancelByCustomer(Order::where('public_token', $token)->firstOrFail());
        } catch (ValidationException $e) {
            return response()->json(['message' => collect($e->errors())->flatten()->first()], 422);
        }

        return response()->json(['status' => $order->status->value]);
    }

    /** Avaliação do cliente na página do pedido (quem tem o link do pedido). */
    public function review(Request $request, string $token, ReviewOrder $reviewOrder): JsonResponse
    {
        abort_unless(preg_match('/^[A-Za-z0-9]{32}$/', $token), 404);
        $order = Order::where('public_token', $token)->firstOrFail();

        try {
            $review = $reviewOrder->handle(
                $order,
                (int) $request->input('rating'),
                array_filter((array) $request->input('tags', []), 'is_string'),
                is_string($request->input('comment')) ? $request->input('comment') : null,
            );
        } catch (ValidationException $e) {
            return response()->json(['message' => collect($e->errors())->flatten()->first()], 422);
        }

        return response()->json(['rating' => $review->rating], 201);
    }

    /** "Pedir de novo": os itens do pedido, conferidos contra o cardápio de hoje, para o carrinho. */
    public function reorder(string $token, Reorder $reorder): JsonResponse
    {
        abort_unless(preg_match('/^[A-Za-z0-9]{32}$/', $token), 404);

        return response()->json($reorder->linesFor(Order::where('public_token', $token)->firstOrFail()));
    }

    /**
     * Prévia do cupom no checkout: diz se o código vale e devolve a regra para o carrinho
     * calcular o desconto enquanto o cliente mexe nos itens. O valor final é conferido no pedido.
     */
    public function coupon(Request $request, CouponRules $rules): JsonResponse
    {
        $coupon = Coupon::findByCode(is_string($request->input('code')) ? $request->input('code') : null);

        if (! $coupon) {
            return response()->json(['message' => 'Cupom não encontrado. Confira o código.'], 422);
        }

        $problem = $rules->problem(
            $coupon,
            Money::cents(max(0, (int) $request->input('subtotal'))),
            is_string($request->input('phone')) && $request->input('phone') !== '' ? $request->input('phone') : null,
            Fulfillment::tryFrom((string) $request->input('fulfillment')),
        );

        if ($problem) {
            return response()->json(['message' => $problem], 422);
        }

        return response()->json([
            'code' => $coupon->code,
            'benefit' => $coupon->benefit(),
            'type' => $coupon->type->value,
            'percent' => $coupon->percent,
            'amount' => $coupon->amount_cents?->cents,
            'max' => $coupon->max_discount_cents?->cents,
            'min' => $coupon->min_order_cents?->cents ?? 0,
        ]);
    }

    /** Situação resumida para a aba "Pedidos" do cardápio e a atualização automática. */
    public function status(string $token): JsonResponse
    {
        abort_unless(preg_match('/^[A-Za-z0-9]{32}$/', $token), 404);

        $order = Order::where('public_token', $token)->with('payments')->withCount('items')->withMax('edits', 'id')->firstOrFail();
        $timezone = Setting::read('timezone', 'America/Sao_Paulo');

        return response()->json([
            'number' => $order->number,
            'status' => $order->trackingStatus(),
            'label' => $order->customerLabel(),
            'final' => $order->status->isFinal(),
            'paid' => $order->isPaid(),
            'edit' => (int) $order->edits_max_id,
            'total' => $order->total_cents->format(),
            'items' => $order->items_count,
            'placed_at' => $order->created_at->timezone($timezone)->format('d/m \à\s H:i'),
        ]);
    }

    /** URL do trecho atual sem o sufixo da rota, ex.: ".../cardapio/pedido". */
    private function base(Request $request, string $suffix): string
    {
        $url = rtrim($request->url(), '/');

        return Str::endsWith($url, $suffix) ? Str::beforeLast($url, $suffix).'/pedido' : $url;
    }
}
