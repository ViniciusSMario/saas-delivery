<?php

namespace App\Modules\Menu\Models;

use App\Modules\Fiscal\Models\FiscalProfile;
use App\Modules\Menu\Concerns\HasMenuHours;
use App\Modules\Menu\FlavorPriceRule;
use App\Modules\Printing\Models\PrintStation;
use App\Tenancy\TenantModel;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Category extends TenantModel
{
    use HasMenuHours;

    protected $fillable = ['name', 'description', 'position', 'is_active', 'print_station_id', 'max_flavors', 'flavor_price_rule'];

    /** Setor de produção que prepara os itens desta categoria (impressora). */
    public function printStation(): BelongsTo
    {
        return $this->belongsTo(PrintStation::class);
    }

    /** Grupo fiscal dos produtos que não têm um próprio. */
    public function fiscalProfile(): BelongsTo
    {
        return $this->belongsTo(FiscalProfile::class);
    }

    protected $attributes = ['is_active' => true, 'position' => 0, 'max_flavors' => 1, 'flavor_price_rule' => 'average'];

    protected function casts(): array
    {
        return ['is_active' => 'boolean', 'position' => 'integer', 'max_flavors' => 'integer', 'flavor_price_rule' => FlavorPriceRule::class];
    }

    public function products(): HasMany
    {
        return $this->hasMany(Product::class)->orderBy('position')->orderBy('name');
    }

    public function sizes(): HasMany
    {
        return $this->hasMany(CategorySize::class)->ordered();
    }

    /** "3 tamanhos, até 2 sabores"; vazio quando a categoria não usa nada disso. */
    public function choicesSummary(): string
    {
        $flavors = $this->sizes->max('max_flavors') ?? $this->max_flavors;

        return implode(', ', array_filter([
            $this->sizes->isEmpty() ? null : trans_choice('{1} 1 tamanho|[2,*] :count tamanhos', $this->sizes->count()),
            $flavors > 1 ? "até {$flavors} sabores" : null,
        ]));
    }

    public function scopeOrdered(Builder $query): void
    {
        $query->orderBy('position')->orderBy('name');
    }

    public function scopeActive(Builder $query): void
    {
        $query->where('is_active', true);
    }
}
