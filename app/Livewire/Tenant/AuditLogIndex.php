<?php

namespace App\Livewire\Tenant;

use App\Modules\Access\AuditText;
use App\Modules\Access\Models\AuditLog;
use App\Modules\Establishment\Models\Setting;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\WithPagination;

#[Title('Auditoria')]
class AuditLogIndex extends Component
{
    use WithPagination;

    public function render()
    {
        $logs = AuditLog::with('user')->latest('created_at')->latest('id')->paginate(30);

        return view('livewire.tenant.audit-log-index', [
            'logs' => $logs,
            'subjects' => AuditText::subjects($logs->items()),
            'timezone' => Setting::read('timezone', 'America/Sao_Paulo'),
        ]);
    }
}
