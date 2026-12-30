<?php

namespace App\Modules\Menu\Actions;

use App\Modules\Access\Audit;
use App\Modules\Menu\Models\Combo;
use App\Modules\Menu\Models\Product;
use App\Support\Money;
use App\Support\Photo;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class SaveCombo
{
    /**
     * @param  array{name: string, description?: string|null, price: Money, is_active?: bool, menu_hours?: array|null}  $data
     * @param  list<array{product_id: int, quantity: int, size_id?: int|null}>  $items
     */
    public function handle(?Combo $combo, array $data, array $items, ?UploadedFile $image = null): Combo
    {
        $items = collect($items)
            ->groupBy(fn (array $row) => $row['product_id'].'|'.($row['size_id'] ?? ''))
            ->map(fn ($rows) => ['product_id' => (int) $rows[0]['product_id'], 'quantity' => (int) $rows->sum('quantity'), 'category_size_id' => $rows[0]['size_id'] ?? null])
            ->values();

        if ($items->isEmpty()) {
            throw ValidationException::withMessages(['items' => 'Adicione pelo menos um produto ao combo.']);
        }

        $products = Product::with('sizes')->whereKey($items->pluck('product_id'))->get()->keyBy('id');

        foreach ($items->groupBy('product_id') as $productId => $rows) {
            $product = $products->get($productId);
            $problem = match (true) {
                ! $product => 'Um dos produtos do combo não existe mais.',
                $rows->count() > 1 => "{$product->name} já está no combo em outro tamanho. Use um tamanho só.",
                $product->isSized() && ! $rows[0]['category_size_id'] => "Escolha o tamanho de {$product->name}.",
                $rows[0]['category_size_id'] && ! $product->sizes->contains('category_size_id', $rows[0]['category_size_id']) => "{$product->name} não é vendido neste tamanho.",
                default => null,
            };

            if ($problem) {
                throw ValidationException::withMessages(['items' => $problem]);
            }
        }

        $isNew = $combo === null;
        $combo ??= new Combo(['position' => (Combo::max('position') ?? 0) + 1]);
        $oldImage = $combo->image_path;
        $newPath = $image ? Photo::store($image, 'combos', small: true) : null;

        try {
            DB::connection('tenant')->transaction(function () use ($combo, $data, $items, $newPath, $isNew) {
                $combo->fill([
                    'name' => $data['name'],
                    'description' => $data['description'] ?? null,
                    'price_cents' => $data['price'],
                    'is_active' => $data['is_active'] ?? true,
                    ...array_intersect_key($data, ['menu_hours' => true]),
                ]);

                if ($newPath) {
                    $combo->image_path = $newPath;
                }

                $combo->save();
                $combo->items()->delete();
                $combo->items()->createMany($items->all());

                Audit::record($isNew ? 'combo.created' : 'combo.updated', $combo, [
                    'nome' => $combo->name,
                    'preco' => $combo->price_cents->format(),
                    'itens' => $items->count(),
                    ...($combo->menuHours() ? ['menu_hours' => $combo->menu_hours] : []),
                ]);
            });
        } catch (\Throwable $e) {
            Photo::delete($newPath);

            throw $e;
        }

        if ($newPath && $oldImage) {
            Photo::delete($oldImage);
        }

        return $combo;
    }

    public function delete(Combo $combo): void
    {
        $combo->delete();
        Audit::record('combo.deleted', $combo, ['nome' => $combo->name]);
    }
}
