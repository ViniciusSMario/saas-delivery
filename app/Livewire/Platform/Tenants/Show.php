<?php

namespace App\Livewire\Platform\Tenants;

use App\Modules\Access\Models\User;
use App\Modules\Establishment\Onboarding;
use App\Platform\Actions\ChangeTenantStatus;
use App\Platform\Actions\SelfSignup;
use App\Platform\Actions\SupportImpersonation;
use App\Platform\Models\SupportAccess;
use App\Tenancy\TenantContext;
use App\Platform\Actions\TenantDeletion;
use App\Platform\Backups\TenantBackups;
use App\Platform\Billing\Subscriptions;
use App\Platform\Models\Invoice;
use App\Platform\Models\Plan;
use App\Platform\Models\TenantBackup;
use App\Platform\TenantActivityCollector;
use App\Support\TaxId;
use App\Tenancy\Models\Tenant;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Component;
use Throwable;

#[Layout('components.layouts.platform')]
class Show extends Component
{
    #[Locked]
    public string $tenantId;

    public string $reason = '';

    /** Para agendar a exclusão, digita-se o slug (evita clique por engano). */
    public string $confirmSlug = '';

    public ?int $planId = null;

    public ?int $supportUserId = null;

    public string $supportReason = '';

    // Dados do estabelecimento (edição pela equipe)
    public bool $editing = false;

    public string $name = '';

    public string $document = '';

    public string $billingEmail = '';

    public function mount(Tenant $tenant, TenantActivityCollector $collector): void
    {
        $this->tenantId = $tenant->id;
        $this->planId = $tenant->plan_id;

        // Números frescos ao abrir (a lista usa o retrato de hora em hora).
        try {
            $collector->collect($tenant);
        } catch (Throwable $e) {
            report($e);
        }
    }

    public function startEditing(): void
    {
        $this->authorize('platform.manage-tenants');
        $tenant = $this->tenant();
        $this->name = $tenant->name;
        $this->document = (string) $tenant->document;
        $this->billingEmail = (string) $tenant->billing_email;
        $this->resetErrorBag();
        $this->editing = true;
    }

    /**
     * Nome, CPF ou CNPJ e e-mail do responsável. Trocar o e-mail de quem ainda não confirmou reenvia o
     * link para o endereço novo (o caso de e-mail digitado errado no cadastro).
     */
    public function saveDetails(): void
    {
        $this->authorize('platform.manage-tenants');
        $this->billingEmail = mb_strtolower(trim($this->billingEmail));
        $this->validate([
            'name' => ['required', 'string', 'max:120'],
            'document' => ['nullable', fn ($attribute, $value, $fail) => TaxId::hasFormat($value) ? null : $fail('Informe um CPF (000.000.000-00) ou CNPJ (00.000.000/0000-00).')],
            'billingEmail' => ['required', 'email', 'max:255'],
        ], [], ['name' => 'nome', 'document' => 'CPF ou CNPJ', 'billingEmail' => 'e-mail']);

        $tenant = $this->tenant();
        $tenant->fill(['name' => trim($this->name), 'document' => $this->document ?: null, 'billing_email' => $this->billingEmail]);

        if (! $tenant->isDirty()) {
            $this->editing = false;

            return;
        }

        $changes = collect($tenant->getDirty())->mapWithKeys(fn ($value, $key) => [$key => ['antes' => $tenant->getOriginal($key), 'depois' => $value]])->all();
        $emailChanged = $tenant->isDirty('billing_email');
        $tenant->save();
        $tenant->recordEvent('details_updated', $changes, $this->actor());

        if ($emailChanged && ! $tenant->email_verified_at) {
            SelfSignup::sendVerification($tenant);
            $this->done("Dados salvos. Enviamos o link de confirmação para {$tenant->billing_email}.");

            return;
        }

        $this->done('Dados do estabelecimento salvos.');
    }

    /** Manda de novo o link de confirmação do e-mail do dono. */
    public function resendVerification(): void
    {
        $this->authorize('platform.manage-tenants');
        $tenant = $this->tenant();

        if (! $tenant->email_verified_at && $tenant->billing_email) {
            SelfSignup::sendVerification($tenant);
            $tenant->recordEvent('verification_resent', ['email' => $tenant->billing_email], $this->actor());
        }

        $this->done("Link de confirmação reenviado para {$tenant->billing_email}.");
    }

    /** "Entrar como suporte": abre o estabelecimento logado como um usuário dele (auditado). */
    public function impersonate(SupportImpersonation $support): void
    {
        $tenant = $this->tenant();
        abort_unless($tenant->isActive(), 422, 'Só dá para entrar num estabelecimento ativo.');

        $url = $support->start($tenant, Auth::guard('platform')->user(), (int) $this->supportUserId, $this->supportReason, request()->ip());

        $this->redirect($url);
    }

    public function suspend(ChangeTenantStatus $action): void
    {
        $this->authorize('platform.manage-tenants');
        $this->validate(['reason' => ['nullable', 'string', 'max:200']]);

        $action->suspend($this->tenant(), $this->actor(), $this->reason ?: null);
        $this->done('Estabelecimento suspenso.');
    }

    public function reactivate(ChangeTenantStatus $action): void
    {
        $this->authorize('platform.manage-tenants');

        $action->reactivate($this->tenant(), $this->actor());
        $this->done('Estabelecimento reativado.');
    }

    public function backupNow(TenantBackups $backups): void
    {
        $this->authorize('platform.manage-tenants');

        try {
            $backups->create($this->tenant(), 'manual', $this->actor());
        } catch (Throwable $e) {
            throw ValidationException::withMessages(['backup' => 'O backup falhou: '.$e->getMessage()]);
        }

        $this->done('Backup concluído.');
    }

    public function restore(int $backupId, TenantBackups $backups): void
    {
        $this->authorize('platform.manage-tenants');
        $backup = TenantBackup::where('tenant_id', $this->tenantId)->done()->findOrFail($backupId);

        try {
            $backups->restore($backup, $this->actor());
        } catch (Throwable $e) {
            throw ValidationException::withMessages(['backup' => 'A restauração falhou e nada foi alterado: '.$e->getMessage()]);
        }

        $this->done('Restaurado para '.$backup->created_at->timezone('America/Sao_Paulo')->format('d/m/Y H:i').'. O estado anterior ficou salvo como backup "antes da restauração".');
    }

    public function scheduleDeletion(TenantDeletion $deletion): void
    {
        $this->authorize('platform.manage-tenants');
        $this->resetErrorBag('confirmSlug');
        $tenant = $this->tenant();

        if ($this->confirmSlug !== $tenant->slug) {
            throw ValidationException::withMessages(['confirmSlug' => "Digite {$tenant->slug} para confirmar."]);
        }

        $deletion->schedule($tenant, $this->actor(), $this->reason ?: null);
        $this->done('Exclusão agendada para '.$tenant->deletion_scheduled_at->timezone('America/Sao_Paulo')->format('d/m/Y').'. O dono foi avisado por e-mail.');
    }

    public function cancelDeletion(TenantDeletion $deletion): void
    {
        $this->authorize('platform.manage-tenants');

        $deletion->cancel($this->tenant(), $this->actor());
        $this->done('Exclusão cancelada.');
    }

    public function setPlan(Subscriptions $subscriptions): void
    {
        $this->authorize('platform.manage-tenants');
        $plan = Plan::find($this->planId) ?? throw ValidationException::withMessages(['status' => 'Escolha um plano.']);

        $subscriptions->setPlan($this->tenant(), $plan, $this->actor());
        $this->done("Plano alterado para {$plan->name}.");
    }

    public function extendTrial(Subscriptions $subscriptions): void
    {
        $this->authorize('platform.manage-tenants');

        $subscriptions->extendTrial($this->tenant(), 7, $this->actor());
        $this->done('Teste grátis estendido por 7 dias.');
    }

    /** Suporte confirma o e-mail do dono manualmente (ex.: e-mail caiu no spam). */
    public function markEmailVerified(): void
    {
        $this->authorize('platform.manage-tenants');

        SelfSignup::markVerified($this->tenant(), $this->actor());
        $this->done('E-mail marcado como confirmado. O cardápio online está no ar.');
    }

    public function makeCourtesy(Subscriptions $subscriptions): void
    {
        $this->authorize('platform.manage-tenants');

        $subscriptions->makeCourtesy($this->tenant(), $this->actor());
        $this->done('Estabelecimento em cortesia: sem cobrança.');
    }

    private function done(string $message): void
    {
        session()->flash('status', $message);
        $this->redirectRoute('platform.tenants.show', $this->tenantId, navigate: true);
    }

    private function actor(): string
    {
        return Auth::guard('platform')->user()->email;
    }

    private function tenant(): Tenant
    {
        return Tenant::withTrashed()->findOrFail($this->tenantId);
    }

    public function render()
    {
        $tenant = $this->tenant()->load(['domains', 'plan', 'activity']);
        $readable = TenantActivityCollector::readable($tenant);

        return view('livewire.platform.tenants.show', [
            'tenant' => $tenant,
            'backups' => TenantBackup::where('tenant_id', $tenant->id)->latest('created_at')->latest('id')->limit(30)->get(),
            'plans' => Plan::query()->where('is_active', true)->orderBy('sort')->orderBy('price_cents')->get(),
            'invoices' => Invoice::where('tenant_id', $tenant->id)->latest('due_date')->latest('id')->limit(6)->get(),
            'tenantUsers' => $tenant->isActive()
                ? app(TenantContext::class)->run($tenant, fn () => User::with('roles')->where('is_active', true)->orderBy('name')->get(['id', 'name', 'email']))
                : collect(),
            'supportAccesses' => SupportAccess::where('tenant_id', $tenant->id)->latest('created_at')->limit(10)->get(),
            'steps' => $readable ? app(TenantContext::class)->run($tenant, fn () => app(Onboarding::class)->steps()) : [],
            'events' => $tenant->events()->latest('created_at')->latest('id')->limit(50)->get(),
        ])->title($tenant->name);
    }
}
