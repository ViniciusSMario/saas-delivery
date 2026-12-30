<?php

use App\Modules\Delivery\DeliveryFees;
use App\Modules\Delivery\Models\DeliveryZone;
use App\Modules\Establishment\Models\Setting;
use App\Modules\Menu\Actions\SaveCombo;
use App\Modules\Menu\Models\Addon;
use App\Modules\Menu\Models\AddonGroup;
use App\Modules\Menu\Models\ProductSize;
use App\Modules\Orders\Models\Order;
use App\Modules\Promotions\CouponType;
use App\Modules\Promotions\Models\Coupon;
use App\Modules\Tables\Actions\ManageCommand;
use App\Support\Money;

// Cardápio dos testes: pizzeria() e pizzaLine(), em SizesAndFlavorsTest.

/** O que a tela da sacola recebe ao conferir os itens. */
function checkCart(array $menu, array ...$lines): array
{
    return asCustomer($menu['tenant'], fn () => test()->postJson(tenantUrl($menu['tenant'], '/cardapio/pedido/conferir'), ['cart' => json_encode($lines)]))
        ->assertOk()->json('lines');
}

/** Envia o pedido pelo site, com a soma que o cliente viu na tela. */
function sendCart(array $menu, array $lines, mixed $seen): mixed
{
    return asCustomer($menu['tenant'], fn () => test()->post(tenantUrl($menu['tenant'], '/cardapio/pedido'), [
        'cart' => json_encode($lines), 'seen_subtotal' => $seen, 'fulfillment' => 'pickup', 'payment_method' => 'pix', 'name' => 'Rita', 'phone' => '11977775555',
    ]));
}

it('confere a sacola com os preços de agora: tamanho, sabores, adicional e combo', function () {
    $p = pizzeria();
    $group = AddonGroup::create(['name' => 'Borda', 'min_choices' => 0, 'max_choices' => 1]);
    $catupiry = Addon::create(['addon_group_id' => $group->id, 'name' => 'Catupiry', 'price_cents' => Money::parse('8')]);
    $p['calabresa']->addonGroups()->sync([$group->id => ['position' => 0]]);
    $combo = app(SaveCombo::class)->handle(null, ['name' => 'Solteiro', 'price' => Money::parse('33')], [['product_id' => $p['calabresa']->id, 'size_id' => $p['broto']->id, 'quantity' => 1]]);

    $lines = [
        pizzaLine($p['calabresa'], $p['grande'], [$p['portuguesa']], ['addons' => [$catupiry->id]]),
        ['type' => 'combo', 'id' => $combo->id, 'quantity' => 2],
        pizzaLine($p['calzone'], null),
    ];
    $before = checkCart($p, ...$lines);

    expect($before[0])->toBe(['name' => '1/2 Calabresa + 1/2 Portuguesa (Grande)', 'unit' => 6100, 'addons' => [['id' => $catupiry->id, 'name' => 'Catupiry', 'price' => 800]]])
        ->and($before[1])->toBe(['name' => 'Solteiro', 'unit' => 3300, 'addons' => []])
        ->and($before[2])->toBe(['name' => 'Calzone', 'unit' => 3800, 'addons' => []]);

    ProductSize::where(['product_id' => $p['portuguesa']->id, 'category_size_id' => $p['grande']->id])->update(['price_cents' => 6500]);
    $catupiry->update(['price_cents' => Money::parse('9')]);
    $combo->update(['price_cents' => Money::parse('31')]);
    $after = checkCart($p, ...$lines);

    expect($after[0]['unit'])->toBe(6500)
        ->and($after[0]['addons'][0]['price'])->toBe(900)
        ->and($after[1]['unit'])->toBe(3100)
        ->and($after[2])->toBe($before[2])
        ->and(Order::count())->toBe(0);
});

it('diz qual item não dá mais para pedir, sem derrubar os outros', function () {
    $p = pizzeria();
    $p['portuguesa']->update(['is_available' => false]);
    $p['calzone']->update(['is_active' => false]);

    $lines = checkCart(
        $p,
        pizzaLine($p['portuguesa'], $p['broto']),
        pizzaLine($p['calzone'], null),
        pizzaLine($p['calabresa'], null), // sacola de antes de a categoria ter tamanhos
        pizzaLine($p['calabresa'], $p['broto']),
    );

    expect($lines[0])->toBe(['problem' => 'Portuguesa está esgotado no momento.'])
        ->and($lines[1])->toBe(['problem' => 'Um item do pedido não está mais no cardápio.'])
        ->and($lines[2])->toBe(['problem' => 'Calabresa: escolha o tamanho.'])
        ->and($lines[3]['unit'])->toBe(3000);
});

it('sacola vazia, estragada ou enorme não quebra a conferência', function () {
    $p = pizzeria();

    expect(checkCart($p))->toBe([])
        ->and(checkCart($p, ...array_fill(0, 60, pizzaLine($p['calzone'], null))))->toHaveCount(50)
        ->and(checkCart($p, ['type' => 'product'], ['type' => 'combo', 'id' => 999, 'quantity' => 1]))->toBe([
            ['problem' => 'Quantidade inválida.'], ['problem' => 'Um combo do pedido não está mais disponível.'],
        ]);

    asCustomer($p['tenant'], fn () => $this->postJson(tenantUrl($p['tenant'], '/cardapio/pedido/conferir'), ['cart' => 'nada']))->assertOk()->assertExactJson(['lines' => []]);
});

it('não cobra mais do que o cliente viu: preço que subiu volta para ele conferir', function () {
    $p = pizzeria();
    $lines = [pizzaLine($p['calzone'], null, extra: ['quantity' => 2])];
    $p['calzone']->update(['price_cents' => Money::parse('40')]);

    sendCart($p, $lines, 7600)->assertRedirect(tenantUrl($p['tenant'], '/cardapio/pedido'))
        ->assertSessionHasErrors(['lines' => 'O preço mudou depois que você escolheu: os itens agora somam R$ 80,00 (antes, R$ 76,00). Confira e envie de novo.']);
    expect(Order::count())->toBe(0);

    // Conferiu o novo total e enviou.
    sendCart($p, $lines, 8000)->assertSessionHasNoErrors();
    expect(Order::sole()->total_cents->format())->toBe('R$ 80,00');
});

it('preço que baixou entra pelo valor novo, e aba antiga sem a soma continua pedindo', function (mixed $seen) {
    $p = pizzeria();
    $p['calzone']->update(['price_cents' => Money::parse('35')]);

    sendCart($p, [pizzaLine($p['calzone'], null)], $seen)->assertSessionHasNoErrors();
    expect(Order::sole()->total_cents->format())->toBe('R$ 35,00');
})->with(['viu mais caro' => 3800, 'sem a soma' => null, 'texto' => 'abc', 'negativo' => -1, 'lista' => [[1]]]);

it('na mesa vale o mesmo: confere os itens e não lança mais caro do que o cliente viu', function () {
    ['tenant' => $tenant, 't2' => $table, 'burger' => $burger] = qrTable();
    app(ManageCommand::class)->open($table, null, 2, createTenantUser($tenant, ['garcom']));
    $url = tenantUrl($tenant, "/cardapio/mesa/{$table->qr_token}/pedido");
    $price = $burger->price_cents->cents;

    asCustomer($tenant, fn () => $this->get($url))->assertOk()
        ->assertSee(str_replace('/', '\\/', '/cardapio/pedido/conferir'), false)->assertSee('name="seen_subtotal"', false);

    $burger->update(['price_cents' => Money::cents($price + 100)]);
    asCustomer($tenant, fn () => $this->post($url, ['cart' => cartJson($burger), 'seen_subtotal' => $price]))
        ->assertSessionHasErrors(['lines' => 'O preço mudou depois que você escolheu: os itens agora somam '.Money::cents($price + 100)->format().' (antes, '.Money::cents($price)->format().'). Confira e envie de novo.']);
    expect(Order::count())->toBe(0);

    asCustomer($tenant, fn () => $this->post($url, ['cart' => cartJson($burger), 'seen_subtotal' => $price + 100]))->assertSessionHasNoErrors();
    expect(Order::sole()->total_cents->cents)->toBe($price + 100);
});

/** Pedido de entrega de um calzone (R$ 38,00), com a taxa que o cliente viu na tela. */
function sendDelivery(array $menu, mixed $seenFee, array $extra = []): mixed
{
    return asCustomer($menu['tenant'], fn () => test()->post(tenantUrl($menu['tenant'], '/cardapio/pedido'), $extra + [
        'cart' => json_encode([pizzaLine($menu['calzone'], null)]), 'seen_subtotal' => 3800, 'seen_fee' => $seenFee,
        'fulfillment' => 'delivery', 'payment_method' => 'pix', 'name' => 'Rita', 'phone' => '11977775555',
        'address' => ['street' => 'Rua A', 'number' => '10', 'district' => 'Centro'],
    ]));
}

it('taxa de entrega que subiu com a página aberta volta para o cliente conferir', function () {
    $p = pizzeria();
    Setting::write('delivery_fee_cents', 700);
    $page = tenantUrl($p['tenant'], '/cardapio/pedido');

    sendDelivery($p, 500)->assertRedirect($page)
        ->assertSessionHasErrors(['delivery_fee' => 'A taxa de entrega mudou: agora é R$ 7,00 (antes, R$ 5,00). Confira o novo total e envie de novo.']);
    expect(Order::count())->toBe(0);

    sendDelivery($p, 0)->assertSessionHasErrors(['delivery_fee' => 'A taxa de entrega mudou: agora é R$ 7,00 (antes, grátis). Confira o novo total e envie de novo.']);

    sendDelivery($p, 700)->assertSessionHasNoErrors();
    expect(Order::sole()->total_cents->format())->toBe('R$ 45,00');
});

it('com taxa por bairro confere a do bairro escolhido', function () {
    $p = pizzeria();
    Setting::write('delivery_fee_mode', DeliveryFees::MODE_ZONES);
    DeliveryZone::create(['name' => 'Centro', 'fee_cents' => Money::parse('6')]);
    DeliveryZone::create(['name' => 'Longe', 'fee_cents' => Money::parse('20')]);

    sendDelivery($p, 500)->assertSessionHasErrors('delivery_fee');
    sendDelivery($p, 600)->assertSessionHasNoErrors();
    expect(Order::sole()->delivery_fee_cents->format())->toBe('R$ 6,00');
});

it('não atrapalha quem não paga mais: taxa que baixou, retirada, aba antiga e cupom de entrega grátis', function (mixed $seenFee, array $extra, string $total) {
    $p = pizzeria();
    Setting::write('delivery_fee_cents', 700);
    Coupon::create(['code' => 'FRETE', 'type' => CouponType::FreeDelivery]);

    sendDelivery($p, $seenFee, $extra)->assertSessionHasNoErrors();
    expect(Order::sole()->total_cents->format())->toBe($total);
})->with([
    'taxa que baixou' => [900, [], 'R$ 45,00'],
    'aba antiga' => [null, [], 'R$ 45,00'],
    'retirada' => ['', ['fulfillment' => 'pickup'], 'R$ 38,00'],
    'entrega grátis' => [500, ['coupon' => 'FRETE'], 'R$ 38,00'],
]);

/** O mesmo envio do jeito que a sacola faz, para mostrar o resultado na tela de envio. */
function sendJson(array $menu, array $extra = []): mixed
{
    return asCustomer($menu['tenant'], fn () => test()->postJson(tenantUrl($menu['tenant'], '/cardapio/pedido'), $extra + [
        'cart' => json_encode([pizzaLine($menu['calzone'], null)]), 'seen_subtotal' => 3800, 'seen_fee' => 700, 'request_key' => str_repeat('a', 32),
        'fulfillment' => 'delivery', 'payment_method' => 'pix', 'name' => 'Rita', 'phone' => '11977775555',
        'address' => ['street' => 'Rua A', 'number' => '10', 'district' => 'Centro'],
    ]));
}

it('a sacola recebe o número e o endereço do pedido; reenviar leva ao mesmo', function () {
    $p = pizzeria();
    Setting::write('delivery_fee_cents', 700);

    $first = sendJson($p)->assertCreated();
    $order = Order::sole();
    $url = tenantUrl($p['tenant'], "/cardapio/pedido/{$order->public_token}?novo=1");
    $first->assertExactJson(['url' => $url, 'number' => $order->number, 'repeated' => false, 'pix' => false]);

    sendJson($p)->assertOk()->assertExactJson(['url' => $url, 'number' => $order->number, 'repeated' => false, 'pix' => false]);
    $this->travel(5)->minutes();
    sendJson($p)->assertOk()->assertJson(['repeated' => true]);
    asCustomer($p['tenant'], fn () => $this->get($url))->assertOk()->assertSee('Este pedido já tinha chegado ao restaurante');
    expect(Order::count())->toBe(1);
});

it('o pedido recusado volta com o problema e as taxas de agora', function () {
    $p = pizzeria();
    Setting::write('delivery_fee_cents', 900);
    Setting::write('min_order_cents', 1000);

    sendJson($p)->assertUnprocessable()->assertExactJson([
        'errors' => ['delivery_fee' => ['A taxa de entrega mudou: agora é R$ 9,00 (antes, R$ 7,00). Confira o novo total e envie de novo.']],
        'fees' => ['base' => 900, 'zones' => [], 'minimum' => 1000],
        'slots' => [],
    ]);

    Setting::write('delivery_fee_mode', DeliveryFees::MODE_ZONES);
    DeliveryZone::create(['name' => 'Vila', 'fee_cents' => Money::parse('6'), 'min_order_cents' => Money::parse('30')]);
    sendJson($p)->assertUnprocessable()->assertJsonValidationErrorFor('address.district')->assertJsonPath('fees.zones', ['Vila' => ['fee' => 600, 'min' => 3000]]);

    sendJson($p, ['phone' => '123'])->assertUnprocessable()->assertJsonValidationErrorFor('customer.phone');
    expect(Order::count())->toBe(0);
});

it('na mesa o envio também responde com o resultado', function () {
    ['tenant' => $tenant, 't2' => $table, 'burger' => $burger] = qrTable();
    $url = tenantUrl($tenant, "/cardapio/mesa/{$table->qr_token}");

    asCustomer($tenant, fn () => $this->postJson($url.'/pedido', ['cart' => cartJson($burger)]))
        ->assertUnprocessable()->assertJsonPath('errors.lines.0', 'Para pedir pelo celular, peça ao garçom para abrir a mesa.');

    app(ManageCommand::class)->open($table, null, 2, createTenantUser($tenant, ['garcom']));
    asCustomer($tenant, fn () => $this->postJson($url.'/pedido', ['cart' => cartJson($burger)]))
        ->assertCreated()->assertExactJson(['url' => $url.'?enviado='.Order::sole()->number.'#pedidos', 'number' => Order::sole()->number]);
});
