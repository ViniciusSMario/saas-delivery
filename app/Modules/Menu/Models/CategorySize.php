<?php

namespace App\Modules\Menu\Models;

use App\Tenancy\TenantModel;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Tamanho dos produtos de uma categoria ("Broto", "Grande"), com quantos sabores cabem nele. */
class CategorySize extends TenantModel
{
    protected $fillable = ['category_id', 'name', 'max_flavors', 'stock_percent', 'is_active', 'position'];

    protected $attributes = ['max_flavors' => 1, 'stock_percent' => 100, 'is_active' => true, 'position' => 0];

    protected function casts(): array
    {
        return ['max_flavors' => 'integer', 'stock_percent' => 'integer', 'is_active' => 'boolean', 'position' => 'integer'];
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(Category::class);
    }

    public function prices(): HasMany
    {
        return $this->hasMany(ProductSize::class);
    }

    public function scopeOrdered(Builder $query): void
    {
        $query->orderBy('position')->orderBy('id');
    }
}
