<?php

namespace App\Livewire\Tenant\Menu\Products;

use App\Livewire\Tenant\Concerns\EditsMenuHours;
use App\Livewire\Tenant\Concerns\EditsPromoPrice;
use App\Modules\Menu\Actions\SaveProduct;
use App\Modules\Menu\Models\AddonGroup;
use App\Modules\Menu\Models\Category;
use App\Modules\Menu\Models\CategorySize;
use App\Modules\Menu\Models\Product;
use App\Modules\Menu\Models\ProductImage;
use App\Modules\Menu\NextProductCode;
use App\Support\Money;
use App\Support\Photo;
use Illuminate\Support\Collection;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Locked;
use Livewire\Component;
use Livewire\WithFileUploads;

class Form extends Component
{
    use EditsMenuHours, EditsPromoPrice;
    use WithFileUploads;

    #[Locked]
    public ?int $productId = null;

    public ?int $category_id = null;

    public string $code = '';

    /** Código que o sistema sugeriu; se a pessoa digitar outro, vale o dela. */
    #[Locked]
    public string $suggestedCode = '';

    public string $name = '';

    public string $description = '';

    public string $price = '';

    /** Preço por tamanho (só aparece se a categoria tem tamanhos) em vez de preço único. */
    public bool $bySize = false;

    /** @var array<int, string> category_size_id => preço digitado */
    public array $sizePrices = [];

    public bool $is_active = true;

    public bool $is_available = true;

    public bool $is_featured = false;

    /** @var list<int> na ordem escolhida */
    public array $addonGroupIds = [];

    /** @var array<int, \Livewire\Features\SupportFileUploads\TemporaryUploadedFile> */
    public array $newImages = [];

    public function mount(?Product $product = null): void
    {
        if ($product?->exists) {
            $this->productId = $product->id;
            $this->category_id = $product->category_id;
            $this->code = (string) $product->code;
            $this->name = $product->name;
            $this->description = (string) $product->description;
            $this->price = $product->price_cents->decimal();
            $this->is_active = $product->is_active;
            $this->is_available = $product->is_available;
            $this->is_featured = $product->is_featured;
            $this->fillMenuHours($product->menuHours());
            $this->fillPromoPrice($product->promoPrice());
            $this->bySize = $product->isSized();
            $this->sizePrices = $product->sizes->mapWithKeys(fn ($row) => [$row->category_size_id => $row->price_cents->decimal()])->all();
            $this->addonGroupIds = $product->addonGroups()->pluck('addon_groups.id')->all();
        } else {
            $this->category_id = (int) request()->query('categoria') ?: Category::ordered()->value('id');
            $this->bySize = $this->sizes()->isNotEmpty();
            $this->suggestCode();
        }
    }

    public function suggestCode(): void
    {
        $this->code = $this->suggestedCode = NextProductCode::for($this->category_id);
        $this->resetErrorBag('code');
    }

    private function usesSuggestedCode(): bool
    {
        return $this->suggestedCode !== '' && $this->code === $this->suggestedCode;
    }

    /** Cada categoria tem os próprios tamanhos: o que foi digitado para a outra não vale. */
    public function updatedCategoryId(): void
    {
        $this->bySize = $this->sizes()->isNotEmpty();
        $this->sizePrices = array_intersect_key($this->sizePrices, $this->sizes()->keyBy('id')->all());

        if ($this->usesSuggestedCode()) {
            $this->suggestCode();
        }
    }

    /** @return Collection<int, CategorySize> */
    private function sizes(): Collection
    {
        return CategorySize::where('category_id', $this->category_id)->ordered()->get()->toBase();
    }

    /** @return array<int, Money> preços por tamanho preenchidos; vazio = preço único */
    private function chosenSizePrices(): array
    {
        return $this->bySize ? $this->sizes()
            ->filter(fn (CategorySize $size) => Money::isValid($this->sizePrices[$size->id] ?? '') && trim((string) ($this->sizePrices[$size->id] ?? '')) !== '')
            ->mapWithKeys(fn (CategorySize $size) => [$size->id => Money::parse($this->sizePrices[$size->id])])->all() : [];
    }

    protected function soldBySize(): bool
    {
        return $this->bySize && $this->sizes()->isNotEmpty();
    }

    protected function rules(): array
    {
        $money = fn ($attr, $value, $fail) => trim((string) $value) === '' || (Money::isValid($value) && Money::parse($value)->cents >= 0)
            ? null
            : $fail('Informe um preço válido, ex.: 39,90.');
        $bySize = $this->soldBySize();

        return [
            'category_id' => ['required', Rule::exists('tenant.categories', 'id')],
            'code' => ['nullable', 'string', 'max:20', 'regex:/^[A-Za-z0-9\-_.]+$/'],
            'name' => ['required', 'string', 'max:120'],
            'description' => ['nullable', 'string', 'max:1000'],
            'price' => $bySize ? ['nullable'] : ['required', $money],
            'bySize' => ['boolean', fn ($attr, $value, $fail) => $bySize && ! array_filter($this->sizePrices, fn ($price) => trim((string) $price) !== '')
                ? $fail('Informe o preço de pelo menos um tamanho.')
                : null],
            'sizePrices.*' => [$money],
            'is_active' => ['boolean'],
            'is_available' => ['boolean'],
            'is_featured' => ['boolean'],
            'addonGroupIds' => ['array'],
            'addonGroupIds.*' => ['integer', Rule::exists('tenant.addon_groups', 'id')],
            'newImages' => ['array', 'max:'.SaveProduct::MAX_IMAGES],
            'newImages.*' => Photo::rules(),
            ...$this->menuHoursRules(),
            ...$this->promoPriceRules(),
        ];
    }

    protected function messages(): array
    {
        return $this->menuHoursMessages() + $this->promoPriceMessages();
    }

    protected function validationAttributes(): array
    {
        return [
            'category_id' => 'categoria', 'code' => 'código', 'name' => 'nome', 'description' => 'descrição',
            'price' => 'preço', 'newImages' => 'fotos', 'newImages.*' => 'foto',
        ];
    }

    public function updatedNewImages(): void
    {
        $this->validateOnly('newImages.*');
    }

    public function removeNewImage(int $index): void
    {
        unset($this->newImages[$index]);
        $this->newImages = array_values($this->newImages);
    }

    public function moveAddonGroup(int $id, int $direction): void
    {
        $index = array_search($id, $this->addonGroupIds, true);
        $target = $index + ($direction < 0 ? -1 : 1);

        if ($index === false || ! isset($this->addonGroupIds[$target])) {
            return;
        }

        [$this->addonGroupIds[$index], $this->addonGroupIds[$target]] = [$this->addonGroupIds[$target], $this->addonGroupIds[$index]];
    }

    public function removeImage(int $imageId, SaveProduct $save): void
    {
        $this->authorize('menu.manage');
        $save->removeImage(ProductImage::where('product_id', $this->productId)->findOrFail($imageId));
    }

    public function makeCover(int $imageId, SaveProduct $save): void
    {
        $this->authorize('menu.manage');
        $save->makeCover(ProductImage::where('product_id', $this->productId)->findOrFail($imageId));
    }

    public function save(SaveProduct $save): void
    {
        $this->authorize('menu.manage');
        $this->validate();

        $sizes = $this->chosenSizePrices();
        $status = 'Produto salvo.';

        // Outra pessoa pode ter usado o número sugerido enquanto este formulário estava aberto.
        if ($this->usesSuggestedCode() && NextProductCode::isTaken($this->code)) {
            $taken = $this->code;
            $this->suggestCode();
            $status = "Produto salvo com o código {$this->code}: o {$taken} acabou de ser usado em outro produto.";
        }

        $save->handle(
            $this->productId ? Product::findOrFail($this->productId) : null,
            [
                'category_id' => $this->category_id,
                'code' => $this->code,
                'name' => $this->name,
                'description' => $this->description ?: null,
                'price' => $sizes ? Money::cents(min(array_map(fn (Money $price) => $price->cents, $sizes))) : Money::parse($this->price),
                'sizes' => $sizes,
                'is_active' => $this->is_active,
                'is_available' => $this->is_available,
                'is_featured' => $this->is_featured,
                'menu_hours' => $this->menuHoursData(),
                'promo' => $this->promoPriceData(),
            ],
            array_map('intval', $this->addonGroupIds),
            $this->newImages,
        );

        session()->flash('status', $status);
        $this->redirectRoute('menu.products.index', navigate: true);
    }

    public function render()
    {
        $groups = AddonGroup::withCount('addons')->orderBy('name')->get();

        return view('livewire.tenant.menu.products.form', [
            'categories' => Category::ordered()->get(),
            'sizes' => $this->sizes(),
            'codeIsSuggested' => $this->usesSuggestedCode(),
            'nextCode' => trim($this->code) === '' ? NextProductCode::for($this->category_id) : null,
            'images' => $this->productId ? ProductImage::where('product_id', $this->productId)->orderBy('position')->orderBy('id')->get() : collect(),
            'selectedGroups' => collect($this->addonGroupIds)->map(fn ($id) => $groups->firstWhere('id', $id))->filter()->values(),
            'availableGroups' => $groups->whereNotIn('id', $this->addonGroupIds)->values(),
            'maxImages' => SaveProduct::MAX_IMAGES,
        ])->title($this->productId ? 'Editar produto' : 'Novo produto');
    }
}
