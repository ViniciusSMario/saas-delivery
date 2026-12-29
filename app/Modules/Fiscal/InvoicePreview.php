<?php

namespace App\Modules\Fiscal;

use App\Modules\Cash\Models\CashMovement;
use App\Modules\Cash\MovementType;
use App\Modules\Delivery\DeliveryCity;
use App\Modules\Establishment\Models\Establishment;
use App\Modules\Fiscal\Models\FiscalProfile;
use App\Modules\Fiscal\Models\FiscalSettings;
use App\Modules\Menu\Models\Addon;
use App\Modules\Menu\Models\Product;
use App\Modules\Orders\Enums\Fulfillment;
use App\Modules\Orders\Enums\OrderStatus;
use App\Modules\Orders\Models\Order;
use App\Modules\Orders\Models\OrderItem;
use App\Modules\Orders\Models\OrderItemProduct;
use App\Modules\Orders\Models\OrderPayment;
use App\Modules\Tables\Models\Command;
use App\Support\Money;
use Illuminate\Database\Eloquent\Collection as Orders;
use Illuminate\Support\Collection;

/**
 * Monta a NFC-e de uma venda para conferência. Só lê: não grava nem envia nada.
 *
 * O combo é dividido entre os produtos que tinha na venda, na proporção do preço avulso deles. A taxa de
 * entrega vai no frete, dividida entre os itens, e a taxa de serviço em linha própria com CFOP
 * 5949 (SEFAZ-SP, Respostas à Consulta 31987/2025 e 33566/2026; outros estados podem mudar).
 */
class InvoicePreview
{
    /** Acima deste valor a nota só sai com o cliente identificado. */
    private const IDENTIFY_ABOVE = 10_000_00;

    /** Parte da conta que a taxa de serviço pode ter sem pagar ICMS, em %. */
    private const FEE_LIMIT = 10;

    private const ADDRESS = [
        'street' => 'rua', 'number' => 'número', 'district' => 'bairro', 'city' => 'cidade', 'state' => 'UF', 'city_code' => 'código do município',
    ];

    public function __construct(private readonly FiscalChecklist $checklist) {}

    public function forOrder(Order $order): InvoiceDraft
    {
        $draft = new InvoiceDraft($order->customer_cpf, $order->customer_name, $order->fulfillment === Fulfillment::Delivery);

        if ($order->status === OrderStatus::Cancelled) {
            $draft->problem('O pedido foi cancelado e não gera nota.');
        }

        $this->items($draft, new Orders([$order]));
        $this->apportion($draft, $order->discount_cents, $order->delivery_fee_cents);
        $this->payments($draft, $order->payments()->with('method')->get(), $order->total_cents);

        if ($draft->isDelivery) {
            $this->delivery($draft, $order);
        } elseif ($order->fulfillment === Fulfillment::Pickup) {
            $draft->notice('Pedido para retirar no balcão: a prévia trata como venda presencial.');
        }

        return $this->check($draft);
    }

    public function forCommand(Command $command): InvoiceDraft
    {
        $draft = new InvoiceDraft($command->customer_cpf, null, false);
        $orders = $command->orders()->where('status', '!=', OrderStatus::Cancelled->value)->get();
        $discount = $orders->reduce(fn (Money $sum, Order $order) => $sum->add($order->discount_cents), $command->discount_cents);

        $this->items($draft, $orders);
        $this->serviceFee($draft, $command->service_fee_cents);
        $this->apportion($draft, $discount, Money::zero());
        $this->payments($draft, $command->payments()->where('type', MovementType::Sale->value)->with('method')->get(), $command->total_cents);

        return $this->check($draft);
    }

    /** @param  Orders<int, Order>  $orders */
    private function items(InvoiceDraft $draft, Orders $orders): void
    {
        $items = $orders->load([
            'items.addons',
            'items.product.fiscalProfile', 'items.product.category.fiscalProfile',
            'items.comboProducts.product.fiscalProfile', 'items.comboProducts.product.category.fiscalProfile',
            'items.combo.items.product.fiscalProfile', 'items.combo.items.product.category.fiscalProfile',
        ])->flatMap->items;

        // Adicional que é outro produto (o grupo dele tem um grupo fiscal próprio) vira uma linha da nota.
        $addonProfiles = Addon::with('group.fiscalProfile')
            ->whereKey($items->flatMap->addons->pluck('addon_id')->filter()->unique())
            ->get()
            ->mapWithKeys(fn (Addon $addon) => [$addon->id => $addon->group->fiscalProfile])
            ->filter();

        $lines = [];
        $free = [];

        foreach ($items as $item) {
            foreach ($item->combo_id ? $this->comboLines($item) : $this->productLines($item, $addonProfiles) as $line) {
                if ($line->gross->isZero()) {
                    $free[] = $line->name;
                } elseif (isset($lines[$line->key()])) {
                    $lines[$line->key()]->merge($line);
                } else {
                    $lines[$line->key()] = $line;
                }
            }
        }

        $draft->lines = array_values($lines);

        if ($free !== []) {
            $draft->notice('Sem valor, ficou fora da nota. Se é parte de um combo, o produto precisa ter preço no cardápio na hora da venda; se é brinde, o contador diz como lançar:', array_unique($free));
        }

        $unknown = $items->filter(fn (OrderItem $item) => $item->combo_id && $item->comboProducts->isEmpty());

        if ($unknown->isNotEmpty()) {
            $draft->notice('Venda de antes de o sistema guardar os produtos do combo. A divisão usa os produtos e os preços de hoje:', $unknown->pluck('name')->unique());
        }
    }

    /**
     * @param  Collection<int, FiscalProfile>  $addonProfiles
     * @return list<InvoiceLine>
     */
    private function productLines(OrderItem $item, Collection $addonProfiles): array
    {
        [$separate, $included] = $item->addons->partition(fn ($addon) => ! $addon->unit_price_cents->isZero() && $addonProfiles->has($addon->addon_id));
        $price = $separate->reduce(fn (Money $sum, $addon) => $sum->subtract($addon->unit_price_cents), $item->unit_price_cents->add($item->addons_cents));

        $lines = $separate->map(fn ($addon) => new InvoiceLine(
            "A{$addon->addon_id}", $addon->name, $item->quantity, $addon->unit_price_cents->multiply($item->quantity), $addonProfiles[$addon->addon_id],
        ));

        // Produto sem preço próprio (ex.: monte o seu): o valor está todo nos adicionais.
        if ($lines->isEmpty() || ! $price->isZero()) {
            $lines->prepend(new InvoiceLine(
                $this->code($item->product), $item->name, $item->quantity, $price->multiply($item->quantity),
                $item->product->effectiveFiscalProfile(), $included->pluck('name')->all(),
            ));
        }

        return $lines->values()->all();
    }

    /** @return list<InvoiceLine> */
    private function comboLines(OrderItem $item): array
    {
        $parts = $item->productsInCombo();

        if ($parts->isEmpty()) {
            return [new InvoiceLine("C{$item->combo_id}", $item->name, $item->quantity, $item->total_cents, null)];
        }

        $values = $item->total_cents->split($parts->map(fn (OrderItemProduct $part) => $part->unit_price_cents->cents * $part->quantity)->all());

        return $parts->map(fn (OrderItemProduct $part, int $i) => new InvoiceLine(
            $this->code($part->product), $part->name, $part->quantity * $item->quantity, $values[$i],
            $part->product->effectiveFiscalProfile(), combo: $item->name,
        ))->all();
    }

    private function code(Product $product): string
    {
        return $product->code ?: (string) $product->id;
    }

    private function serviceFee(InvoiceDraft $draft, Money $fee): void
    {
        if ($fee->isZero()) {
            return;
        }

        $limit = intdiv($draft->gross()->cents * self::FEE_LIMIT, 100);
        $draft->notice('A taxa de serviço vai em linha própria, com CFOP 5949, como orienta a SEFAZ de São Paulo. Os códigos mudam conforme o estado e o regime.'
            // Um centavo de folga: a taxa da conta é arredondada.
            .($fee->cents > $limit + 1 ? ' Ela passou de '.self::FEE_LIMIT.'% da conta, o limite para ficar fora do ICMS.' : ''));

        $draft->lines[] = new InvoiceLine('SERVICO', 'Taxa de serviço', 1, $fee, new FiscalProfile([
            'name' => 'Taxa de serviço', 'ncm' => '99', 'cfop' => '5949',
            'icms_code' => FiscalSettings::current()->tax_regime?->usesCsosn() ? '900' : '40',
        ]), isServiceFee: true);
    }

    /** Desconto e frete vão por item. O desconto sai dos produtos; só o que passar deles sai da taxa de serviço. */
    private function apportion(InvoiceDraft $draft, Money $discount, Money $freight): void
    {
        [$fees, $goods] = collect($draft->lines)->partition(fn (InvoiceLine $line) => $line->isServiceFee);

        if ($goods->isEmpty()) {
            $draft->problem('A venda não tem nenhum item com valor.');

            return;
        }

        $weights = $goods->map(fn (InvoiceLine $line) => $line->gross->cents)->all();
        $onGoods = Money::cents(min($discount->cents, array_sum($weights)));
        $discounts = $onGoods->split($weights);
        $freights = $freight->split($weights);

        foreach ($goods as $i => $line) {
            $line->discount = $discounts[$i];
            $line->freight = $freights[$i];
        }

        if ($fee = $fees->first()) {
            $fee->discount = $discount->subtract($onGoods);
        }
    }

    /** @param  Collection<int, OrderPayment|CashMovement>  $payments */
    private function payments(InvoiceDraft $draft, Collection $payments, Money $total): void
    {
        foreach ($payments as $payment) {
            [$code, $label] = FiscalCodes::PAYMENTS[$payment->method->code] ?? ['99', $payment->method->name];
            $draft->payments[] = ['code' => $code, 'label' => $label, 'amount' => $payment->amount_cents];
        }

        $paid = $payments->reduce(fn (Money $sum, $payment) => $sum->add($payment->amount_cents), Money::zero());

        if ($paid->cents !== $total->cents || $draft->total()->cents !== $total->cents) {
            $draft->problem("Os valores não fecham: a venda deu {$total->format()}, os pagamentos somam {$paid->format()} e a nota, {$draft->total()->format()}.");
        }

        if ($total->isZero()) {
            $draft->payments = [['code' => '90', 'label' => 'Sem pagamento', 'amount' => $total]];
            $draft->notice('A venda saiu por R$ 0,00. O contador diz se ela precisa de nota.');
        }

        if (array_intersect(array_column($draft->payments, 'code'), ['03', '04'])) {
            $draft->notice('Pagamento com cartão: a nota também pede a bandeira, que o sistema ainda não guarda.');
        }
    }

    private function delivery(InvoiceDraft $draft, Order $order): void
    {
        $draft->address = [
            'street' => $order->address_street, 'number' => $order->address_number, 'complement' => $order->address_complement,
            'district' => $order->address_district, 'zip_code' => $order->address_zip_code,
        ] + DeliveryCity::complete($order->address_city, $order->address_state, $order->address_city_code);

        if (blank($draft->cpf)) {
            $draft->problem('Falta o CPF do cliente: a nota de entrega precisa dele.', CheckoutCpf::current() === CheckoutCpf::Delivery ? null : 'checkout');
        }

        $missing = array_filter(self::ADDRESS, fn (string $field) => blank($draft->address[$field]), ARRAY_FILTER_USE_KEY);

        if ($missing !== []) {
            $draft->problem('Falta no endereço de entrega: '.implode(', ', $missing).'.');
        }

        $home = DeliveryCity::validState(Establishment::current()->state);
        $state = $draft->address['state'];

        if ($home && $state && $state !== $home) {
            $draft->problem("A entrega é em outro estado ({$state}), e a NFC-e só vale para venda dentro de {$home}. O contador diz qual nota usar.");
        }

        $draft->notice('Entrega: a prévia considera que o entregador é do restaurante. Se for de outra empresa, os dados do transporte mudam.');
    }

    /** O que vale para toda venda: identificação, tributação dos itens e dados da empresa. */
    private function check(InvoiceDraft $draft): InvoiceDraft
    {
        if (! $draft->isDelivery && blank($draft->cpf) && $draft->total()->cents > self::IDENTIFY_ABOVE) {
            $draft->problem('Venda acima de '.Money::cents(self::IDENTIFY_ABOVE)->format().' precisa do CPF do cliente.');
        }

        $goods = collect($draft->lines)->reject->isServiceFee;
        $without = $goods->whereNull('profile')->pluck('name')->unique();

        if ($without->isNotEmpty()) {
            $draft->problem('Sem grupo fiscal, que traz o NCM e os impostos:', 'menu', $without);
        }

        if ($regime = FiscalSettings::current()->tax_regime) {
            $wrong = $goods->pluck('profile')->filter()->unique('id')
                ->flatMap(fn (FiscalProfile $profile) => array_map(fn (string $issue) => "{$profile->name}: {$issue}", $profile->issues($regime)));

            if ($wrong->isNotEmpty()) {
                $draft->problem('Grupos fiscais para corrigir:', 'profiles', $wrong);
            }
        }

        foreach ($this->checklist->establishment() as $item) {
            if ($item['status'] === FiscalChecklist::PENDING) {
                $draft->problem("{$item['title']}: {$item['message']}", $item['fix']);
            }
        }

        return $draft;
    }
}
