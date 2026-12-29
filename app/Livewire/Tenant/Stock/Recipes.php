<?php

namespace App\Livewire\Tenant\Stock;

use App\Modules\Menu\Models\AddonGroup;
use App\Modules\Menu\Models\Product;
use App\Modules\Stock\Models\Recipe;
use App\Support\Money;
use Livewire\Attributes\Title;
use Livewire\Component;

/** Visão geral das fichas técnicas: custo, preço e margem de cada produto (CMV). */
#[Title('Fichas técnicas')]
class Recipes extends Component
{
    public function render()
    {
        $recipes = Recipe::with(['items.stockItem.unit', 'items.unit'])->get();
        $byProduct = $recipes->whereNotNull('product_id')->keyBy('product_id');
        $byAddon = $recipes->whereNotNull('addon_id')->keyBy('addon_id');

        $products = Product::with(['category', 'sizes.size'])->orderBy('name')->get()->map(function (Product $product) use ($byProduct) {
            $recipe = $byProduct->get($product->id);
            $full = $recipe?->cost();
            // Uma linha por tamanho: cada um tem o próprio preço e gasta uma parte da ficha.
            $prices = $product->priceRows()->map(function (array $row) use ($full) {
                $cost = $full ? Money::cents(intdiv($full->cents * $row['stock_percent'] + 50, 100)) : null;
                $price = $row['price']->cents;

                return $row + ['cost' => $cost, 'margin' => $cost && $price > 0 ? round(($price - $cost->cents) / $price * 100, 1) : null];
            });

            return compact('product', 'recipe', 'prices');
        });

        return view('livewire.tenant.stock.recipes', [
            'products' => $products,
            'withRecipe' => $products->whereNotNull('recipe')->count(),
            'groups' => AddonGroup::with('addons')->orderBy('name')->get(),
            'addonCosts' => $byAddon->map(fn (Recipe $r) => $r->cost()),
            'zero' => Money::zero(),
        ]);
    }
}
