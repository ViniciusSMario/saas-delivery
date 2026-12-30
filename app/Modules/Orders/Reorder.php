<?php

namespace App\Modules\Orders;

use App\Modules\Menu\InvalidChoice;
use App\Modules\Menu\ItemChoice;
use App\Modules\Menu\MenuHours;
use App\Modules\Menu\Models\Combo;
use App\Modules\Menu\Models\Product;
use App\Modules\Orders\Models\Order;
use App\Modules\Orders\Models\OrderItem;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/**
 * "Pedir de novo": monta o carrinho com os itens de um pedido antigo, conferidos contra o
 * cardápio de hoje (preço atual; item fora do cardápio ou do horário, esgotado ou com opção que mudou fica
 * de fora e é avisado). O pedido em si continua sendo conferido em PlaceOrder.
 */
class Reorder
{
    /**
     * @return array{lines: list<array{type: string, id: int, size_id: int|null, flavors: list<int>, name: string, unit: int, addons: list<array{id: int, name: string, price: int}>, quantity: int, notes: string}>, skipped: list<string>}
     */
    public function linesFor(Order $order): array
    {
        $order->loadMissing(['items.addons', 'items.flavors']);

        $products = Product::active()
            ->with([...ItemChoice::RELATIONS, 'addonGroups' => fn ($q) => $q->where('is_active', true), 'addonGroups.addons' => fn ($q) => $q->where('is_active', true)])
            ->whereKey($order->items->pluck('product_id')->merge($order->items->flatMap->flavors->pluck('product_id'))->filter()->unique())
            ->get()
            ->keyBy('id');
        $combos = Combo::where('is_active', true)->with(Combo::RELATIONS)->whereKey($order->items->pluck('combo_id')->filter())->get()->keyBy('id');

        // Com pedido agendado, o item fora do horário entra: o cliente marca a hora na sacola.
        $now = OrderSchedule::enabled() ? null : MenuHours::now();
        $lines = [];
        $skipped = [];

        foreach ($order->items as $item) {
            $line = $item->combo_id ? $this->comboLine($item, $combos->get($item->combo_id), $now) : $this->productLine($item, $products, $now);

            if ($line) {
                $lines[] = $line;
            } else {
                $skipped[] = $item->name;
            }
        }

        return ['lines' => $lines, 'skipped' => array_values(array_unique($skipped))];
    }

    private function comboLine(OrderItem $item, ?Combo $combo, ?CarbonImmutable $now): ?array
    {
        if (! $combo || ! $combo->isAvailable() || ($now && $combo->offHours($now))) {
            return null;
        }

        return [
            'type' => 'combo', 'id' => $combo->id, 'size_id' => null, 'flavors' => [], 'name' => $combo->name, 'unit' => $combo->price_cents->cents,
            'addons' => [], 'quantity' => (int) $item->quantity, 'notes' => '',
        ];
    }

    /** @param  Collection<int, Product>  $products  por id */
    private function productLine(OrderItem $item, Collection $products, ?CarbonImmutable $now): ?array
    {
        $product = $products->get($item->product_id);

        // Tamanho que foi excluído: não dá para saber qual seria o de hoje.
        if (! $product || ! $product->is_available || ($item->size_name && ! $item->category_size_id)) {
            return null;
        }

        try {
            $choice = ItemChoice::make($product, $item->category_size_id, $item->flavors->skip(1)->pluck('product_id')->all(), $products);
        } catch (InvalidChoice) {
            return null;
        }

        // Prato do almoço à noite: fica de fora agora, como o que esgotou.
        if ($now && collect($choice->flavors)->contains(fn (array $flavor) => $flavor['product']->offHours($now) !== null)) {
            return null;
        }

        $available = $product->addonGroups->flatMap->addons->keyBy('id');
        $chosen = $item->addons->pluck('addon_id');

        // Adicional que saiu do cardápio (ou do produto): o cliente precisa escolher de novo.
        if ($chosen->contains(fn ($id) => ! $id || ! $available->has($id))) {
            return null;
        }

        foreach ($product->addonGroups as $group) {
            $count = $chosen->filter(fn ($id) => $group->addons->contains('id', $id))->count();

            if ($count < $group->min_choices || $count > $group->max_choices) {
                return null;
            }
        }

        return [
            'type' => 'product', 'id' => $product->id, 'size_id' => $choice->size?->id, 'flavors' => $choice->otherIds(),
            'name' => $choice->name(), 'unit' => $choice->price->cents,
            'addons' => $chosen->map(fn ($id) => ['id' => (int) $id, 'name' => $available[$id]->name, 'price' => $available[$id]->price_cents->cents])->values()->all(),
            'quantity' => (int) $item->quantity,
            'notes' => (string) $item->notes,
        ];
    }
}
