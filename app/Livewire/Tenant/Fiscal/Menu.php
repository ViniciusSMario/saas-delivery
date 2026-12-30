<?php

namespace App\Livewire\Tenant\Fiscal;

use App\Livewire\Tenant\Concerns\Toasts;
use App\Modules\Fiscal\Actions\AssignFiscalProfile;
use App\Modules\Fiscal\FiscalFeature;
use App\Modules\Fiscal\Models\FiscalProfile;
use App\Modules\Menu\Models\AddonGroup;
use App\Modules\Menu\Models\Category;
use App\Modules\Menu\Models\Product;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;

/** Aplica os grupos fiscais no cardápio: por categoria, com exceção por produto e por adicional. */
#[Title('Grupos fiscais no cardápio')]
class Menu extends Component
{
    use Toasts;

    #[Url(as: 'pendentes')]
    public bool $onlyPending = false;

    /** Categoria com os produtos à mostra. */
    public ?int $openCategoryId = null;

    public function boot(): void
    {
        abort_unless(FiscalFeature::enabled(), 404);
    }

    public function toggleCategory(int $id): void
    {
        $this->openCategoryId = $this->openCategoryId === $id ? null : $id;
    }

    public function assignCategory(int $id, string $profileId): void
    {
        $this->assign(Category::findOrFail($id), $profileId, 'os produtos ficam sem grupo');
    }

    public function assignProduct(int $id, string $profileId): void
    {
        $this->assign(Product::findOrFail($id), $profileId, 'segue a categoria');
    }

    public function assignAddonGroup(int $id, string $profileId): void
    {
        $this->assign(AddonGroup::findOrFail($id), $profileId, 'segue o produto');
    }

    private function assign(Category|Product|AddonGroup $item, string $profileId, string $whenEmpty): void
    {
        $this->authorize('fiscal.manage');

        $profile = $profileId === '' ? null : FiscalProfile::findOrFail((int) $profileId);
        app(AssignFiscalProfile::class)->handle($item, $profile);
        $this->toast("{$item->name}: ".($profile?->name ?? $whenEmpty).'.');
    }

    public function render()
    {
        $categories = Category::ordered()->with('fiscalProfile')->withCount([
            'products as active_count' => fn ($q) => $q->active(),
            'products as own_count' => fn ($q) => $q->active()->whereNotNull('fiscal_profile_id'),
        ])->get()->each(fn (Category $c) => $c->pending_count = $c->fiscal_profile_id ? 0 : $c->active_count - $c->own_count);

        return view('livewire.tenant.fiscal.menu', [
            'profiles' => FiscalProfile::orderBy('name')->pluck('name', 'id'),
            // A categoria aberta continua na lista quando a última pendência dela é resolvida.
            'categories' => $this->onlyPending
                ? $categories->filter(fn (Category $c) => $c->pending_count > 0 || $c->id === $this->openCategoryId)
                : $categories,
            'pending' => $categories->sum('pending_count'),
            'products' => $this->openCategoryId
                ? Product::active()->where('category_id', $this->openCategoryId)->orderBy('position')->orderBy('name')->get()
                : collect(),
            'addonGroups' => AddonGroup::where('is_active', true)->orderBy('name')->get(),
        ]);
    }
}
