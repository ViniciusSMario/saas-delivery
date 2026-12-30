<?php

namespace App\Modules\Orders\Actions;

use App\Modules\Access\Models\User;
use App\Modules\Access\Permission;
use App\Modules\Cash\CashLedger;
use App\Modules\Customers\Models\Customer;
use App\Modules\Delivery\DeliveryCity;
use App\Modules\Delivery\DeliveryFees;
use App\Modules\Establishment\Models\Setting;
use App\Modules\Establishment\OpeningSchedule;
use App\Modules\Fiscal\CheckoutCpf;
use App\Modules\Menu\InvalidChoice;
use App\Modules\Menu\ItemChoice;
use App\Modules\Menu\MenuHours;
use App\Modules\Menu\Models\Combo;
use App\Modules\Menu\Models\Product;
use App\Modules\Orders\Enums\Fulfillment;
use App\Modules\Orders\Enums\OrderSource;
use App\Modules\Orders\Enums\OrderStatus;
use App\Modules\Orders\Enums\PaymentStatus;
use App\Modules\Orders\Events\OrderPlaced;
use App\Modules\Orders\Jobs\ReleaseScheduledOrder;
use App\Modules\Orders\Models\Order;
use App\Modules\Orders\Models\OrderItem;
use App\Modules\Orders\Models\PaymentMethod;
use App\Modules\Orders\OrderEta;
use App\Modules\Orders\OrderSchedule;
use App\Modules\Orders\RushMode;
use App\Modules\Promotions\CouponRules;
use App\Modules\Promotions\CouponType;
use App\Modules\Promotions\Models\Coupon;
use App\Modules\Promotions\Models\CouponRedemption;
use App\Support\Money;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Cria um pedido (online ou de balcão). Tudo que vem do cliente é conferido aqui,
 * no servidor: preços, disponibilidade, regras dos adicionais, horário, pedido mínimo.
 * O pedido guarda um retrato de nomes e preços do momento da venda.
 */
class PlaceOrder
{
    public const MAX_LINES = 50;

    public const MAX_QUANTITY = 99;

    /** Por quanto tempo o mesmo código de envio quer dizer "é o mesmo pedido". */
    public const REPEAT_MINUTES = 60;

    public function __construct(
        private readonly CashLedger $ledger,
        private readonly DeliveryFees $fees,
        private readonly CouponRules $coupons,
    ) {
    }

    /**
     * @param  array{
     *     lines: list<array{type: string, id: int, quantity: int, addons?: list<int>, notes?: string|null}>,
     *     fulfillment: string,
     *     customer?: array{name?: string|null, phone?: string|null, cpf?: string|null},
     *     address?: array{zip_code?: string|null, street?: string|null, number?: string|null, complement?: string|null, district?: string|null, city?: string|null, state?: string|null, city_code?: string|null, reference?: string|null},
     *     payment_method: string,
     *     change_for?: Money|null,
     *     discount?: Money|null,
     *     coupon?: string|null,
     *     notes?: string|null,
     *     request_key?: string|null,
     *     seen_subtotal?: int|null,
     *     seen_fee?: int|null,
     * }  $input
     * @return Order  o pedido novo ou, num envio repetido, o que já existia (wasRecentlyCreated = false)
     */
    public function handle(array $input, OrderSource $source, ?User $actor = null): Order
    {
        // Antes das outras regras: o cupom de uso único, por exemplo, já foi gasto pelo primeiro envio.
        $requestKey = self::requestKey($input['request_key'] ?? null);

        if ($repeated = self::repeated($requestKey)) {
            return $repeated;
        }

        $online = $source === OrderSource::Online;
        $table = $source === OrderSource::Table;
        // Pedido do cliente pelo QR code da mesa: confere o cardápio como no pedido online.
        $viaQr = $table && ! empty($input['via_qr']);
        $fulfillment = Fulfillment::tryFrom($input['fulfillment'] ?? '')
            ?? $this->fail('fulfillment', 'Escolha entrega ou retirada.');

        // Mesa só por comanda; comanda só com pedido de mesa.
        if ($table !== ($fulfillment === Fulfillment::Table) || $table !== ! empty($input['command_id'])) {
            $this->fail('fulfillment', 'Tipo de pedido inválido.');
        }

        // Pedido de teste do primeiro acesso (assistente): feito pela equipe logada, vale fora do
        // horário, sem pedido mínimo e sem cliente; o assistente cancela no fim (não entra em vendas).
        $test = $online && $actor !== null && ! empty($input['test']);

        // Para depois: o horário já saiu do funcionamento, então vale até com o restaurante fechado.
        $scheduled = $online && ! $test ? $this->schedule($input['scheduled_for'] ?? null, $fulfillment) : null;

        if ($online && ! $test) {
            $this->assertAcceptingOnlineOrders($fulfillment, later: $scheduled !== null);
        }

        $customer = $this->customerData($input['customer'] ?? [], required: ($online && ! $test) || $fulfillment === Fulfillment::Delivery);
        $cpf = $test || $table ? null : CheckoutCpf::read($input['customer']['cpf'] ?? null, $fulfillment);
        $address = $fulfillment === Fulfillment::Delivery ? $this->addressData($input['address'] ?? []) : null;
        // Item do almoço, só de sábado...: vale para o cliente; a equipe vende a qualquer hora.
        $lines = $this->priceLines($input['lines'] ?? [], $online || $viaQr, ($online && ! $test) || $viaQr ? $scheduled ?? MenuHours::now() : null);

        $subtotal = array_reduce($lines, fn (Money $sum, array $line) => $sum->add($line['total']), Money::zero());

        // O cliente confirmou um valor na tela: se os itens subiram desde então, ele vê o novo antes de pedir.
        if (($seen = $input['seen_subtotal'] ?? null) !== null && $subtotal->cents > $seen) {
            $this->fail('lines', 'O preço mudou depois que você escolheu: os itens agora somam '.$subtotal->format().' (antes, '.Money::cents($seen)->format().'). Confira e envie de novo.');
        }

        $discount = $this->discount($input['discount'] ?? null, $subtotal, $online, $actor);
        // Taxa única ou por bairro (bairro fora da área de entrega é recusado).
        ['fee' => $deliveryFee, 'zone' => $zone] = $fulfillment === Fulfillment::Delivery
            ? $this->fees->resolve($address['district'])
            : ['fee' => Money::zero(), 'zone' => null];

        if ($zone) {
            $address['district'] = $zone->name; // grafia do cadastro
        }

        // Cupom (cardápio online ou PDV): no lugar do desconto manual, nunca junto.
        $coupon = null;

        if (Coupon::normalize($input['coupon'] ?? null) !== '') {
            if ($table) {
                $this->fail('coupon', 'Cupom não vale em pedido de mesa.');
            }

            if (! $discount->isZero()) {
                $this->fail('coupon', 'Use o cupom ou o desconto manual, não os dois.');
            }

            $coupon = Coupon::findByCode($input['coupon']) ?? $this->fail('coupon', 'Cupom não encontrado. Confira o código.');
            $this->assertCoupon($coupon, $subtotal, $customer['phone'], $fulfillment);
            $discount = $coupon->discountFor($subtotal, $deliveryFee);
        }

        // O mesmo com a taxa de entrega; o cupom de entrega grátis cobre a taxa que for.
        if (($seen = $input['seen_fee'] ?? null) !== null && $deliveryFee->cents > $seen && $coupon?->type !== CouponType::FreeDelivery) {
            $this->fail('delivery_fee', "A taxa de entrega mudou: agora é {$deliveryFee->format()} (antes, ".($seen === 0 ? 'grátis' : Money::cents($seen)->format()).'). Confira o novo total e envie de novo.');
        }

        $total = $subtotal->subtract($discount)->add($deliveryFee);

        if ($online && ! $test) {
            $minimum = $zone?->min_order_cents ?? Money::cents((int) Setting::read('min_order_cents', 0));

            if ($minimum->greaterThan($subtotal)) {
                $this->fail('lines', "O pedido mínimo é de {$minimum->format()} (sem a taxa de entrega).");
            }
        }

        $prepareAt = $scheduled?->subMinutes(OrderEta::lead($fulfillment, $zone));

        // Pedido de mesa não tem pagamento próprio: a conta é da comanda.
        [$method, $changeFor] = $table ? [null, null] : $this->payment($input['payment_method'] ?? '', $input['change_for'] ?? null, $total);

        // Balcão: pago na hora, então precisa do caixa aberto do operador.
        $paidNow = $fulfillment === Fulfillment::Counter;
        $cashSession = $paidNow ? $this->ledger->requireSession($actor) : null;

        $order = DB::connection('tenant')->transaction(function () use (
            $requestKey, $viaQr, $source, $fulfillment, $customer, $cpf, $address, $lines, $subtotal, $discount, $deliveryFee, $zone, $total, $method, $changeFor, $input, $actor, $paidNow, $cashSession, $coupon, $scheduled, $prepareAt
        ) {
            // Dois envios ao mesmo tempo (do mesmo pedido ou do mesmo cliente) passam um de cada vez.
            $this->serialize($requestKey, $customer['phone']);

            if ($repeated = self::repeated($requestKey)) {
                return $repeated;
            }

            // Cupom travado e conferido de novo: dois pedidos juntos não passam do limite de usos.
            if ($coupon) {
                $locked = Coupon::query()->lockForUpdate()->find($coupon->id) ?? $this->fail('coupon', 'Cupom não encontrado. Confira o código.');
                $this->assertCoupon($locked, $subtotal, $customer['phone'], $fulfillment);
            }

            $customerModel = $customer['phone'] ? $this->rememberCustomer($customer, $address) : null;

            $order = Order::create([
                'public_token' => Str::random(32),
                'request_key' => $this->freeKey($requestKey),
                'source' => $source,
                'fulfillment' => $fulfillment,
                'status' => OrderStatus::Received,
                'customer_id' => $customerModel?->id,
                'command_id' => $input['command_id'] ?? null,
                'customer_name' => $customer['name'],
                'customer_phone' => $customer['phone'],
                'customer_cpf' => $cpf,
                'address_zip_code' => $address['zip_code'] ?? null,
                'address_street' => $address['street'] ?? null,
                'address_number' => $address['number'] ?? null,
                'address_complement' => $address['complement'] ?? null,
                'address_district' => $address['district'] ?? null,
                'address_city' => $address['city'] ?? null,
                'address_state' => $address['state'] ?? null,
                'address_city_code' => $address['city_code'] ?? null,
                'address_reference' => $address['reference'] ?? null,
                'notes' => $this->clean($input['notes'] ?? null, 500),
                'subtotal_cents' => $subtotal,
                'discount_cents' => $discount,
                'delivery_fee_cents' => $deliveryFee,
                'delivery_zone_id' => $zone?->id,
                'total_cents' => $total,
                'coupon_code' => $coupon?->code,
                'via_qr' => $viaQr,
                'eta_extra_minutes' => in_array($fulfillment, [Fulfillment::Delivery, Fulfillment::Pickup], true) && ! $scheduled ? RushMode::extraMinutes() : 0,
                'scheduled_for' => $scheduled?->utc(),
                'prepare_at' => $prepareAt?->utc(),
                // Marcado para logo mais: já é hora de preparar.
                'schedule_released_at' => $prepareAt?->lessThanOrEqualTo(now()) ? now() : null,
                'created_by' => $actor?->id,
            ]);

            if ($coupon) {
                CouponRedemption::create([
                    'coupon_id' => $coupon->id,
                    'order_id' => $order->id,
                    'customer_phone' => $customer['phone'],
                    'discount_cents' => $discount,
                ]);
            }

            $this->addItems($order, $lines);
            $order->history()->create(['from_status' => null, 'to_status' => OrderStatus::Received, 'user_id' => $actor?->id]);

            // Balcão: pago na hora (entra no caixa). Entrega/retirada: recebido na conclusão.
            if ($method) {
                $payment = $order->payments()->create([
                    'payment_method_id' => $method->id,
                    'amount_cents' => $total,
                    'change_for_cents' => $changeFor,
                    'status' => $paidNow ? PaymentStatus::Paid : PaymentStatus::Pending,
                    'paid_at' => $paidNow ? now() : null,
                ]);

                if ($cashSession && ! $total->isZero()) {
                    $this->ledger->recordOrderPayment($payment, $actor, $cashSession);
                }
            }

            return $order->refresh();
        });

        if ($order->wasRecentlyCreated) {
            event(new OrderPlaced($order));

            if ($order->isForLater()) {
                ReleaseScheduledOrder::dispatch($order->id)->delay($order->prepare_at);
            }
        }

        return $order;
    }

    /**
     * Confere os itens da sacola com o cardápio de agora, sem criar pedido: o nome e os preços de
     * hoje, ou o motivo de o item não poder ser vendido. O cliente vê o que mudou antes de enviar.
     *
     * @param  list<array<string, mixed>>  $lines
     * @param  ?CarbonImmutable  $at  horário marcado: vale o que se vende (e a promoção) naquela hora
     * @return list<array{name: string, unit: int, addons: list<array{id: int, name: string, price: int}>}|array{problem: string}>  na ordem dos itens
     */
    public function checkCart(array $lines, ?CarbonImmutable $at = null): array
    {
        $lines = array_slice($lines, 0, self::MAX_LINES);
        $menu = $this->menuFor($lines);
        $at ??= MenuHours::now();

        return array_map(function (array $line) use ($menu, $at) {
            try {
                $priced = $this->priceLine($menu, $line, 'lines', online: true, at: $at);
            } catch (ValidationException $e) {
                return ['problem' => collect($e->errors())->flatten()->first()];
            }

            return [
                'name' => $priced['name'],
                'unit' => $priced['unit_price']->cents,
                'addons' => array_map(fn (array $addon) => ['id' => $addon['addon_id'], 'name' => $addon['name'], 'price' => $addon['unit_price_cents']->cents], $priced['addons']),
            ];
        }, $lines);
    }

    /**
     * Itens que a equipe inclui num pedido que já entrou, com os preços de agora.
     *
     * @return list<array<string, mixed>>  para addItems()
     */
    public function priced(array $lines): array
    {
        return $this->priceLines($lines, online: false);
    }

    /**
     * Grava os itens já conferidos (retrato de nomes e preços do momento da venda).
     *
     * @param  list<array<string, mixed>>  $lines  de priceLines()
     * @return list<OrderItem>
     */
    public function addItems(Order $order, array $lines): array
    {
        return array_map(function (array $line) use ($order) {
            $item = $order->items()->create([
                'product_id' => $line['product_id'],
                'combo_id' => $line['combo_id'],
                'name' => $line['name'],
                'description' => $line['description'],
                'unit_price_cents' => $line['unit_price'],
                'quantity' => $line['quantity'],
                'addons_cents' => $line['addons_price'],
                'total_cents' => $line['total'],
                'notes' => $line['notes'],
                'category_size_id' => $line['size']?->id,
                'size_name' => $line['size']?->name,
                'stock_percent' => $line['size']?->stock_percent ?? 100,
            ]);

            $item->addons()->createMany($line['addons']);
            $item->comboProducts()->createMany($line['combo_products']);
            $item->flavors()->createMany($line['flavors']);

            return $item;
        }, $lines);
    }

    /** Código do envio que veio do navegador; fora do formato, é como se não viesse. */
    public static function requestKey(mixed $key): ?string
    {
        return is_string($key) && preg_match('/^[a-f0-9]{32}$/', $key) ? $key : null;
    }

    /** Pedido que este mesmo envio já criou há pouco (a resposta se perdeu e o cliente enviou de novo). */
    public static function repeated(?string $requestKey): ?Order
    {
        return $requestKey === null ? null : Order::where('request_key', $requestKey)
            ->where('status', '!=', OrderStatus::Cancelled->value)
            ->where('created_at', '>=', now()->subMinutes(self::REPEAT_MINUTES))
            ->first();
    }

    /** O código já serviu a um pedido antigo ou cancelado: o novo fica sem código. */
    private function freeKey(?string $requestKey): ?string
    {
        return $requestKey !== null && Order::where('request_key', $requestKey)->exists() ? null : $requestKey;
    }

    /** Travas até o fim da transação, sempre na mesma ordem (código e depois telefone). */
    private function serialize(?string $requestKey, ?string $phone): void
    {
        foreach (array_filter([$requestKey ? "envio:{$requestKey}" : null, $phone ? "cliente:{$phone}" : null]) as $name) {
            DB::connection('tenant')->select('select pg_advisory_xact_lock(hashtextextended(current_schema() || ?::text, 0))', [":{$name}"]);
        }
    }

    /** O horário marcado pelo cliente; null = para agora. */
    private function schedule(mixed $choice, Fulfillment $fulfillment): ?CarbonImmutable
    {
        if ($choice === null || $choice === '') {
            return null;
        }

        return OrderSchedule::pick(is_string($choice) ? $choice : '', $fulfillment)
            ?? $this->fail('scheduled_for', 'O horário que você marcou não está mais disponível. Escolha outro.');
    }

    private function assertAcceptingOnlineOrders(Fulfillment $fulfillment, bool $later): void
    {
        if (! Setting::read('accepts_online_orders', true)) {
            $this->fail('lines', 'O restaurante não está recebendo pedidos online no momento.');
        }

        if (! $later && $paused = RushMode::pausedUntil()) {
            $at = $paused->timezone(Setting::read('timezone', 'America/Sao_Paulo'))->format('H:i');
            $this->fail('lines', "Estamos com muitos pedidos e pausamos os pedidos online até as {$at}. Tente de novo em alguns minutos.");
        }

        $now = CarbonImmutable::now(Setting::read('timezone', 'America/Sao_Paulo'));

        $schedule = OpeningSchedule::load();

        if (! $later && ! $schedule->isOpenAt($now)) {
            $opens = $schedule->opensLabel($now);
            $this->fail('lines', 'O restaurante está fechado agora. '.($opens ? "Abre {$opens}." : 'Confira os horários no cardápio.'));
        }

        $allowed = match ($fulfillment) {
            Fulfillment::Delivery => Setting::read('accepts_delivery', true),
            Fulfillment::Pickup => Setting::read('accepts_pickup', true),
            Fulfillment::Counter => false,
        };

        if (! $allowed) {
            $this->fail('fulfillment', 'Esta opção de entrega não está disponível.');
        }
    }

    /** @return array{name: string|null, phone: string|null} */
    private function customerData(array $data, bool $required): array
    {
        $name = $this->clean($data['name'] ?? null, 120);
        $phone = ($data['phone'] ?? '') !== '' ? Customer::normalizePhone($data['phone']) : null;

        if ($required && ! $name) {
            $this->fail('customer.name', 'Informe o nome.');
        }

        if ($required && ! $phone) {
            $this->fail('customer.phone', 'Informe o telefone com DDD.');
        }

        if ($phone && ! Customer::isValidPhone($phone)) {
            $this->fail('customer.phone', 'Telefone inválido. Use DDD + número, ex.: (11) 98888-7777.');
        }

        return ['name' => $name, 'phone' => $phone];
    }

    private function addressData(array $data): array
    {
        $address = [];

        foreach (['zip_code' => 9, 'street' => 160, 'number' => 20, 'complement' => 120, 'district' => 120, 'city' => 120, 'state' => 2, 'city_code' => 7, 'reference' => 160] as $field => $max) {
            $address[$field] = $this->clean($data[$field] ?? null, $max);
        }

        foreach (['street' => 'a rua', 'number' => 'o número', 'district' => 'o bairro'] as $field => $label) {
            if (! $address[$field]) {
                $this->fail("address.{$field}", "Informe {$label} para a entrega.");
            }
        }

        // Sem a parte fiscal a tela não mostra a UF: a que viesse poderia ser de outra cidade.
        if (! DeliveryCity::asksState()) {
            $address['state'] = $address['city_code'] = null;
        }

        $address = DeliveryCity::complete($address['city'], $address['state'], $address['city_code']) + $address;

        if (DeliveryCity::isRequired()) {
            $address['city'] ?? $this->fail('address.city', 'Informe a cidade para a entrega.');
            $address['state'] ?? $this->fail('address.state', 'Informe a UF da cidade de entrega.');
        }

        if ($address['state'] && ! DeliveryCity::validState($address['state'])) {
            $this->fail('address.state', 'UF inválida.');
        }

        return $address;
    }

    /**
     * Confere cada linha contra o cardápio atual e calcula os valores.
     *
     * @return list<array<string, mixed>>
     */
    private function priceLines(array $lines, bool $online, ?CarbonImmutable $at = null): array
    {
        if ($lines === []) {
            $this->fail('lines', 'O pedido está vazio.');
        }

        if (count($lines) > self::MAX_LINES) {
            $this->fail('lines', 'Pedido com itens demais.');
        }

        $menu = $this->menuFor($lines);

        return array_map(fn (array $line, int $index) => $this->priceLine($menu, $line, "lines.{$index}", $online, $at), array_values($lines), array_keys(array_values($lines)));
    }

    /**
     * Produtos (com os dos outros sabores) e combos dos itens, como estão no cardápio agora.
     *
     * @return array{products: Collection<int, Product>, combos: Collection<int, Combo>}  por id
     */
    private function menuFor(array $lines): array
    {
        $productIds = collect($lines)->where('type', 'product')
            ->flatMap(fn (array $line) => [(int) $line['id'], ...ItemChoice::read($line)['flavors']])->unique();
        $comboIds = collect($lines)->where('type', 'combo')->pluck('id')->map(fn ($id) => (int) $id)->unique();

        return [
            'products' => Product::query()
                ->with([...ItemChoice::RELATIONS, 'addonGroups' => fn ($q) => $q->where('is_active', true), 'addonGroups.addons' => fn ($q) => $q->where('is_active', true)])
                ->whereKey($productIds)
                ->get()
                ->keyBy('id'),
            'combos' => Combo::query()->with(Combo::RELATIONS)->whereKey($comboIds)->get()->keyBy('id'),
        ];
    }

    /**
     * @param  array{products: Collection<int, Product>, combos: Collection<int, Combo>}  $menu
     * @param  ?CarbonImmutable  $at  confere o horário de venda dos itens neste momento; null = não confere
     */
    private function priceLine(array $menu, array $line, string $key, bool $online, ?CarbonImmutable $at = null): array
    {
        $quantity = (int) ($line['quantity'] ?? 0);

        if ($quantity < 1 || $quantity > self::MAX_QUANTITY) {
            $this->fail($key, 'Quantidade inválida.');
        }

        return match ($line['type'] ?? null) {
            'product' => $this->priceProduct($menu['products'], $line, $quantity, $key, $online, $at),
            'combo' => $this->priceCombo($menu['combos']->get((int) $line['id']), $line, $quantity, $key, $at),
            default => $this->fail($key, 'Item inválido.'),
        };
    }

    /** @param  Collection<int, Product>  $products  os da linha e os dos outros sabores, por id */
    private function priceProduct(Collection $products, array $line, int $quantity, string $key, bool $online, ?CarbonImmutable $at): array
    {
        $product = $products->get((int) $line['id']);

        if (! $product || ! $product->is_active || ($online && ! $product->category?->is_active)) {
            $this->fail($key, 'Um item do pedido não está mais no cardápio.');
        }

        if (! $product->is_available) {
            $this->fail($key, "{$product->name} está esgotado no momento.");
        }

        ['size_id' => $sizeId, 'flavors' => $flavors] = ItemChoice::read($line);

        try {
            $choice = ItemChoice::make($product, $sizeId, $flavors, $products, $at);
        } catch (InvalidChoice $e) {
            $this->fail($key, $e->getMessage());
        }

        foreach ($at ? $choice->flavors : [] as ['product' => $flavor]) {
            $this->assertInHours($flavor, $at, $key);
        }

        $selected = collect($line['addons'] ?? [])->map(fn ($id) => (int) $id);

        if ($selected->duplicates()->isNotEmpty()) {
            $this->fail($key, 'Adicional repetido.');
        }

        $addons = [];
        $addonsPrice = Money::zero();
        $matched = 0;

        foreach ($product->addonGroups as $group) {
            $chosen = $group->addons->whereIn('id', $selected->all());
            $matched += $chosen->count();

            if ($chosen->count() < $group->min_choices || $chosen->count() > $group->max_choices) {
                $this->fail($key, "{$product->name}: em \"{$group->name}\", {$this->ruleText($group->min_choices, $group->max_choices)}.");
            }

            foreach ($chosen as $addon) {
                $addons[] = [
                    'addon_id' => $addon->id,
                    'group_name' => $group->name,
                    'name' => $addon->name,
                    'unit_price_cents' => $addon->price_cents,
                ];
                $addonsPrice = $addonsPrice->add($addon->price_cents);
            }
        }

        // Adicional que não pertence a este produto (ou está inativo).
        if ($matched !== $selected->count()) {
            $this->fail($key, "{$product->name}: um dos adicionais escolhidos não está mais disponível.");
        }

        return [
            'product_id' => $product->id,
            'combo_id' => null,
            'name' => $choice->name(),
            'description' => null,
            'unit_price' => $choice->price,
            'addons_price' => $addonsPrice,
            'quantity' => $quantity,
            'total' => $choice->price->add($addonsPrice)->multiply($quantity),
            'notes' => $this->clean($line['notes'] ?? null, 255),
            'addons' => $addons,
            'combo_products' => [],
            'size' => $choice->size,
            'flavors' => $choice->soldFlavors(),
        ];
    }

    private function priceCombo(?Combo $combo, array $line, int $quantity, string $key, ?CarbonImmutable $at): array
    {
        if (! $combo || ! $combo->is_active || ! $combo->isAvailable()) {
            $this->fail($key, 'Um combo do pedido não está mais disponível.');
        }

        if ($at) {
            $this->assertInHours($combo, $at, $key);
        }

        return [
            'product_id' => null,
            'combo_id' => $combo->id,
            'name' => $combo->name,
            'description' => $combo->composition(),
            'unit_price' => $combo->price_cents,
            'addons_price' => Money::zero(),
            'quantity' => $quantity,
            'total' => $combo->price_cents->multiply($quantity),
            'notes' => $this->clean($line['notes'] ?? null, 255),
            'addons' => [],
            'combo_products' => $combo->soldProducts(),
            'size' => null,
            'flavors' => [],
        ];
    }

    private function assertInHours(Product|Combo $item, CarbonImmutable $at, string $key): void
    {
        if ($when = $item->offHours($at)) {
            $this->fail($key, "{$item->name}: só dá para pedir {$when}.");
        }
    }

    private function assertCoupon(Coupon $coupon, Money $subtotal, ?string $phone, Fulfillment $fulfillment): void
    {
        if ($problem = $this->coupons->problem($coupon, $subtotal, $phone, $fulfillment, requirePhone: true)) {
            $this->fail('coupon', $problem);
        }
    }

    private function discount(?Money $discount, Money $subtotal, bool $online, ?User $actor): Money
    {
        if (! $discount || $discount->isZero()) {
            return Money::zero();
        }

        if ($online || ! $actor?->hasPermission(Permission::OrdersDiscount)) {
            $this->fail('discount', 'Você não tem permissão para dar desconto.');
        }

        if ($discount->cents < 0 || $discount->greaterThan($subtotal)) {
            $this->fail('discount', 'O desconto não pode ser maior que o subtotal.');
        }

        return $discount;
    }

    /** @return array{0: PaymentMethod, 1: Money|null} */
    private function payment(string $code, ?Money $changeFor, Money $total): array
    {
        $method = PaymentMethod::active()->where('code', $code)->first()
            ?? $this->fail('payment_method', 'Escolha a forma de pagamento.');

        if (! $changeFor || $changeFor->isZero()) {
            return [$method, null];
        }

        if (! $method->accepts_change) {
            return [$method, null];
        }

        if ($total->greaterThan($changeFor)) {
            $this->fail('change_for', "O troco precisa ser para um valor de pelo menos {$total->format()}.");
        }

        return [$method, $changeFor];
    }

    private function rememberCustomer(array $customer, ?array $address): Customer
    {
        $model = Customer::withTrashed()->firstOrNew(['phone' => $customer['phone']]);
        $model->fill(['name' => $customer['name'] ?? $model->name ?? 'Cliente', 'last_order_at' => now()]);
        $model->deleted_at = null;
        $model->save();

        if ($address) {
            $saved = $model->addresses()
                ->whereRaw('lower(street) = lower(?)', [$address['street']])
                ->where('number', $address['number'])
                ->first();

            ($saved ?? $model->addresses()->make())->fill($address + ['last_used_at' => now()])->save();
        }

        return $model;
    }

    private function ruleText(int $min, int $max): string
    {
        return match (true) {
            $min === $max => "escolha {$max}",
            $min === 0 => "escolha até {$max}",
            default => "escolha de {$min} a {$max}",
        };
    }

    private function clean(?string $value, int $max): ?string
    {
        $value = trim((string) $value);

        return $value === '' ? null : mb_substr($value, 0, $max);
    }

    private function fail(string $key, string $message): never
    {
        throw ValidationException::withMessages([$key => $message]);
    }
}
