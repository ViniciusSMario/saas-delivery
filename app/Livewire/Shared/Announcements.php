<?php

namespace App\Livewire\Shared;

use App\Platform\Models\Announcement;
use App\Platform\Models\AnnouncementDismissal;
use Illuminate\Support\Facades\Auth;
use Livewire\Component;

/**
 * Avisos da equipe da plataforma no topo do painel do estabelecimento, com "Entendi" para
 * quem já leu. Fica fora de App\Livewire\Tenant de propósito: é a ponte que lê dados da
 * plataforma (as telas do estabelecimento não usam App\Platform).
 */
class Announcements extends Component
{
    public function dismiss(int $id): void
    {
        $announcement = Announcement::query()->live()->where('dismissible', true)->findOrFail($id);

        AnnouncementDismissal::query()->insertOrIgnore([
            'announcement_id' => $announcement->id,
            'tenant_id' => tenant()->id,
            'user_id' => Auth::id(),
            'created_at' => now(),
        ]);
    }

    public function render()
    {
        return view('livewire.shared.announcements', [
            'announcements' => Announcement::for(tenant(), Auth::user()),
        ]);
    }
}
