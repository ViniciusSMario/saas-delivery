<?php

namespace App\Modules\Cash\Models;

use App\Modules\Access\Models\User;
use App\Support\Casts\MoneyCast;
use App\Support\Money;
use App\Tenancy\TenantModel;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Acerto do entregador: o dinheiro das entregas que ele trouxe para o caixa. */
class CourierSettlement extends TenantModel
{
    public const UPDATED_AT = null;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['orders_count' => 'integer', 'expected_cents' => MoneyCast::class, 'change_cents' => MoneyCast::class, 'received_cents' => MoneyCast::class];
    }

    public function courier(): BelongsTo
    {
        return $this->belongsTo(User::class, 'courier_id');
    }

    public function receiver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'received_by');
    }

    /** Positivo: sobrou; negativo: faltou. */
    public function difference(): Money
    {
        return $this->received_cents->subtract($this->expected_cents);
    }
}
