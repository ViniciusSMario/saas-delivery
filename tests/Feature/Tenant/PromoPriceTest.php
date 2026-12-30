<?php

use App\Livewire\Tenant\Menu\Products\Form as ProductForm;
use App\Livewire\Tenant\Menu\Products\Index as ProductIndex;
use App\Livewire\Tenant\Tables\CommandPage;
use App\Modules\Access\AuditText;
use App\Modules\Access\Models\AuditLog;
use App\Modules\Menu\Models\Product;
use App\Modules\Orders\Actions\PlaceOrder;
use App\Modules\Orders\Enums\OrderSource;
use App\Modules\Orders\Models\Order;
use App\Modules\Orders\Reorder;
use App\Modules\Tables\Actions\ManageCommand;
use App\Support\Money;
use Carbon\CarbonImmutable;
use Livewire\Livewire;

// Sexta-feira, 18h: happy hour.
beforeEach(fn () => $this->travelTo(CarbonImmutable::parse('2026-10-09 18:00', 'America/Sao_Paulo')));

const HAPPY = ['days' => [1, 2, 3, 4, 5], 'from' => '17:00', 'until' => '19:00'];

function buyOnline(Product $product, int $quantity = 1): Order
{
    return app(PlaceOrder::class)->handle([
        'lines' => [line($product, $quantity)], 'fulfillment' => 'pickup',
        'customer' => ['name' => 'Ana', 'phone' => '11988887777'], 'payment_method' => 'pix',
    ], OrderSource::Online);
}

it('cobra o preço promocional só enquanto ele vale, no site, na mesa e ao pedir de novo', function () {
    ['tenant' => $tenant, 'burger' => $burger, 't1' => $mesa] = salon();
    $burger->update(['promo' => ['cents' => 2190, 'hours' => HAPPY]]);
    $garcom = userIn($tenant, ['garcom']);

    $order = buyOnline($burger, 2);
    expect($order->total_cents->format())->toBe('R$ 43,80')
        ->and(app(PlaceOrder::class)->checkCart([line($burger)])[0]['unit'])->toBe(2190);

    $command = app(ManageCommand::class)->open($mesa, null, 1, $garcom);
    $this->actingAs($garcom);
    Livewire::test(CommandPage::class, ['command' => $command])->assertSee('R$ 21,90')->call('addProduct', $burger->id)->assertSet('cart.0.unit', 2190)->call('send')->assertHasNoErrors();
    expect($command->itemsSubtotal()->format())->toBe('R$ 21,90');

    // 19h em ponto: volta o preço normal, e o pedido antigo continua com o da venda.
    $this->travelTo(CarbonImmutable::parse('2026-10-09 19:00', 'America/Sao_Paulo'));
    expect(buyOnline($burger)->total_cents->format())->toBe('R$ 30,00')
        ->and($order->refresh()->total_cents->format())->toBe('R$ 43,80')
        ->and(app(PlaceOrder::class)->checkCart([line($burger)])[0]['unit'])->toBe(3000);
});

it('com tamanhos, o desconto cai em cada um e em cada sabor', function () {
    $p = pizzeria();
    $p['calabresa']->update(['promo' => ['percent' => 20]]);

    expect(sellPizza(pizzaLine($p['calabresa'], $p['broto']))->total_cents->format())->toBe('R$ 24,00')
        // Mais caro entre 40 (50 com desconto) e 61.
        ->and(sellPizza(pizzaLine($p['calabresa'], $p['grande'], [$p['portuguesa']]))->total_cents->format())->toBe('R$ 61,00')
        ->and($p['calabresa']->refresh()->promoPercentNow())->toBe(20);
});

it('o cardápio mostra o preço de antes riscado e quando a promoção vale', function () {
    ['tenant' => $tenant, 'burger' => $burger, 'soda' => $soda] = salon();
    $burger->update(['promo' => ['cents' => 2400, 'hours' => HAPPY]]);
    $soda->update(['promo' => ['percent' => 10, 'until' => '2026-10-08']]);

    $page = $this->get(tenantUrl($tenant, '/cardapio'))->assertOk()->assertSeeInOrder(['Hambúrguer', 'R$ 30,00', 'R$ 24,00', '−20%', 'Promoção seg a sex, das 17:00 às 19:00'])
        ->assertDontSee('R$ 7,20');
    expect($page->viewData('catalog')[$burger->id])->toMatchArray(['price' => 2400, 'was' => 3000, 'promo' => 20])
        ->and($page->viewData('catalog')[$soda->id])->toMatchArray(['price' => 800, 'was' => null, 'promo' => null]);

    $this->travelTo(CarbonImmutable::parse('2026-10-09 21:00', 'America/Sao_Paulo'));
    $this->get(tenantUrl($tenant, '/cardapio'))->assertOk()->assertDontSee('−20%')->assertSee('Por R$ 24,00 seg a sex, das 17:00 às 19:00');
});

it('o dono liga, confere na lista e a mudança aparece legível na auditoria', function () {
    ['tenant' => $tenant, 'burger' => $burger] = salon();
    $this->actingAs(userIn($tenant, ['gerente']));

    Livewire::test(ProductForm::class, ['product' => $burger])->set('promoOn', true)->call('save')->assertHasErrors('promoPrice')
        ->set('promoPrice', '30')->call('save')->assertHasErrors('promoPrice')->assertSee('precisa ser menor que o normal')
        ->set('promoPrice', '24,90')->set('promoUntil', '2026-10-01')->call('save')->assertHasErrors('promoUntil')
        ->set('promoUntil', '2026-10-31')->set('promoDays', ['5', '6'])->call('save')->assertHasNoErrors();

    expect($burger->refresh()->promoPrice()->label())->toBe('por R$ 24,90, sex e sáb, até 31/10')
        ->and(json_encode(AuditText::lines(AuditLog::latest('id')->first()), JSON_UNESCAPED_UNICODE))->toContain('Preço promocional')->toContain('por R$ 24,90');
    Livewire::test(ProductIndex::class)->set('status', 'promo')->assertSee('Hambúrguer')->assertSee('promoção: por R$ 24,90')->assertDontSee('Refrigerante');

    // Reabrir traz tudo preenchido; desligar tira a promoção.
    Livewire::test(ProductForm::class, ['product' => $burger])->assertSet('promoOn', true)->assertSet('promoPrice', '24,90')->assertSet('promoDays', ['5', '6'])
        ->set('promoOn', false)->call('save')->assertHasNoErrors();
    expect($burger->refresh()->promo)->toBeNull();
});

it('produto com tamanhos só aceita porcentagem', function () {
    $p = pizzeria();
    $this->actingAs(userIn($p['tenant'], ['gerente']));
    Livewire::test(ProductForm::class, ['product' => $p['calabresa']])->set('promoOn', true)->assertDontSee('Preço novo')
        ->set('promoPercent', '0')->call('save')->assertHasErrors('promoPercent')
        ->set('promoPercent', '25')->call('save')->assertHasNoErrors();
    expect($p['calabresa']->refresh()->promoPrice()->percent)->toBe(25);
});
