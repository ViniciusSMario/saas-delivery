<?php

namespace App\Modules\Menu\Models;

use App\Support\Casts\MoneyCast;
use App\Tenancy\TenantModel;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Preço de um produto num tamanho. Quem grava é SizePrices, que mantém o "a partir de" do produto. */
class ProductSize extends TenantModel
{
    public $timestamps = false;

    protected $fillable = ['product_id', 'category_size_id', 'price_cents'];

    protected function casts(): array
    {
        return ['price_cents' => MoneyCast::class, 'category_size_id' => 'integer'];
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    public function size(): BelongsTo
    {
        return $this->belongsTo(CategorySize::class, 'category_size_id');
    }
}
