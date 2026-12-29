<?php

use App\Livewire\Tenant\Delivery\Board as DeliveryBoard;
use App\Livewire\Tenant\Establishment\EditSettings;
use App\Livewire\Tenant\OrderAlarm;
use App\Livewire\Tenant\Orders\Board;
use App\Livewire\Tenant\Orders\Show;
use App\Modules\Access\Models\AuditLog;
use App\Modules\Cash\Models\CashMovement;
use App\Modules\Establishment\Models\Establishment;
use App\Modules\Establishment\Models\Setting;
use App\Modules\Orders\Actions\ChangeOrderStatus;
use App\Modules\Orders\Actions\PlaceOrder;
use App\Modules\Orders\Enums\OrderSource;
use App\Modules\Orders\Enums\OrderStatus;
use App\Modules\Orders\Enums\PaymentStatus;
use App\Modules\Orders\Enums\PixKeyType;
use App\Modules\Orders\Models\Order;
use App\Modules\Orders\PixAccount;
use App\Modules\Push\Transports\FakePushTransport;
use App\Support\Money;
use App\Support\PixCode;
use Livewire\Livewire;

beforeEach(fn () => FakePushTransport::reset());

/** Restaurante com a chave Pix cadastrada. */
function pixShop(): array
{
    $shop = salon();
    Establishment::current()->fill(['trade_name' => 'Cantina da Ana', 'city' => 'São José do Rio Preto'])->save();
    Setting::write(PixAccount::TYPE, 'phone');
    Setting::write(PixAccount::KEY, '+5519988887777');
    Setting::write(PixAccount::HOLDER, 'Ana Conceição Araújo');
    Setting::write(PixAccount::WHATSAPP, '19977775555');

    return $shop;
}

function pixOrder(array $shop, string $method = 'pix', OrderSource $source = OrderSource::Online): Order
{
    return app(PlaceOrder::class)->handle([
        'lines' => [['type' => 'product', 'id' => $shop['burger']->id, 'quantity' => 2]],
        'fulfillment' => 'pickup',
        'customer' => ['name' => 'Rita', 'phone' => '11955554444'],
        'payment_method' => $method,
    ], $source);
}

/** Campos do código Pix: [código => valor]. */
function pixFields(string $code): array
{
    for ($fields = [], $i = 0; $i < strlen($code); $i += 4 + $size) {
        $size = (int) substr($code, $i + 2, 2);
        $fields[substr($code, $i, 2)] = substr($code, $i + 4, $size);
    }

    return $fields;
}

it('o código Pix é igual ao exemplo do manual do Banco Central', function () {
    expect(PixCode::make('123e4567-e12b-12d1-a456-426655440000', 'Fulano de Tal', 'BRASILIA'))
        ->toBe('00020126580014br.gov.bcb.pix0136123e4567-e12b-12d1-a456-4266554400005204000053039865802BR5913Fulano de Tal6008BRASILIA62070503***63041D3D');
});

it('o código leva o valor e cabe nos limites, sem acento', function () {
    $fields = pixFields(PixCode::make('+5519988887777', 'Conceição & Irmãos Comércio de Alimentos', 'São José do Rio Preto', Money::parse('1234.5'), 'PEDIDO#25'));

    expect($fields['54'])->toBe('1234.50')
        ->and($fields['59'])->toBe('Conceicao Irmaos Comercio')
        ->and($fields['60'])->toBe('Sao Jose do Rio')
        ->and(pixFields($fields['26']))->toBe(['00' => 'br.gov.bcb.pix', '01' => '+5519988887777'])
        ->and(pixFields($fields['62']))->toBe(['05' => 'PEDIDO25'])
        ->and(pixFields(PixCode::make('a@b.com', '', ''))['60'])->toBe('BRASIL');
});

it('cada tipo de chave é conferido e vai no formato do Pix', function (PixKeyType $type, string $typed, ?string $key) {
    expect($type->normalize($typed))->toBe($key);
})->with([
    [PixKeyType::Phone, '(19) 98888-7777', '+5519988887777'],
    [PixKeyType::Phone, '+55 19 98888-7777', '+5519988887777'],
    [PixKeyType::Phone, '(19) 3333-4444', null],
    [PixKeyType::Cpf, '529.982.247-25', '52998224725'],
    [PixKeyType::Cpf, '529.982.247-26', null],
    [PixKeyType::Cpf, '11.222.333/0001-81', null],
    [PixKeyType::Cnpj, '11.222.333/0001-81', '11222333000181'],
    [PixKeyType::Email, ' Pix@Cantina.com.br ', 'pix@cantina.com.br'],
    [PixKeyType::Email, 'pix@', null],
    [PixKeyType::Random, '123E4567-E12B-12D1-A456-426655440000', '123e4567-e12b-12d1-a456-426655440000'],
    [PixKeyType::Random, '123e4567', null],
]);

it('a chave é cadastrada nas configurações, com o telefone do restaurante sugerido', function () {
    $shop = salon();
    Establishment::current()->fill(['phone' => '19977775555'])->save();
    $this->actingAs(createTenantUser($shop['tenant']));

    $page = Livewire::test(EditSettings::class)
        ->assertSet('pix_whatsapp', '(19) 97777-5555')
        ->assertDontSee('Teste a chave salva')
        ->set('pix_key_type', 'cpf')->assertSee('seu CPF')
        ->set('pix_key', '529.982.247-26')->set('pix_whatsapp', '')
        ->call('save')->assertHasErrors(['pix_key', 'pix_holder', 'pix_whatsapp']);
    expect(PixAccount::current())->toBeNull();

    $page->set('pix_key', '529.982.247-25')->set('pix_holder', 'Ana Araújo')->set('pix_whatsapp', '(19) 97777-5555')->call('save')->assertHasNoErrors();

    $pix = PixAccount::current();
    expect([$pix->type, $pix->key, $pix->holder, $pix->whatsapp])->toBe([PixKeyType::Cpf, '52998224725', 'Ana Araújo', '19977775555'])
        ->and(AuditLog::where('action', 'settings.updated')->latest('id')->first()->toJson())->toContain('pix_key');

    // Apagar a chave desliga; o resto do cadastro continua lá para a próxima.
    Livewire::test(EditSettings::class)->assertSet('pix_key', '529.982.247-25')->assertSee('Teste a chave salva')->set('pix_key', '')->call('save')->assertHasNoErrors();
    expect(PixAccount::current())->toBeNull()->and(Setting::read(PixAccount::HOLDER))->toBe('Ana Araújo');
});

it('quem não usa Pix salva as configurações como antes', function () {
    $shop = salon();
    Establishment::current()->fill(['phone' => '0800 123 / ramal 45'])->save();
    $this->actingAs(createTenantUser($shop['tenant']));

    Livewire::test(EditSettings::class)->set('welcome_message', 'Oi!')->call('save')->assertHasNoErrors();
    expect(Setting::where('key', 'like', 'pix%')->count())->toBe(0);
});

it('o cliente recebe o código com o valor do pedido e o WhatsApp do comprovante', function () {
    $shop = pixShop();
    $order = pixOrder($shop);
    $page = asCustomer($shop['tenant'], fn () => $this->get(tenantUrl($shop['tenant'], "/cardapio/pedido/{$order->public_token}")))->assertOk();
    $charge = PixAccount::current()->charge($order);

    $page->assertSee('Pague com Pix')->assertSee('R$ 60,00')->assertSee('Ana Conceição Araújo')->assertSee('(19) 98888-7777')
        ->assertSee($charge['qr'], false)->assertSee(e($charge['proof_url']), false);
    expect(pixFields($charge['code'])['54'])->toBe('60.00')
        ->and($charge['proof_url'])->toStartWith('https://wa.me/5519977775555?text=')
        ->and(rawurldecode($charge['proof_url']))->toContain("comprovante do Pix do pedido #{$order->number}, de R\$ 60,00, em nome de Rita.");
});

it('sem chave, com outra forma de pagamento ou com o pedido encerrado, não há cobrança', function () {
    $shop = pixShop();
    $url = fn (Order $order) => tenantUrl($shop['tenant'], "/cardapio/pedido/{$order->public_token}");
    $see = fn (Order $order) => asCustomer($shop['tenant'], fn () => $this->get($url($order)))->assertOk();

    $see(pixOrder($shop, 'credit'))->assertDontSee('Pague com Pix');

    $cancelled = pixOrder($shop);
    app(ChangeOrderStatus::class)->handle($cancelled, OrderStatus::Cancelled, null, 'Sem estoque');
    $see($cancelled)->assertDontSee('Pague com Pix')->assertDontSee('Pix confirmado');

    $order = pixOrder($shop);
    Setting::write(PixAccount::KEY, '');
    $see($order)->assertDontSee('Pague com Pix')->assertSee('Pix · A receber');
    $this->actingAs(createTenantUser($shop['tenant']));
    Livewire::test(Board::class)->assertSee('#'.$order->number)->assertDontSee('Pix a conferir');
    Livewire::test(Show::class, ['order' => $order])->assertSee('Marcar como pago')->assertDontSee('Pix recebido');
});

it('o envio avisa a sacola quando falta pagar o Pix', function () {
    $shop = pixShop();
    $send = fn (string $method) => asCustomer($shop['tenant'], fn () => $this->postJson(tenantUrl($shop['tenant'], '/cardapio/pedido'), [
        'cart' => cartJson($shop['burger']), 'fulfillment' => 'pickup', 'payment_method' => $method, 'name' => 'Rita', 'phone' => '11955554444',
    ]))->assertCreated();

    $send('pix')->assertJsonPath('pix', true);
    $send('credit')->assertJsonPath('pix', false);
    asCustomer($shop['tenant'], fn () => $this->get(tenantUrl($shop['tenant'], '/cardapio/pedido')))->assertSee('aparece o código Pix com o valor');
});

it('a equipe confirma o Pix no painel: entra no caixa uma vez, e o cliente fica sabendo', function () {
    $shop = pixShop();
    $user = createTenantUser($shop['tenant']);
    openCashFor($user);
    $order = pixOrder($shop);
    $base = tenantUrl($shop['tenant'], "/cardapio/pedido/{$order->public_token}");
    asCustomer($shop['tenant'], fn () => $this->postJson($base.'/avisos', browserSubscription()))->assertSuccessful();
    asCustomer($shop['tenant'], fn () => $this->getJson($base.'/status'))->assertJsonPath('paid', false);
    $this->actingAs($user);

    Livewire::test(OrderAlarm::class)->assertSee('Pix a conferir');
    $board = Livewire::test(Board::class)->assertSee('Pix a conferir')->assertSee('comprovante pode ser falso')
        ->call('confirmPix', $order->id)->assertDontSee('Pix a conferir')->assertSee('Pix pago');
    // Outra tela aberta, com o botão ainda lá.
    $board->call('confirmPix', $order->id);

    $payment = $order->payments()->sole();
    expect($payment->status)->toBe(PaymentStatus::Paid)
        ->and(CashMovement::where('order_id', $order->id)->count())->toBe(1)
        ->and(AuditLog::where('action', 'order.paid')->count())->toBe(1)
        ->and($order->fresh()->status)->toBe(OrderStatus::Received);

    $pushes = customerPushes($order);
    expect($pushes)->toHaveCount(1)->and(json_encode($pushes, JSON_UNESCAPED_UNICODE))->toContain("Pix do pedido #{$order->number} confirmado");
    asCustomer($shop['tenant'], fn () => $this->getJson($base.'/status'))->assertJsonPath('paid', true);
    asCustomer($shop['tenant'], fn () => $this->get($base))->assertSee('Pix confirmado')->assertDontSee('Pague com Pix');
});

it('a página do pedido também confirma, e quem só entrega não', function () {
    $shop = pixShop();
    $order = pixOrder($shop);
    $this->actingAs(createTenantUser($shop['tenant'], ['entregador']));
    Livewire::test(Board::class)->call('confirmPix', $order->id)->assertForbidden();

    $this->actingAs(createTenantUser($shop['tenant']));
    Livewire::test(Show::class, ['order' => $order])->assertSee('Pix recebido')->assertDontSee('Marcar como pago')->call('markPaid')->assertDontSee('Pix recebido');
    expect($order->fresh()->isPaid())->toBeTrue();
});

it('o entregador é avisado de que o Pix pode já ter sido pago', function () {
    $shop = pixShop();
    $order = app(PlaceOrder::class)->handle([
        'lines' => [['type' => 'product', 'id' => $shop['burger']->id, 'quantity' => 1]], 'fulfillment' => 'delivery',
        'customer' => ['name' => 'Rita', 'phone' => '11955554444'], 'address' => ['street' => 'Rua A', 'number' => '1', 'district' => 'Centro'], 'payment_method' => 'pix',
    ], OrderSource::Online);
    foreach ([OrderStatus::Preparing, OrderStatus::Ready] as $status) {
        app(ChangeOrderStatus::class)->handle($order, $status);
    }
    $this->actingAs(createTenantUser($shop['tenant']));

    Livewire::test(DeliveryBoard::class)->assertSee('Confira com a loja antes de cobrar');
    app(ChangeOrderStatus::class)->markPaid($order);
    Livewire::test(DeliveryBoard::class)->assertDontSee('Confira com a loja antes de cobrar')->assertSee('Não precisa cobrar');
});
