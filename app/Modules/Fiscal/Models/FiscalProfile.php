<?php

namespace App\Modules\Fiscal\Models;

use App\Modules\Fiscal\FiscalCodes;
use App\Modules\Fiscal\TaxRegime;
use App\Modules\Menu\Models\AddonGroup;
use App\Modules\Menu\Models\Category;
use App\Modules\Menu\Models\Product;
use App\Tenancy\TenantModel;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Grupo fiscal: a tributação que vários itens do cardápio têm em comum (ex.: "Refrigerantes").
 * O produto usa o dele ou, sem um próprio, o da categoria. O adicional segue o produto, a não
 * ser que o grupo de adicionais tenha um próprio. O combo é dividido entre os seus produtos.
 */
class FiscalProfile extends TenantModel
{
    protected $fillable = [
        'name', 'ncm', 'cest', 'origin', 'cfop', 'icms_code', 'icms_rate', 'icms_reduction',
        'pis_cofins_cst', 'ibs_cbs_class',
    ];

    protected $attributes = ['origin' => 0];

    protected function casts(): array
    {
        return ['origin' => 'integer', 'icms_rate' => 'decimal:2', 'icms_reduction' => 'decimal:2'];
    }

    public function categories(): HasMany
    {
        return $this->hasMany(Category::class);
    }

    public function products(): HasMany
    {
        return $this->hasMany(Product::class);
    }

    public function addonGroups(): HasMany
    {
        return $this->hasMany(AddonGroup::class);
    }

    /** @return list<string> o que impede usar o grupo no regime atual */
    public function issues(TaxRegime $regime): array
    {
        return array_values(array_filter([
            FiscalCodes::acceptsIcms($regime, $this->icms_code) ? null
                : ($regime->usesCsosn() ? 'usa CST, e o regime atual pede CSOSN' : 'usa CSOSN, e o regime atual pede CST'),
            $regime->requiresIbsCbs() && ! $this->ibs_cbs_class ? 'falta o código de IBS e CBS (cClassTrib)' : null,
        ]));
    }
}
