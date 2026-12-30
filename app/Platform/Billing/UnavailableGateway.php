<?php

namespace App\Platform\Billing;

use App\Platform\Models\Plan;
use App\Tenancy\Models\Tenant;
use Carbon\CarbonInterface;
use Illuminate\Http\Request;

/**
 * Produção sem gateway configurado (BILLING_DRIVER diferente de asaas). Recusa em vez de cair
 * no FakeGateway, em que o próprio restaurante "paga" a fatura com um clique.
 */
class UnavailableGateway implements BillingGateway
{
    private const MESSAGE = 'A cobrança das assinaturas ainda não está ligada. Fale com o suporte.';

    public function name(): string
    {
        return 'unavailable';
    }

    public function createCustomer(Tenant $tenant, array $customer): string
    {
        throw new GatewayException(self::MESSAGE);
    }

    public function createSubscription(Tenant $tenant, Plan $plan, CarbonInterface $firstDueDate): array
    {
        throw new GatewayException(self::MESSAGE);
    }

    public function changePlan(string $subscriptionId, Plan $plan): void
    {
        throw new GatewayException(self::MESSAGE);
    }

    public function cancelSubscription(string $subscriptionId): void
    {
        // Assinatura do gateway de teste não existe em lugar nenhum: não há o que cancelar.
        if (! str_starts_with($subscriptionId, 'fake_')) {
            throw new GatewayException(self::MESSAGE);
        }
    }

    public function parseWebhook(Request $request): ?WebhookEvent
    {
        return null;
    }
}
