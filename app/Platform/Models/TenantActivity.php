<?php

namespace App\Platform\Models;

use App\Support\Casts\MoneyCast;
use App\Tenancy\Models\Tenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Retrato do uso de um estabelecimento (App\Platform\TenantActivityCollector). */
class TenantActivity extends Model
{
    public $timestamps = false;

    public $incrementing = false;

    protected $connection = 'central';

    protected $table = 'tenant_activity';

    protected $primaryKey = 'tenant_id';

    protected $keyType = 'string';

    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'revenue_30d_cents' => MoneyCast::class,
            'last_order_at' => 'datetime',
            'last_login_at' => 'datetime',
            'collected_at' => 'datetime',
        ];
    }

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }

    public function onboardingComplete(): bool
    {
        return $this->onboarding_total > 0 && $this->onboarding_done >= $this->onboarding_total;
    }
}
