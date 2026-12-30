<?php

use App\Modules\Establishment\Models\Setting;
use App\Modules\Orders\Actions\PlaceOrder;
use App\Modules\Orders\Models\Order;
use App\Modules\Tables\Models\DiningTable;

// Quando o pedido não vai: a mensagem é clara, em português, e ninguém recomeça do zero.
// O que depende do navegador (sessão vencida, sem internet, rascunho) está em resources/js/connection.js
// e em partials/cart-script.blade.php. Cardápio dos testes: pizzeria() e pizzaLine(), em SizesAndFlavorsTest.

function sendOrder(array $menu, array $extra = []): mixed
{
    return asCustomer($menu['tenant'], fn () => test()->postJson(tenantUrl($menu['tenant'], '/cardapio/pedido'), $extra + [
        'cart' => json_encode([pizzaLine($menu['calzone'], null)]), 'fulfillment' => 'pickup', 'payment_method' => 'cash', 'name' => 'Rita', 'phone' => '11977775555',
    ]));
}

it('troco que não dá para entender volta com aviso, em vez de sair sem troco', function () {
    $p = pizzeria();

    sendOrder($p, ['change_for' => 'cem reais'])->assertStatus(422)->assertJsonPath('errors.change_for.0', 'Não entendi o valor do troco. Digite só o número, ex.: 100,00.');
    expect(Order::count())->toBe(0);

    sendOrder($p, ['change_for' => '100,00'])->assertCreated();
    expect(Order::sole()->payments()->sole()->change_for_cents->cents)->toBe(10000);

    // Trocou para Pix depois de digitar: o campo sumiu da tela e não pode barrar o envio.
    sendOrder($p, ['change_for' => 'cem reais', 'payment_method' => 'pix', 'phone' => '11977774444'])->assertCreated();
});

it('erro do servidor sai em português, sem detalhe técnico, e o mesmo envio pode ser repetido', function () {
    $p = pizzeria();
    config(['app.debug' => false]);
    $key = str_repeat('a1', 16);

    $this->mock(PlaceOrder::class)->shouldReceive('handle')->andThrow(new RuntimeException('SQLSTATE[08006] connection refused'));
    sendOrder($p, ['request_key' => $key])->assertStatus(500)
        ->assertExactJson(['title' => 'Algo deu errado do nosso lado', 'message' => 'Algo deu errado do nosso lado. Tente de novo em instantes.']);

    app()->forgetInstance(PlaceOrder::class);
    sendOrder($p, ['request_key' => $key])->assertCreated();
    sendOrder($p, ['request_key' => $key])->assertOk()->assertJsonPath('number', Order::sole()->number);
});

it('cupom demais e QR code trocado explicam o que fazer', function () {
    $p = pizzeria();
    $url = tenantUrl($p['tenant'], '/cardapio/pedido/cupom');

    asCustomer($p['tenant'], function () use ($url) {
        foreach (range(1, 20) as $i) {
            test()->postJson($url, ['code' => 'NADA', 'subtotal' => 1000])->assertStatus(422);
        }

        test()->postJson($url, ['code' => 'NADA', 'subtotal' => 1000])->assertStatus(429)
            ->assertJsonPath('message', 'Muitas tentativas seguidas. Espere um minuto e tente de novo.');
    });

    // No Wi-Fi do restaurante todos têm o mesmo IP: o cupom de um não bloqueia a mesa do outro.
    $table = DiningTable::create(['name' => '4']);
    $other = DiningTable::create(['name' => '5']);
    asCustomer($p['tenant'], function () use ($p, $table, $other) {
        $call = fn (DiningTable $table) => test()->post(tenantUrl($p['tenant'], "/cardapio/mesa/{$table->qr_token}/chamar"), ['reason' => 'waiter']);

        foreach (range(1, 6) as $i) {
            $call($table)->assertRedirect();
        }

        $call($table)->assertStatus(429)->assertSee('Muitas tentativas seguidas');
        $call($other)->assertRedirect();
    });

    $old = tenantUrl($p['tenant'], "/cardapio/mesa/{$table->qr_token}/pedido");
    $table->forceFill(['qr_token' => str_repeat('b', 24)])->save();

    asCustomer($p['tenant'], fn () => test()->postJson($old, ['cart' => '[]']))->assertNotFound()
        ->assertJsonPath('title', 'Este QR code não vale mais')->assertJsonPath('message', 'O restaurante pode ter trocado o código desta mesa. Chame o garçom ou veja o cardápio.');
});

it('restaurante fechado ou pausado: diz que a sacola fica guardada', function () {
    $p = pizzeria();
    $checkout = fn () => asCustomer($p['tenant'], fn () => test()->get(tenantUrl($p['tenant'], '/cardapio/pedido')))->assertOk();

    $checkout()->assertDontSee('Sua sacola fica guardada neste aparelho.')
        ->assertSee('Sua sacola e seus dados continuam aqui.')->assertSee('Sem internet. O que você escolheu continua guardado.');

    Setting::write('accepts_online_orders', false);
    $checkout()->assertSee('Sua sacola fica guardada neste aparelho.');
});

it('o limite de tentativas não passa de um restaurante para outro, nem do cupom para a sacola', function () {
    $p = pizzeria();
    $other = provisionTenant();
    $coupon = fn (string $url) => test()->postJson($url.'/pedido/cupom', ['code' => 'NADA', 'subtotal' => 1000]);
    $central = 'http://'.config('tenancy.central_domains')[0].'/cardapio/';

    app(\App\Tenancy\TenantContext::class)->reset();
    foreach (range(1, 20) as $i) {
        $coupon($central.$p['tenant']->slug)->assertStatus(422);
    }

    $coupon($central.$p['tenant']->slug)->assertStatus(429);
    $coupon(tenantUrl($p['tenant'], '/cardapio'))->assertStatus(422); // o outro endereço do mesmo cardápio é outra rota
    $coupon($central.$other->slug)->assertStatus(422);
    $this->postJson($central.$p['tenant']->slug.'/pedido/conferir', ['cart' => '[]'])->assertOk();

    // Nos links de acesso, trocar o código a cada vez não zera a conta.
    foreach (range(1, 20) as $i) {
        $this->get(tenantUrl($p['tenant'], '/suporte/entrar/'.Str::random(40)));
    }

    $this->get(tenantUrl($p['tenant'], '/suporte/entrar/'.Str::random(40)))->assertStatus(429);
});
