<?php

use App\Livewire\Tenant\Dashboard;
use App\Livewire\Tenant\Onboarding\Wizard;
use App\Modules\Access\Models\User;
use App\Modules\Customers\Models\Customer;
use App\Modules\Establishment\Models\Establishment;
use App\Modules\Establishment\Models\OpeningHour;
use App\Modules\Establishment\Models\Setting;
use App\Modules\Establishment\Onboarding;
use App\Modules\Establishment\Timezone;
use App\Modules\Imports\Models\DataImport;
use App\Modules\Menu\Import\MenuImporter;
use App\Modules\Menu\Import\MenuTemplates;
use App\Modules\Menu\Models\Product;
use App\Modules\Orders\Enums\OrderSource;
use App\Modules\Orders\Enums\OrderStatus;
use App\Modules\Orders\Models\Order;
use App\Modules\Orders\Models\PaymentMethod;
use App\Modules\Orders\PixAccount;
use App\Modules\Printing\Models\PrintStation;
use App\Modules\Printing\Paper;
use App\Modules\Tables\Models\DiningTable;
use App\Support\PanelMenu;
use Illuminate\Support\Facades\Notification;
use Livewire\Livewire;
use Symfony\Component\HttpKernel\Exception\HttpException;

/** Restaurante recém-cadastrado: sem cardápio, só o dono. */
function freshRestaurant(): array
{
    $tenant = provisionTenant('novo');
    activateTenant($tenant);
    $dono = createTenantUser($tenant, ['dono']);
    activateTenant($tenant);

    return compact('tenant', 'dono');
}

function stepsDone(): array
{
    return collect(app(Onboarding::class)->steps())->filter(fn ($s) => $s['done'] || $s['skipped'])->pluck('key')->all();
}

it('o primeiro acesso abre o assistente; quem já usa o sistema não é levado para lá', function () {
    ['tenant' => $tenant, 'dono' => $dono] = freshRestaurant();

    $this->actingAs($dono);
    $this->get(tenantUrl($tenant, '/'))->assertRedirect(tenantUrl($tenant, '/primeiros-passos'));
    $this->get(tenantUrl($tenant, '/primeiros-passos'))->assertOk()->assertSee('Primeiros passos')->assertSee('Nome do restaurante');

    // Restaurante com cardápio (já em uso): Início normal, com o checklist.
    ['tenant' => $outro] = salon();
    $gerente = createTenantUser($outro, ['gerente']);
    $this->actingAs($gerente);
    Livewire::actingAs($gerente)->test(Dashboard::class)->assertNoRedirect()->assertSee('Primeiros passos:');
});

it('o assistente salva cada etapa de verdade e o checklist acompanha', function () {
    Notification::fake();
    ['dono' => $dono] = freshRestaurant();
    $this->actingAs($dono);

    $wizard = Livewire::actingAs($dono)->test(Wizard::class)->assertSet('step', 'store');

    // Loja: telefone e endereço obrigatórios.
    $wizard->set('store.phone', '')->call('saveStore')->assertHasErrors(['store.phone', 'store.street', 'store.city'])
        ->set('store.trade_name', 'Pizzaria do Zé')->set('store.phone', '(11) 98888-7777')->set('store.zip_code', '01310-100')
        ->set('store.street', 'Avenida Paulista')->set('store.number', '1000')->set('store.city', 'São Paulo')->set('store.state', 'sp')
        ->call('saveStore')->assertHasNoErrors()->assertSet('step', 'hours');
    expect(Establishment::current()->only(['trade_name', 'phone', 'street', 'state']))->toBe(['trade_name' => 'Pizzaria do Zé', 'phone' => '(11) 98888-7777', 'street' => 'Avenida Paulista', 'state' => 'SP']);

    // Horário: atalho "terça a domingo, 18h às 23h".
    $wizard->call('applyPreset', 'tue_sun')->call('saveHours')->assertHasNoErrors()->assertSet('step', 'sales');
    expect(OpeningHour::where('weekday', 1)->value('is_closed'))->toBeTrue()
        ->and(substr(OpeningHour::where('weekday', 5)->value('opens_at'), 0, 5))->toBe('18:00');

    // Entrega e pagamento.
    $pix = PaymentMethod::where('code', 'pix')->value('id');
    $cash = PaymentMethod::where('code', 'cash')->value('id');
    $wizard->set('acceptsPickup', false)->set('deliveryFee', '7,50')->set('minOrder', '30')->set('etaDelivery', 50)
        ->set('payments', [$pix => true, $cash => false])
        ->call('saveSales')->assertHasNoErrors()->assertSet('step', 'menu');
    expect([Setting::read('accepts_pickup'), Setting::read('delivery_fee_cents'), Setting::read('min_order_cents')])->toBe([false, 750, 3000])
        ->and(PaymentMethod::active()->pluck('code')->all())->toBe(['pix']);

    // Cardápio: sem produto não avança; o modelo pronto cria tudo (e pode ser desfeito).
    $wizard->call('confirmMenu')->assertHasErrors('menu')
        ->call('useTemplate', 'pizzaria')->assertHasNoErrors()->assertSee('Modelo Pizzaria aplicado');
    expect(Product::count())->toBe(10)
        ->and(Product::where('name', 'Margherita')->first()->addonGroups->pluck('name')->all())->toBe(['Borda', 'Adicionais da pizza'])
        ->and(DataImport::sole()->file_name)->toBe('Modelo: Pizzaria');
    $wizard->call('confirmMenu')->assertSet('step', 'tables');

    // Mesas e equipe.
    $wizard->set('tableCount', 6)->call('createTables')->assertHasNoErrors()->assertSet('step', 'team');
    expect(DiningTable::orderBy('position')->pluck('name')->all())->toBe(['1', '2', '3', '4', '5', '6']);
    $wizard->set('inviteName', 'Carla')->set('inviteEmail', 'carla@pizzaria.test')->set('inviteRole', 'caixa')->call('invite')
        ->assertHasNoErrors()->assertSee('Convite enviado para carla@pizzaria.test')
        ->call('confirmTeam')->assertSet('step', 'device');
    expect(User::where('email', 'carla@pizzaria.test')->first()->roles->pluck('slug')->all())->toBe(['caixa']);

    // Avisos e impressora: uma impressora com o pedido completo, no papel escolhido.
    $wizard->assertSee('Confira o som')->set('receiptColumns', 32)->call('testPrint')->assertDispatched('print-tickets')
        ->call('printOrders')->call('printOrders')->assertHasNoErrors()->assertSee('Estação de impressão');
    expect(PrintStation::sole()->only(['columns', 'mode', 'prints_full_order', 'is_default']))->toBe(['columns' => 32, 'mode' => 'browser', 'prints_full_order' => true, 'is_default' => true])
        ->and(Paper::receipts())->toBe(32);
    $wizard->call('confirm', 'device')->assertSet('step', 'test');

    // Pedido de teste: entra como pedido online (alarme), sem cliente, e é cancelado no fim.
    OpeningHour::query()->update(['is_closed' => true]); // fora do horário também funciona
    $wizard->call('startTest')->assertHasNoErrors()->assertSee('Painel de pedidos');
    $order = Order::sole();
    expect($order->source)->toBe(OrderSource::Online)->and($order->customer_name)->toBe('Pedido de teste')
        ->and($order->customer_id)->toBeNull()->and(Customer::count())->toBe(0);
    $wizard->call('finishTest')->assertSet('step', 'routine');
    expect($order->fresh()->status)->toBe(OrderStatus::Cancelled);

    // Dia a dia: com mesas criadas, fala delas também.
    $wizard->assertSee('Abra o caixa')->assertSee('nas mesas')->call('confirm', 'routine')->assertSet('step', 'share');

    // Divulgar e concluir.
    $wizard->assertSee('/cardapio')->assertSee('<svg', false)->assertDontSee('ainda falta')
        ->call('finish')->assertRedirect(route('dashboard'));
    expect(stepsDone())->toBe(array_keys(Onboarding::STEPS))
        ->and(app(Onboarding::class)->visibleFor($dono))->toBeFalse();
    Livewire::actingAs($dono)->test(Dashboard::class)->assertDontSee('Primeiros passos:');
});

it('etapas opcionais podem ser puladas e o checklist pode ser escondido', function () {
    ['dono' => $dono] = freshRestaurant();
    $this->actingAs($dono);

    Livewire::actingAs($dono)->test(Wizard::class, ['step' => 'tables'])
        ->call('skip', 'tables')->assertSet('step', 'team')
        ->call('skip', 'team');
    expect(stepsDone())->toBe(['tables', 'team']);

    // Etapa obrigatória não pula.
    expect(fn () => app(Onboarding::class)->mark('menu', skipped: true))->toThrow(HttpException::class);

    Livewire::actingAs($dono)->test(Dashboard::class)->assertSee('Primeiros passos: 2 de 10')
        ->call('dismissOnboarding')->assertDontSee('Primeiros passos:');
    expect(app(Onboarding::class)->shouldStartFor($dono))->toBeFalse();
});

it('os cinco modelos prontos importam sem erro e podem ser desfeitos', function () {
    ['dono' => $dono] = freshRestaurant();

    foreach (array_keys(MenuTemplates::segments()) as $segment) {
        $import = app(MenuTemplates::class)->apply($segment, $dono);
        expect($import->summary['products_created'])->toBeGreaterThan(5);
        app(MenuImporter::class)->undo($import, $dono);
        expect(Product::withTrashed()->count())->toBe(0);
    }
});

it('só quem cuida do estabelecimento abre o assistente', function () {
    ['tenant' => $tenant] = freshRestaurant();
    $caixa = createTenantUser($tenant, ['caixa']);

    $this->actingAs($caixa);
    $this->get(tenantUrl($tenant, '/primeiros-passos'))->assertForbidden();
    $this->get(tenantUrl($tenant, '/'))->assertOk(); // sem redirecionar para o assistente
});

it('o fuso acompanha o estado do restaurante e pode ser trocado no horário', function () {
    ['dono' => $dono] = freshRestaurant();
    $this->actingAs($dono);
    $this->travelTo('2026-12-30 15:30:00'); // UTC

    $wizard = Livewire::actingAs($dono)->test(Wizard::class)
        ->set('store.phone', '(65) 98888-7777')->set('store.street', 'Rua das Flores')->set('store.city', 'Cuiabá')->set('store.state', 'mt')
        ->call('saveStore')->assertHasNoErrors()->assertSet('step', 'hours')->assertSet('timezone', 'America/Manaus')->assertSee('11:30');
    expect(Timezone::current())->toBe('America/Manaus')
        // Trocar o fuso não pode dar por feita a etapa de entrega e pagamento.
        ->and(stepsDone())->toBe(['store']);

    // Estado digitado errado e corrigido: o fuso volta junto.
    $wizard->call('go', 'store')->set('store.state', 'PE')->call('saveStore')->assertSet('timezone', 'America/Sao_Paulo');

    // Escolhido à mão: vale o que a pessoa disse, mesmo se mexer no endereço depois.
    $wizard->set('timezone', 'America/Noronha')->assertSee('13:30')->call('saveHours')->assertHasNoErrors();
    $wizard->call('go', 'store')->set('store.state', 'AM')->call('saveStore')->assertHasNoErrors();
    expect(Timezone::current())->toBe('America/Noronha');

    $wizard->call('go', 'hours')->set('timezone', 'Europe/Lisbon')->call('saveHours')->assertHasErrors('timezone');
});

it('a chave Pix é cadastrada no assistente, só para quem aceita Pix', function () {
    ['dono' => $dono] = freshRestaurant();
    $this->actingAs($dono);
    Establishment::current()->fill(['phone' => '19977775555'])->save();
    $pix = PaymentMethod::where('code', 'pix')->value('id');

    $wizard = Livewire::actingAs($dono)->test(Wizard::class, ['step' => 'sales'])->set("payments.{$pix}", true)
        ->assertSee('Sua chave Pix')->assertSet('pix_whatsapp', '(19) 97777-5555')
        ->set('pix_key_type', 'cpf')->set('pix_key', '529.982.247-26')->call('saveSales')->assertHasErrors(['pix_key', 'pix_holder']);

    // Pix desmarcado: o que ficou digitado não atrapalha nem é gravado.
    $wizard->set("payments.{$pix}", false)->assertDontSee('Sua chave Pix')->call('saveSales')->assertHasNoErrors();
    expect(PixAccount::current())->toBeNull();

    // Sem chave também passa: o Pix fica para a entrega.
    $wizard->call('go', 'sales')->set("payments.{$pix}", true)->set('pix_key', '')->call('saveSales')->assertHasNoErrors();
    expect(PixAccount::current())->toBeNull();

    $wizard->call('go', 'sales')->set('pix_key', '529.982.247-25')->set('pix_holder', 'Ana Araújo')
        ->call('saveSales')->assertHasNoErrors()->assertSet('step', 'menu');
    expect(PixAccount::current()?->key)->toBe('52998224725');
});

it('no fim, avisa o que ainda falta, e o guia continua no menu', function () {
    ['dono' => $dono] = freshRestaurant();
    $this->actingAs($dono);

    $wizard = Livewire::actingAs($dono)->test(Wizard::class, ['step' => 'share'])
        ->assertSee('Antes de divulgar, ainda falta')->assertSee('Concluir assim mesmo');
    expect(array_column(app(Onboarding::class)->pending(), 'key'))->toBe(['store', 'hours', 'sales', 'menu', 'device', 'test', 'routine']);

    $wizard->call('finish')->assertRedirect(route('dashboard'));
    expect(session('status'))->toContain('abra Primeiros passos no menu')
        ->and(collect(PanelMenu::pagesFor($dono))->pluck('label'))->toContain('Primeiros passos');

    // Só as duas etapas de "eu terminei" são confirmadas sem conferir nada.
    Livewire::actingAs($dono)->test(Wizard::class)->call('confirm', 'menu')->assertStatus(422);
});

it('quem concluiu antes das etapas novas não volta a ter pendência', function () {
    freshRestaurant();
    $done = fn () => collect(app(Onboarding::class)->steps())->whereIn('key', ['device', 'routine'])->pluck('done')->all();

    Setting::write('onboarding', ['done' => ['store' => now()->toIso8601String()], 'completed_at' => now()->toIso8601String()]);
    expect($done())->toBe([true, true]);

    Setting::write('onboarding', ['done' => [], 'completed_at' => null]);
    expect($done())->toBe([false, false]);
});
