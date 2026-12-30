<?php

namespace App\Modules\Orders\Models;

use App\Modules\Menu\Models\Product;
use App\Support\Casts\MoneyCast;
use App\Tenancy\TenantModel;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Um sabor de um item dividido: 1 de `parts` partes iguais, com o preço do item inteiro nele. */
class OrderItemFlavor extends TenantModel
{
    public $timestamps = false;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['parts' => 'integer', 'price_cents' => MoneyCast::class];
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class)->withTrashed();
    }

    /** "1/2 Calabresa" */
    public function label(): string
    {
        return "1/{$this->parts} {$this->name}";
    }
}
