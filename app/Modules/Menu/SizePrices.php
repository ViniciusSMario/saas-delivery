<?php

namespace App\Modules\Menu;

use App\Modules\Menu\Models\CategorySize;
use App\Modules\Menu\Models\Product;
use App\Support\Money;

/**
 * Preços por tamanho de um produto. O products.price_cents acompanha o menor preço à venda: é o
 * "a partir de" das listas, e as telas que só conhecem um preço continuam certas.
 */
class SizePrices
{
    /**
     * Deixa o produto só com estes preços. Tamanho de outra categoria é ignorado (o produto mudou de lugar).
     *
     * @param  array<int, Money|null>  $prices  category_size_id => preço; null = não vende neste tamanho
     */
    public function sync(Product $product, array $prices): void
    {
        $prices = array_filter($prices, fn (?Money $price) => $price !== null);
        $allowed = CategorySize::where('category_id', $product->category_id)->whereKey(array_keys($prices))->pluck('id')->all();

        $product->sizes()->whereNotIn('category_size_id', $allowed)->delete();

        foreach ($allowed as $id) {
            $product->sizes()->updateOrCreate(['category_size_id' => $id], ['price_cents' => $prices[$id]]);
        }

        $this->refreshBasePrice($product);
    }

    /** @return array<int, Money> category_size_id => preço, como está gravado */
    public function current(Product $product): array
    {
        return $product->sizes()->get()->mapWithKeys(fn ($row) => [$row->category_size_id => $row->price_cents])->all();
    }

    /** "Broto R$ 29,90, Grande R$ 59,90" (auditoria e prévias). */
    public function describe(Product $product): string
    {
        return $product->isSized()
            ? $product->priceRows()->map(fn (array $row) => "{$row['size']} {$row['price']->format()}")->implode(', ')
            : 'preço único';
    }

    public function refreshBasePrice(Product $product): void
    {
        $product->unsetRelation('sizes')->load('sizes.size');

        if (! $product->isSized()) {
            return;
        }

        $onSale = $product->sizeOptions();
        $lowest = ($onSale->isNotEmpty() ? $onSale : $product->sizes)->min(fn ($row) => $row->price_cents->cents);

        if ($product->price_cents->cents !== $lowest) {
            $product->update(['price_cents' => Money::cents($lowest)]);
        }
    }
}
