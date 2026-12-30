<?php

namespace App\Platform\Console;

use App\Platform\Backups\Offsite;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Facades\Storage;
use Throwable;

/**
 * Backup do banco inteiro (plataforma + todos os estabelecimentos) num arquivo só,
 * para recuperar tudo se o servidor sumir. Fica em backups/database/ e vai para o bucket.
 */
class PlatformBackupDatabase extends Command
{
    protected $signature = 'platform:backup-database {--catch-up : só se ainda não tem o backup de hoje (a partir das 02:00)}';

    protected $description = 'Faz o backup do banco inteiro (pg_dump) e mantém os mais recentes';

    public function handle(Offsite $offsite): int
    {
        $disk = Storage::disk('backups');

        // Agendado de hora em hora com --catch-up: um por dia, recuperando o horário perdido.
        if ($this->option('catch-up')) {
            $today = now('America/Sao_Paulo');
            $sinceMidnight = $today->copy()->startOfDay()->utc();
            $done = collect($disk->files('database'))->sort()->last(fn ($file) => $disk->lastModified($file) >= $sinceMidnight->getTimestamp());

            if ($today->hour < 2) {
                return self::SUCCESS;
            }

            // Já tem o de hoje: só refaz a cópia externa, se ela falhou antes.
            if ($done) {
                return $this->copyOffsite($offsite, $done) ? self::SUCCESS : self::FAILURE;
            }
        }

        $path = 'database/database-'.now()->format('Ymd-His').'.dump';
        $disk->makeDirectory('database');
        $db = config('database.connections.central');

        $result = Process::timeout(config('platform.backups.timeout'))
            ->env(['PGPASSWORD' => (string) $db['password']])
            ->run(['pg_dump', '--format=custom', '--no-owner', '--no-privileges', '--file='.$disk->path($path),
                '--host='.$db['host'], '--port='.$db['port'], '--username='.$db['username'], '--dbname='.$db['database']]);

        if ($result->failed()) {
            $disk->delete($path);
            $this->components->error('pg_dump falhou: '.trim($result->errorOutput()));

            return self::FAILURE;
        }

        $copied = $this->copyOffsite($offsite, $path);

        // Retenção: os N mais recentes (no servidor e no bucket).
        $old = collect($disk->files('database'))->sort()->reverse()->slice(config('platform.backups.keep_database'));

        foreach ($old as $file) {
            $disk->delete($file);

            if ($offsite->enabled()) {
                rescue(fn () => $offsite->delete($file));
            }
        }

        $size = number_format($disk->size($path) / 1024 / 1024, 1, ',', '.');
        $this->components->info("Banco salvo em {$path} ({$size} MB)".($offsite->enabled() && $copied ? ', com cópia no bucket.' : '.'));

        return $copied ? self::SUCCESS : self::FAILURE;
    }

    /** Falhou: avisa (log/Sentry e tela de saúde) e a rotina da próxima hora tenta de novo. */
    private function copyOffsite(Offsite $offsite, string $file): bool
    {
        if (! $offsite->enabled() || $offsite->lastDatabaseCopy() === $file) {
            return true;
        }

        try {
            $offsite->upload($file);
            $offsite->noteDatabaseCopy($file);

            return true;
        } catch (Throwable $e) {
            report($e);
            $this->components->error('O backup foi feito, mas a cópia externa falhou: '.$e->getMessage());

            return false;
        }
    }
}
