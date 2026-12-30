<?php

namespace App\Modules\Menu;

use App\Modules\Menu\Models\CategorySize;
use App\Modules\Menu\Models\Product;
use App\Support\Money;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/**
 * Um produto como foi escolhido: tamanho e sabores, já conferidos contra o cardápio de agora,
 * com o nome e o preço que valem. Cardápio online, PDV, mesa e "pedir de novo" passam por aqui.
 *
 * Cada sabor é um produto da mesma categoria, e as partes são sempre iguais. O item pertence ao
 * primeiro sabor: os adicionais são os dele.
 */
final class ItemChoice
{
    public const MAX_FLAVORS = 4;

    /** Relações que o cálculo usa (evita uma consulta por produto). */
    public const RELATIONS = ['category.sizes', 'sizes.size'];

    /** @param  list<array{product: Product, price: Money}>  $flavors  o primeiro é o produto do item */
    private function __construct(
        public readonly Product $product,
        public readonly ?CategorySize $size,
        public readonly array $flavors,
        public readonly Money $price,
    ) {
    }

    /**
     * @param  list<int>  $otherIds  sabores além do próprio produto
     * @param  Collection<int, Product>  $products  onde achar os outros sabores, por id
     * @param  ?CarbonImmutable  $at  quando vale o preço (promoção com horário); null = agora
     *
     * @throws InvalidChoice
     */
    public static function make(Product $product, ?int $sizeId, array $otherIds, Collection $products, ?CarbonImmutable $at = null): self
    {
        $size = self::size($product, $sizeId);
        $max = $product->maxFlavors($size);

        if (count($otherIds) + 1 > $max) {
            throw new InvalidChoice($max === 1
                ? "{$product->name}".($size ? " ({$size->name})" : '').' não pode ser dividido em sabores.'
                : "{$product->name}: escolha até {$max} sabores.");
        }

        $flavors = [['product' => $product, 'price' => self::priceOf($product, $size, $at)]];

        foreach ($otherIds as $id) {
            $other = $products->get($id);

            if (! $other || ! $other->is_active || $other->category_id !== $product->category_id) {
                throw new InvalidChoice("{$product->name}: um dos sabores escolhidos não está mais no cardápio.");
            }

            if (collect($flavors)->contains(fn (array $flavor) => $flavor['product']->is($other))) {
                throw new InvalidChoice("{$other->name} foi escolhido duas vezes.");
            }

            if (! $other->is_available) {
                throw new InvalidChoice("{$other->name} está esgotado no momento.");
            }

            $price = self::priceOf($other, $size, $at)
                ?? throw new InvalidChoice("{$other->name} não é vendido ".($size ? "no tamanho {$size->name}." : 'junto com este item.'));
            $flavors[] = ['product' => $other, 'price' => $price];
        }

        return new self($product, $size, $flavors, Money::cents(
            $product->category->flavor_price_rule->price(array_map(fn (array $flavor) => $flavor['price']->cents, $flavors)),
        ));
    }

    /** "Calabresa", "Calabresa (Grande)" ou "1/2 Calabresa + 1/2 Portuguesa (Grande)". */
    public function name(): string
    {
        $parts = count($this->flavors);
        $names = array_map(fn (array $flavor) => ($parts > 1 ? "1/{$parts} " : '').$flavor['product']->name, $this->flavors);

        return implode(' + ', $names).($this->size ? " ({$this->size->name})" : '');
    }

    /** @return list<int> sabores além do próprio produto */
    public function otherIds(): array
    {
        return array_map(fn (array $flavor) => $flavor['product']->id, array_slice($this->flavors, 1));
    }

    /**
     * Para guardar no pedido. Vazio em item de um sabor só.
     *
     * @return list<array{product_id: int, name: string, parts: int, price_cents: Money}>
     */
    public function soldFlavors(): array
    {
        $parts = count($this->flavors);

        return $parts === 1 ? [] : array_map(fn (array $flavor) => [
            'product_id' => $flavor['product']->id,
            'name' => $flavor['product']->name,
            'parts' => $parts,
            'price_cents' => $flavor['price'],
        ], $this->flavors);
    }

    /**
     * Tamanho e outros sabores de uma linha do carrinho (vem do navegador: qualquer coisa pode chegar).
     *
     * @return array{size_id: int|null, flavors: list<int>}
     */
    public static function read(array $line): array
    {
        $size = $line['size_id'] ?? null;
        $flavors = is_array($line['flavors'] ?? null) ? $line['flavors'] : [];

        return [
            'size_id' => is_numeric($size) && (int) $size > 0 ? (int) $size : null,
            // Um a mais que o limite já basta para recusar.
            'flavors' => array_map('intval', array_values(array_filter(array_slice($flavors, 0, self::MAX_FLAVORS), 'is_numeric'))),
        ];
    }

    private static function size(Product $product, ?int $sizeId): ?CategorySize
    {
        if ($product->isSized()) {
            if (! $sizeId) {
                throw new InvalidChoice("{$product->name}: escolha o tamanho.");
            }

            return $product->sizeOptions()->firstWhere('category_size_id', $sizeId)?->size
                ?? throw new InvalidChoice("{$product->name}: o tamanho escolhido não está mais disponível.");
        }

        return $sizeId ? throw new InvalidChoice("{$product->name}: o tamanho escolhido não está mais disponível.") : null;
    }

    /** Preço do item inteiro neste sabor, já com a promoção que estiver valendo; null se ele não é vendido assim. */
    private static function priceOf(Product $product, ?CategorySize $size, ?CarbonImmutable $at): ?Money
    {
        if (! $size) {
            return $product->isSized() ? null : $product->priceNow(moment: $at);
        }

        $regular = $product->sizes->firstWhere('category_size_id', $size->id)?->price_cents;

        return $regular ? $product->priceNow($regular, $at) : null;
    }
}
