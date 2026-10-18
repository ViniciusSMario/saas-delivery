<?php

namespace App\Platform;

use App\Modules\Access\Models\User;
use App\Modules\Establishment\Onboarding;
use App\Modules\Menu\Models\Product;
use App\Modules\Orders\Enums\OrderStatus;
use App\Modules\Orders\Models\Order;
use App\Platform\Models\TenantActivity;
use App\Support\Money;
use App\Tenancy\Enums\TenantStatus;
use App\Tenancy\Models\Tenant;
use App\Tenancy\TenantContext;
use Throwable;

/**
 * Lê do schema de cada estabelecimento o retrato do uso (pedidos, último pedido, primeiros
 * passos, último acesso) e guarda no banco central, em tenant_activity. Roda de hora em
 * hora (platform:collect-activity) e na hora em que alguém abre o estabelecimento no admin.
 */
class TenantActivityCollector
{
    public function __construct(private readonly TenantContext $context)
    {
    }

    /** Estabelecimentos com schema pronto para ler. */
    public static function readable(Tenant $tenant): bool
    {
        return in_array($tenant->status, [TenantStatus::Active, TenantStatus::Suspended], true);
    }

    public function collect(Tenant $tenant): ?TenantActivity
    {
        if (! self::readable($tenant)) {
            return null;
        }

        $data = $this->context->run($tenant, function () {
            $sold = Order::query()->where('status', '!=', OrderStatus::Cancelled->value);
            $progress = app(Onboarding::class)->progress();

            return [
                'orders_month' => (clone $sold)->where('created_at', '>=', now()->startOfMonth())->count(),
                'orders_30d' => (clone $sold)->where('created_at', '>=', now()->subDays(30))->count(),
                'revenue_30d_cents' => (int) (clone $sold)->where('created_at', '>=', now()->subDays(30))->sum('total_cents'),
                'last_order_at' => (clone $sold)->max('created_at'),
                'products' => Product::query()->count(),
                'active_users' => User::query()->where('is_active', true)->count(),
                'onboarding_done' => $progress['done'],
                'onboarding_total' => $progress['total'],
                'last_login_at' => User::query()->max('last_login_at'),
            ];
        });

        return TenantActivity::updateOrCreate(
            ['tenant_id' => $tenant->id],
            [...$data, 'revenue_30d_cents' => Money::cents($data['revenue_30d_cents']), 'collected_at' => now()],
        );
    }

    /** @return array{collected: int, failed: list<string>} */
    public function collectAll(): array
    {
        $collected = 0;
        $failed = [];

        Tenant::query()->whereIn('status', [TenantStatus::Active->value, TenantStatus::Suspended->value])
            ->orderBy('created_at')
            ->each(function (Tenant $tenant) use (&$collected, &$failed) {
                try {
                    $this->collect($tenant);
                    $collected++;
                } catch (Throwable $e) {
                    report($e);
                    $failed[] = $tenant->slug;
                }
            });

        return ['collected' => $collected, 'failed' => $failed];
    }
}
