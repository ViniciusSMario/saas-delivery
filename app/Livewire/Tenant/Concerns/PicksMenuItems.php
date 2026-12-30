<?php

namespace App\Livewire\Tenant\Concerns;

use App\Modules\Menu\InvalidChoice;
use App\Modules\Menu\ItemChoice;
use App\Modules\Menu\Models\Category;
use App\Modules\Menu\Models\CategorySize;
use App\Modules\Menu\Models\Combo;
use App\Modules\Menu\Models\Product;
use App\Support\Money;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * Escolha de produtos (com tamanho e sabores), combos e adicionais em tela de atendimento (balcão, comanda).
 * Os preços aqui são só para exibir; o servidor recalcula tudo em PlaceOrder.
 */
trait PicksMenuItems
{
    public string $search = '';

    public ?int $categoryId = null;

    /** @var list<array{key: string, type: string, id: int, name: string, unit: int, addons: list<array{id: int, name: string, price: int}>, quantity: int, notes: string, size_id: int|null, flavors: list<int>}> */
    public array $cart = [];

    public ?int $pickingId = null;

    /** @var array<int, list<int>> groupId => addonIds */
    public array $picked = [];

    public ?int $pickSizeId = null;

    /** @var list<int> sabores além do produto escolhido */
    public array $pickFlavors = [];

    public int $pickQuantity = 1;

    public string $pickNotes = '';

    public function addProduct(int $id): void
    {
        $product = $this->sellable()->findOrFail($id);

        $sizes = $product->sizeOptions();
        $onlySize = $sizes->count() === 1 ? $sizes[0]->size : null;

        if ($sizes->count() > 1 || $product->maxFlavors($onlySize) > 1 || $product->addonGroups->contains(fn ($g) => $g->addons->isNotEmpty())) {
            $this->pickingId = $product->id;
            $this->picked = [];
            $this->pickSizeId = $onlySize?->id;
            $this->pickFlavors = [];
            $this->pickQuantity = 1;
            $this->pickNotes = '';
            $this->resetErrorBag('picked');

            return;
        }

        $this->pushProduct(ItemChoice::make($product, $onlySize?->id, [], collect()), [], 1, '');
    }

    /** Enter na busca: adiciona o primeiro resultado (código exato tem prioridade). */
    public function addFirstResult(): void
    {
        $term = trim($this->search);

        if ($term === '') {
            return;
        }

        $product = $this->sellable()->whereRaw('lower(code) = lower(?)', [$term])->first()
            ?? $this->sellable()->search($term)->orderBy('name')->first();

        if ($product) {
            $this->addProduct($product->id);
            $this->search = '';
        }
    }

    public function addCombo(int $id): void
    {
        $combo = Combo::where('is_active', true)->findOrFail($id);
        $this->pushLine(['type' => 'combo', 'id' => $combo->id, 'name' => $combo->name, 'unit' => $combo->price_cents->cents, 'addons' => [], 'notes' => '', 'size_id' => null, 'flavors' => []], 1);
    }

    public function pickSize(int $sizeId): void
    {
        $product = $this->picking();
        $size = $product?->sizeOptions()->firstWhere('category_size_id', $sizeId)?->size;

        if (! $size) {
            return;
        }

        $this->pickSizeId = $size->id;
        // O sabor que não existe neste tamanho sai, e o que passa do limite também.
        $this->pickFlavors = array_slice(
            array_values(array_intersect($this->pickFlavors, $this->flavorOptions($product, $size)->modelKeys())),
            0,
            $product->maxFlavors($size) - 1,
        );
        $this->resetErrorBag('picked');
    }

    public function toggleFlavor(int $productId): void
    {
        $product = $this->picking();
        $size = $this->pickedSize($product);

        if (in_array($productId, $this->pickFlavors, true)) {
            $this->pickFlavors = array_values(array_diff($this->pickFlavors, [$productId]));
        } elseif ($product && count($this->pickFlavors) + 1 < $product->maxFlavors($size) && $this->flavorOptions($product, $size)->contains($productId)) {
            $this->pickFlavors[] = $productId;
        } elseif ($product && $product->maxFlavors($size) === 2 && $this->flavorOptions($product, $size)->contains($productId)) {
            // Meio a meio: tocar em outro sabor troca a segunda metade.
            $this->pickFlavors = [$productId];
        }
    }

    public function togglePick(int $groupId, int $addonId): void
    {
        $group = $this->picking()?->addonGroups->firstWhere('id', $groupId);

        if (! $group) {
            return;
        }

        $current = $this->picked[$groupId] ?? [];

        if ($group->max_choices === 1) {
            $current = in_array($addonId, $current, true) && $group->min_choices === 0 ? [] : [$addonId];
        } elseif (in_array($addonId, $current, true)) {
            $current = array_values(array_diff($current, [$addonId]));
        } elseif (count($current) < $group->max_choices) {
            $current[] = $addonId;
        }

        $this->picked[$groupId] = $current;
    }

    public function confirmPick(): void
    {
        $product = $this->picking() ?? abort(404);

        try {
            $choice = $this->choice($product);
        } catch (InvalidChoice $e) {
            $this->addError('picked', $e->getMessage());

            return;
        }

        $addons = [];

        foreach ($product->addonGroups as $group) {
            $chosen = $group->addons->whereIn('id', $this->picked[$group->id] ?? []);

            if ($chosen->count() < $group->min_choices) {
                $this->addError('picked', "Escolha em \"{$group->name}\" ({$group->rule()}).");

                return;
            }

            foreach ($chosen as $addon) {
                $addons[] = ['id' => $addon->id, 'name' => $addon->name, 'price' => $addon->price_cents->cents];
            }
        }

        $this->pushProduct($choice, $addons, max(1, min(99, $this->pickQuantity)), trim($this->pickNotes));
        $this->pickingId = null;
    }

    public function setQuantity(string $key, int $quantity): void
    {
        foreach ($this->cart as $i => $line) {
            if ($line['key'] === $key) {
                if ($quantity <= 0) {
                    unset($this->cart[$i]);
                } else {
                    $this->cart[$i]['quantity'] = min(99, $quantity);
                }
            }
        }

        $this->cart = array_values($this->cart);
    }

    /** Linhas no formato de PlaceOrder. */
    protected function cartLines(): array
    {
        return array_map(fn (array $line) => [
            'type' => $line['type'],
            'id' => $line['id'],
            'quantity' => $line['quantity'],
            'addons' => array_column($line['addons'], 'id'),
            'notes' => $line['notes'] ?: null,
            // Rascunho guardado antes dos tamanhos não tem as chaves.
            'size_id' => $line['size_id'] ?? null,
            'flavors' => $line['flavors'] ?? [],
        ], $this->cart);
    }

    protected function cartSubtotal(): Money
    {
        return Money::cents(array_reduce(
            $this->cart,
            fn (int $sum, array $l) => $sum + ($l['unit'] + array_sum(array_column($l['addons'], 'price'))) * $l['quantity'],
            0,
        ));
    }

    /** Dados para as partials de produtos e do seletor de adicionais. */
    protected function pickerData(): array
    {
        return [
            'categories' => Category::active()->ordered()->get(),
            'products' => $this->sellable()
                ->when($this->categoryId, fn ($q) => $q->where('category_id', $this->categoryId))
                ->search($this->search)
                ->orderBy('name')
                ->limit(60)
                ->get(),
            'combos' => trim($this->search) === '' && ! $this->categoryId
                ? Combo::where('is_active', true)->with(Combo::RELATIONS)->orderBy('position')->get()->filter->isAvailable()
                : collect(),
            'picking' => $picking = $this->picking(),
            'pickingFlavors' => $picking && $picking->maxFlavors($this->pickedSize($picking)) > 1
                ? $this->flavorOptions($picking, $this->pickedSize($picking))
                : collect(),
            'pickingPrice' => $picking ? $this->pickingPrice($picking) : null,
        ];
    }

    private function pushProduct(ItemChoice $choice, array $addons, int $quantity, string $notes): void
    {
        $this->pushLine([
            'type' => 'product', 'id' => $choice->product->id, 'name' => $choice->name(), 'unit' => $choice->price->cents,
            'addons' => $addons, 'notes' => $notes, 'size_id' => $choice->size?->id, 'flavors' => $choice->otherIds(),
        ], $quantity);
    }

    /** Soma na linha igual (mesmo item, tamanho, sabores, adicionais e observação) ou cria uma. */
    private function pushLine(array $new, int $quantity): void
    {
        $key = md5(json_encode([
            $new['type'], $new['id'], $new['size_id'], collect($new['flavors'])->sort()->values(), array_column($new['addons'], 'id'), $new['notes'],
        ]));

        foreach ($this->cart as $i => $line) {
            if ($line['key'] === $key) {
                $this->cart[$i]['quantity'] = min(99, $line['quantity'] + $quantity);

                return;
            }
        }

        $this->cart[] = ['key' => $key, 'quantity' => $quantity] + $new;
    }

    /** @throws InvalidChoice */
    private function choice(Product $product): ItemChoice
    {
        return ItemChoice::make($product, $this->pickSizeId, $this->pickFlavors, $this->sellable()->whereKey($this->pickFlavors)->get()->keyBy('id'));
    }

    private function pickedSize(?Product $product): ?CategorySize
    {
        return $product?->sizeOptions()->firstWhere('category_size_id', $this->pickSizeId)?->size;
    }

    /** Preço do que está escolhido até agora, sem os adicionais. */
    private function pickingPrice(Product $product): string
    {
        try {
            return $this->choice($product)->price->format();
        } catch (InvalidChoice) {
            return $product->priceLabel();
        }
    }

    /** @return Collection<int, Product> outros sabores que podem ir junto com o produto neste tamanho */
    private function flavorOptions(Product $product, ?CategorySize $size): Collection
    {
        return $this->sellable()->where('category_id', $product->category_id)->whereKeyNot($product->id)
            ->when($size, fn ($q) => $q->whereHas('sizes', fn ($row) => $row->where('category_size_id', $size->id)), fn ($q) => $q->whereDoesntHave('sizes'))
            ->orderBy('position')->orderBy('name')->get();
    }

    private function sellable(): Builder
    {
        return Product::query()->onSale()
            ->with([...ItemChoice::RELATIONS, 'addonGroups' => fn ($q) => $q->where('is_active', true), 'addonGroups.addons' => fn ($q) => $q->where('is_active', true)]);
    }

    private function picking(): ?Product
    {
        return $this->pickingId ? $this->sellable()->find($this->pickingId) : null;
    }
}
