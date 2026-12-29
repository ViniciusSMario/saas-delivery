<?php

use App\Http\Controllers\Tenant\PublicOrderController;
use App\Modules\Customers\Models\Customer;
use App\Modules\Establishment\Models\Setting;
use App\Modules\Orders\Actions\ChangeOrderStatus;
use App\Modules\Orders\Actions\PlaceOrder;
use App\Modules\Orders\Enums\OrderStatus;
use App\Modules\Orders\Events\OrderPlaced;
use App\Modules\Orders\Models\Order;
use App\Modules\Tables\Actions\ManageCommand;
use App\Tenancy\TenantContext;
use Illuminate\Support\Facades\Event;

/** Formulário do cardápio (retirada, Pix), com o código do envio. */
function sendForm(string $cart, ?string $key, array $overrides = []): array
{
    return $overrides + ['cart' => $cart, 'name' => 'Rita', 'phone' => '11977776666', 'fulfillment' => 'pickup', 'payment_method' => 'pix', 'request_key' => $key];
}

it('reenviar o mesmo pedido leva ao que já entrou, sem criar outro', function () {
    ['tenant' => $tenant, 'burger' => $burger] = salon();
    $url = tenantUrl($tenant, '/cardapio/pedido');
    $form = sendForm(cartJson($burger), str_repeat('a1', 16));
    $placed = 0;
    Event::listen(OrderPlaced::class, function () use (&$placed) {
        $placed++;
    });

    $first = asCustomer($tenant, fn () => $this->post($url, $form));
    $order = Order::sole();
    $page = $url.'/'.$order->public_token;
    $first->assertRedirect($page.'?novo=1')->assertSessionHas('order_repeated', false);

    // Toque duplo: chega junto, sem explicação na tela.
    asCustomer($tenant, fn () => $this->post($url, $form))->assertRedirect($page.'?novo=1')->assertSessionHas('order_repeated', false);

    // A internet caiu e o cliente enviou de novo um minuto depois: avisa que já tinha chegado.
    $this->travel(1)->minutes();
    asCustomer($tenant, fn () => $this->post($url, $form))->assertRedirect($page.'?novo=1');
    asCustomer($tenant, fn () => $this->get($page.'?novo=1'))->assertOk()->assertSee('já tinha chegado ao restaurante')->assertDontSee('Pedido enviado!');

    expect(Order::count())->toBe(1)->and($placed)->toBe(1)->and(Customer::count())->toBe(1);
});

it('o reenvio vale mesmo se a loja fechou ou o cupom de uso único já foi gasto', function () {
    ['tenant' => $tenant, 'burger' => $burger] = salon();
    makeCoupon(['code' => 'UMAVEZ', 'usage_limit' => 1]);
    $url = tenantUrl($tenant, '/cardapio/pedido');
    $form = sendForm(cartJson($burger, 2), str_repeat('b2', 16), ['coupon' => 'UMAVEZ']);

    asCustomer($tenant, fn () => $this->post($url, $form))->assertSessionHasNoErrors();
    Setting::write('accepts_online_orders', false);
    asCustomer($tenant, fn () => $this->post($url, $form))->assertSessionHasNoErrors()->assertRedirect($url.'/'.Order::sole()->public_token.'?novo=1');
});

it('pedido novo continua sendo novo: outro código, sem código, código antigo ou pedido cancelado', function () {
    ['tenant' => $tenant, 'burger' => $burger] = salon();
    $url = tenantUrl($tenant, '/cardapio/pedido');
    $send = fn (?string $key) => asCustomer($tenant, fn () => $this->post($url, sendForm(cartJson($burger), $key)))->assertSessionHasNoErrors();
    $key = str_repeat('c3', 16);

    $send($key);
    $send(str_repeat('d4', 16));
    $send(null);
    $send(null);
    $send('<script>');
    expect(Order::count())->toBe(5)->and(Order::whereNotNull('request_key')->count())->toBe(2);

    // Cancelado pela loja: enviar de novo cria outro.
    app(ChangeOrderStatus::class)->handle(Order::where('request_key', $key)->sole(), OrderStatus::Cancelled, null, 'Sem entregador');
    $send($key);
    expect(Order::count())->toBe(6);

    // Código esquecido no celular desde outra hora não esconde o pedido novo.
    $this->travel(PlaceOrder::REPEAT_MINUTES + 1)->minutes();
    $send(str_repeat('d4', 16));
    expect(Order::count())->toBe(7);
});

it('o pedido pela mesa também não entra em dobro', function () {
    ['tenant' => $tenant, 'burger' => $burger, 't1' => $t1, 'url' => $url] = qrTable('open');
    app(ManageCommand::class)->open($t1, null, 2, null);
    $form = ['cart' => cartJson($burger), 'request_key' => str_repeat('e5', 16)];

    $first = asCustomer($tenant, fn () => $this->post($url($t1, '/pedido'), $form))->headers->get('Location');
    $second = asCustomer($tenant, fn () => $this->post($url($t1, '/pedido'), $form))->headers->get('Location');

    expect(Order::count())->toBe(1)->and($second)->toBe($first)->and($first)->toContain('enviado='.Order::sole()->number);
});

it('o código de um restaurante não acha pedido de outro', function () {
    ['tenant' => $a, 'burger' => $burger] = salon();
    $key = str_repeat('f6', 16);
    asCustomer($a, fn () => $this->post(tenantUrl($a, '/cardapio/pedido'), sendForm(cartJson($burger), $key)))->assertSessionHasNoErrors();
    expect(PlaceOrder::repeated($key))->not->toBeNull();

    app(TenantContext::class)->reset();
    expect(inTenant(tenantBySlug('teste2'), fn () => PlaceOrder::repeated($key)))->toBeNull();
});

it('envios repetidos não gastam o limite de pedidos do aparelho', function () {
    ['tenant' => $tenant, 'burger' => $burger] = salon();
    $url = tenantUrl($tenant, '/cardapio/pedido');

    for ($i = 0; $i < PublicOrderController::MAX_ORDERS_PER_WINDOW + 2; $i++) {
        asCustomer($tenant, fn () => $this->post($url, sendForm(cartJson($burger), str_repeat('a7', 16))))->assertSessionHasNoErrors();
    }

    asCustomer($tenant, fn () => $this->post($url, sendForm(cartJson($burger), str_repeat('b8', 16))))->assertSessionHasNoErrors();
    expect(Order::count())->toBe(2);
});

it('depois de um pedido recusado, o checkout volta com o campo de cupom funcionando', function () {
    ['tenant' => $tenant, 'burger' => $burger] = salon();
    $url = tenantUrl($tenant, '/cardapio/pedido');

    asCustomer($tenant, fn () => $this->from($url)->post($url, sendForm(cartJson($burger), null, ['phone' => '123', 'coupon' => ''])))->assertSessionHasErrors();
    asCustomer($tenant, fn () => $this->get($url))->assertOk()->assertDontSee('couponCode: null', false)->assertDontSee('district: null', false);
});
