<?php

namespace App\Platform\Billing;

use App\Platform\Actions\ChangeTenantStatus;
use App\Platform\Models\Invoice;
use App\Platform\Models\Plan;
use App\Platform\Notifications\TenantNotice;
use App\Platform\TenantOwners;
use App\Support\Plural;
use App\Support\TaxId;
use App\Tenancy\Enums\TenantStatus;
use App\Tenancy\Models\Tenant;
use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Ciclo da assinatura de um estabelecimento:
 *   teste grátis (trialing) → ativa (active, fatura paga) → inadimplente (past_due,
 *   fatura vencida) → suspenso depois da carência. Pagou, reativa sozinho.
 *   Cancelada (canceled): acesso até o fim do período pago.
 * subscription_status null = cortesia/legado: sem cobrança e sem bloqueio.
 */
class Subscriptions
{
    public function __construct(
        private readonly BillingGateway $gateway,
        private readonly ChangeTenantStatus $status,
        private readonly TenantOwners $owners,
    ) {
    }

    public function startTrial(Tenant $tenant, Plan $plan, ?string $billingEmail = null): Tenant
    {
        $tenant->update([
            'plan_id' => $plan->id,
            'subscription_status' => 'trialing',
            'trial_ends_at' => now()->addDays($plan->trial_days),
            'billing_email' => $billingEmail ?? $tenant->billing_email,
        ]);
        $tenant->recordEvent('trial_started', ['plan' => $plan->slug, 'until' => $tenant->trial_ends_at->toDateString()]);

        return $tenant;
    }

    /**
     * Assina (ou troca de plano). Durante o teste, a primeira cobrança vence no fim dele.
     *
     * @return string|null link para pagar a fatura em aberto
     */
    public function subscribe(Tenant $tenant, Plan $plan, string $actor): ?string
    {
        if (! $plan->is_active) {
            throw ValidationException::withMessages(['plan' => 'Este plano não está disponível.']);
        }

        if ($tenant->billing_subscription_id && $tenant->subscription_status !== 'canceled') {
            return $this->changePlan($tenant, $plan, $actor);
        }

        if (! $tenant->billing_email) {
            throw ValidationException::withMessages(['plan' => 'Informe o e-mail de cobrança.']);
        }

        // O gateway exige o documento para emitir a cobrança.
        if (! $tenant->billing_customer_id && ! TaxId::isValid($tenant->document)) {
            throw ValidationException::withMessages(['document' => filled($tenant->document)
                ? 'Este CPF ou CNPJ não é válido. Confira os números.'
                : 'Informe o CPF ou CNPJ de quem vai pagar a assinatura.']);
        }

        $tenant->billing_customer_id ??= $this->ask(fn () => $this->gateway->createCustomer($tenant, [
            'name' => $tenant->name,
            'email' => $tenant->billing_email,
            'document' => $tenant->document,
        ]));
        $tenant->save();

        $onTrial = $tenant->onTrial();
        $firstDue = $onTrial ? CarbonImmutable::parse($tenant->trial_ends_at)->startOfDay() : CarbonImmutable::today();
        $result = $this->ask(fn () => $this->gateway->createSubscription($tenant, $plan, $firstDue));

        $tenant->update([
            'plan_id' => $plan->id,
            'billing_subscription_id' => $result['subscription_id'],
            // Fora do teste, a primeira fatura já é devida: fica "inadimplente" até pagar.
            'subscription_status' => $onTrial ? 'trialing' : 'past_due',
            'past_due_since' => $onTrial ? null : ($tenant->past_due_since ?? now()),
        ]);

        foreach ($result['charges'] as $charge) {
            $this->syncCharge($tenant, $charge);
        }

        $tenant->recordEvent('subscribed', ['plan' => $plan->slug, 'gateway' => $this->gateway->name()], $actor);

        return $tenant->openInvoiceUrl();
    }

    public function cancel(Tenant $tenant, string $actor): void
    {
        if ($tenant->billing_subscription_id) {
            $this->ask(fn () => $this->gateway->cancelSubscription($tenant->billing_subscription_id));
        }

        $tenant->invoices()->where('status', 'pending')->update(['status' => 'canceled']);
        $tenant->update(['subscription_status' => 'canceled', 'billing_subscription_id' => null]);
        $tenant->recordEvent('subscription_canceled', [], $actor);
    }

    /** Ajustes do admin da plataforma. */
    public function extendTrial(Tenant $tenant, int $days, string $actor): void
    {
        $base = $tenant->trial_ends_at?->isFuture() ? $tenant->trial_ends_at : now();

        $tenant->update(['subscription_status' => 'trialing', 'trial_ends_at' => $base->copy()->addDays($days), 'past_due_since' => null]);
        $tenant->recordEvent('trial_extended', ['days' => $days, 'until' => $tenant->trial_ends_at->toDateString()], $actor);
        $this->reactivateIfBillingSuspended($tenant, $actor);
    }

    /** Admin troca o plano sem passar pelo fluxo de assinatura (ajuste/negociação). */
    public function setPlan(Tenant $tenant, Plan $plan, string $actor): void
    {
        if ($tenant->billing_subscription_id && $tenant->subscription_status !== 'canceled') {
            $this->changePlan($tenant, $plan, $actor);

            return;
        }

        $from = $tenant->plan?->slug;
        $tenant->update(['plan_id' => $plan->id]);
        $tenant->recordEvent('plan_changed', ['from' => $from, 'to' => $plan->slug], $actor);
    }

    /** Cortesia: tira da cobrança (sem bloqueios por pagamento). */
    public function makeCourtesy(Tenant $tenant, string $actor): void
    {
        if ($tenant->billing_subscription_id) {
            $this->ask(fn () => $this->gateway->cancelSubscription($tenant->billing_subscription_id));
        }

        $tenant->invoices()->open()->update(['status' => 'canceled']);
        $tenant->update(['subscription_status' => null, 'billing_subscription_id' => null, 'past_due_since' => null, 'trial_ends_at' => null]);
        $tenant->recordEvent('courtesy_granted', [], $actor);
        $this->reactivateIfBillingSuspended($tenant, $actor);
    }

    /**
     * Webhook do gateway. O mesmo evento não é processado duas vezes, mas o que falhou é: o
     * registro fica sem processed_at (a tela de saúde mostra), nada é gravado pela metade e a
     * próxima tentativa do gateway processa de novo.
     */
    public function handle(WebhookEvent $event): bool
    {
        $central = DB::connection('central');
        $key = ['gateway' => $this->gateway->name(), 'event_id' => $event->id];

        $central->table('billing_events')->insertOrIgnore($key + [
            'type' => $event->type,
            'payload' => json_encode($event->payload),
            'created_at' => now(),
        ]);

        return $central->transaction(function () use ($central, $key, $event) {
            // Travado: duas entregas do mesmo evento ao mesmo tempo entram uma de cada vez.
            if ($central->table('billing_events')->where($key)->lockForUpdate()->value('processed_at')) {
                return false;
            }

            $this->apply($event);
            $central->table('billing_events')->where($key)->update(['processed_at' => now()]);

            return true;
        });
    }

    private function apply(WebhookEvent $event): void
    {
        if ($event->type === WebhookEvent::CHARGE_UPDATED && $event->charge) {
            $tenant = Invoice::where('gateway_id', $event->charge->id)->first()?->tenant
                ?? ($event->charge->subscriptionId ? Tenant::where('billing_subscription_id', $event->charge->subscriptionId)->first() : null);

            if ($tenant) {
                // Dois eventos da mesma fatura (confirmada e recebida) não somam dois meses.
                $this->syncCharge(Tenant::whereKey($tenant->id)->lockForUpdate()->firstOrFail(), $event->charge);
            }
        }

        if ($event->type === WebhookEvent::SUBSCRIPTION_CANCELED && $event->subscriptionId) {
            Tenant::where('billing_subscription_id', $event->subscriptionId)->first()
                ?->update(['subscription_status' => 'canceled', 'billing_subscription_id' => null]);
        }
    }

    /** Cria/atualiza a fatura local e aplica o efeito no estabelecimento (pagou, venceu). */
    public function syncCharge(Tenant $tenant, Charge $charge): Invoice
    {
        $invoice = Invoice::firstOrNew(['gateway_id' => $charge->id]);
        $previous = $invoice->exists ? $invoice->status : null;

        $invoice->fill([
            'tenant_id' => $tenant->id,
            'plan_id' => $invoice->plan_id ?? $tenant->plan_id,
            'gateway' => $this->gateway->name(),
            'description' => $charge->description ?? $invoice->description ?? 'Assinatura '.config('app.name'),
            'amount_cents' => $charge->amountCents ?: (int) $invoice->amount_cents,
            'due_date' => $charge->dueDate->toDateString(),
            'status' => $charge->status,
            'invoice_url' => $charge->invoiceUrl ?? $invoice->invoice_url,
        ]);

        if ($charge->status === 'paid' && $previous !== 'paid') {
            $invoice->paid_at = now();
        }

        $invoice->save();

        if ($charge->status === 'paid' && $previous !== 'paid') {
            $this->paid($tenant->refresh(), $invoice);
        } elseif ($charge->status === 'overdue' && $previous !== 'overdue') {
            $this->overdue($tenant->refresh(), $invoice);
        }

        return $invoice;
    }

    /**
     * Rotina da cobrança (billing:check, de hora em hora): aviso de fim de teste, teste
     * vencido, suspensão depois da carência e fim do período de quem cancelou. Pode rodar
     * quantas vezes for: cada estabelecimento muda de situação (e recebe o e-mail) uma vez só.
     * Se o servidor ficou fora do ar, a primeira rodada depois recupera o atraso; e o acesso
     * de cada estabelecimento confere a mesma regra (enforce), sem esperar a rotina.
     *
     * @return array<string, int>
     */
    public function check(?Carbon $now = null): array
    {
        $now ??= now();
        $count = ['reminders' => 0, 'trials_ended' => 0, 'suspended' => 0, 'charges' => 0];

        // 1. Teste acabando em poucos dias, sem assinatura: lembrete (uma vez).
        $soon = Tenant::where('subscription_status', 'trialing')->whereNull('billing_subscription_id')
            ->whereBetween('trial_ends_at', [$now, $now->copy()->addDays(config('platform.billing.trial_reminder_days'))])->get();

        foreach ($soon as $tenant) {
            if (! $tenant->events()->where('type', 'trial_reminder_sent')->exists()) {
                $this->notify($tenant, 'Seu teste grátis está acabando', [
                    "O teste grátis de {$tenant->name} termina em ".Plural::of($tenant->trialDaysLeft(), 'dia', 'dias').'.',
                    'Escolha um plano para continuar usando sem interrupção. Leva um minuto, e o que você já cadastrou continua lá.',
                ], 'Escolher plano', $this->tenantUrl($tenant, '/assinatura'), [
                    'Estabelecimento' => $tenant->name,
                    'Plano do teste' => $tenant->plan?->name ?? '—',
                    'Teste grátis até' => $tenant->trial_ends_at?->timezone('America/Sao_Paulo')->format('d/m/Y') ?? '—',
                ]);
                $tenant->recordEvent('trial_reminder_sent');
                $count['reminders']++;
            }
        }

        // 2. Teste vencido: passa a dever (a primeira fatura, se assinou, venceu agora).
        foreach (Tenant::where('subscription_status', 'trialing')->where('trial_ends_at', '<=', $now)->get() as $tenant) {
            $count['trials_ended'] += (int) $this->endTrial($tenant);
        }

        // 3. Inadimplente além da carência, ou cancelado depois do fim do período: suspende.
        $grace = $now->copy()->subDays(config('platform.billing.grace_days'));
        $toSuspend = Tenant::where('status', TenantStatus::Active)
            ->where(fn ($q) => $q
                ->where(fn ($q) => $q->where('subscription_status', 'past_due')->where('past_due_since', '<=', $grace))
                ->orWhere(fn ($q) => $q->where('subscription_status', 'canceled')
                    ->whereRaw('coalesce(current_period_ends_at, trial_ends_at, created_at) <= ?', [$now])))
            ->get();

        foreach ($toSuspend as $tenant) {
            $count['suspended'] += (int) $this->suspendForBilling($tenant);
        }

        // 4. Gateway de teste não gera a cobrança do mês seguinte sozinho: geramos aqui.
        if ($this->gateway instanceof FakeGateway) {
            $due = Tenant::where('subscription_status', 'active')->whereNotNull('billing_subscription_id')
                ->where('current_period_ends_at', '<=', $now->copy()->addDays(10))->with('plan')->get();

            foreach ($due as $tenant) {
                if ($tenant->plan && ! $tenant->invoices()->open()->exists()) {
                    $this->syncCharge($tenant, $this->gateway->charge($tenant->plan, CarbonImmutable::parse($tenant->current_period_ends_at)->startOfDay(), $tenant->billing_subscription_id));
                    $count['charges']++;
                }
            }
        }

        return $count;
    }

    /**
     * A mesma regra da rotina, conferida no acesso ao estabelecimento: teste vencido vira
     * "devendo" e carência vencida suspende na hora, sem esperar o billing:check (que pode
     * ter ficado sem rodar). Sem consulta nenhuma quando está tudo em dia.
     */
    public function enforce(Tenant $tenant): void
    {
        if ($tenant->status !== TenantStatus::Active || $tenant->subscription_status === null) {
            return;
        }

        $now = now();
        $grace = (int) config('platform.billing.grace_days');

        if ($tenant->subscription_status === 'trialing' && $tenant->trial_ends_at?->lte($now)) {
            $this->endTrial($tenant);
        }

        $overdue = $tenant->subscription_status === 'past_due' && $tenant->past_due_since?->copy()->addDays($grace)->lte($now);
        $ended = $tenant->subscription_status === 'canceled'
            && ($tenant->current_period_ends_at ?? $tenant->trial_ends_at ?? $tenant->created_at)->lte($now);

        if ($overdue || $ended) {
            $this->suspendForBilling($tenant);
        }
    }

    /** Teste vencido: passa a dever. Atualização condicional: duas rodadas juntas não mandam dois e-mails. */
    private function endTrial(Tenant $tenant): bool
    {
        $changed = Tenant::whereKey($tenant->id)->where('subscription_status', 'trialing')
            ->update(['subscription_status' => 'past_due', 'past_due_since' => $tenant->trial_ends_at, 'updated_at' => now()]);

        if (! $changed) {
            return false;
        }

        $tenant->forceFill(['subscription_status' => 'past_due', 'past_due_since' => $tenant->trial_ends_at])->syncOriginal();
        $tenant->recordEvent('trial_ended');
        $deadline = $tenant->billingDeadline();
        $this->notify($tenant, 'Seu teste grátis terminou', [
            "O teste grátis de {$tenant->name} terminou. Por enquanto, tudo continua funcionando.",
            'Para não perder o acesso, '.($tenant->billing_subscription_id ? 'pague a primeira fatura' : 'escolha um plano').' até a data abaixo. Depois dela, o painel e o cardápio online ficam bloqueados até o pagamento (nenhum dado é apagado).',
        ], $tenant->billing_subscription_id ? 'Pagar fatura' : 'Escolher plano', $tenant->openInvoiceUrl() ?? $this->tenantUrl($tenant, '/assinatura'), [
            'Estabelecimento' => $tenant->name,
            'Teste terminou em' => $tenant->trial_ends_at->timezone('America/Sao_Paulo')->format('d/m/Y'),
            'Prazo para pagar' => $deadline->timezone('America/Sao_Paulo')->format('d/m/Y'),
        ], 'warning');

        return true;
    }

    /** Suspende por falta de pagamento (uma vez só, mesmo com rotina e acesso ao mesmo tempo). */
    private function suspendForBilling(Tenant $tenant): bool
    {
        $changed = Tenant::whereKey($tenant->id)->where('status', TenantStatus::Active->value)
            ->update(['status' => TenantStatus::Suspended->value, 'suspended_at' => now(), 'suspension_reason' => 'billing', 'updated_at' => now()]);

        if (! $changed) {
            return false;
        }

        $tenant->forceFill(['status' => TenantStatus::Suspended, 'suspended_at' => now(), 'suspension_reason' => 'billing'])->syncOriginal();
        $tenant->recordEvent('suspended', ['reason' => 'Falta de pagamento', 'billing' => true], 'billing');
        $this->notify($tenant, 'Acesso suspenso por falta de pagamento', [
            "O acesso a {$tenant->name} foi suspenso porque a assinatura não está paga: o painel e o cardápio online estão bloqueados.",
            'Assim que o pagamento for confirmado, tudo volta a funcionar sozinho. Nenhum dado foi apagado.',
        ], $tenant->openInvoiceUrl() ? 'Pagar fatura' : 'Escolher plano', $tenant->openInvoiceUrl() ?? $this->tenantUrl($tenant, '/assinatura'), [
            'Estabelecimento' => $tenant->name,
            'Suspenso em' => now()->timezone('America/Sao_Paulo')->format('d/m/Y'),
        ], 'warning');

        return true;
    }

    public function gateway(): BillingGateway
    {
        return $this->gateway;
    }

    /** Chama o gateway; se ele recusar ou não responder, a tela mostra o motivo em vez de um erro 500. */
    private function ask(Closure $call): mixed
    {
        try {
            return $call();
        } catch (GatewayException $e) {
            report($e->getPrevious() ?? $e);

            throw ValidationException::withMessages(['plan' => $e->getMessage()]);
        }
    }

    private function changePlan(Tenant $tenant, Plan $plan, string $actor): ?string
    {
        if ($tenant->plan_id !== $plan->id) {
            $this->ask(fn () => $this->gateway->changePlan($tenant->billing_subscription_id, $plan));
            $tenant->invoices()->where('status', 'pending')->update(['amount_cents' => $plan->price_cents, 'plan_id' => $plan->id]);
            $from = $tenant->plan?->slug;
            $tenant->update(['plan_id' => $plan->id]);
            $tenant->recordEvent('plan_changed', ['from' => $from, 'to' => $plan->slug], $actor);
        }

        return $tenant->openInvoiceUrl();
    }

    private function paid(Tenant $tenant, Invoice $invoice): void
    {
        // O período pago começa no vencimento (ou no fim do período atual, se for depois).
        $start = CarbonImmutable::parse($invoice->due_date);

        if ($tenant->current_period_ends_at && $tenant->current_period_ends_at->gt($start)) {
            $start = CarbonImmutable::parse($tenant->current_period_ends_at);
        }

        $tenant->update([
            'subscription_status' => $tenant->subscription_status === 'canceled' ? 'canceled' : 'active',
            'current_period_ends_at' => $start->addMonthNoOverflow(),
            'past_due_since' => null,
        ]);
        $tenant->recordEvent('invoice_paid', ['invoice' => $invoice->id, 'amount' => $invoice->amount()->format()], 'billing');

        $this->reactivateIfBillingSuspended($tenant, 'billing');

        $this->notify($tenant, 'Pagamento confirmado', [
            "Recebemos o pagamento da assinatura de {$tenant->name}. Obrigado!",
        ], null, null, [
            'Valor' => $invoice->amount()->format(),
            'Plano' => $tenant->plan?->name ?? '—',
            'Próximo vencimento' => $tenant->current_period_ends_at->timezone('America/Sao_Paulo')->format('d/m/Y'),
        ], 'success');
    }

    private function overdue(Tenant $tenant, Invoice $invoice): void
    {
        if (in_array($tenant->subscription_status, ['active', 'trialing'], true)) {
            $tenant->update(['subscription_status' => 'past_due', 'past_due_since' => $tenant->past_due_since ?? $invoice->due_date]);
        }

        $tenant->recordEvent('invoice_overdue', ['invoice' => $invoice->id], 'billing');
        $this->notify($tenant, 'Fatura vencida', [
            "A fatura da assinatura de {$tenant->name} venceu e ainda não recebemos o pagamento.",
            'Para evitar a suspensão do acesso, pague até a data abaixo. Se já pagou, pode desconsiderar: a confirmação chega em instantes.',
        ], $invoice->invoice_url ? 'Pagar fatura' : null, $invoice->invoice_url, [
            'Valor' => $invoice->amount()->format(),
            'Venceu em' => $invoice->due_date->format('d/m/Y'),
            'Prazo para pagar' => $invoice->due_date->copy()->addDays(config('platform.billing.grace_days'))->format('d/m/Y'),
        ], 'warning');
    }

    private function reactivateIfBillingSuspended(Tenant $tenant, string $actor): void
    {
        if ($tenant->status === TenantStatus::Suspended && $tenant->suspension_reason === 'billing') {
            $this->status->reactivate($tenant, $actor);
        }
    }

    /** @param  array<string, string>  $details */
    private function notify(Tenant $tenant, string $subject, array $lines, ?string $action = null, ?string $url = null, array $details = [], string $level = 'info'): void
    {
        $send = fn () => $this->owners->notify($tenant, new TenantNotice($subject, $lines, $action, $url, $details, $level));
        $central = DB::connection('central');

        // No webhook, o e-mail só sai depois de gravado; se ele falhar, o pagamento continua valendo.
        $central->transactionLevel() > 0 ? $central->afterCommit(fn () => rescue($send)) : $send();
    }

    private function tenantUrl(Tenant $tenant, string $path): string
    {
        $port = parse_url((string) config('app.url'), PHP_URL_PORT);

        return 'http://'.$tenant->primaryDomain().($port ? ':'.$port : '').$path;
    }
}
