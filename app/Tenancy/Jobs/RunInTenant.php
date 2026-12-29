<?php

namespace App\Tenancy\Jobs;

use App\Tenancy\Enums\TenantStatus;
use App\Tenancy\Exceptions\MissingTenantForJob;
use App\Tenancy\Models\Tenant;
use App\Tenancy\TenantContext;
use Closure;
use Illuminate\Support\Facades\Log;

class RunInTenant
{
    public const PAYLOAD_KEY = 'tenant_id';

    public function handle(object $job, Closure $next): mixed
    {
        $tenantId = $job->job?->payload()[self::PAYLOAD_KEY] ?? null;
        $tenant = $tenantId ? Tenant::withTrashed()->find($tenantId) : null;

        if ($tenant === null) {
            throw MissingTenantForJob::onHandle($job::class);
        }

        // Tenant excluído depois do despacho (ex.: job com delay): não há mais schema
        // nem equipe para avisar. O job é descartado, sem ir para failed_jobs.
        if ($tenant->trashed() || $tenant->status === TenantStatus::Deleted) {
            Log::info('Job descartado: tenant excluído depois do despacho.', [
                'job' => $job::class,
                'tenant_id' => $tenant->getKey(),
            ]);

            return null;
        }

        return app(TenantContext::class)->run($tenant, fn () => $next($job));
    }
}
