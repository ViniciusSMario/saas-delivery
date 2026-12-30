<?php

namespace App\Modules\Menu\Actions;

use App\Modules\Access\Audit;
use App\Modules\Menu\Models\Category;
use App\Modules\Menu\Models\Product;
use App\Modules\Menu\NextProductCode;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** Dá código do PDV a todos os produtos que ainda não têm, seguindo a numeração de cada categoria. */
class NumberProducts
{
    /** @return list<array{id: int, code: string}> na ordem do cardápio */
    public function plan(): array
    {
        $codes = new NextProductCode;

        return Product::query()->whereNull('code')
            ->orderBy(Category::select('position')->whereColumn('categories.id', 'products.category_id'))
            ->orderBy('category_id')->orderBy('position')->orderBy('name')->orderBy('id')
            ->get(['id', 'category_id'])
            ->map(fn (Product $product) => ['id' => $product->id, 'code' => $codes->take($product->category_id)])
            ->all();
    }

    /**
     * Grava só o que a pessoa viu: se o cardápio mudou enquanto ela conferia, não grava nada.
     *
     * @param  list<array{id: int, code: string}>  $plan
     */
    public function apply(array $plan): void
    {
        DB::connection('tenant')->transaction(function () use ($plan) {
            DB::connection('tenant')->statement('lock table products in share row exclusive mode');

            if ($plan === [] || $plan != $this->plan()) {
                throw ValidationException::withMessages(['numbering' => 'O cardápio mudou enquanto você conferia. Veja os códigos atualizados e salve de novo.']);
            }

            foreach ($plan as $row) {
                Product::whereKey($row['id'])->update(['code' => $row['code']]);
            }

            Audit::record('products.numbered', changes: ['produtos' => count($plan)]);
        });
    }

    /**
     * Tira os códigos que acabaram de ser dados; o que alguém já trocou à mão fica.
     *
     * @param  list<array{id: int, code: string}>  $plan
     */
    public function undo(array $plan): void
    {
        DB::connection('tenant')->transaction(function () use ($plan) {
            $undone = collect($plan)->sum(fn (array $row) => Product::whereKey($row['id'])->where('code', $row['code'])->update(['code' => null]));

            Audit::record('products.numbering_undone', changes: ['produtos' => $undone]);
        });
    }
}
