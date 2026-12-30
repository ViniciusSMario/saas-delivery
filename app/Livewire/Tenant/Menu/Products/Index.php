<?php

namespace App\Livewire\Tenant\Menu\Products;

use App\Livewire\Tenant\Concerns\Toasts;
use App\Modules\Menu\Actions\NumberProducts;
use App\Modules\Menu\Actions\SaveProduct;
use App\Modules\Menu\Models\Category;
use App\Modules\Menu\Models\Product;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

#[Title('Produtos')]
class Index extends Component
{
    use Toasts, WithPagination;

    #[Url(as: 'q')]
    public string $search = '';

    #[Url(as: 'categoria')]
    public ?int $categoryId = null;

    #[Url]
    public string $status = '';

    /** @var list<array{id: int, code: string}>|null códigos à espera do "Salvar"; null = janela fechada */
    #[Locked]
    public ?array $numbering = null;

    /** @var list<array{id: int, code: string}> última numeração, para o "Desfazer" */
    #[Locked]
    public array $numbered = [];

    public function updated($property): void
    {
        if (in_array($property, ['search', 'categoryId', 'status'], true)) {
            $this->resetPage();
        }
    }

    public function clearFilters(): void
    {
        $this->reset('search', 'categoryId', 'status');
        $this->resetPage();
    }

    public function toggleAvailability(int $id, SaveProduct $save): void
    {
        $this->authorize('menu.manage');
        $save->toggleAvailability($product = Product::findOrFail($id));
        $this->toast($product->is_available ? "{$product->name} voltou ao cardápio." : "{$product->name} marcado como esgotado.", 'info', undo: 'toggleAvailability', params: [$id]);
    }

    public function delete(int $id, SaveProduct $save): void
    {
        $this->authorize('menu.manage');
        $save->delete(Product::findOrFail($id));
    }

    public function previewNumbering(NumberProducts $number): void
    {
        $this->authorize('menu.manage');
        $this->resetErrorBag('numbering');
        $this->numbering = $number->plan() ?: null;
    }

    public function cancelNumbering(): void
    {
        $this->numbering = null;
    }

    public function saveNumbering(NumberProducts $number): void
    {
        $this->authorize('menu.manage');

        // Clique repetido: a janela já fechou.
        if ($this->numbering === null) {
            return;
        }

        $this->resetErrorBag('numbering');

        try {
            $number->apply($this->numbering);
        } catch (ValidationException $e) {
            $this->numbering = $number->plan() ?: null;
            throw $e;
        }

        $this->numbered = $this->numbering;
        $this->numbering = null;
        $count = count($this->numbered);
        $this->toast($count === 1 ? '1 produto ganhou código.' : "{$count} produtos ganharam código.", undo: 'undoNumbering');
    }

    public function undoNumbering(NumberProducts $number): void
    {
        $this->authorize('menu.manage');

        if ($this->numbered !== []) {
            $number->undo($this->numbered);
            $this->numbered = [];
            $this->toast('Os códigos foram retirados.', 'info');
        }
    }

    /** @return Collection<string, Collection<int, array{code: string, product: Product}>> por categoria */
    private function numberingByCategory(): Collection
    {
        $products = Product::with('category')->findMany(array_column($this->numbering ?? [], 'id'))->keyBy('id');

        return collect($this->numbering)
            ->filter(fn (array $row) => $products->has($row['id']))
            ->map(fn (array $row) => ['code' => $row['code'], 'product' => $products[$row['id']]])
            ->groupBy(fn (array $row) => $row['product']->category->name);
    }

    public function render()
    {
        $products = Product::query()
            ->with(['category', 'cover', 'sizes'])
            ->search($this->search)
            ->when($this->categoryId, fn ($q) => $q->where('category_id', $this->categoryId))
            ->when($this->status === 'active', fn ($q) => $q->where('is_active', true))
            ->when($this->status === 'inactive', fn ($q) => $q->where('is_active', false))
            ->when($this->status === 'promo', fn ($q) => $q->whereNotNull('promo'))
            ->when($this->status === 'sold_out', fn ($q) => $q->where('is_available', false))
            ->orderBy(Category::select('position')->whereColumn('categories.id', 'products.category_id'))
            ->orderBy('position')
            ->orderBy('name')
            ->paginate(25);

        return view('livewire.tenant.menu.products.index', [
            'products' => $products,
            'categories' => Category::ordered()->get(),
            'withoutCode' => Product::whereNull('code')->count(),
            'numberingGroups' => $this->numberingByCategory(),
        ]);
    }
}
