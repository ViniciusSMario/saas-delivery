<?php

use App\Livewire\Tenant\Cash\Current as CashPage;
use App\Livewire\Tenant\OrderAlarm;
use App\Modules\Cash\CashLedger;
use App\Modules\Cash\Models\CashRegister;
use App\Modules\Orders\Actions\ChangeOrderStatus;
use App\Modules\Orders\Enums\OrderStatus;
use App\Modules\Orders\Models\Order;
use App\Modules\Printing\Models\PrintJob;
use App\Modules\Printing\Models\PrintStation;
use App\Modules\Push\CustomerAlerts;
use App\Modules\Push\Jobs\WarnWaitingOrder;
use App\Modules\Push\Models\OrderPushSubscription;
use App\Modules\Push\StaffAlerts;
use App\Modules\Push\Transports\FakePushTransport;
use App\Modules\Tables\Actions\ManageCommand;
use App\Support\Money;
use Illuminate\Testing\TestResponse;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;

beforeEach(fn () => FakePushTransport::reset());

/** Página do pedido, como o cliente abre pelo link. */
function orderPage(Order $order, bool $cancel = false): TestResponse
{
    // A requisição solta o restaurante ao terminar: volta a ele para o teste continuar.
    $tenant = tenant();
    $url = tenantUrl($tenant, '/cardapio/pedido/'.$order->public_token);
    $response = $cancel ? test()->postJson($url.'/cancelar') : test()->get($url);
    activateTenant($tenant);

    return $response;
}

/** Celular do cliente acompanhando o pedido. */
function customerPhone(Order $order): void
{
    OrderPushSubscription::create([
        'order_id' => $order->id, 'endpoint' => 'https://fcm.googleapis.com/fcm/send/cliente-'.$order->id,
        'public_key' => str_repeat('p', 87), 'auth_token' => str_repeat('a', 22), 'page_url' => 'http://localhost/pedido',
    ]);
}

it('o cliente vê que ninguém aceitou ainda e, com a demora, com quem falar', function () {
    $this->freezeSecond(); // o prazo é conferido no segundo exato
    ['tenant' => $tenant, 'burger' => $burger] = salon();
    App\Modules\Establishment\Models\Establishment::current()->fill(['trade_name' => 'Casa Teste', 'phone' => '(11) 98888-7777'])->save();
    $order = menuOrder($burger);

    orderPage($order)->assertOk()
        ->assertSee('Pedido enviado ao restaurante')
        ->assertSee('Esperando o restaurante aceitar')
        ->assertDontSee('O restaurante recebeu seu pedido')
        ->assertSee('Dá para cancelar até o restaurante aceitar')
        ->assertSee('lateIn: 300', false); // o prazo é o mesmo do aviso à gerência

    $this->travel(7)->minutes();
    $late = orderPage($order)->assertOk()->assertSee('Está demorando mais que o normal')->assertSee('Chamar no WhatsApp');
    expect($late->getContent())->toMatch('/lateIn: -1\d\d/');

    app(ChangeOrderStatus::class)->handle($order, OrderStatus::Preparing);
    orderPage($order)->assertOk()
        ->assertSee('O restaurante recebeu seu pedido')
        ->assertDontSee('Está demorando mais que o normal')
        ->assertDontSee('Cancelar pedido');
});

it('o cliente cancela antes do aceite, e a equipe fica sabendo', function () {
    ['tenant' => $tenant, 'burger' => $burger] = salon();
    $caixa = createTenantUser($tenant, ['caixa']);
    phoneOf($caixa);
    $order = menuOrder($burger);
    customerPhone($order);
    FakePushTransport::reset();

    orderPage($order, cancel: true)->assertOk()->assertJson(['status' => 'cancelled']);

    $order->refresh();
    expect($order->status)->toBe(OrderStatus::Cancelled)
        ->and($order->cancelledByCustomer())->toBeTrue()
        ->and($order->history()->latest('id')->first()->user_id)->toBeNull()
        ->and(pushesTo($caixa)[0]['payload'])->toMatchArray(['title' => "O cliente cancelou o pedido #{$order->number}", 'tag' => "pedido-{$order->id}"])
        ->and(FakePushTransport::$sent)->toHaveCount(1); // o cliente não é avisado do que ele mesmo fez

    orderPage($order)->assertOk()->assertSee('Você cancelou antes de o restaurante aceitar')->assertDontSee('Motivo:');
    orderPage($order, cancel: true)->assertStatus(422)->assertJson(['message' => 'Este pedido já foi cancelado.']);
});

it('o cartão do pedido cancelado some e um aviso rápido diz o motivo, uma vez só', function () {
    ['tenant' => $tenant, 'burger' => $burger] = salon();
    $order = menuOrder($burger);
    $alarm = Livewire::actingAs(createTenantUser($tenant, ['caixa']))->test(OrderAlarm::class)->assertSee("#{$order->number}");

    app(ChangeOrderStatus::class)->cancelByCustomer($order);
    $alarm->call('$refresh')->assertDontSee('esperando aceite')
        ->assertDispatched('toast', fn ($name, $params) => $params['message'] === "O cliente cancelou o pedido #{$order->number}. Não precisa preparar.");
    $this->travel(5)->seconds();
    $alarm->call('$refresh')->assertNotDispatched('toast');

    // Cancelado pela equipe: quem cancelou já sabe.
    app(ChangeOrderStatus::class)->handle(menuOrder($burger), OrderStatus::Cancelled, reason: 'Acabou o gás');
    $alarm->call('$refresh')->assertNotDispatched('toast');
});

it('não deixa o cliente cancelar depois do aceite, depois de pago ou por outro link', function () {
    ['tenant' => $tenant, 'burger' => $burger, 't1' => $t1] = salon();
    $change = app(ChangeOrderStatus::class);

    $accepted = $change->handle(menuOrder($burger), OrderStatus::Preparing);
    orderPage($accepted, cancel: true)->assertStatus(422)->assertJson(['message' => 'O restaurante já aceitou este pedido. Para cancelar, fale com ele.']);
    expect($accepted->fresh()->status)->toBe(OrderStatus::Preparing);

    // Pix confirmado: o dinheiro precisa voltar, e isso é com o restaurante.
    $paid = menuOrder($burger);
    $change->markPaid($paid);
    orderPage($paid, cancel: true)->assertStatus(422);
    expect($paid->fresh()->status)->toBe(OrderStatus::Received);
    orderPage($paid)->assertSee('O pagamento já foi confirmado')->assertDontSee('Sim, cancelar');

    // Pedido de mesa quem cancela é a equipe.
    $table = app(ManageCommand::class)->addItems(app(ManageCommand::class)->open($t1, null, 2, createTenantUser($tenant)), [line($burger)], createTenantUser($tenant));
    expect(fn () => $change->cancelByCustomer($table))->toThrow(ValidationException::class);

    $this->postJson(tenantUrl($tenant, '/cardapio/pedido/'.str_repeat('x', 32).'/cancelar'))->assertNotFound();
});

it('avisa o cliente no celular quando ninguém aceita', function () {
    ['burger' => $burger] = salon();
    $order = menuOrder($burger);
    customerPhone($order);
    FakePushTransport::reset();
    $warn = fn () => (new WarnWaitingOrder($order->id))->handle(app(StaffAlerts::class));

    $warn();
    expect(FakePushTransport::$sent)->toBeEmpty(); // cedo demais

    $this->travel(6)->minutes();
    $warn();
    expect(FakePushTransport::$sent)->toHaveCount(1)
        ->and(FakePushTransport::$sent[0]['payload']['title'])->toBe("Pedido #{$order->number}: esperando o restaurante");

    FakePushTransport::reset();
    app(ChangeOrderStatus::class)->handle($order, OrderStatus::Preparing);
    FakePushTransport::reset();
    app(CustomerAlerts::class)->orderWaiting($order->fresh());
    expect(FakePushTransport::$sent)->toBeEmpty();
});

it('manda a cozinha parar: cupom na fila não sai mais, e quem já tem o papel recebe outro', function () {
    ['burger' => $burger] = salon();
    $kitchen = PrintStation::create(['name' => 'Cozinha', 'is_default' => true]);
    $change = app(ChangeOrderStatus::class);

    // Ainda na fila: nada precisa sair.
    $queued = menuOrder($burger);
    expect(PrintJob::where('order_id', $queued->id)->count())->toBe(1);
    $change->cancelByCustomer($queued);
    expect(PrintJob::where('order_id', $queued->id)->count())->toBe(0);

    // Já impresso.
    $printed = menuOrder($burger);
    PrintJob::where('order_id', $printed->id)->update(['status' => 'printed', 'printed_at' => now()]);
    $change->handle($printed, OrderStatus::Preparing);
    $change->handle($printed, OrderStatus::Cancelled, createTenantUser(tenant()), 'Faltou pão');
    $stop = PrintJob::where('order_id', $printed->id)->latest('id')->first();
    $text = collect($stop->lines)->pluck('text')->implode("\n");

    expect($stop->status)->toBe('pending')->and($stop->print_station_id)->toBe($kitchen->id)
        ->and($text)->toContain('*** PEDIDO CANCELADO ***')->toContain('NÃO PREPARAR')->toContain('Faltou pão')->toContain($burger->name);

    // Pronto ou na rua: a cozinha já terminou, não sai papel.
    $ready = menuOrder($burger);
    PrintJob::where('order_id', $ready->id)->update(['status' => 'printed', 'printed_at' => now()]);
    $change->handle($ready, OrderStatus::Preparing);
    $change->handle($ready, OrderStatus::Ready);
    $change->handle($ready, OrderStatus::Cancelled, createTenantUser(tenant()), 'Cliente não veio');
    expect(PrintJob::where('order_id', $ready->id)->count())->toBe(1);
});

it('avisa no painel quando a estação de impressão está fechada', function () {
    ['tenant' => $tenant, 'burger' => $burger] = salon();
    $kitchen = PrintStation::create(['name' => 'Cozinha', 'is_default' => true]);
    $caixa = createTenantUser($tenant, ['caixa']);
    $change = app(ChangeOrderStatus::class);
    $alarm = fn () => Livewire::actingAs($caixa)->test(OrderAlarm::class);

    // Impressora cadastrada e nunca usada: não incomoda.
    $change->handle(menuOrder($burger), OrderStatus::Preparing);
    $this->travel(5)->minutes();
    $alarm()->assertDontSee('cupom parado');

    // Em uso: o próximo cupom que ficar parado avisa, depois de 2 minutos.
    PrintJob::query()->update(['status' => 'printed', 'printed_at' => now()]);
    $change->handle(menuOrder($burger), OrderStatus::Preparing);
    $alarm()->assertDontSee('cupom parado');
    $this->travel(3)->minutes();
    $alarm()->assertSee('Pedido sem imprimir')->assertSee('1 cupom parado')->assertSeeHtml('<strong>Cozinha</strong>: a')->assertSee('há 3 min')
        ->assertSee(route('printing.station', ['setores' => [$kitchen->id]]))
        ->assertDispatched('order-alarm', online: [], table: [], bill: []); // sem som

    // A estação pegou o cupom agora: está saindo.
    $job = PrintJob::latest('id')->first();
    $job->update(['status' => 'printing', 'claimed_at' => now()]);
    $alarm()->assertDontSee('cupom parado');

    // Pegou e travou.
    $this->travel(4)->minutes();
    $alarm()->assertSee('1 cupom parado')->assertSeeHtml('<strong>Cozinha</strong>: a');

    // Horas depois o papel não ajuda mais; e setor desligado não avisa.
    $this->travel(4)->hours();
    $alarm()->assertDontSee('cupom parado');
});

it('avisa que falta receber antes de fechar o caixa', function () {
    ['tenant' => $tenant, 'burger' => $burger, 't1' => $t1] = salon();
    $caixa = createTenantUser($tenant, ['caixa']);
    $ledger = app(CashLedger::class);
    $register = CashRegister::where('is_active', true)->first() ?? CashRegister::create(['name' => 'Balcão', 'is_active' => true]);
    $ledger->currentFor($caixa) ?? $ledger->open($register, $caixa, Money::parse('50,00'));
    $page = fn () => Livewire::actingAs($caixa)->test(CashPage::class);

    $page()->assertDontSee('Ainda falta receber')->call('startClosing')->assertSee('Depois de fechado, ele não recebe mais lançamentos');

    app(ManageCommand::class)->open($t1, null, 2, $caixa);
    menuOrder($burger);
    $order = menuOrder($burger);

    $page()->assertSee('Ainda falta receber antes de fechar')->assertSee('1 conta de mesa aberta')->assertSee('2 pedidos em andamento sem receber')
        ->assertSee('não aparece em nenhum caixa')
        ->call('startClosing')->assertSee('Fechar o caixa mesmo assim?');

    // Pago antes de sair não conta; e, com outro caixa aberto, diz para onde vai.
    app(ChangeOrderStatus::class)->markPaid($order, $caixa);
    $other = CashRegister::create(['name' => 'Caixa 2', 'is_active' => true]);
    $ledger->open($other, createTenantUser($tenant, ['caixa']), Money::zero());
    $page()->assertSee('1 pedido em andamento sem receber')->assertSee('vai para o caixa Caixa 2');

    // É um aviso: fechar continua possível.
    $page()->call('startClosing')->call('close')->assertHasNoErrors();
    expect($ledger->currentFor($caixa))->toBeNull();
});
