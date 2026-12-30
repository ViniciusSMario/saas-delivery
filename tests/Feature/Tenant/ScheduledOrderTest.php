<?php

use App\Livewire\Tenant\Cash\Current as CashPage;
use App\Livewire\Tenant\Establishment\EditSettings;
use App\Livewire\Tenant\OrderAlarm;
use App\Livewire\Tenant\Orders\Board;
use App\Livewire\Tenant\Orders\Show;
use App\Modules\Access\Models\AuditLog;
use App\Modules\Delivery\Models\DeliveryZone;
use App\Modules\Establishment\Models\OpeningHour;
use App\Modules\Establishment\Models\Setting;
use App\Modules\Establishment\Models\SpecialHour;
use App\Modules\Messaging\OrderMessages;
use App\Modules\Orders\Actions\PlaceOrder;
use App\Modules\Orders\Actions\ScheduledOrders;
use App\Modules\Orders\Enums\Fulfillment;
use App\Modules\Orders\Enums\OrderSource;
use App\Modules\Orders\Enums\OrderStatus;
use App\Modules\Orders\Jobs\ReleaseScheduledOrder;
use App\Modules\Orders\Models\Order;
use App\Modules\Orders\OrderSchedule;
use App\Modules\Orders\Reorder;
use App\Modules\Orders\RushMode;
use App\Modules\Printing\Models\PrintJob;
use App\Modules\Printing\Models\PrintStation;
use App\Modules\Push\StaffAlerts;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Queue;
use Livewire\Livewire;

// Sexta-feira, 10h: o restaurante abre das 18h às 23h. Retirada leva 20 min; entrega, 45.
beforeEach(function () {
    ['tenant' => $this->tenant, 'burger' => $this->burger, 'soda' => $this->soda] = salon();
    OpeningHour::query()->update(['is_closed' => false, 'opens_at' => '18:00', 'closes_at' => '23:00']);
    Setting::write(OrderSchedule::SETTING, true);
    $this->travelTo(CarbonImmutable::parse('2026-10-09 10:00', 'America/Sao_Paulo'));
});

function bookFor(?string $moment, array $input = []): Order
{
    return app(PlaceOrder::class)->handle($input + [
        'lines' => [line(test()->burger)], 'fulfillment' => 'pickup', 'scheduled_for' => $moment,
        'customer' => ['name' => 'Ana', 'phone' => '11988887777'], 'payment_method' => 'pix',
    ], OrderSource::Online);
}

function at(string $time): void
{
    test()->travelTo(CarbonImmutable::parse($time, 'America/Sao_Paulo'));
}

it('oferece horários do funcionamento, já com o tempo de preparo', function () {
    SpecialHour::create(['date' => '2026-10-10', 'is_closed' => true]);
    $days = OrderSchedule::days(Fulfillment::Pickup);

    // Abre às 18h e leva 20 min: o primeiro é 18:30. Sábado é folga; vai até segunda (3 dias).
    expect(array_column($days, 'date'))->toBe(['2026-10-09', '2026-10-11', '2026-10-12'])
        ->and($days[0]['label'])->toBe('Hoje, 09/10')->and($days[1]['label'])->toBe('Domingo, 11/10')
        ->and($days[0]['times'][0])->toBe('18:30')->and(end($days[0]['times']))->toBe('23:00')
        ->and(OrderSchedule::days(Fulfillment::Delivery)[0]['times'][0])->toBe('19:00');

    // No meio do expediente, conta a partir de agora; depois de fechar, hoje sai da lista.
    at('2026-10-09 19:20');
    expect(OrderSchedule::days(Fulfillment::Pickup)[0]['times'][0])->toBe('20:00');
    at('2026-10-09 22:50');
    expect(OrderSchedule::days(Fulfillment::Pickup)[0]['date'])->toBe('2026-10-11');

    Setting::write(OrderSchedule::DAYS_SETTING, 0);
    expect(OrderSchedule::days(Fulfillment::Pickup))->toBe([]);
});

it('turno que vira a madrugada aparece no dia certo do calendário', function () {
    OpeningHour::query()->update(['opens_at' => '22:00', 'closes_at' => '02:00']);
    Setting::write(OrderSchedule::DAYS_SETTING, 0);
    $days = OrderSchedule::days(Fulfillment::Pickup);
    expect($days[0]['times'])->toBe(['22:30', '23:00', '23:30'])->and($days[1]['label'])->toBe('Amanhã, 10/10')
        ->and($days[1]['times'])->toBe(['00:00', '00:30', '01:00', '01:30', '02:00']);

    at('2026-10-10 00:40'); // o turno de sexta ainda vale
    expect(OrderSchedule::days(Fulfillment::Pickup)[0]['times'])->toContain('01:00')->not->toContain('00:30');
});

it('fechado, recusa o pedido para agora e aceita o agendado; horário fora da lista não passa', function () {
    expect(errorOf(fn () => bookFor(null)))->toContain('fechado agora')
        ->and(errorOf(fn () => bookFor('2026-10-09T17:00')))->toContain('não está mais disponível')
        ->and(errorOf(fn () => bookFor('2026-10-09T18:45')))->toContain('não está mais disponível')
        ->and(errorOf(fn () => bookFor('amanhã cedo')))->toContain('não está mais disponível');

    $order = bookFor('2026-10-09T19:00');
    expect($order->isForLater())->toBeTrue()
        ->and($order->scheduled_for->timezone('America/Sao_Paulo')->format('d/m H:i'))->toBe('09/10 19:00')
        ->and($order->prepare_at->timezone('America/Sao_Paulo')->format('H:i'))->toBe('18:40')
        ->and($order->customerLabel())->toBe('Agendado para sexta, 09/10 às 19:00')
        ->and(OrderMessages::render($order, 'received'))->toContain('Agendado para sexta, 09/10 às 19:00.');

    Setting::write(OrderSchedule::SETTING, false);
    expect(errorOf(fn () => bookFor('2026-10-09T19:30')))->toContain('não está mais disponível');
});

it('com os pedidos pausados, dá para marcar para depois da pausa', function () {
    at('2026-10-09 19:00');
    RushMode::pause(60);
    expect(errorOf(fn () => bookFor(null)))->toContain('pausamos')
        ->and(OrderSchedule::days(Fulfillment::Pickup)[0]['times'][0])->toBe('20:30')
        ->and(bookFor('2026-10-09T20:30')->isForLater())->toBeTrue();
});

it('na entrega por bairro, o preparo começa conforme o tempo do bairro', function () {
    Setting::write('delivery_fee_mode', 'zones');
    DeliveryZone::create(['name' => 'Longe', 'fee_cents' => App\Support\Money::parse('9'), 'eta_minutes' => 90, 'is_active' => true]);
    $order = bookFor('2026-10-09T20:00', ['fulfillment' => 'delivery', 'address' => ['street' => 'Rua A', 'number' => '1', 'district' => 'Longe']]);
    expect((int) $order->prepare_at->diffInMinutes($order->scheduled_for))->toBe($order->delivery_zone_id ? 90 : 45)->and($order->delivery_zone_id)->not->toBeNull();
});

it('o item e a promoção valem pela hora marcada, na conferência e no pedido', function () {
    $this->burger->update(['menu_hours' => ['days' => [6], 'from' => null, 'until' => null]]);
    $this->soda->update(['promo' => ['percent' => 50, 'hours' => ['days' => [], 'from' => '18:00', 'until' => '20:00']]]);
    $check = fn (string $moment) => app(PlaceOrder::class)->checkCart([line($this->burger), line($this->soda)], OrderSchedule::moment($moment));

    expect($check('2026-10-09T19:00')[0]['problem'])->toContain('só dá para pedir sábado')->and($check('2026-10-09T19:00')[1]['unit'])->toBe(400)
        ->and($check('2026-10-10T21:00')[0]['unit'])->toBe(3000)->and($check('2026-10-10T21:00')[1]['unit'])->toBe(800)
        ->and(errorOf(fn () => bookFor('2026-10-09T19:00')))->toContain('só dá para pedir sábado')
        ->and(bookFor('2026-10-10T19:00', ['lines' => [line($this->burger), line($this->soda)]])->total_cents->format())->toBe('R$ 34,00');
});

it('espera fora da cozinha, a equipe confirma e na hora ele imprime e toca uma vez só', function () {
    Queue::fake();
    PrintStation::create(['name' => 'Cozinha', 'is_default' => true, 'is_active' => true, 'paper_width' => 80]);
    $gerente = userIn($this->tenant, ['gerente']);
    $this->actingAs($gerente);
    $order = bookFor('2026-10-09T19:00');

    Queue::assertPushed(ReleaseScheduledOrder::class, fn ($job) => $job->delay->equalTo($order->prepare_at));
    expect(PrintJob::count())->toBe(0)->and(Order::open()->count())->toBe(0)->and(StaffAlerts::isLate($order))->toBeFalse();
    Livewire::test(OrderAlarm::class)->assertSee('Agendado para hoje às 19:00')->assertSee('Confirmar')
        // Ainda fechado: aparece no cartão sem tocar; aberto, toca.
        ->assertDispatched('order-alarm', online: []);
    at('2026-10-09 18:05');
    Livewire::test(OrderAlarm::class)->assertDispatched('order-alarm', online: [$order->id])
        ->call('accept', $order->id)->assertDispatched('order-alarm', online: []);
    expect($order->refresh()->status)->toBe(OrderStatus::Received)->and($order->schedule_confirmed_at)->not->toBeNull()
        ->and(AuditLog::where('action', 'order.schedule_confirmed')->count())->toBe(1);
    Livewire::test(Board::class)->assertSee('Agendados')->assertSee('Hoje às 19:00')->assertSee('Confirmado')->assertSee('Entra na cozinha hoje às 18:40')
        ->call('confirmSchedule', $order->id);
    expect(AuditLog::where('action', 'order.schedule_confirmed')->count())->toBe(1);

    // Um minuto antes, nada; na hora, vai para a cozinha.
    at('2026-10-09 18:39');
    expect(app(ScheduledOrders::class)->release($order))->toBeFalse();
    at('2026-10-09 18:40');
    app()->call([new ReleaseScheduledOrder($order->id), 'handle']);
    expect(PrintJob::where('order_id', $order->id)->count())->toBe(1)->and(Order::open()->count())->toBe(1)
        ->and(json_encode(PrintJob::sole()->toArray(), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES))->toContain('AGENDADO: sexta, 09/10 às 19:00');
    Livewire::test(OrderAlarm::class)->assertSee('Preparar para hoje às 19:00')->assertSee('Aceitar')->assertDispatched('order-alarm', online: [$order->id.'-preparar']);
    expect(PrintJob::count())->toBe(1);

    // O aviso de demora conta da hora de preparar, não de quando o cliente pediu.
    at('2026-10-09 18:42');
    expect(StaffAlerts::isLate($order->refresh()))->toBeFalse();
    at('2026-10-09 18:46');
    expect(StaffAlerts::isLate($order))->toBeTrue();
    Livewire::test(OrderAlarm::class)->call('accept', $order->id);
    expect($order->refresh()->status)->toBe(OrderStatus::Preparing)->and(PrintJob::count())->toBe(1);
});

it('se a fila perdeu a hora, o painel aberto libera o pedido', function () {
    Queue::fake();
    PrintStation::create(['name' => 'Cozinha', 'is_default' => true, 'is_active' => true, 'paper_width' => 80]);
    $order = bookFor('2026-10-09T19:00');
    at('2026-10-09 18:50');
    $this->actingAs(userIn($this->tenant, ['gerente']));
    Livewire::test(Board::class)->assertDontSee('Agendados')->assertSee('Para hoje às 19:00')->assertSee('Aceitar e preparar');
    expect($order->refresh()->isForLater())->toBeFalse()->and(PrintJob::count())->toBe(1);
});

it('a equipe pode começar antes: imprime na hora, sem esperar', function () {
    PrintStation::create(['name' => 'Cozinha', 'is_default' => true, 'is_active' => true, 'paper_width' => 80]);
    $this->actingAs(userIn($this->tenant, ['gerente']));
    $order = bookFor('2026-10-09T19:00');
    Livewire::test(Show::class, ['order' => $order])->assertSee('Agendado para hoje às 19:00')->assertSee('Confirmar horário')->assertSee('Preparar agora')
        ->call('advance')->assertHasNoErrors();
    expect($order->refresh()->status)->toBe(OrderStatus::Preparing)->and($order->schedule_confirmed_at)->not->toBeNull()->and(PrintJob::count())->toBe(1);
});

it('marcado para logo mais entra direto na cozinha', function () {
    at('2026-10-09 19:10');
    PrintStation::create(['name' => 'Cozinha', 'is_default' => true, 'is_active' => true, 'paper_width' => 80]);
    $order = bookFor('2026-10-09T19:30');
    expect($order->isForLater())->toBeFalse()->and(PrintJob::count())->toBe(1);
});

it('o cliente acompanha, vê a confirmação e pode cancelar antes do preparo', function () {
    Queue::fake();
    $order = bookFor('2026-10-10T20:00');
    $url = tenantUrl($this->tenant, '/cardapio/pedido/'.$order->public_token);
    $this->get($url)->assertOk()->assertSee('Pedido agendado')->assertSee('amanhã às 20:00')->assertSee('Esperando o restaurante confirmar')->assertDontSee('Está demorando');
    expect($this->getJson($url.'/status')->json())->toMatchArray(['status' => 'scheduled', 'label' => 'Agendado para sábado, 10/10 às 20:00', 'final' => false]);

    activateTenant($this->tenant);
    app(ScheduledOrders::class)->confirm($order, userIn($this->tenant, ['gerente']));
    $this->get($url)->assertSee('Horário confirmado')->assertSee('Dá para cancelar até começar o preparo');
    expect($this->getJson($url.'/status')->json('status'))->toBe('schedule_confirmed');
    $this->postJson($url.'/cancelar')->assertOk()->assertJson(['status' => 'cancelled']);
    activateTenant($this->tenant);
    at('2026-10-10 19:45');
    expect(app(ScheduledOrders::class)->release($order->refresh()))->toBeFalse()->and(PrintJob::count())->toBe(0);
});

it('cardápio e sacola: fechado convida a marcar a hora, e o item fora do horário entra', function () {
    $this->burger->update(['menu_hours' => ['days' => [6], 'from' => null, 'until' => null]]);
    $menu = $this->get(tenantUrl($this->tenant, '/cardapio'))->assertOk()->assertSee('Você já pode pedir e marcar o horário');
    expect($menu->viewData('ordering'))->toBeTrue()->and($menu->viewData('catalog')[$this->burger->id]['available'])->toBeTrue();
    $this->get(tenantUrl($this->tenant, '/cardapio/pedido'))->assertOk()->assertSee('Para quando?')->assertSee('Estamos fechados agora')->assertDontSee('O quanto antes');

    $cart = json_encode([line($this->burger)]);
    $this->postJson(tenantUrl($this->tenant, '/cardapio/pedido/conferir'), ['cart' => $cart, 'scheduled_for' => '2026-10-10T20:00'])->assertOk()->assertJsonPath('lines.0.unit', 3000);
    $form = ['cart' => $cart, 'fulfillment' => 'pickup', 'payment_method' => 'pix', 'name' => 'Ana', 'phone' => '11988887777'];
    $this->postJson(tenantUrl($this->tenant, '/cardapio/pedido'), $form + ['scheduled_for' => '2026-10-10T17:00'])->assertStatus(422)
        ->assertJsonValidationErrors('scheduled_for')->assertJsonPath('slots.pickup.0.label', 'Hoje, 09/10');
    $this->postJson(tenantUrl($this->tenant, '/cardapio/pedido'), $form + ['scheduled_for' => '2026-10-10T20:00'])->assertCreated();

    activateTenant($this->tenant);
    $order = Order::sole();
    expect($order->isForLater())->toBeTrue()->and(app(Reorder::class)->linesFor($order)['lines'])->toHaveCount(1);

    // Desligado, volta a ser como antes.
    Setting::write(OrderSchedule::SETTING, false);
    $this->get(tenantUrl($this->tenant, '/cardapio'))->assertDontSee('marcar o horário')->assertSee('Só sábado');
    $this->get(tenantUrl($this->tenant, '/cardapio/pedido'))->assertDontSee('Para quando?');
    activateTenant($this->tenant);
    expect(app(Reorder::class)->linesFor($order)['lines'])->toBe([]);
});

it('aberto, o cliente escolhe entre agora e agendar', function () {
    at('2026-10-09 19:00');
    $this->get(tenantUrl($this->tenant, '/cardapio/pedido'))->assertOk()->assertSee('O quanto antes')->assertSee('Agendar');
    activateTenant($this->tenant);
    expect(bookFor(null)->scheduled_for)->toBeNull();
});

it('agendado para outro dia não aparece como pendência ao fechar o caixa', function () {
    $caixa = userIn($this->tenant, ['caixa']);
    $session = openCash($caixa, '50');
    bookFor('2026-10-10T20:00');
    $this->actingAs($caixa);
    $still = (new ReflectionMethod(CashPage::class, 'stillOpen'))->invoke(new CashPage, $session);
    expect($still['orders'])->toBe(0);
});

it('nas configurações, começa desligado e a mudança fica na auditoria', function () {
    Setting::write(OrderSchedule::SETTING, null);
    $this->actingAs(userIn($this->tenant, ['dono']));
    Livewire::test(EditSettings::class)->assertSet('accepts_scheduled_orders', false)->assertDontSee('Com quanta antecedência')->call('save')->assertHasNoErrors();
    expect(AuditLog::where('action', 'settings.updated')->get()->toJson())->not->toContain('accepts_scheduled_orders');

    Livewire::test(EditSettings::class)->set('accepts_scheduled_orders', true)->assertSee('Com quanta antecedência')
        ->set('schedule_days', 99)->call('save')->assertHasErrors('schedule_days')
        ->set('schedule_days', 7)->call('save')->assertHasNoErrors();
    expect(OrderSchedule::enabled())->toBeTrue()->and(OrderSchedule::maxDays())->toBe(7);
});
