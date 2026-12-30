<?php

namespace App\Modules\Menu\Actions;

use App\Modules\Access\Audit;
use App\Modules\Menu\FlavorPriceRule;
use App\Modules\Menu\ItemChoice;
use App\Modules\Menu\Models\Category;
use App\Modules\Menu\Models\CategorySize;
use App\Modules\Menu\Models\Combo;
use App\Modules\Menu\SizePrices;
use App\Support\Money;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** Tamanhos da categoria, em quantos sabores cada item divide e a grade de preços, de uma vez só. */
class SaveCategorySizes
{
    public const MAX_SIZES = 8;

    public function __construct(private SizePrices $sizePrices)
    {
    }

    /**
     * @param  array{max_flavors: int, flavor_price_rule: FlavorPriceRule}  $options  max_flavors vale sem tamanhos
     * @param  array<string, array{id: int|null, name: string, max_flavors: int, stock_percent: int, is_active: bool}>  $sizes
     *                                                                                                                       na ordem de exibição; a chave liga o tamanho à grade
     * @param  array<int, array<string, Money|null>>  $prices  product_id => chave do tamanho => preço (null = não vende)
     */
    public function handle(Category $category, array $options, array $sizes, array $prices): void
    {
        $this->check($options, $sizes);

        DB::connection('tenant')->transaction(function () use ($category, $options, $sizes, $prices) {
            $category->update($options);
            $this->remove($category, array_filter(array_column($sizes, 'id')));
            $ids = [];

            foreach (array_keys($sizes) as $position => $key) {
                $row = $sizes[$key];
                $size = $row['id'] ? $category->sizes()->findOrFail($row['id']) : $category->sizes()->make();
                $size->fill([
                    'name' => trim($row['name']),
                    'max_flavors' => $row['max_flavors'],
                    'stock_percent' => $row['stock_percent'],
                    'is_active' => $row['is_active'],
                    'position' => $position,
                ])->save();
                $ids[$key] = $size->id;
            }

            foreach ($category->products()->get() as $product) {
                $row = [];

                foreach ($ids as $key => $id) {
                    $row[$id] = $prices[$product->id][$key] ?? null;
                }

                $this->sizePrices->sync($product, $row);
            }

            Audit::record('category.sizes_updated', $category, [
                'nome' => $category->name,
                'tamanhos' => implode(', ', array_map(fn (array $row) => trim($row['name']), $sizes)) ?: 'nenhum',
                'sabores' => $sizes ? max(array_column($sizes, 'max_flavors')) : $options['max_flavors'],
            ]);
        });

        $category->unsetRelation('sizes');
    }

    private function check(array $options, array $sizes): void
    {
        $errors = [];

        if (count($sizes) > self::MAX_SIZES) {
            $errors['sizes'] = 'Cada categoria pode ter até '.self::MAX_SIZES.' tamanhos.';
        }

        foreach ([$options, ...$sizes] as $row) {
            if ($row['max_flavors'] < 1 || $row['max_flavors'] > ItemChoice::MAX_FLAVORS) {
                $errors['sizes'] = 'Um item pode ter de 1 a '.ItemChoice::MAX_FLAVORS.' sabores.';
            }
        }

        $seen = [];

        foreach ($sizes as $key => $row) {
            $name = mb_strtolower(trim($row['name']));

            if (isset($seen[$name])) {
                $errors["sizes.{$key}.name"] = 'Já existe um tamanho com este nome.';
            }

            $seen[$name] = true;
        }

        if ($errors) {
            throw ValidationException::withMessages($errors);
        }
    }

    /** @param  list<int>  $keep */
    private function remove(Category $category, array $keep): void
    {
        $removed = $category->sizes()->whereNotIn('id', $keep)->get();

        if ($removed->isEmpty()) {
            return;
        }

        // Combo excluído ainda segura o tamanho no banco, mas ninguém mais vende: solta.
        DB::connection('tenant')->table('combo_items')->whereIn('category_size_id', $removed->modelKeys())
            ->whereIn('combo_id', Combo::onlyTrashed()->select('id'))->update(['category_size_id' => null]);

        $combo = Combo::whereHas('items', fn ($q) => $q->whereIn('category_size_id', $removed->modelKeys()))->with('items')->first();

        if ($combo) {
            $size = $removed->first(fn (CategorySize $size) => $combo->items->contains('category_size_id', $size->id));

            throw ValidationException::withMessages([
                'sizes' => "O tamanho {$size->name} está no combo {$combo->name}. Troque o tamanho no combo antes de excluir (ou só desative o tamanho aqui).",
            ]);
        }

        CategorySize::whereKey($removed->modelKeys())->delete();
    }
}
