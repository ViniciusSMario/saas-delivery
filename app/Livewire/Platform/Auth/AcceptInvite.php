<?php

namespace App\Livewire\Platform\Auth;

use App\Platform\Models\PlatformAuditLog;
use App\Platform\Models\PlatformUser;
use App\Platform\TeamInvites;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Component;

/** Link do convite da equipe: a pessoa escolhe a senha e segue para o login (com 2FA). */
#[Layout('components.layouts.guest', ['brand' => 'Admin da plataforma', 'eyebrow' => 'Equipe do SaaS'])]
#[Title('Escolher senha')]
class AcceptInvite extends Component
{
    #[Locked]
    public int $memberId;

    public string $password = '';

    public string $password_confirmation = '';

    public function mount(PlatformUser $member, ?string $v = null): void
    {
        // A rota já confere a assinatura e a validade; aqui, se o link ainda é desta senha.
        $v ??= (string) request()->query('v');
        abort_unless($member->is_active && hash_equals(TeamInvites::version($member), $v), 403, 'Este convite já foi usado ou não vale mais. Peça um novo para a equipe.');

        $this->memberId = $member->id;
    }

    public function save(): void
    {
        $this->validate(['password' => ['required', 'string', 'min:12', 'confirmed']], [], ['password' => 'senha']);

        $member = PlatformUser::findOrFail($this->memberId);
        $member->update(['password' => $this->password]);
        PlatformAuditLog::record('team.joined', $member->name, [], actor: $member->email);

        session()->flash('status', 'Senha definida. Entre com o seu e-mail e a senha nova; em seguida, configure o autenticador.');
        $this->redirectRoute('platform.login');
    }

    public function render()
    {
        return view('livewire.platform.auth.accept-invite', ['member' => PlatformUser::findOrFail($this->memberId)]);
    }
}
