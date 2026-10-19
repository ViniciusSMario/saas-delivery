<?php

namespace App\Platform\Console;

use App\Platform\Backups\TenantBackups;
use App\Platform\Models\TenantBackup;
use App\Tenancy\Console\TenantCommand;
use App\Tenancy\Models\Tenant;
use Carbon\CarbonImmutable;
use Illuminate\Support\LazyCollection;

/**
 * Backup de um ou de todos os estabelecimentos ativos/suspensos.
 *
 * --catch-up (o que o agendador usa, de hora em hora): só faz o backup diário de quem ainda
 * não tem um hoje, e só a partir das 03:00. Com o servidor no ar, roda às 03:00; se ele estava
 * fora nesse horário, o backup do dia sai na primeira hora em que voltar.
 */
class TenantsBackup extends TenantCommand
{
    public const DAILY_FROM_HOUR = 3;

    protected $signature = 'tenants:backup {--tenant= : slug (padrão: todos)} {--kind=manual : daily ou manual} {--catch-up : backup diário só de quem ainda não tem um hoje (a partir das 03:00)}';

    protected $description = 'Faz backup do schema e dos arquivos de cada estabelecimento';

    public function handle(TenantBackups $backups): int
    {
        $kind = $this->option('kind') === 'daily' || $this->option('catch-up') ? 'daily' : 'manual';

        if ($this->option('catch-up') && (now('America/Sao_Paulo')->hour < self::DAILY_FROM_HOUR || $this->tenants()->isEmpty())) {
            return self::SUCCESS;
        }

        return $this->eachTenant('backup_command', function (Tenant $tenant) use ($backups, $kind) {
            $backup = $backups->create($tenant, $kind, 'console');

            return "backup #{$backup->id} ({$backup->humanSize()})";
        });
    }

    /** Com --catch-up, só quem ainda não tem backup diário concluído hoje (dia de Brasília). */
    protected function tenants(): LazyCollection
    {
        $tenants = parent::tenants();

        if (! $this->option('catch-up')) {
            return $tenants;
        }

        $since = CarbonImmutable::now('America/Sao_Paulo')->startOfDay()->utc();
        $done = TenantBackup::query()->done()->where('kind', 'daily')->where('created_at', '>=', $since)->pluck('tenant_id')->flip();

        return $tenants->reject(fn (Tenant $tenant) => $done->has($tenant->id));
    }
}
