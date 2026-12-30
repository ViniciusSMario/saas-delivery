<?php

namespace App\Modules\Reports;

use App\Modules\Cash\Models\CashSession;
use App\Modules\Cash\MovementType;
use App\Modules\Establishment\Models\Setting;
use App\Modules\Orders\Enums\OrderSource;
use App\Modules\Orders\Enums\OrderStatus;
use App\Modules\Orders\Models\Order;
use App\Modules\Orders\Models\PaymentMethod;
use App\Modules\Stock\Models\Recipe;
use App\Modules\Tables\CommandStatus;
use App\Modules\Tables\Models\Command;
use App\Support\Money;
use App\Support\Quantity;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Relatórios do estabelecimento, consultando o schema dele direto (sem agregados).
 *
 * "Venda" = pedido online/balcão não cancelado + conta de mesa fechada. Os lançamentos
 * de mesa não contam sozinhos: entram pelo total da comanda (com taxa e desconto).
 */
class SalesReport
{
    public readonly string $timezone;

    public function __construct()
    {
        $this->timezone = Setting::read('timezone', 'America/Sao_Paulo');
    }

    /** Início e fim de um dia (ou intervalo) no fuso do estabelecimento, em UTC para o banco. */
    public function range(string $from, string $to): array
    {
        return [
            CarbonImmutable::parse($from, $this->timezone)->startOfDay()->utc(),
            CarbonImmutable::parse($to, $this->timezone)->endOfDay()->utc(),
        ];
    }

    /** @return array{revenue: Money, count: int, average: Money, channels: array<string, array{count: int, total: Money}>, service_fee: Money, discounts: Money} */
    public function summary(CarbonImmutable $from, CarbonImmutable $to): array
    {
        $orders = $this->orders($from, $to)
            ->selectRaw('source, count(*) as n, coalesce(sum(total_cents), 0) as total, coalesce(sum(discount_cents), 0) as discounts')
            ->groupBy('source')
            ->get()
            ->keyBy(fn ($row) => $row->source->value);

        $commands = $this->commands($from, $to)
            ->selectRaw('count(*) as n, coalesce(sum(total_cents), 0) as total, coalesce(sum(service_fee_cents), 0) as fee, coalesce(sum(discount_cents), 0) as discounts')
            ->first();

        $channels = [
            'online' => ['label' => 'Cardápio online', 'count' => (int) ($orders['online']->n ?? 0), 'total' => Money::cents((int) ($orders['online']->total ?? 0))],
            'counter' => ['label' => 'Balcão / telefone', 'count' => (int) ($orders['counter']->n ?? 0), 'total' => Money::cents((int) ($orders['counter']->total ?? 0))],
            'table' => ['label' => 'Mesas', 'count' => (int) $commands->n, 'total' => Money::cents((int) $commands->total)],
        ];

        $revenue = array_reduce($channels, fn (Money $s, $c) => $s->add($c['total']), Money::zero());
        $count = array_sum(array_column($channels, 'count'));

        return [
            'revenue' => $revenue,
            'count' => $count,
            'average' => $count ? Money::cents(intdiv($revenue->cents, $count)) : Money::zero(),
            'channels' => $channels,
            'service_fee' => Money::cents((int) $commands->fee),
            'discounts' => Money::cents((int) $orders->sum('discounts') + (int) $commands->discounts),
        ];
    }

    /** Recebido por forma de pagamento (livro do caixa: vendas − estornos). */
    public function byPaymentMethod(CarbonImmutable $from, CarbonImmutable $to): Collection
    {
        $rows = DB::connection('tenant')->table('cash_movements')
            ->whereBetween('created_at', [$from, $to])
            ->whereIn('type', [MovementType::Sale->value, MovementType::Refund->value])
            ->selectRaw("payment_method_id, sum(case when type = 'sale' then amount_cents else -amount_cents end) as net")
            ->groupBy('payment_method_id')
            ->pluck('net', 'payment_method_id');

        return PaymentMethod::orderBy('position')->get()
            ->map(fn ($m) => ['method' => $m->name, 'total' => Money::cents((int) ($rows[$m->id] ?? 0))])
            ->filter(fn ($r) => ! $r['total']->isZero())
            ->values();
    }

    /** Vendas por dia. */
    public function daily(CarbonImmutable $from, CarbonImmutable $to): Collection
    {
        $day = fn (string $column) => "to_char(({$column} at time zone 'UTC') at time zone ?, 'YYYY-MM-DD')";

        $orders = $this->orders($from, $to)
            ->selectRaw($day('created_at').' as day, count(*) as n, sum(total_cents) as total', [$this->timezone])
            ->groupBy('day')->get()->keyBy('day');
        $commands = $this->commands($from, $to)
            ->selectRaw($day('closed_at').' as day, count(*) as n, sum(total_cents) as total', [$this->timezone])
            ->groupBy('day')->get()->keyBy('day');

        $days = collect();
        for ($d = $from->setTimezone($this->timezone)->startOfDay(); $d <= $to; $d = $d->addDay()) {
            $key = $d->toDateString();
            $n = (int) ($orders[$key]->n ?? 0) + (int) ($commands[$key]->n ?? 0);
            $total = (int) ($orders[$key]->total ?? 0) + (int) ($commands[$key]->total ?? 0);
            $days->push(['date' => $d, 'count' => $n, 'total' => Money::cents($total), 'average' => Money::cents($n ? intdiv($total, $n) : 0)]);
        }

        return $days;
    }

    /**
     * Produtos mais vendidos, com custo e margem pela ficha técnica atual. No combo, a dos produtos
     * que ele tinha em cada venda. Item dividido conta a fração em cada sabor: meia Calabresa soma 0,5
     * na linha da Calabresa e metade do valor.
     */
    public function topProducts(CarbonImmutable $from, CarbonImmutable $to, int $limit = 30): Collection
    {
        $sold = DB::connection('tenant')->table('order_items')
            ->join('orders', 'orders.id', '=', 'order_items.order_id')
            ->where('orders.status', '!=', OrderStatus::Cancelled->value)
            ->whereBetween('orders.created_at', [$from, $to]);

        $rows = (clone $sold)
            ->leftJoin('order_item_flavors as flavors', 'flavors.order_item_id', '=', 'order_items.id')
            ->selectRaw('coalesce(flavors.product_id, order_items.product_id) as product_id, order_items.combo_id')
            // Mesmo nome que o item inteiro deste sabor guarda (ItemChoice::name).
            ->selectRaw("coalesce(flavors.name || coalesce(' (' || order_items.size_name || ')', ''), order_items.name) as name")
            ->selectRaw('sum(order_items.quantity::numeric / coalesce(flavors.parts, 1)) as qty')
            ->selectRaw('round(sum(order_items.total_cents::numeric / coalesce(flavors.parts, 1))) as revenue')
            ->selectRaw('sum(order_items.quantity::numeric * order_items.stock_percent / (100 * coalesce(flavors.parts, 1))) as recipes')
            ->groupByRaw('1, 2, 3')
            ->orderByDesc('qty')
            ->orderBy('name')
            ->limit($limit)
            ->get();

        // Pedido de antes de o sistema guardar os produtos do combo: valem os do combo de hoje.
        $inCombos = (clone $sold)
            ->leftJoin('order_item_products', 'order_item_products.order_item_id', '=', 'order_items.id')
            ->leftJoin('combo_items', fn ($join) => $join->on('combo_items.combo_id', '=', 'order_items.combo_id')->whereNull('order_item_products.id'))
            ->leftJoin('category_sizes', 'category_sizes.id', '=', 'combo_items.category_size_id')
            ->whereIn('order_items.combo_id', $rows->pluck('combo_id')->filter()->unique())
            ->selectRaw('order_items.combo_id, order_items.name, coalesce(order_item_products.product_id, combo_items.product_id) as product_id')
            ->selectRaw('sum(coalesce(order_item_products.quantity, combo_items.quantity) * order_items.quantity * coalesce(order_item_products.stock_percent, category_sizes.stock_percent, 100) / 100.0) as recipes')
            ->groupByRaw('1, 2, 3')
            ->get()
            ->groupBy(fn ($part) => "{$part->combo_id}|{$part->name}");

        $productIds = $rows->pluck('product_id')->merge($inCombos->flatten(1)->pluck('product_id'))->filter()->unique();
        $recipes = Recipe::with(['items.stockItem.unit', 'items.unit'])->whereIn('product_id', $productIds)->get()->keyBy('product_id');

        // Ficha do produto, ou soma das fichas dos produtos do combo (todas precisam existir).
        $costOf = function ($row) use ($recipes, $inCombos): ?Money {
            $products = $row->product_id ? collect([$row]) : $inCombos->get("{$row->combo_id}|{$row->name}");

            return $products->every(fn ($part) => $recipes->has($part->product_id))
                ? $products->reduce(fn (Money $total, $part) => $total->add($this->costOf($recipes[$part->product_id], $part->recipes)), Money::zero())
                : null;
        };

        return $rows->map(function ($row) use ($costOf) {
            $cost = $costOf($row);
            $revenue = Money::cents((int) $row->revenue);

            return [
                'name' => $row->name.($row->combo_id ? ' (combo)' : ''),
                // Meia pizza conta 0,5: só vira fração quando precisa.
                'quantity' => fmod($quantity = round((float) $row->qty, 2), 1) ? $quantity : (int) $quantity,
                'revenue' => $revenue,
                'cost' => $cost,
                'margin' => $cost && $revenue->cents > 0 ? round(($revenue->cents - $cost->cents) / $revenue->cents * 100, 1) : null,
            ];
        });
    }

    /** Custo de tantas fichas (pode ser fração: meia pizza, tamanho que gasta 60%). */
    private function costOf(Recipe $recipe, string $times): Money
    {
        return Money::cents((int) Quantity::round(Quantity::mul((string) $recipe->cost()->cents, $times, 6)));
    }

    /** Pedidos por hora do dia (horário de pico). */
    public function hourly(CarbonImmutable $from, CarbonImmutable $to): array
    {
        $rows = Order::where('status', '!=', OrderStatus::Cancelled->value)
            ->whereBetween('created_at', [$from, $to])
            ->selectRaw("extract(hour from (created_at at time zone 'UTC') at time zone ?)::int as h, count(*) as n", [$this->timezone])
            ->groupBy('h')
            ->pluck('n', 'h');

        return collect(range(0, 23))->mapWithKeys(fn ($h) => [$h => (int) ($rows[$h] ?? 0)])->all();
    }

    /** Vendas (R$) por hora do dia: pedidos pela hora em que entraram, contas de mesa pela hora do fechamento. */
    public function hourlyRevenue(CarbonImmutable $from, CarbonImmutable $to): array
    {
        $hour = fn (string $column) => "extract(hour from ({$column} at time zone 'UTC') at time zone ?)::int";

        $orders = $this->orders($from, $to)->selectRaw($hour('created_at').' as h, sum(total_cents) as total', [$this->timezone])
            ->groupBy('h')->pluck('total', 'h');
        $commands = $this->commands($from, $to)->selectRaw($hour('closed_at').' as h, sum(total_cents) as total', [$this->timezone])
            ->groupBy('h')->pluck('total', 'h');

        return collect(range(0, 23))->mapWithKeys(fn ($h) => [$h => Money::cents((int) ($orders[$h] ?? 0) + (int) ($commands[$h] ?? 0))])->all();
    }

    /**
     * Pedidos por dia da semana e hora (mapa de calor). Dias: 0 = domingo … 6 = sábado.
     *
     * @return array<int, array<int, int>>
     */
    public function weekdayHours(CarbonImmutable $from, CarbonImmutable $to): array
    {
        $local = "((created_at at time zone 'UTC') at time zone ?)";

        $rows = Order::where('status', '!=', OrderStatus::Cancelled->value)
            ->whereBetween('created_at', [$from, $to])
            ->selectRaw("extract(dow from {$local})::int as d, extract(hour from {$local})::int as h, count(*) as n", [$this->timezone, $this->timezone])
            ->groupBy('d', 'h')
            ->get();

        $grid = array_fill(0, 7, array_fill(0, 24, 0));

        foreach ($rows as $row) {
            $grid[(int) $row->d][(int) $row->h] = (int) $row->n;
        }

        return $grid;
    }

    /** Cancelamentos com motivo e quem cancelou. */
    public function cancellations(CarbonImmutable $from, CarbonImmutable $to): Collection
    {
        return Order::where('status', OrderStatus::Cancelled->value)
            ->whereBetween('cancelled_at', [$from, $to])
            ->with(['history' => fn ($q) => $q->where('to_status', OrderStatus::Cancelled->value)->with('user')])
            ->orderByDesc('cancelled_at')
            ->get();
    }

    /** Descontos dados (pedidos e contas) e taxas de serviço retiradas, por quem. */
    public function discounts(CarbonImmutable $from, CarbonImmutable $to): Collection
    {
        $orders = $this->orders($from, $to)->where('discount_cents', '>', 0)->with('createdBy')->get()
            ->map(fn (Order $o) => ['when' => $o->created_at, 'what' => "Pedido #{$o->number}", 'amount' => $o->discount_cents, 'note' => $o->coupon_code ? "cupom {$o->coupon_code}" : null, 'by' => $o->createdBy?->name]);

        $commands = $this->commands($from, $to)
            ->where(fn ($q) => $q->where('discount_cents', '>', 0)->orWhere('service_fee_enabled', false))
            ->with(['diningTable'])->get()
            ->map(fn (Command $c) => [
                'when' => $c->closed_at,
                'what' => $c->displayName()." (#{$c->number})",
                'amount' => $c->discount_cents,
                'note' => $c->service_fee_enabled ? null : 'sem taxa de serviço',
                'by' => \App\Modules\Access\Models\User::find($c->closed_by)?->name,
            ]);

        return $orders->concat($commands)->sortByDesc('when')->values();
    }

    public function cashSessions(CarbonImmutable $from, CarbonImmutable $to): Collection
    {
        return CashSession::where('status', 'closed')->whereBetween('closed_at', [$from, $to])
            ->with(['register', 'operator'])->latest('closed_at')->get();
    }

    private function orders(CarbonImmutable $from, CarbonImmutable $to)
    {
        return Order::where('source', '!=', OrderSource::Table->value)
            ->where('status', '!=', OrderStatus::Cancelled->value)
            ->whereBetween('created_at', [$from, $to]);
    }

    private function commands(CarbonImmutable $from, CarbonImmutable $to)
    {
        return Command::where('status', CommandStatus::Closed->value)->whereBetween('closed_at', [$from, $to]);
    }
}
