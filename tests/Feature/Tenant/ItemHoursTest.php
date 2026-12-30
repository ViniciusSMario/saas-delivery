<?php

use App\Livewire\Tenant\Menu\Categories;
use App\Livewire\Tenant\Menu\Combos\Form as ComboForm;
use App\Livewire\Tenant\Menu\Products\Form as ProductForm;
use App\Modules\Access\AuditText;
use App\Modules\Access\Models\AuditLog;
use App\Modules\Establishment\Models\OpeningHour;
use App\Modules\Menu\Actions\SaveProduct;
use App\Modules\Menu\Models\Category;
use App\Modules\Menu\Models\Combo;
use App\Modules\Menu\Models\Product;
use App\Modules\Orders\Actions\PlaceOrder;
use App\Modules\Orders\Enums\OrderSource;
use App\Modules\Orders\Reorder;
use App\Modules\Tables\TableOrdering;
use App\Support\Money;
use Carbon\CarbonImmutable;
use Livewire\Livewire;

// Sexta-feira, 20h: o almoço já acabou.
beforeEach(function () {
    ['tenant' => $this->tenant, 'burger' => $this->burger, 't2' => $this->t2] = qrTable('any');
    OpeningHour::query()->update(['is_closed' => false, 'opens_at' => '00:00', 'closes_at' => '23:59']);
    $lunch = ['days' => [1, 2, 3, 4, 5], 'from' => '11:00', 'until' => '15:00'];
    $this->lunch = Category::create(['name' => 'Almoço executivo', 'position' => 0, 'menu_hours' => $lunch]);
    $this->plate = Product::create(['category_id' => $this->lunch->id, 'name' => 'Prato feito', 'price_cents' => Money::parse('25')]);
    $this->feijoada = Product::create(['category_id' => $this->burger->category_id, 'name' => 'Feijoada', 'price_cents' => Money::parse('45'), 'menu_hours' => ['days' => [6], 'from' => null, 'until' => null]]);
    $this->combo = Combo::create(['name' => 'Combo do almoço', 'price_cents' => Money::parse('30')]);
    $this->combo->items()->create(['product_id' => $this->plate->id, 'quantity' => 1]);
    $this->travelTo(CarbonImmutable::parse('2026-10-09 20:00', 'America/Sao_Paulo'));
});

/** Pedido de retirada pelo site com um item. */
function pickup(string $type, int $id): App\Modules\Orders\Models\Order
{
    return app(PlaceOrder::class)->handle([
        'lines' => [['type' => $type, 'id' => $id, 'quantity' => 1]], 'fulfillment' => 'pickup',
        'customer' => ['name' => 'Ana', 'phone' => '11988887777'], 'payment_method' => 'pix',
    ], OrderSource::Online);
}

it('fora do horário o cardápio mostra quando dá para pedir e recusa o pedido', function () {
    expect(errorOf(fn () => pickup('product', $this->plate->id)))->toBe('Prato feito: só dá para pedir seg a sex, das 11:00 às 15:00.')
        ->and(errorOf(fn () => pickup('product', $this->feijoada->id)))->toBe('Feijoada: só dá para pedir sábado.')
        ->and(errorOf(fn () => pickup('combo', $this->combo->id)))->toBe('Combo do almoço: só dá para pedir seg a sex, das 11:00 às 15:00.')
        ->and(app(PlaceOrder::class)->checkCart([['type' => 'product', 'id' => $this->plate->id, 'quantity' => 1]])[0]['problem'])->toContain('só dá para pedir seg a sex');

    $url = tenantUrl($this->tenant, '/cardapio');
    $page = $this->get($url)->assertOk()
        ->assertSee('Só seg a sex, das 11:00 às 15:00')
        ->assertSee('Só sábado')
        // A categoria do almoço, que é a primeira, vai para o fim à noite.
        ->assertSeeInOrder(['Feijoada', 'Almoço executivo', 'Prato feito']);
    expect($page->getContent())->toMatch('/Prato feito.{0,400}available\\\\u0022:false/s');
});

it('no horário vende normalmente', function () {
    $this->travelTo(CarbonImmutable::parse('2026-10-09 12:00', 'America/Sao_Paulo'));

    expect(pickup('product', $this->plate->id)->total_cents->cents)->toBe(2500)
        ->and(pickup('combo', $this->combo->id)->total_cents->cents)->toBe(3000);

    $this->get(tenantUrl($this->tenant, '/cardapio'))->assertOk()
        ->assertSee('Seg a sex, das 11:00 às 15:00')->assertDontSee('Só seg a sex')
        ->assertSeeInOrder(['Almoço executivo', 'Prato feito', 'Feijoada']);
});

it('na mesa vale para o celular do cliente, não para a equipe', function () {
    expect(errorOf(fn () => app(TableOrdering::class)->place($this->t2, [line($this->plate)], null, null)))->toContain('só dá para pedir seg a sex');

    $order = app(PlaceOrder::class)->handle([
        'lines' => [line($this->plate)], 'fulfillment' => 'pickup', 'payment_method' => 'pix', 'customer' => ['name' => 'Balcão', 'phone' => '11988887777'],
    ], OrderSource::Counter, createTenantUser($this->tenant));

    expect($order->items->sole()->name)->toBe('Prato feito');
});

it('pedir de novo deixa de fora o que não sai agora', function () {
    $this->travelTo(CarbonImmutable::parse('2026-10-09 12:00', 'America/Sao_Paulo'));
    $order = pickup('product', $this->plate->id);
    expect(app(Reorder::class)->linesFor($order->fresh())['skipped'])->toBe([]);

    $this->travelTo(CarbonImmutable::parse('2026-10-09 20:00', 'America/Sao_Paulo'));
    expect(app(Reorder::class)->linesFor($order->fresh()))->toBe(['lines' => [], 'skipped' => ['Prato feito']]);
});

it('o painel grava, explica o que falta e tira o limite', function () {
    $owner = createTenantUser($this->tenant);
    activateTenant($this->tenant);
    $edit = fn () => Livewire::actingAs($owner)->test(ProductForm::class, ['product' => $this->burger->fresh()]);

    $edit()->assertSet('limitHours', false)->set('limitHours', true)
        ->call('save')->assertHasErrors('hoursDays')->assertSee('Marque os dias ou informe o horário.')
        ->set('hoursFrom', '18:00')->call('save')->assertSee('Informe até que horas.')
        ->set('hoursUntil', '18:00')->call('save')->assertSee('O fim precisa ser diferente do começo.')
        ->set('hoursUntil', '23:00')->set('hoursDays', ['5', '6'])->call('save')->assertHasNoErrors();

    expect($this->burger->fresh()->menuHours()->label())->toBe('sex e sáb, das 18:00 às 23:00')
        ->and(AuditText::lines(AuditLog::latest('id')->first()))->toContain(['Horário de venda', 'sempre → sex e sáb, das 18:00 às 23:00']);

    // Quem salva sem falar de horário (importação da planilha) não apaga o que foi definido.
    app(SaveProduct::class)->handle($this->burger->fresh(), ['category_id' => $this->burger->category_id, 'name' => 'X-Burger', 'price' => Money::parse('20')]);
    expect($this->burger->fresh()->menuHours())->not->toBeNull();

    $edit()->assertSet('hoursFrom', '18:00')->assertSet('hoursDays', ['5', '6'])->set('limitHours', false)->call('save')->assertHasNoErrors();
    expect($this->burger->fresh()->menu_hours)->toBeNull();
});

it('categoria e combo também têm horário', function () {
    $owner = createTenantUser($this->tenant);
    activateTenant($this->tenant);

    Livewire::actingAs($owner)->test(Categories::class)->assertSee('Seg a sex, das 11:00 às 15:00')
        ->call('edit', $this->lunch->id)->assertSet('hoursUntil', '15:00')->set('hoursUntil', '16:00')->call('save')->assertHasNoErrors()
        ->assertSet('limitHours', false)
        ->call('toggle', $this->lunch->id);
    expect($this->lunch->fresh()->menuHours()->label())->toBe('seg a sex, das 11:00 às 16:00');

    Livewire::actingAs($owner)->test(ComboForm::class, ['combo' => $this->combo->fresh()])
        ->set('limitHours', true)->set('hoursDays', ['3'])->call('save')->assertHasNoErrors();
    expect($this->combo->fresh()->menuHours()->label())->toBe('quarta');
});
