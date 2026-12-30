<?php

namespace App\Livewire\Tenant\Menu\Combos;

use App\Livewire\Tenant\Concerns\EditsMenuHours;
use App\Modules\Menu\Actions\SaveCombo;
use App\Modules\Menu\Models\Combo;
use App\Modules\Menu\Models\Product;
use App\Support\Money;
use App\Support\Photo;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Locked;
use Livewire\Component;
use Livewire\WithFileUploads;

class Form extends Component
{
    use EditsMenuHours;
    use WithFileUploads;

    #[Locked]
    public ?int $comboId = null;

    public string $name = '';

    public string $description = '';

    public string $price = '';

    public bool $is_active = true;

    /** @var list<array{product_id: int|string|null, size_id: int|string|null, quantity: int}> */
    public array $items = [];

    public $image;

    public bool $hasImage = false;

    public function mount(?Combo $combo = null): void
    {
        if ($combo?->exists) {
            $this->comboId = $combo->id;
            $this->name = $combo->name;
            $this->description = (string) $combo->description;
            $this->price = $combo->price_cents->decimal();
            $this->is_active = $combo->is_active;
            $this->hasImage = (bool) $combo->image_path;
            $this->fillMenuHours($combo->menuHours());
            $this->items = $combo->items->map(fn ($i) => ['product_id' => $i->product_id, 'size_id' => $i->category_size_id, 'quantity' => $i->quantity])->all();
        }

        if ($this->items === []) {
            $this->addItem();
        }
    }

    public function addItem(): void
    {
        $this->items[] = ['product_id' => null, 'size_id' => null, 'quantity' => 1];
    }

    /** Trocou o produto da linha: o tamanho era do outro. */
    public function updatedItems(mixed $value, ?string $key = null): void
    {
        if ($key && str_ends_with($key, '.product_id')) {
            $this->items[(int) $key]['size_id'] = null;
        }
    }

    public function removeItem(int $index): void
    {
        unset($this->items[$index]);
        $this->items = array_values($this->items);
    }

    protected function messages(): array
    {
        return $this->menuHoursMessages();
    }

    protected function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:120'],
            'description' => ['nullable', 'string', 'max:1000'],
            'price' => ['required', fn ($attr, $value, $fail) => Money::isValid($value) && Money::parse($value)->cents >= 0
                ? null
                : $fail('Informe um preço válido, ex.: 59,90.')],
            'is_active' => ['boolean'],
            'image' => Photo::rules(),
            'items' => ['required', 'array', 'min:1', 'max:20'],
            'items.*.product_id' => ['required', Rule::exists('tenant.products', 'id')->whereNull('deleted_at')],
            'items.*.size_id' => ['nullable', 'integer'],
            'items.*.quantity' => ['required', 'integer', 'min:1', 'max:20'],
            ...$this->menuHoursRules(),
        ];
    }

    protected function validationAttributes(): array
    {
        return [
            'name' => 'nome', 'description' => 'descrição', 'price' => 'preço', 'image' => 'foto',
            'items' => 'itens', 'items.*.product_id' => 'produto', 'items.*.quantity' => 'quantidade',
        ];
    }

    public function save(SaveCombo $save): void
    {
        $this->authorize('menu.manage');
        $this->validate();

        $save->handle(
            $this->comboId ? Combo::findOrFail($this->comboId) : null,
            ['name' => $this->name, 'description' => $this->description ?: null, 'price' => Money::parse($this->price), 'is_active' => $this->is_active, 'menu_hours' => $this->menuHoursData()],
            array_map(fn (array $row) => ['product_id' => (int) $row['product_id'], 'size_id' => ($row['size_id'] ?? null) ? (int) $row['size_id'] : null, 'quantity' => (int) $row['quantity']], $this->items),
            $this->image,
        );

        session()->flash('status', 'Combo salvo.');
        $this->redirectRoute('menu.combos.index', navigate: true);
    }

    public function render()
    {
        $products = Product::with(['category', 'sizes.size'])->orderBy('name')->get();
        $regular = collect($this->items)->reduce(function (Money $total, array $row) use ($products) {
            $product = $products->firstWhere('id', (int) $row['product_id']);

            if (! $product) {
                return $total;
            }

            $price = $product->sizes->firstWhere('category_size_id', (int) ($row['size_id'] ?? 0))?->price_cents ?? $product->price_cents;

            return $total->add($price->multiply(max(1, (int) $row['quantity'])));
        }, Money::zero());

        return view('livewire.tenant.menu.combos.form', [
            'products' => $products,
            'regular' => $regular,
            'priceValue' => Money::isValid($this->price) ? Money::parse($this->price) : null,
        ])->title($this->comboId ? 'Editar combo' : 'Novo combo');
    }
}
