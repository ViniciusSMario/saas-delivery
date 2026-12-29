<?php

namespace App\Modules\Orders\Models;

use App\Modules\Menu\Models\Combo;
use App\Modules\Menu\Models\Product;
use App\Support\Casts\MoneyCast;
use App\Tenancy\TenantModel;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Collection;

/** Retrato do item no momento da venda: mudar o cardápio depois não altera o pedido. */
class OrderItem extends TenantModel
{
    public $timestamps = false;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'unit_price_cents' => MoneyCast::class,
            'addons_cents' => MoneyCast::class,
            'total_cents' => MoneyCast::class,
            'quantity' => 'integer',
            'stock_percent' => 'integer',
        ];
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    public function addons(): HasMany
    {
        return $this->hasMany(OrderItemAddon::class)->orderBy('id');
    }

    /** Só em item dividido em 2 sabores ou mais. O product_id do item é o primeiro. */
    public function flavors(): HasMany
    {
        return $this->hasMany(OrderItemFlavor::class)->orderBy('id');
    }

    /** Para a cozinha: "Grande, 2 sabores" (os sabores vão nas linhas de baixo) ou o nome do item. */
    public function kitchenTitle(): string
    {
        return $this->flavors->isEmpty()
            ? $this->name
            : ($this->size_name ? $this->size_name.', ' : '').$this->flavors->count().' sabores';
    }

    /** Só em combo, e só em pedido feito depois que o sistema passou a guardar. */
    public function comboProducts(): HasMany
    {
        return $this->hasMany(OrderItemProduct::class)->orderBy('id');
    }

    /**
     * O que saiu dentro do combo: os produtos guardados na venda ou, em pedido antigo, os do
     * combo de hoje. Vazio se o item não é combo.
     *
     * @return Collection<int, OrderItemProduct>
     */
    public function productsInCombo(): Collection
    {
        if (! $this->combo_id || $this->comboProducts->isNotEmpty()) {
            return $this->comboProducts->toBase();
        }

        $products = $this->combo->items->pluck('product', 'product_id');

        return collect($this->combo->soldProducts())
            ->map(fn (array $data) => (new OrderItemProduct($data))->setRelation('product', $products[$data['product_id']]));
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class)->withTrashed();
    }

    public function combo(): BelongsTo
    {
        return $this->belongsTo(Combo::class)->withTrashed();
    }
}
