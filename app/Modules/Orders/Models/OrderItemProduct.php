<?php

namespace App\Modules\Orders\Models;

use App\Modules\Menu\Models\Product;
use App\Support\Casts\MoneyCast;
use App\Tenancy\TenantModel;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Produto de um combo vendido: nome, quantidade por combo e preço avulso no momento da venda. */
class OrderItemProduct extends TenantModel
{
    public $timestamps = false;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['quantity' => 'integer', 'stock_percent' => 'integer', 'unit_price_cents' => MoneyCast::class];
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class)->withTrashed();
    }
}
