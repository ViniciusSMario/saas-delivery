<?php

namespace App\Modules\Menu\Models;

use App\Support\Money;
use App\Tenancy\TenantModel;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ComboItem extends TenantModel
{
    public $timestamps = false;

    protected $fillable = ['combo_id', 'product_id', 'category_size_id', 'quantity'];

    protected function casts(): array
    {
        return ['quantity' => 'integer', 'category_size_id' => 'integer'];
    }

    public function combo(): BelongsTo
    {
        return $this->belongsTo(Combo::class);
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class)->withTrashed();
    }

    public function size(): BelongsTo
    {
        return $this->belongsTo(CategorySize::class, 'category_size_id');
    }

    /** "Calabresa (Grande)" */
    public function label(): string
    {
        return $this->product?->name.($this->size ? " ({$this->size->name})" : '');
    }

    /** Preço avulso do produto neste tamanho; null se ele não é mais vendido assim. */
    public function price(): ?Money
    {
        return $this->category_size_id
            ? $this->product?->sizes->firstWhere('category_size_id', $this->category_size_id)?->price_cents
            : $this->product?->price_cents;
    }

    /** O produto passou a ter tamanhos depois de entrar no combo, e ninguém disse qual vai. */
    public function needsSize(): bool
    {
        return ! $this->category_size_id && (bool) $this->product?->isSized();
    }

    public function isAvailable(): bool
    {
        return $this->product
            && ! $this->product->trashed()
            && $this->product->is_active
            && $this->product->is_available
            && $this->price() !== null
            && ($this->size?->is_active ?? true);
    }
}
