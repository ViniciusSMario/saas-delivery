<?php

namespace App\Livewire\Platform;

use App\Livewire\Tenant\Concerns\Toasts;
use App\Platform\Models\PlatformAuditLog;
use App\Platform\Models\PlatformUser;
use App\Platform\TeamInvites;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

/**
 * Equipe da plataforma: convite por e-mail, perfil (admin ou suporte), desativar e zerar o 2FA.
 * Sempre sobra pelo menos um admin ativo, e ninguém tira o próprio acesso.
 */
#[Layout('components.layouts.platform')]
#[Title('Equipe')]
class Team extends Component
{
    use Toasts;

    public const ROLES = [
        PlatformUser::ROLE_ADMIN => ['Admin', 'Faz tudo: cria e suspende estabelecimentos, cobrança, planos, equipe e avisos.'],
        PlatformUser::ROLE_SUPPORT => ['Suporte', 'Consulta tudo e entra como suporte nos estabelecimentos; não altera nada.'],
    ];

    public bool $inviting = false;

    public string $name = '';

    public string $email = '';

    public string $role = PlatformUser::ROLE_SUPPORT;

    public function boot(): void
    {
        $this->authorize('platform.manage-tenants');
    }

    public function invite(): void
    {
        $this->email = mb_strtolower(trim($this->email));
        $this->validate([
            'name' => ['required', 'string', 'max:100'],
            'email' => ['required', 'email', 'max:255', Rule::unique('central.platform_users', 'email')],
            'role' => ['required', Rule::in(array_keys(self::ROLES))],
        ], ['email.unique' => 'Já tem alguém da equipe com esse e-mail.'], ['name' => 'nome', 'email' => 'e-mail', 'role' => 'perfil']);

        $member = TeamInvites::invite($this->name, $this->email, $this->role);
        PlatformAuditLog::record('team.invited', $member->name, ['email' => $member->email, 'perfil' => self::ROLES[$member->role][0]]);

        $this->reset('inviting', 'name', 'email', 'role');
        $this->toast("Convite enviado para {$member->email}.");
    }

    public function resendInvite(int $id): void
    {
        $member = PlatformUser::findOrFail($id);
        abort_unless(TeamInvites::pending($member), 422);

        TeamInvites::send($member);
        PlatformAuditLog::record('team.invite_resent', $member->name, ['email' => $member->email]);
        $this->toast("Convite reenviado para {$member->email}.");
    }

    public function setRole(int $id, string $role): void
    {
        abort_unless(isset(self::ROLES[$role]), 422);
        $member = PlatformUser::findOrFail($id);

        if ($member->role === $role) {
            return;
        }

        $this->guardOwnAccess($member, 'mudar o próprio perfil');
        $this->guardLastAdmin($member);

        $member->update(['role' => $role]);
        PlatformAuditLog::record('team.updated', $member->name, ['perfil' => self::ROLES[$role][0]]);
        $this->toast("{$member->name} agora é ".mb_strtolower(self::ROLES[$role][0]).'.');
    }

    public function toggleActive(int $id): void
    {
        $member = PlatformUser::findOrFail($id);

        if ($member->is_active) {
            $this->guardOwnAccess($member, 'desativar o próprio acesso');
            $this->guardLastAdmin($member);
        }

        $member->update(['is_active' => ! $member->is_active]);
        $member->is_active
            ? PlatformAuditLog::record('team.reactivated', $member->name, ['email' => $member->email])
            : PlatformAuditLog::record('team.deactivated', $member->name, ['email' => $member->email]);

        $this->toast($member->is_active ? "{$member->name} pode entrar de novo." : "{$member->name} não entra mais no admin.", 'info');
    }

    /** Celular perdido ou trocado: no próximo login a pessoa configura o autenticador de novo. */
    public function resetTwoFactor(int $id): void
    {
        $member = PlatformUser::findOrFail($id);
        $member->update(['two_factor_secret' => null, 'two_factor_confirmed_at' => null]);
        PlatformAuditLog::record('team.two_factor_reset', $member->name, ['email' => $member->email]);
        $this->toast("2FA de {$member->name} zerado: no próximo login, configura o autenticador de novo.");
    }

    private function guardOwnAccess(PlatformUser $member, string $what): void
    {
        if ($member->id === Auth::guard('platform')->id()) {
            throw ValidationException::withMessages(['team' => "Você não pode {$what}. Peça para outro admin."]);
        }
    }

    private function guardLastAdmin(PlatformUser $member): void
    {
        $admins = PlatformUser::where('role', PlatformUser::ROLE_ADMIN)->where('is_active', true)->whereKeyNot($member->id)->count();

        if ($member->role === PlatformUser::ROLE_ADMIN && $member->is_active && $admins === 0) {
            throw ValidationException::withMessages(['team' => 'Precisa ficar pelo menos um admin ativo.']);
        }
    }

    public function render()
    {
        return view('livewire.platform.team', [
            'members' => PlatformUser::query()->orderByDesc('is_active')->orderBy('role')->orderBy('name')->get(),
            'me' => Auth::guard('platform')->id(),
        ]);
    }
}
