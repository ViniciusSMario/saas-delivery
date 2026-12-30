<?php

namespace App\Livewire\Tenant\Menu;

use App\Modules\Menu\Actions\SaveCategorySizes;
use App\Modules\Menu\FlavorPriceRule;
use App\Modules\Menu\ItemChoice;
use App\Modules\Menu\Models\Category;
use App\Support\Money;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Locked;
use Livewire\Component;

/** Tamanhos e sabores de uma categoria (pizza broto e grande, meio a meio) e a grade de preços. */
class CategorySizes extends Component
{
    #[Locked]
    public int $categoryId;

    /** @var array<string, array{id: int|null, name: string, max_flavors: int|string, stock_percent: int|string, is_active: bool}> na ordem */
    public array $sizes = [];

    /** @var array<int, array<string, string>> product_id => chave do tamanho => preço digitado */
    public array $prices = [];

    /** Vale quando a categoria não tem tamanhos. */
    public int $maxFlavors = 1;

    public string $rule = 'average';

    /** Numera os tamanhos novos (a chave não pode repetir quando um é tirado). */
    public int $added = 0;

    public function mount(Category $category): void
    {
        $this->categoryId = $category->id;
        $this->maxFlavors = $category->max_flavors;
        $this->rule = $category->flavor_price_rule->value;

        foreach ($category->sizes as $size) {
            $this->sizes["s{$size->id}"] = $size->only(['id', 'name', 'max_flavors', 'stock_percent', 'is_active']);
        }

        foreach ($category->products()->with('sizes')->get() as $product) {
            foreach ($product->sizes as $row) {
                $this->prices[$product->id]["s{$row->category_size_id}"] = $row->price_cents->decimal();
            }
        }
    }

    public function addSize(string $name = ''): void
    {
        $this->sizes['n'.++$this->added] = ['id' => null, 'name' => mb_substr($name, 0, 40), 'max_flavors' => 1, 'stock_percent' => 100, 'is_active' => true];
    }

    public function removeSize(string $key): void
    {
        unset($this->sizes[$key]);

        foreach ($this->prices as $product => $row) {
            unset($this->prices[$product][$key]);
        }

        $this->resetErrorBag();
    }

    public function moveSize(string $key, int $direction): void
    {
        $keys = array_keys($this->sizes);
        $index = array_search($key, $keys, true);
        $target = $index + ($direction < 0 ? -1 : 1);

        if ($index === false || ! isset($keys[$target])) {
            return;
        }

        [$keys[$index], $keys[$target]] = [$keys[$target], $keys[$index]];
        $this->sizes = array_replace(array_flip($keys), $this->sizes);
    }

    protected function rules(): array
    {
        $flavors = ['required', 'integer', 'between:1,'.ItemChoice::MAX_FLAVORS];

        return [
            'sizes' => ['array', 'max:'.SaveCategorySizes::MAX_SIZES],
            'sizes.*.name' => ['required', 'string', 'max:40'],
            'sizes.*.max_flavors' => $flavors,
            'sizes.*.stock_percent' => ['required', 'integer', 'between:1,1000'],
            'sizes.*.is_active' => ['boolean'],
            'maxFlavors' => $flavors,
            'rule' => [Rule::enum(FlavorPriceRule::class)],
            'prices.*.*' => [fn ($attr, $value, $fail) => trim((string) $value) === '' || (Money::isValid($value) && Money::parse($value)->cents >= 0)
                ? null
                : $fail('Use 59,90.')],
        ];
    }

    protected function validationAttributes(): array
    {
        return [
            'sizes' => 'tamanhos', 'sizes.*.name' => 'nome do tamanho', 'sizes.*.max_flavors' => 'sabores',
            'sizes.*.stock_percent' => 'consumo da ficha', 'maxFlavors' => 'sabores', 'rule' => 'cobrança',
        ];
    }

    public function save(SaveCategorySizes $save): void
    {
        $this->authorize('menu.manage');
        $this->validate();

        $save->handle(
            Category::findOrFail($this->categoryId),
            ['max_flavors' => $this->maxFlavors, 'flavor_price_rule' => FlavorPriceRule::from($this->rule)],
            array_map(fn (array $row) => [
                'id' => $row['id'] ? (int) $row['id'] : null,
                'name' => $row['name'],
                'max_flavors' => (int) $row['max_flavors'],
                'stock_percent' => (int) $row['stock_percent'],
                'is_active' => (bool) $row['is_active'],
            ], $this->sizes),
            array_map(fn (array $row) => array_map(
                fn ($price) => trim((string) $price) === '' ? null : Money::parse($price),
                $row,
            ), $this->prices),
        );

        session()->flash('status', 'Tamanhos e sabores salvos.');
        $this->redirectRoute('menu.categories', navigate: true);
    }

    public function render()
    {
        $category = Category::findOrFail($this->categoryId);
        $divides = $this->sizes === [] ? $this->maxFlavors > 1 : max(array_column($this->sizes, 'max_flavors')) > 1;

        return view('livewire.tenant.menu.category-sizes', [
            'category' => $category,
            'products' => $category->products()->with('sizes')->get(),
            'rules' => FlavorPriceRule::cases(),
            'divides' => $divides,
            'flavorOptions' => [1 => 'Só 1', 2 => 'Até 2', 3 => 'Até 3', 4 => 'Até 4'],
            'usesStock' => (bool) tenant()?->hasFeature('stock'),
            'suggestions' => $this->sizes === [] ? ['Broto', 'Média', 'Grande', 'Família'] : [],
        ])->title('Tamanhos e sabores');
    }
}
