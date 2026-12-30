<?php

use App\Livewire\Tenant\Fiscal\Index;
use App\Livewire\Tenant\Orders\Counter;
use App\Livewire\Tenant\Tables\CommandPage;
use App\Modules\Access\Models\AuditLog;
use App\Modules\Customers\Actions\AnonymizeCustomer;
use App\Modules\Establishment\Models\OpeningHour;
use App\Modules\Establishment\Models\Setting;
use App\Modules\Fiscal\CheckoutCpf;
use App\Modules\Fiscal\FiscalFeature;
use App\Modules\Orders\Actions\PlaceOrder;
use App\Modules\Orders\Enums\OrderSource;
use App\Modules\Orders\Models\Order;
use App\Modules\Tables\Actions\ManageCommand;
use App\Modules\Tables\Models\Command;
use App\Support\Money;
use Carbon\CarbonImmutable;
use Livewire\Livewire;

const CPF_ADDRESS = ['street' => 'Rua A', 'number' => '10', 'district' => 'Centro'];

/** Corpo do formulário do checkout, como o navegador manda. */
function checkoutForm(array $menu, array $overrides = []): array
{
    return $overrides + [
        'cart' => json_encode([['type' => 'product', 'id' => $menu['soda']->id, 'quantity' => 1, 'addons' => []]]),
        'name' => 'Ana Cliente', 'phone' => '(11) 98888-7777', 'fulfillment' => 'delivery', 'address' => CPF_ADDRESS, 'payment_method' => 'pix',
    ];
}

function askCpf(object $tenant, CheckoutCpf $mode): void
{
    inTenant($tenant, function () use ($mode) {
        Setting::write(FiscalFeature::SETTING, true);
        Setting::write(CheckoutCpf::SETTING, $mode->value);
    });
}

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2026-10-09 15:00', 'America/Sao_Paulo'));
    $this->tenant = provisionTenant('cpf');
    inTenant($this->tenant, function () {
        OpeningHour::query()->update(['is_closed' => false, 'opens_at' => '00:00', 'closes_at' => '23:59']);
        Setting::write(FiscalFeature::SETTING, true);
    });
    $this->menu = orderMenu($this->tenant);
    $this->url = tenantUrl($this->tenant, '/cardapio/pedido');
    $this->cpfs = fn () => inTenant($this->tenant, fn () => Order::orderBy('id')->pluck('customer_cpf')->all());
});

it('sem ligar, o checkout não pede o CPF nem guarda o que vier no formulário', function () {
    $this->get($this->url)->assertOk()->assertDontSee('name="cpf"', false);
    $this->post($this->url, checkoutForm($this->menu, ['cpf' => '529.982.247-25']))->assertSessionHasNoErrors();

    expect(($this->cpfs)())->toBe([null]);
});

it('com a parte fiscal desligada, no restaurante ou no servidor, a escolha do CPF não vale', function (string $where) {
    askCpf($this->tenant, CheckoutCpf::Delivery);
    $where === 'servidor' ? config(['fiscal.enabled' => false]) : inTenant($this->tenant, fn () => Setting::write(FiscalFeature::SETTING, false));

    $this->get($this->url)->assertDontSee('name="cpf"', false);
    $this->post($this->url, checkoutForm($this->menu, ['cpf' => '529.982.247-25']))->assertSessionHasNoErrors();
    expect(($this->cpfs)())->toBe([null]);
})->with(['restaurante', 'servidor']);

it('obrigatório na entrega: exige, confere os números e guarda só os dígitos no pedido', function () {
    askCpf($this->tenant, CheckoutCpf::Delivery);
    $this->get($this->url)->assertSee('name="cpf"', false)->assertSee('Lembrar meu CPF');

    foreach (['' => 'precisa dele', '529.982.247-26' => 'CPF inválido', '111.111.111-11' => 'CPF inválido', '11.222.333/0001-81' => 'CPF inválido'] as $cpf => $message) {
        $this->post($this->url, checkoutForm($this->menu, ['cpf' => $cpf]))->assertRedirect($this->url)->assertSessionHasErrors(['customer.cpf']);
        expect(session('errors')->first('customer.cpf'))->toContain($message);
    }

    // Valor que não é texto não derruba a página.
    $this->post($this->url, checkoutForm($this->menu, ['cpf' => ['x']]))->assertSessionHasErrors(['customer.cpf']);
    expect(($this->cpfs)())->toBe([]);

    $this->post($this->url, checkoutForm($this->menu, ['cpf' => '529.982.247-25']))->assertSessionHasNoErrors();
    expect(($this->cpfs)())->toBe(['52998224725']);
});

it('na retirada o CPF é opcional, mas tem de ser válido', function () {
    askCpf($this->tenant, CheckoutCpf::Delivery);

    $this->post($this->url, checkoutForm($this->menu, ['fulfillment' => 'pickup']))->assertSessionHasNoErrors();
    $this->post($this->url, checkoutForm($this->menu, ['fulfillment' => 'pickup', 'cpf' => '123']))->assertSessionHasErrors(['customer.cpf']);
    $this->post($this->url, checkoutForm($this->menu, ['fulfillment' => 'pickup', 'cpf' => '52998224725']))->assertSessionHasNoErrors();

    expect(($this->cpfs)())->toBe([null, '52998224725']);
});

it('no modo sem obrigar, a entrega passa sem CPF', function () {
    askCpf($this->tenant, CheckoutCpf::Optional);

    $this->get($this->url)->assertSee('name="cpf"', false);
    $this->post($this->url, checkoutForm($this->menu))->assertSessionHasNoErrors();
    expect(($this->cpfs)())->toBe([null]);
});

it('no PDV, sem ligar, o campo não aparece e nada é guardado', function () {
    activateTenant($this->tenant);
    $caixa = createTenantUser($this->tenant, ['caixa']);

    Livewire::actingAs($caixa)->test(Counter::class)->assertDontSee('CPF na nota')
        ->call('addProduct', $this->menu['soda']->id)->set('fulfillment', 'pickup')->set('customerCpf', '529.982.247-25')
        ->call('checkout')->assertHasNoErrors();

    expect(Order::sole()->customer_cpf)->toBeNull();
});

it('no PDV, o CPF é opcional no balcão e na retirada e obrigatório na entrega', function () {
    activateTenant($this->tenant);
    Setting::write(CheckoutCpf::SETTING, 'delivery');
    $caixa = createTenantUser($this->tenant, ['caixa']);
    openCash($caixa);
    $sell = fn (string $fulfillment) => Livewire::actingAs($caixa)->test(Counter::class)
        ->call('addProduct', $this->menu['soda']->id)->set('fulfillment', $fulfillment);

    // Balcão: sem CPF passa; com CPF errado, não; com o certo, sem nome nem telefone, guarda.
    $sell('counter')->assertSee('CPF na nota (opcional)')->call('checkout')->assertHasNoErrors();
    $sell('counter')->set('customerCpf', '529.982.247-26')->call('checkout')->assertHasErrors(['customer.cpf'])
        ->set('customerCpf', '529.982.247-25')->call('checkout')->assertHasNoErrors()->assertSet('customerCpf', '');
    $sell('pickup')->set('customerCpf', '52998224725')->call('checkout')->assertHasNoErrors();

    $sell('delivery')->assertSee('CPF na nota')->assertDontSee('CPF na nota (opcional)')
        ->set('customerName', 'Rita')->set('customerPhone', '11977775555')
        ->set('address.street', 'Rua A')->set('address.number', '10')->set('address.district', 'Centro')
        ->call('checkout')->assertHasErrors(['customer.cpf'])->assertSee('Informe o CPF: a nota fiscal da entrega precisa dele.')
        ->set('customerCpf', '529.982.247-25')->call('checkout')->assertHasNoErrors();

    expect(Order::orderBy('id')->pluck('customer_cpf')->all())->toBe([null, '52998224725', '52998224725', '52998224725']);
});

it('o PDV não perde o CPF ao atualizar a página e não o leva para a próxima venda', function () {
    activateTenant($this->tenant);
    Setting::write(CheckoutCpf::SETTING, 'optional');
    $caixa = createTenantUser($this->tenant, ['caixa']);

    Livewire::actingAs($caixa)->test(Counter::class)
        ->call('addProduct', $this->menu['soda']->id)->set('fulfillment', 'pickup')->set('customerPhone', '11977775555')->set('customerCpf', '529.982.247-25');
    Livewire::actingAs($caixa)->test(Counter::class)->assertSet('customerCpf', '529.982.247-25')->call('checkout')->assertHasNoErrors();

    // Mesmo telefone na venda seguinte: o CPF não vem sozinho (fica só no pedido).
    Livewire::actingAs($caixa)->test(Counter::class)->assertSet('customerCpf', '')
        ->set('customerPhone', '11977775555')->assertSet('customerCpf', '');
});

it('na conta da mesa o CPF é opcional, conferido e pedido só a quem recebe', function () {
    ['burger' => $burger, 't1' => $t1, 't2' => $t2, 'tenant' => $tenant] = salon();
    Setting::write(FiscalFeature::SETTING, true);
    Setting::write(CheckoutCpf::SETTING, 'delivery');
    $garcom = createTenantUser($tenant, ['garcom']);
    $caixa = createTenantUser($tenant, ['caixa']);
    $session = openCash($caixa);
    $page = fn ($user, $command) => Livewire::actingAs($user)->test(CommandPage::class, ['command' => $command]);
    $serve = function ($table) use ($garcom, $burger, $page) {
        $command = app(ManageCommand::class)->open($table, null, 1, $garcom);
        // O lançamento não é barrado pela regra da entrega, e o garçom não vê o campo.
        $page($garcom, $command)->call('addProduct', $burger->id)->call('send')->assertHasNoErrors()->assertDontSee('CPF na nota');

        return $command;
    };

    $command = $serve($t1); // 30 + 10%
    $page($caixa, $command)->assertSee('CPF na nota (opcional)')->set('payments.0.amount', '33,00')
        ->set('customerCpf', '529.982.247-26')->call('close')->assertHasErrors(['customer.cpf'])->assertSee('CPF inválido. Confira os números.');

    // Com o CPF errado, a conta continua aberta e nada entra no caixa.
    expect($command->fresh()->status->isOpen())->toBeTrue()->and($session->movements()->where('type', 'sale')->count())->toBe(0);

    $page($caixa, $command)->set('payments.0.amount', '33,00')->set('customerCpf', '529.982.247-25')->call('close')->assertHasNoErrors()
        ->assertSee('CPF para a nota: 529.982.247-25');
    $page($garcom, $command)->assertDontSee('529.982.247-25')->assertDontSee('52998224725');

    // O CPF fica na conta, não nos pedidos nem na auditoria.
    expect($command->fresh()->customer_cpf)->toBe('52998224725')->and(Order::sole()->customer_cpf)->toBeNull()
        ->and(AuditLog::all()->toJson())->not->toContain('52998224725');

    // Sem CPF também fecha.
    $second = $serve($t2);
    $page($caixa, $second)->set('payments.0.amount', '33,00')->call('close')->assertHasNoErrors()->assertDontSee('CPF para a nota');
    expect($second->fresh()->status->isOpen())->toBeFalse()->and($second->fresh()->customer_cpf)->toBeNull();
});

it('na conta da mesa, sem ligar, o campo não aparece e nada é guardado', function () {
    ['burger' => $burger, 't1' => $table, 'tenant' => $tenant] = salon();
    $caixa = createTenantUser($tenant, ['caixa']);
    openCash($caixa);
    $command = app(ManageCommand::class)->open($table, null, 1, $caixa);
    app(ManageCommand::class)->addItems($command, [line($burger)], $caixa);

    Livewire::actingAs($caixa)->test(CommandPage::class, ['command' => $command])->assertDontSee('CPF na nota')
        ->set('payments.0.amount', '33,00')->set('customerCpf', '529.982.247-25')->call('close')->assertHasNoErrors();
    expect($command->fresh()->status->isOpen())->toBeFalse()->and($command->fresh()->customer_cpf)->toBeNull();
});

it('no painel, só quem cobra ou cuida da nota vê o CPF; a página do cliente não mostra', function () {
    askCpf($this->tenant, CheckoutCpf::Delivery);
    $order = placeOnline($this->tenant, onlineOrderInput($this->menu, ['customer' => ['cpf' => '529.982.247-25']]));
    $path = '/pedidos/'.$order->id;

    foreach (['dono' => true, 'caixa' => true, 'cozinha' => false, 'garcom' => false] as $role => $sees) {
        $this->flushSession();
        $response = $this->actingAs(createTenantUser($this->tenant, [$role]))->get(tenantUrl($this->tenant, $path))->assertOk();
        $sees ? $response->assertSee('529.982.247-25') : $response->assertDontSee('529.982.247-25')->assertDontSee('52998224725');
    }

    $this->flushSession();
    $this->get($this->url.'/'.$order->public_token)->assertOk()->assertDontSee('529.982.247-25')->assertDontSee('52998224725');
});

it('apagar os dados do cliente apaga o CPF dos pedidos, até da venda sem telefone e da conta da mesa', function () {
    askCpf($this->tenant, CheckoutCpf::Optional);
    $caixa = createTenantUser($this->tenant, ['caixa']);
    $order = placeOnline($this->tenant, onlineOrderInput($this->menu, ['customer' => ['cpf' => '529.982.247-25']]));

    $tables = inTenant($this->tenant, function () use ($caixa, $order) {
        openCash($caixa);
        $manage = app(ManageCommand::class);

        foreach (['529.982.247-25', '111.444.777-35'] as $cpf) {
            $command = $manage->open(null, $cpf === '529.982.247-25' ? 'Ana' : 'Beto', 1, $caixa);
            $manage->addItems($command, [line($this->menu['soda'])], $caixa);
            $manage->close($command, $caixa, [['method' => 'cash', 'amount' => Money::parse('500')]], true, null, $cpf);

            app(PlaceOrder::class)->handle(
                ['customer' => ['cpf' => $cpf]] + onlineOrderInput($this->menu), OrderSource::Counter, $caixa,
            );
        }

        app(AnonymizeCustomer::class)->handle($order->customer, null);

        return Command::orderBy('id')->pluck('customer_cpf')->all();
    });

    // O CPF de outra pessoa continua (os pedidos lançados na mesa nunca têm CPF).
    expect(array_values(array_filter(($this->cpfs)())))->toBe(['11144477735'])->and($tables)->toBe([null, '11144477735']);
});

it('a tela fiscal liga o CPF, registra na auditoria e tira o aviso da lista', function () {
    activateTenant($this->tenant);
    $this->actingAs(createTenantUser($this->tenant));

    Livewire::test(Index::class)
        ->assertSet('checkoutCpf', 'off')->assertSee('Ligue quando começar a emitir')
        ->set('checkoutCpf', 'sempre')->call('saveCheckoutCpf')->assertHasErrors(['checkoutCpf'])
        ->set('checkoutCpf', 'delivery')->call('saveCheckoutCpf')->assertHasNoErrors()
        ->assertSee('O cardápio online e o PDV já pedem.')
        ->call('saveCheckoutCpf');

    expect(CheckoutCpf::current())->toBe(CheckoutCpf::Delivery)
        ->and(AuditLog::where('action', 'settings.updated')->count())->toBe(1);

    // Quem não entrega não precisa do aviso.
    Setting::write('accepts_delivery', false);
    Livewire::test(Index::class)->assertDontSee('CPF no pedido com entrega');
});

it('o monitoramento de erros não recebe o que foi digitado nos formulários', function () {
    expect(config('sentry.max_request_body_size'))->toBe('none')->and(config('sentry.send_default_pii'))->toBeFalse();
});
