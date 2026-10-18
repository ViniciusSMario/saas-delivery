<?php

namespace App\Livewire\Platform;

use App\Platform\Models\PlatformAuditLog;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

/** Registro geral: o que cada pessoa da equipe fez no admin, em todos os estabelecimentos. */
#[Layout('components.layouts.platform')]
#[Title('Registro')]
class AuditLog extends Component
{
    use WithPagination;

    #[Url(as: 'quem')]
    public string $actor = '';

    #[Url(as: 'acao')]
    public string $action = '';

    #[Url(as: 'q')]
    public string $search = '';

    public function updated(): void
    {
        $this->resetPage();
    }

    public function render()
    {
        $logs = PlatformAuditLog::query()
            ->with('tenant')
            ->when($this->actor !== '', fn ($q) => $q->where('actor', $this->actor))
            ->when($this->action !== '', fn ($q) => str_ends_with($this->action, '.')
                ? $q->where('action', 'like', $this->action.'%')
                : $q->where('action', $this->action))
            ->when(trim($this->search) !== '', fn ($q) => $q->whereRaw('lower(subject) like ?', ['%'.mb_strtolower(trim($this->search)).'%']))
            ->latest('created_at')->latest('id')
            ->paginate(50);

        return view('livewire.platform.audit-log', [
            'logs' => $logs,
            'actors' => PlatformAuditLog::query()->whereNotNull('actor')->distinct()->orderBy('actor')->pluck('actor'),
            'groups' => [
                'Estabelecimentos' => collect(PlatformAuditLog::LABELS)->reject(fn ($l, $key) => str_contains($key, '.'))->all(),
                'Plataforma' => ['plan.' => 'Planos (todas)', 'team.' => 'Equipe (todas)', 'announcement.' => 'Avisos (todas)', 'queue.' => 'Fila (todas)'],
            ],
        ]);
    }
}
