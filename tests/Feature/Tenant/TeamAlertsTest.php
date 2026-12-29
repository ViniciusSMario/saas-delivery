<?php

use App\Livewire\Tenant\FieldAlarm;
use App\Livewire\Tenant\OrderAlarm;
use App\Livewire\Tenant\Tables\CommandPage;
use App\Modules\Access\Models\AuditLog;
use App\Modules\Orders\Actions\ChangeOrderStatus;
use App\Modules\Orders\Enums\OrderStatus;
use App\Modules\Orders\Models\Order;
use App\Modules\Push\StaffAlerts;
use App\Modules\Push\Transports\FakePushTransport;
use App\Modules\Tables\Actions\ManageCommand;
use App\Modules\Tables\CommandStatus;
use App\Modules\Tables\TableOrdering;
use Livewire\Livewire;

beforeEach(fn () => FakePushTransport::reset());

/** Deixa o pedido pronto, como a cozinha faz. */
function makeReady(Order $order): Order
{
    app(ChangeOrderStatus::class)->handle($order, OrderStatus::Preparing);

    return app(ChangeOrderStatus::class)->handle($order, OrderStatus::Ready);
}

it('garçom pede a conta: o caixa é avisado na tela e no celular, uma vez só', function () {
    ['tenant' => $tenant, 'burger' => $burger, 't1' => $t1] = salon();
    $garcom = createTenantUser($tenant, ['garcom'], ['name' => 'Leo Dias']);
    $caixa = createTenantUser($tenant, ['caixa']);
    $cozinha = createTenantUser($tenant, ['cozinha']);
    array_map(phoneOf(...), [$garcom, $caixa, $cozinha]);

    $manage = app(ManageCommand::class);
    $command = $manage->open($t1, null, 2, $garcom);
    app(ChangeOrderStatus::class)->handle($manage->addItems($command, [line($burger)], $garcom), OrderStatus::Preparing);
    FakePushTransport::reset();

    $page = Livewire::actingAs($garcom)->test(CommandPage::class, ['command' => $command])->call('requestBill')->assertHasNoErrors();
    $page->call('requestBill'); // toque duplo

    expect($command->fresh()->status)->toBe(CommandStatus::Closing)
        ->and(pushesTo($caixa))->toHaveCount(1)
        ->and(pushesTo($caixa)[0]['payload'])->toMatchArray([
            'title' => 'Mesa 1 pediu a conta · R$ 33,00',
            'body' => 'Pedida por Leo Dias.',
            'url' => "/comandas/{$command->id}",
            'sticky' => true,
        ])
        ->and(pushesTo($cozinha))->toBeEmpty()->and(pushesTo($garcom))->toBeEmpty();

    $request = AuditLog::where('action', 'command.bill_requested')->sole();
    expect($request->user_id)->toBe($garcom->id);

    $alarm = Livewire::actingAs($caixa)->test(OrderAlarm::class)
        ->assertSee('Mesa 1 pediu a conta')->assertSee('por Leo')->assertSee('Receber')
        ->assertDispatched('order-alarm', online: [], table: [], bill: ["{$command->id}-{$request->id}"]);

    // Cozinha não recebe pagamento: não vê a conta.
    Livewire::actingAs($cozinha)->test(OrderAlarm::class)->assertDontSee('pediu a conta')
        ->assertDispatched('order-alarm', online: [], table: [], bill: []);

    // Reabriu e pediu de novo: é outro aviso (volta a tocar mesmo se o primeiro foi silenciado).
    $manage->reopen($command->fresh());
    Livewire::actingAs($caixa)->test(OrderAlarm::class)->assertDontSee('pediu a conta');
    $manage->requestBill($command->fresh(), $garcom);
    $again = AuditLog::where('action', 'command.bill_requested')->max('id');
    expect($again)->toBeGreaterThan($request->id);
    Livewire::actingAs($caixa)->test(OrderAlarm::class)
        ->assertDispatched('order-alarm', online: [], table: [], bill: ["{$command->id}-{$again}"]);

    // Esquecida aberta no sistema: para de avisar.
    $this->travel(OrderAlarm::BILL_HOURS * 60 + 1)->minutes();
    Livewire::actingAs($caixa)->test(OrderAlarm::class)->assertDontSee('pediu a conta');
});

it('quem pediu a conta no painel não é avisado do próprio pedido', function () {
    ['tenant' => $tenant, 'burger' => $burger, 't1' => $t1] = salon();
    $gerente = createTenantUser($tenant, ['gerente']);
    $caixa = createTenantUser($tenant, ['caixa']);
    array_map(phoneOf(...), [$gerente, $caixa]);

    $manage = app(ManageCommand::class);
    $command = $manage->open($t1, null, 2, $gerente);
    $manage->addItems($command, [line($burger)], $gerente);
    $manage->requestBill($command, $gerente);

    expect(pushesTo($gerente))->toBeEmpty()->and(pushesTo($caixa))->toHaveCount(1);
    Livewire::actingAs($gerente)->test(OrderAlarm::class)
        ->assertDispatched('order-alarm', online: [], table: [], bill: [])
        ->assertDontSee('esperando');
    Livewire::actingAs($caixa)->test(OrderAlarm::class)->assertSee('1 pedido e 1 conta esperando');
});

it('garçom lança na mesa: toca no painel até alguém aceitar, sem tocar para sempre', function () {
    ['tenant' => $tenant, 'burger' => $burger, 't1' => $t1] = salon();
    $garcom = createTenantUser($tenant, ['garcom'], ['name' => 'Leo Dias']);
    $cozinha = createTenantUser($tenant, ['cozinha']);
    array_map(phoneOf(...), [$garcom, $cozinha]);

    $manage = app(ManageCommand::class);
    $command = $manage->open($t1, null, 2, $garcom);
    $order = $manage->addItems($command, [line($burger, 2)], $garcom);

    $alarm = Livewire::actingAs($cozinha)->test(OrderAlarm::class)
        ->assertSee('Pedido novo esperando aceite')
        ->assertSeeText('Mesa 1 · lançado por Leo · 2 itens')
        ->assertDispatched('order-alarm', online: [], table: [$order->id], bill: []);
    $alarm->call('accept', $order->id)->assertDontSee('esperando aceite')
        ->assertDispatched('order-alarm', online: [], table: [], bill: []);
    expect($order->fresh()->status)->toBe(OrderStatus::Preparing);

    // No celular, só para quem ligou em Minha conta (são muitos lançamentos por noite).
    expect(pushesTo($cozinha))->toBeEmpty();
    $cozinha->forceFill(['alert_preferences' => [StaffAlerts::TABLE_ORDER => true]])->save();
    $second = $manage->addItems($command, [line($burger)], $garcom);
    expect(pushesTo($cozinha))->toHaveCount(1)
        ->and(pushesTo($cozinha)[0]['payload'])->toMatchArray(['title' => "Mesa 1 · pedido #{$second->number}", 'body' => '1× Hambúrguer']);

    // Casa que só usa a impressão e não aceita no painel: para depois de meia hora.
    $this->travel(OrderAlarm::TABLE_ORDER_MINUTES + 1)->minutes();
    Livewire::actingAs($cozinha)->test(OrderAlarm::class)->assertDontSee('esperando aceite');
});

it('cliente pede e chama a conta pelo QR code: o painel também avisa', function () {
    ['tenant' => $tenant, 'burger' => $burger, 't1' => $t1] = salon();
    $caixa = createTenantUser($tenant, ['caixa']);
    phoneOf($caixa);
    $garcom = createTenantUser($tenant, ['garcom']);

    $manage = app(ManageCommand::class);
    $command = $manage->open($t1, null, 2, $garcom);
    app(TableOrdering::class)->place($t1->fresh('openCommand'), [line($burger)], null, null);
    app(TableOrdering::class)->call($t1->fresh('openCommand'), 'bill');

    expect(pushesTo($caixa))->toHaveCount(1)->and(pushesTo($caixa)[0]['payload']['body'])->toBe('Pelo celular do cliente.');
    Livewire::actingAs($caixa)->test(OrderAlarm::class)
        ->assertSee('1 pedido e 1 conta esperando')
        ->assertSee('pelo celular')->assertSee('Receber');
});

it('caixa abre a comanda pelo aviso e recebe, sem lançar nem trocar de mesa', function () {
    ['tenant' => $tenant, 'burger' => $burger, 't1' => $t1] = salon();
    $garcom = createTenantUser($tenant, ['garcom']);
    $caixa = createTenantUser($tenant, ['caixa']);
    $cozinha = createTenantUser($tenant, ['cozinha']);
    openCash($caixa);

    $manage = app(ManageCommand::class);
    $command = $manage->open($t1, null, 2, $garcom);
    $manage->addItems($command, [line($burger)], $garcom);
    $manage->requestBill($command, $garcom);

    $this->actingAs($caixa)->get(tenantUrl($tenant, "/comandas/{$command->id}"))->assertOk()
        ->assertSee('Receber')->assertSee('Voltar para o PDV')
        ->assertSee('compact: true', false) // o aviso não cobre o pagamento
        ->assertDontSee('Reabrir para lançar')->assertDontSee('Mais opções');
    $this->flushSession();
    $this->actingAs($cozinha)->get(tenantUrl($tenant, "/comandas/{$command->id}"))->assertForbidden();
    activateTenant($tenant);

    Livewire::actingAs($caixa)->test(CommandPage::class, ['command' => $command])
        ->call('fillRemaining')->call('close')->assertHasNoErrors();
    expect($command->fresh()->status)->toBe(CommandStatus::Closed);
    Livewire::actingAs($caixa)->test(CommandPage::class, ['command' => $command])->call('reopen')->assertForbidden();
    Livewire::actingAs($cozinha)->test(CommandPage::class, ['command' => $command])->assertForbidden();
});

it('pedido pronto avisa o garçom em qualquer tela, até um deles pegar', function () {
    ['tenant' => $tenant, 'burger' => $burger, 't1' => $t1] = salon();
    $leo = createTenantUser($tenant, ['garcom'], ['name' => 'Leo']);
    $bia = createTenantUser($tenant, ['garcom'], ['name' => 'Bia']);

    $manage = app(ManageCommand::class);
    $command = $manage->open($t1, null, 2, $leo);
    $order = $manage->addItems($command, [line($burger, 2)], $leo);

    Livewire::actingAs($leo)->test(FieldAlarm::class)->assertDontSee('pronto')
        ->assertDispatched('order-alarm', serve: [], deliver: []);

    makeReady($order);

    // Com a comanda aberta (sem as abas) também avisa; na lista de prontos o cartão não repete.
    $this->actingAs($leo)->get(tenantUrl($tenant, "/comandas/{$command->id}"))->assertOk()
        ->assertSeeLivewire(FieldAlarm::class)->assertSee('Pedido pronto para servir');
    $this->get(tenantUrl($tenant, '/mesas/prontos'))->assertOk()
        ->assertSeeLivewire(FieldAlarm::class)->assertDontSee('Pedido pronto para servir');
    activateTenant($tenant);

    $deLeo = Livewire::actingAs($leo)->test(FieldAlarm::class)
        ->assertSee('Pedido pronto para servir')->assertSee('Mesa 1')->assertSee('2× Hambúrguer')
        ->assertDispatched('order-alarm', serve: [$order->id], deliver: []);
    $daBia = Livewire::actingAs($bia)->test(FieldAlarm::class)->assertSee('Vou levar');

    $this->actingAs($leo);
    $deLeo->call('claim', $order->id)->assertDontSee('Vou levar')
        ->assertDispatched('order-alarm', serve: [], deliver: [])->assertDispatched('field-refresh');
    $this->actingAs($bia);
    $daBia->call('claim', $order->id)->assertDontSee('Vou levar')
        ->assertDispatched('toast', fn ($name, $params) => $params['tone'] === 'error' && str_contains($params['message'], 'Leo já vai levar'));
    expect($order->fresh()->runner_id)->toBe($leo->id);
});

it('entrega pronta avisa o entregador até alguém pegar', function () {
    ['tenant' => $tenant, 'burger' => $burger] = salon();
    $diego = createTenantUser($tenant, ['entregador'], ['name' => 'Diego']);
    $garcom = createTenantUser($tenant, ['garcom']);
    $first = makeReady(menuOrder($burger));
    $second = makeReady(menuOrder($burger, 3));

    $alarm = Livewire::actingAs($diego)->test(FieldAlarm::class)
        ->assertSee('2 entregas esperando')->assertSee("#{$first->number} · Centro")->assertSee('Rita · 3 itens')
        ->assertDispatched('order-alarm', serve: [], deliver: [$first->id, $second->id]);
    $alarm->call('take', $first->id)->assertSee('Entrega esperando')
        ->assertDispatched('order-alarm', serve: [], deliver: [$second->id]);
    expect($first->fresh())->status->toBe(OrderStatus::Dispatched)->courier_id->toBe($diego->id);

    // O garçom não vê entregas nem consegue pegar.
    Livewire::actingAs($garcom)->test(FieldAlarm::class)->assertDontSee('esperando')->call('take', $second->id)->assertForbidden();

    $this->actingAs($diego)->get(tenantUrl($tenant, '/minha-conta'))->assertOk()->assertSee('Entrega esperando');
    $this->get(tenantUrl($tenant, '/entregas'))->assertOk()->assertDontSee('Entrega esperando');
});
