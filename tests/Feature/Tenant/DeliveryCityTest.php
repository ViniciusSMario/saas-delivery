<?php

use App\Livewire\Tenant\Orders\Counter;
use App\Modules\Customers\Actions\AnonymizeCustomer;
use App\Modules\Customers\Models\Customer;
use App\Modules\Customers\Models\CustomerAddress;
use App\Modules\Delivery\DeliveryCity;
use App\Modules\Establishment\Models\Establishment;
use App\Modules\Establishment\Models\Setting;
use App\Modules\Fiscal\FiscalFeature;
use App\Modules\Fiscal\Models\FiscalSettings;
use App\Modules\Orders\Models\Order;
use Livewire\Livewire;

const HOME_CODE = '3549706'; // São José do Rio Pardo/SP
const CITY_FIELDS = ['address_city', 'address_state', 'address_city_code'];

/** Pedido com entrega pelo cardápio online; devolve cidade, UF e código guardados. */
function deliverTo(array $address): array
{
    $test = test();
    $order = placeOnline($test->tenant, onlineOrderInput($test->menu, [
        'fulfillment' => 'delivery', 'address' => $address + ['street' => 'Rua A', 'number' => '10', 'district' => 'Centro'],
    ]));

    return array_values($order->only(CITY_FIELDS));
}

beforeEach(function () {
    ['tenant' => $this->tenant] = salon();
    $this->menu = orderMenu($this->tenant);
    activateTenant($this->tenant);
    Establishment::current()->fill(['city' => 'São José do Rio Pardo', 'state' => 'SP'])->save();
    FiscalSettings::current()->fill(['city_code' => HOME_CODE])->save();
    Setting::write(FiscalFeature::SETTING, true);
});

it('a cidade em branco é a do restaurante, com UF e código do município', function () {
    $home = ['São José do Rio Pardo', 'SP', HOME_CODE];

    expect(deliverTo([]))->toBe($home)
        ->and(deliverTo(['state' => 'SP']))->toBe($home)
        // Sem acento e sem UF ainda é a mesma cidade; o código do restaurante vale mais que o do navegador.
        ->and(deliverTo(['city' => ' sao jose do rio pardo ', 'city_code' => '3550308']))->toBe($home)
        ->and(Order::first()->address())->toEndWith('Centro · São José do Rio Pardo/SP');
});

it('em outra cidade a UF é obrigatória e o código vem do CEP, se for do mesmo estado', function () {
    expect(deliverTo(['city' => 'Mococa', 'state' => 'sp', 'city_code' => '3530508']))->toBe(['Mococa', 'SP', '3530508'])
        ->and(deliverTo(['city' => 'Guaxupé', 'state' => 'MG', 'city_code' => '3530508']))->toBe(['Guaxupé', 'MG', null])
        ->and(deliverTo(['city' => 'Guaxupé', 'state' => 'MG', 'city_code' => '31a']))->toBe(['Guaxupé', 'MG', null])
        // Mesmo nome em outro estado não é a cidade do restaurante.
        ->and(deliverTo(['city' => 'São José do Rio Pardo', 'state' => 'MG']))->toBe(['São José do Rio Pardo', 'MG', null]);

    expect(fn () => deliverTo(['city' => 'Mococa']))->toThrow('Informe a UF da cidade de entrega.')
        ->and(fn () => deliverTo(['state' => 'MG']))->toThrow('Informe a cidade para a entrega.')
        ->and(fn () => deliverTo(['city' => 'Mococa', 'state' => 'XX']))->toThrow('UF inválida.');
});

it('restaurante sem cidade no cadastro continua recebendo pedidos', function () {
    Establishment::current()->update(['state' => null]);

    expect(DeliveryCity::isRequired())->toBeFalse()
        ->and(deliverTo(['city' => 'Mococa']))->toBe(['Mococa', null, null])
        ->and(fn () => deliverTo(['state' => 'XX']))->toThrow('UF inválida.');

    Establishment::current()->update(['city' => null, 'state' => 'XX']);
    expect(deliverTo([]))->toBe([null, null, null]);
});

it('o checkout abre com a cidade do restaurante e a lista de estados', function () {
    $url = tenantUrl($this->tenant, '/cardapio/pedido');

    asCustomer($this->tenant, fn () => $this->get($url))->assertOk()
        ->assertSee('value="São José do Rio Pardo"', false)->assertSee('<option value="SP" selected>SP</option>', false)
        ->assertSee('data-cep-field="city_code"', false);

    // Campo de endereço que não é texto não derruba a página.
    asCustomer($this->tenant, fn () => $this->post($url, checkoutForm($this->menu, ['address' => ['street' => ['x'], 'city' => ['y']] + CPF_ADDRESS])))
        ->assertRedirect($url)->assertSessionHasErrors(['address.street']);
    expect(Order::count())->toBe(0);
});

it('sem a parte fiscal, o endereço não pede UF nem obriga a cidade', function () {
    Setting::write(FiscalFeature::SETTING, false);

    // A UF e o código que vierem escondidos podem ser de outra cidade: não são guardados.
    expect(DeliveryCity::isRequired())->toBeFalse()
        ->and(deliverTo(['city' => 'Guaxupé', 'state' => 'SP', 'city_code' => HOME_CODE]))->toBe(['Guaxupé', null, null])
        ->and(deliverTo([]))->toBe(['São José do Rio Pardo', 'SP', HOME_CODE]);

    $this->actingAs(createTenantUser($this->tenant));
    Livewire::test(Counter::class)->set('fulfillment', 'delivery')->assertSee('aria-label="Cidade"', false)->assertDontSee('aria-label="UF"', false);

    asCustomer($this->tenant, fn () => $this->get(tenantUrl($this->tenant, '/cardapio/pedido')))->assertOk()
        ->assertSee('name="address[city]"', false)
        ->assertDontSee('name="address[state]"', false)->assertDontSee('name="address[city_code]"', false);
});

it('o PDV começa na cidade do restaurante e recupera a do último endereço do cliente', function () {
    $caixa = createTenantUser($this->tenant, ['caixa']);
    $rita = Customer::create(['name' => 'Rita', 'phone' => '11977775555']);
    $rita->addresses()->create(['street' => 'Rua B', 'number' => '5', 'district' => 'Centro', 'city' => 'Mococa', 'state' => 'SP', 'city_code' => '3530508']);
    // Endereço salvo antes de existir a UF.
    Customer::create(['name' => 'Davi', 'phone' => '11966665555'])->addresses()
        ->create(['street' => 'Rua C', 'number' => '7', 'district' => 'Centro', 'city' => 'Sao Jose do Rio Pardo']);

    $pdv = Livewire::actingAs($caixa)->test(Counter::class)
        ->assertSet('address.city', 'São José do Rio Pardo')->assertSet('address.state', 'SP')
        ->set('customerPhone', '11977775555')
        ->assertSet('address.street', 'Rua B')->assertSet('address.city', 'Mococa')->assertSet('address.city_code', '3530508')
        ->call('clearCart')->assertSet('address.street', '')->assertSet('address.city', 'São José do Rio Pardo')->assertSet('address.city_code', '')
        ->set('customerPhone', '11966665555')->assertSet('address.street', 'Rua C')->assertSet('address.state', 'SP')->assertSet('address.city_code', HOME_CODE);

    $pdv->call('addProduct', $this->menu['soda']->id)->set('fulfillment', 'delivery')->assertSee('aria-label="UF"', false)
        ->assertSee('wire:model="address.city_code" type="text" hidden', false) // type="hidden" perde o valor no Livewire
        ->set('address.city', 'Guaxupé')->set('address.state', '')->call('checkout')->assertHasErrors(['address.state'])
        ->set('address.state', 'MG')->set('address.city_code', '3128709')->call('checkout')->assertHasNoErrors();

    expect(array_values(Order::sole()->only(CITY_FIELDS)))->toBe(['Guaxupé', 'MG', '3128709'])
        ->and(CustomerAddress::where('street', 'Rua C')->sole()->only(['city', 'state', 'city_code']))->toBe(['city' => 'Guaxupé', 'state' => 'MG', 'city_code' => '3128709']);
});

it('o PDV aceita um rascunho guardado antes de existir a UF', function () {
    $caixa = createTenantUser($this->tenant, ['caixa']);
    session()->put('pdv-draft', ['saved_at' => now()->getTimestamp(), 'data' => [
        'customerName' => 'Rita', 'address' => ['zip_code' => '', 'street' => 'Rua B', 'number' => '5', 'complement' => '', 'district' => 'Centro', 'city' => '', 'reference' => ''],
    ]]);

    Livewire::actingAs($caixa)->test(Counter::class)->assertSet('draftRestored', true)
        ->assertSet('address.street', 'Rua B')->assertSet('address.city', 'São José do Rio Pardo')->assertSet('address.state', 'SP')->assertSet('address.city_code', '');
});

it('apagar os dados do cliente apaga também a UF e o código do município', function () {
    deliverTo([]);
    app(AnonymizeCustomer::class)->handle(Customer::sole(), null);

    expect(array_values(Order::sole()->only(CITY_FIELDS)))->toBe([null, null, null]);
});

it('a planilha de clientes traz a UF e recusa sigla que não existe', function () {
    [, $import] = importData('clientes', [
        ['Nome', 'Telefone', 'Rua', 'Número', 'Bairro', 'Cidade', 'Estado'],
        ['Ana', '11988887777', 'Rua A', '1', 'Centro', 'Mococa', 'sp'],
    ]);
    expect($import)->not->toBeNull()->and(CustomerAddress::sole()->only(['city', 'state']))->toBe(['city' => 'Mococa', 'state' => 'SP']);

    [$bad] = importData('clientes', [
        ['Nome', 'Telefone', 'Rua', 'Número', 'Bairro', 'Cidade', 'UF'],
        ['Bia', '11988886666', 'Rua A', '1', 'Centro', 'Mococa', 'São Paulo'],
    ]);
    expect($bad->errors)->toBe(['Linha 2: UF inválida, use a sigla (ex.: SP).']);
});
