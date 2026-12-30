<?php

namespace App\Modules\Fiscal\Models;

use App\Modules\Fiscal\TaxRegime;
use App\Tenancy\TenantModel;

/** Dados do emitente além do cadastro do estabelecimento: uma única linha por schema. */
class FiscalSettings extends TenantModel
{
    protected $fillable = ['tax_regime', 'state_registration', 'city_code'];

    protected function casts(): array
    {
        return ['tax_regime' => TaxRegime::class];
    }

    public static function current(): self
    {
        return static::query()->first() ?? new static;
    }
}
