<?php

use App\Platform\Billing\AsaasGateway;
use App\Platform\Billing\BillingGateway;
use App\Platform\Billing\FakeGateway;
use App\Platform\Billing\Subscriptions;
use App\Platform\Billing\UnavailableGateway;
use App\Platform\Models\Invoice;
use App\Platform\SystemHealth;
use Illuminate\Foundation\Http\Middleware\ValidateCsrfToken;
use Illuminate\Support\Facades\URL;
use Illuminate\Validation\ValidationException;

/** Refaz os serviços de cobrança como se o sistema estivesse em produção. */
function billingInProduction(?string $driver): void
{
    app()->detectEnvironment(fn () => 'production');
    config(['platform.billing.driver' => $driver]);
    app()->forgetInstance(BillingGateway::class);
    app()->forgetInstance(Subscriptions::class);
}

function billingHealth(): ?array
{
    return collect(app(SystemHealth::class)->checks())->firstWhere('key', 'billing');
}

afterEach(fn () => app()->detectEnvironment(fn () => 'testing'));

it('em produção o gateway de teste nunca é usado, nem com o nome errado', function (?string $driver) {
    billingInProduction($driver);
    expect(app(BillingGateway::class))->toBeInstanceOf(UnavailableGateway::class);
})->with(['fake', 'assas', '', null]);

it('fora de produção continua o de teste, e com asaas é sempre o Asaas', function () {
    expect(app(BillingGateway::class))->toBeInstanceOf(FakeGateway::class);
    billingInProduction('asaas');
    expect(app(BillingGateway::class))->toBeInstanceOf(AsaasGateway::class);
});

it('em produção ninguém quita a própria fatura pelo gateway de teste', function () {
    $tenant = trialTenant();
    $url = app(Subscriptions::class)->subscribe($tenant, plan('essencial'), 'dono');
    $invoice = Invoice::where('tenant_id', $tenant->id)->sole();
    $event = ['id' => 'evt_falso', 'charge_id' => $invoice->gateway_id, 'status' => 'paid', 'due_date' => now()->toDateString()];
    $this->get($url)->assertOk()->assertSee('Simular pagamento');

    billingInProduction('fake');
    $this->get($url)->assertNotFound();
    $this->withoutMiddleware(ValidateCsrfToken::class)->post(URL::signedRoute('billing.fake.pay', ['charge' => $invoice->gateway_id]))->assertNotFound();
    $this->postJson('http://localhost/webhooks/billing/fake', $event)->assertNotFound();
    $this->postJson('http://localhost/webhooks/billing/unavailable', $event)->assertOk();

    expect($invoice->fresh()->status)->toBe('pending')->and($tenant->fresh()->subscription_status)->toBe('trialing');
});

it('em produção sem Asaas, assinar explica o motivo em vez de liberar de graça', function () {
    $tenant = trialTenant();
    billingInProduction('fake');

    expect(fn () => app(Subscriptions::class)->subscribe($tenant, plan('essencial'), 'dono'))->toThrow(ValidationException::class, 'ainda não está ligada')
        ->and($tenant->fresh()->billing_subscription_id)->toBeNull();
});

it('Saúde acusa o que falta para cobrar, só em produção', function () {
    expect(billingHealth())->toBeNull();
    config(['services.asaas' => ['url' => 'https://api.asaas.com/v3', 'key' => 'chave', 'webhook_token' => 'token']]);

    billingInProduction('fake');
    expect(billingHealth())->toMatchArray(['status' => 'error'])->and(billingHealth()['message'])->toContain('BILLING_DRIVER');
    billingInProduction('asaas');
    expect(billingHealth()['status'])->toBe('ok');

    foreach (['key' => ['', 'ASAAS_API_KEY'], 'webhook_token' => ['', 'ASAAS_WEBHOOK_TOKEN'], 'url' => ['https://api-sandbox.asaas.com/v3', 'sandbox']] as $field => [$value, $hint]) {
        $original = config("services.asaas.{$field}");
        config(["services.asaas.{$field}" => $value]);
        expect(billingHealth())->toMatchArray(['status' => 'error'])->and(billingHealth()['message'])->toContain($hint);
        config(["services.asaas.{$field}" => $original]);
    }
});
