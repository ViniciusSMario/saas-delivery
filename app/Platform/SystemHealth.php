<?php

namespace App\Platform;

use App\Platform\Backups\Offsite;
use App\Platform\Models\TenantActivity;
use App\Platform\Models\TenantBackup;
use App\Tenancy\Enums\TenantStatus;
use App\Tenancy\Models\Tenant;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Throwable;

/**
 * Verificações da saúde da plataforma para o admin: fila, agendador, backups, cobrança,
 * estabelecimentos presos na criação e espaço em disco. Cada uma diz ok, atenção ou problema.
 */
class SystemHealth
{
    public const OK = 'ok';

    public const WARNING = 'warning';

    public const ERROR = 'error';

    public function __construct(private readonly Offsite $offsite)
    {
    }

    /** @return list<array{key: string, title: string, status: string, message: string, details?: list<string>}> */
    public function checks(): array
    {
        return array_values(array_filter([
            $this->failedJobs(),
            $this->queueSize(),
            $this->scheduler(),
            $this->backups(),
            $this->databaseBackup(),
            $this->offsiteBackups(),
            $this->billing(),
            $this->push(),
            $this->webhooks(),
            $this->stuckTenants(),
            $this->disk(),
            $this->legal(),
        ]));
    }

    /** Pior situação entre as verificações (para o aviso no Início). */
    public function summary(): array
    {
        $checks = collect($this->checks());

        return [
            'errors' => $checks->where('status', self::ERROR)->count(),
            'warnings' => $checks->where('status', self::WARNING)->count(),
        ];
    }

    private function failedJobs(): array
    {
        $count = DB::connection('central')->table('failed_jobs')->count();
        $recent = DB::connection('central')->table('failed_jobs')->where('failed_at', '>=', now()->subDay())->count();

        return [
            'key' => 'failed_jobs',
            'title' => 'Tarefas com falha na fila',
            'status' => $recent > 0 ? self::ERROR : ($count > 0 ? self::WARNING : self::OK),
            'message' => $count === 0
                ? 'Nenhuma tarefa falhou (e-mails, impressão, backups, avisos).'
                : "{$count} tarefa(s) falharam".($recent ? ", {$recent} nas últimas 24 horas" : '').'. Veja abaixo e reprocesse ou descarte.',
        ];
    }

    private function queueSize(): array
    {
        try {
            $size = Queue::size();
        } catch (Throwable $e) {
            return ['key' => 'queue', 'title' => 'Fila', 'status' => self::ERROR, 'message' => 'Não deu para ler a fila: '.$e->getMessage()];
        }

        return [
            'key' => 'queue',
            'title' => 'Fila de tarefas',
            'status' => $size > 500 ? self::ERROR : ($size > 100 ? self::WARNING : self::OK),
            'message' => $size === 0 ? 'Nada esperando.' : "{$size} tarefa(s) esperando. Se só cresce, o worker (container queue) pode estar parado.",
        ];
    }

    /** O agendador roda platform:collect-activity de hora em hora: leitura velha = agendador parado. */
    private function scheduler(): array
    {
        $last = TenantActivity::query()->max('collected_at');
        $hours = $last ? now()->diffInHours($last, true) : null;

        return [
            'key' => 'scheduler',
            'title' => 'Agendador',
            'status' => $last === null ? self::WARNING : ($hours >= 3 ? self::ERROR : self::OK),
            'message' => $last === null
                ? 'Ainda não rodou nenhuma vez a leitura de uso (platform:collect-activity).'
                : ($hours >= 3
                    ? 'A última rotina de hora em hora rodou há '.(int) $hours.' horas: o agendador (container scheduler) parece parado. Backups e cobrança dependem dele.'
                    : 'Rodando: última rotina '.Carbon::parse($last)->diffForHumans().'.'),
        ];
    }

    private function backups(): array
    {
        $active = Tenant::query()->whereIn('status', [TenantStatus::Active->value, TenantStatus::Suspended->value])->where('created_at', '<', now()->subDay());
        $withoutRecent = (clone $active)->whereDoesntHave('backups', fn ($q) => $q->done()->where('created_at', '>=', now()->subHours(36)))->pluck('slug');
        $failed = TenantBackup::query()->where('status', 'failed')->where('created_at', '>=', now()->subDays(7))->count();

        return [
            'key' => 'backups',
            'title' => 'Backups dos estabelecimentos',
            'status' => $withoutRecent->isNotEmpty() ? self::ERROR : ($failed ? self::WARNING : self::OK),
            'message' => $withoutRecent->isEmpty()
                ? 'Todos com backup nas últimas 36 horas'.($failed ? ", mas {$failed} backup(s) falharam nos últimos 7 dias." : '.')
                : $withoutRecent->count().' estabelecimento(s) sem backup nas últimas 36 horas.',
            'details' => $withoutRecent->take(10)->all(),
        ];
    }

    /** Backup do banco inteiro (platform:backup-database): o que recupera tudo num servidor novo. */
    private function databaseBackup(): array
    {
        $disk = Storage::disk('backups');
        $last = collect($disk->files('database'))->sort()->last();
        $hours = $last ? (int) now()->diffInHours(Carbon::createFromTimestamp($disk->lastModified($last)), true) : null;
        $copied = ! $this->offsite->enabled() || $this->offsite->lastDatabaseCopy() === $last;

        return [
            'key' => 'database_backup',
            'title' => 'Backup do banco inteiro',
            'status' => match (true) {
                $last === null => self::WARNING,
                $hours >= 36, ! $copied => self::ERROR,
                default => self::OK,
            },
            'message' => match (true) {
                $last === null => 'Ainda não foi feito nenhum (platform:backup-database, todo dia a partir das 02:00).',
                $hours >= 36 => "O último foi há {$hours} horas: o agendador pode estar parado ou o pg_dump falhando.",
                ! $copied => 'O mais recente não chegou ao armazenamento externo. Confira as variáveis AWS_*; a rotina tenta de novo a cada hora.',
                default => 'Feito nas últimas 36 horas'.($this->offsite->enabled() ? ', com cópia externa.' : '.'),
            },
        ];
    }

    private function offsiteBackups(): ?array
    {
        if (! $this->offsite->enabled()) {
            return [
                'key' => 'offsite',
                'title' => 'Cópia dos backups fora do servidor',
                'status' => self::WARNING,
                'message' => 'Desligada (BACKUPS_OFFSITE_DISK vazio): se o servidor se perder, os backups vão junto.',
            ];
        }

        $pending = TenantBackup::query()->done()->whereNull('offsite_at')->where('created_at', '<', now()->subHours(6))->where('created_at', '>=', now()->subDays(7))->count();

        return [
            'key' => 'offsite',
            'title' => 'Cópia dos backups fora do servidor',
            'status' => $pending ? self::WARNING : self::OK,
            'message' => $pending ? "{$pending} backup(s) dos últimos 7 dias ainda não foram copiados." : 'Backups copiados para o armazenamento externo.',
        ];
    }

    /** Só em produção: sem gateway de verdade ninguém consegue pagar, e o teste grátis acaba em suspensão. */
    private function billing(): ?array
    {
        if (! app()->isProduction()) {
            return null;
        }

        $asaas = config('services.asaas');

        [$status, $message] = match (true) {
            config('platform.billing.driver') !== 'asaas' => [self::ERROR, 'Desligada (BILLING_DRIVER diferente de asaas): ninguém consegue assinar, e as contas são suspensas quando o teste grátis acaba.'],
            blank($asaas['key']) => [self::ERROR, 'Falta a chave do Asaas (ASAAS_API_KEY): ninguém consegue assinar.'],
            blank($asaas['webhook_token']) => [self::ERROR, 'Falta o ASAAS_WEBHOOK_TOKEN: os pagamentos não são confirmados.'],
            str_contains((string) $asaas['url'], 'sandbox') => [self::ERROR, 'O Asaas está no ambiente de testes (ASAAS_URL com "sandbox"): nenhum dinheiro é cobrado.'],
            default => [self::OK, 'Asaas em produção, com chave e token do webhook.'],
        };

        return ['key' => 'billing', 'title' => 'Cobrança das assinaturas', 'status' => $status, 'message' => $message];
    }

    private function push(): ?array
    {
        if (config('push.driver') === 'fake') {
            return null;
        }

        $ready = filled(config('push.vapid.public_key')) && filled(config('push.vapid.private_key'));

        return [
            'key' => 'push',
            'title' => 'Notificações no celular',
            'status' => $ready ? self::OK : self::ERROR,
            'message' => $ready ? 'Chaves configuradas.' : 'Faltam as chaves VAPID no .env (php artisan push:vapid): nem o cliente nem a equipe recebem avisos.',
        ];
    }

    private function webhooks(): array
    {
        $stuck = DB::connection('central')->table('billing_events')->whereNull('processed_at')->where('created_at', '<', now()->subMinutes(15))->count();

        return [
            'key' => 'webhooks',
            'title' => 'Avisos do gateway de cobrança',
            'status' => $stuck ? self::ERROR : self::OK,
            'message' => $stuck ? "{$stuck} aviso(s) de pagamento recebidos e não processados há mais de 15 minutos." : 'Todos os avisos de pagamento foram processados.',
        ];
    }

    private function stuckTenants(): array
    {
        $stuck = Tenant::query()->where(fn ($q) => $q->where('status', TenantStatus::Failed->value)
            ->orWhere(fn ($q) => $q->whereIn('status', [TenantStatus::Provisioning->value, TenantStatus::Restoring->value])->where('updated_at', '<', now()->subMinutes(15))))
            ->pluck('slug');

        return [
            'key' => 'tenants',
            'title' => 'Estabelecimentos presos',
            'status' => $stuck->isNotEmpty() ? self::ERROR : self::OK,
            'message' => $stuck->isEmpty() ? 'Nenhum com falha na criação ou restauração parada.' : $stuck->count().' com falha na criação ou parado em criação/restauração.',
            'details' => $stuck->take(10)->all(),
        ];
    }

    private function legal(): array
    {
        $legal = config('platform.legal');
        $missing = collect(['name' => 'nome', 'document' => 'CPF/CNPJ', 'address' => 'endereço', 'city' => 'foro', 'email' => 'contato', 'providers' => 'provedores'])
            ->filter(fn (string $label, string $key) => blank($legal[$key]));

        return [
            'key' => 'legal',
            'title' => 'Termos de uso e privacidade',
            'status' => $missing->isEmpty() && $legal['reviewed'] ? self::OK : self::WARNING,
            'message' => match (true) {
                $missing->isNotEmpty() => 'Falta preencher no .env (LEGAL_*): '.$missing->implode(', ').'.',
                ! $legal['reviewed'] => 'As páginas mostram a faixa de rascunho. Depois da revisão de um advogado, use LEGAL_REVIEWED=true.',
                default => 'Preenchidos e revisados.',
            },
        ];
    }

    private function disk(): array
    {
        $free = @disk_free_space(storage_path());
        $total = @disk_total_space(storage_path());

        if (! $free || ! $total) {
            return ['key' => 'disk', 'title' => 'Espaço em disco', 'status' => self::WARNING, 'message' => 'Não deu para ler o espaço livre.'];
        }

        $percent = (int) round($free * 100 / $total);

        return [
            'key' => 'disk',
            'title' => 'Espaço em disco',
            'status' => $percent < 10 ? self::ERROR : ($percent < 20 ? self::WARNING : self::OK),
            'message' => number_format($free / 1073741824, 1, ',', '.').' GB livres de '.number_format($total / 1073741824, 1, ',', '.')." GB ({$percent}%). Fotos e backups ficam aqui.",
        ];
    }
}
