<?php

namespace App\Livewire\Platform;

use App\Livewire\Tenant\Concerns\Toasts;
use App\Platform\Models\PlatformAuditLog;
use App\Platform\SystemHealth;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

/** Saúde da plataforma: as verificações de SystemHealth e as tarefas da fila que falharam. */
#[Layout('components.layouts.platform')]
#[Title('Saúde do sistema')]
class Health extends Component
{
    use Toasts;

    public function retry(string $uuid): void
    {
        $this->authorize('platform.manage-tenants');
        $job = $this->failedJob($uuid);

        Artisan::call('queue:retry', ['id' => [$uuid]]);
        PlatformAuditLog::record('queue.retried', $job['name'], ['fila' => $job['queue']]);
        $this->toast('Tarefa devolvida para a fila.');
    }

    public function forget(string $uuid): void
    {
        $this->authorize('platform.manage-tenants');
        $job = $this->failedJob($uuid);

        Artisan::call('queue:forget', ['id' => $uuid]);
        PlatformAuditLog::record('queue.forgotten', $job['name'], ['fila' => $job['queue'], 'erro' => $job['error']]);
        $this->toast('Tarefa descartada.', 'info');
    }

    /** @return array{uuid: string, name: string, queue: string, error: string, failed_at: string} */
    private function failedJob(string $uuid): array
    {
        $row = DB::connection('central')->table('failed_jobs')->where('uuid', $uuid)->first();
        abort_unless($row, 404);

        return self::describe($row);
    }

    /** Nome curto da tarefa e a primeira linha do erro. */
    public static function describe(object $row): array
    {
        $payload = json_decode($row->payload, true) ?: [];

        return [
            'uuid' => $row->uuid,
            'name' => class_basename($payload['displayName'] ?? 'Tarefa'),
            'queue' => $row->queue,
            'error' => Str::limit(strtok((string) $row->exception, "\n") ?: '', 220),
            'failed_at' => $row->failed_at,
        ];
    }

    public function render(SystemHealth $health)
    {
        return view('livewire.platform.health', [
            'checks' => $health->checks(),
            'failed' => DB::connection('central')->table('failed_jobs')->latest('failed_at')->limit(20)->get()->map(fn ($row) => self::describe($row)),
        ]);
    }
}
