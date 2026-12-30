<?php

use App\Livewire\Tenant\Fiscal\Preview;
use App\Livewire\Tenant\Orders\Show;
use App\Livewire\Tenant\Tables\CommandPage;
use App\Modules\Establishment\Models\Establishment;
use App\Modules\Establishment\Models\Setting;
use App\Modules\Fiscal\CheckoutCpf;
use App\Modules\Fiscal\FiscalFeature;
use App\Modules\Fiscal\InvoiceDraft;
use App\Modules\Fiscal\InvoiceLine;
use App\Modules\Fiscal\InvoicePreview;
use App\Modules\Fiscal\Models\FiscalProfile;
use App\Modules\Fiscal\Models\FiscalSettings;
use App\Modules\Fiscal\Nfce\TestInvoice;
use App\Modules\Menu\Models\Product;
use App\Modules\Orders\Actions\ChangeOrderStatus;
use App\Modules\Orders\Actions\PlaceOrder;
use App\Modules\Orders\Enums\OrderSource;
use App\Modules\Orders\Enums\OrderStatus;
use App\Modules\Orders\Models\Order;
use App\Modules\Orders\Models\OrderItemProduct;
use App\Modules\Tables\Actions\ManageCommand;
use App\Modules\Tables\Models\Command;
use App\Support\Money;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use NFePHP\Common\Signer;

const PREVIEW_CPF = '529.982.247-25';

/** Linhas da nota: [nome, quantidade, valor, desconto, frete], em centavos. */
function invoiceLines(InvoiceDraft $draft): array
{
    return array_map(fn (InvoiceLine $l) => [$l->name, $l->quantity, $l->gross->cents, $l->discount->cents, $l->freight->cents], $draft->lines);
}

function previewOf(Order|Command $sale): InvoiceDraft
{
    return $sale instanceof Order ? app(InvoicePreview::class)->forOrder($sale->fresh()) : app(InvoicePreview::class)->forCommand($sale->fresh());
}

/** @return list<string> */
function draftMessages(array $entries): array
{
    return array_map(fn (array $entry) => trim($entry['message'].' '.implode(', ', $entry['details'])), $entries);
}

/** Pedido com entrega na cidade do restaurante; o que vier em $input entra por cima. */
function previewDelivery(array $input = []): Order
{
    $test = test();

    return placeOnline($test->tenant, $input + [
        'lines' => [['type' => 'product', 'id' => $test->menu['soda']->id, 'quantity' => 1]],
        'fulfillment' => 'delivery',
        'customer' => ['name' => 'Ana Cliente', 'phone' => '(11) 98888-7777', 'cpf' => PREVIEW_CPF],
        'address' => ['street' => 'Rua A', 'number' => '10', 'district' => 'Centro'],
        'payment_method' => 'pix',
    ]);
}

/** Empresa e cardápio prontos para emitir. */
beforeEach(function () {
    $this->travelTo('2026-12-29 18:00');
    ['tenant' => $this->tenant, 'burger' => $this->burger, 'soda' => $this->can, 't1' => $this->table] = salon();
    $this->menu = orderMenu($this->tenant);
    activateTenant($this->tenant);
    $this->owner = createTenantUser($this->tenant);
    $this->actingAs($this->owner);

    Establishment::current()->fill([
        'trade_name' => 'Casa', 'legal_name' => 'Casa Ltda', 'document' => '11.222.333/0001-81', 'zip_code' => '01310-100',
        'street' => 'Avenida Paulista', 'number' => '1', 'district' => 'Bela Vista', 'city' => 'São Paulo', 'state' => 'SP',
    ])->save();
    $this->settings = FiscalSettings::create(['tax_regime' => 1, 'state_registration' => '110042490114', 'city_code' => '3550308']);
    Setting::write('delivery_fee_cents', 700);
    Setting::write(FiscalFeature::SETTING, true);
    Setting::write(CheckoutCpf::SETTING, CheckoutCpf::Delivery->value);

    $this->dishes = fiscalProfile();
    $this->drinks = fiscalProfile('Refrigerantes', ['ncm' => '22021000', 'cest' => '0301000', 'cfop' => '5405', 'icms_code' => '500']);
    $this->menu['category']->forceFill(['fiscal_profile_id' => $this->dishes->id])->save();
    $this->burger->category->forceFill(['fiscal_profile_id' => $this->dishes->id])->save();
    $this->menu['soda']->forceFill(['fiscal_profile_id' => $this->drinks->id])->save();
});

it('divide o combo, o desconto e a taxa de entrega entre os itens e fecha com o total do pedido', function () {
    $order = previewDelivery(['lines' => [
        ['type' => 'product', 'id' => $this->menu['pizza']->id, 'quantity' => 2, 'addons' => [$this->menu['cheese']->id, $this->menu['bacon']->id]],
        ['type' => 'combo', 'id' => $this->menu['combo']->id, 'quantity' => 1],
    ]]);
    $order->forceFill(['discount_cents' => 1000, 'delivery_fee_cents' => 700, 'total_cents' => 14800])->save();
    $order->payments()->update(['amount_cents' => 14800]);

    $writes = [];
    DB::connection('tenant')->listen(function ($query) use (&$writes) {
        if (! str_starts_with(ltrim($query->sql), 'select')) {
            $writes[] = $query->sql;
        }
    });
    $draft = previewOf($order);

    // 2 pizzas de 40 + 8 + 5 = 106; combo de 45 dividido por 40 e 10 (pizza e refri avulsos).
    expect(invoiceLines($draft))->toBe([
        [$this->menu['pizza']->name, 2, 10600, 702, 491],
        [$this->menu['pizza']->name, 1, 3600, 238, 167],
        [$this->menu['soda']->name, 1, 900, 60, 42],
    ])
        ->and($draft->lines[0]->extras)->toBe(['Catupiry', 'Bacon'])
        ->and($draft->lines[1]->combo)->toBe($this->menu['combo']->name)
        ->and(array_map(fn ($l) => $l->profile->name, $draft->lines))->toBe(['Pratos', 'Pratos', 'Refrigerantes'])
        ->and($draft->total()->cents)->toBe($order->total_cents->cents)
        ->and($draft->payments)->toEqual([['code' => '20', 'label' => 'Pix (chave ou QR Code fixo)', 'amount' => Money::cents(14800)]])
        ->and($draft->address['city_code'])->toBe('3550308')
        ->and($draft->problems)->toBe([])
        ->and($writes)->toBe([]);
});

it('adicional com grupo fiscal próprio vira outra linha; os outros seguem o produto', function () {
    $this->menu['extras']->forceFill(['fiscal_profile_id' => $this->drinks->id])->save();
    $order = placeOnline($this->tenant, onlineOrderInput($this->menu, ['lines' => [1 => ['type' => 'product', 'id' => $this->menu['soda']->id, 'quantity' => 3]]]));

    $draft = previewOf($order);

    expect(invoiceLines($draft))->toBe([
        [$this->menu['pizza']->name, 2, 9600, 0, 0],
        ['Bacon', 2, 1000, 0, 0],
        [$this->menu['soda']->name, 3, 3000, 0, 0],
    ])
        ->and($draft->lines[0]->extras)->toBe(['Catupiry'])
        ->and($draft->lines[1]->profile->name)->toBe('Refrigerantes')
        ->and($draft->problems)->toBe([])
        ->and(draftMessages($draft->notices))->toBe(['Pedido para retirar no balcão: a prévia trata como venda presencial.']);
});

it('o pedido guarda os produtos do combo, e mudar o cardápio depois não altera a nota', function () {
    $combo = $this->menu['combo'];
    $combo->items()->where('product_id', $this->menu['soda']->id)->update(['quantity' => 3]);
    $order = placeOnline($this->tenant, ['lines' => [['type' => 'combo', 'id' => $combo->id, 'quantity' => 2]]] + onlineOrderInput($this->menu));

    // R$ 90 por 40 e 30: 51,43 e 38,57. Seis refris não dão um preço exato em centavos.
    $draft = previewOf($order);
    expect(invoiceLines($draft))->toBe([[$this->menu['pizza']->name, 2, 5143, 0, 0], [$this->menu['soda']->name, 6, 3857, 0, 0]])
        ->and($draft->lines[1]->unitPrice())->toBe('R$ 6,4283')
        ->and(draftMessages($draft->notices))->toBe(['Pedido para retirar no balcão: a prévia trata como venda presencial.']);

    // Nome, preço e composição mudam, e o refrigerante sai do cardápio.
    $before = [invoiceLines($draft), $draft->lines[1]->profile->name];
    $soda = $this->menu['soda'];
    $combo->items()->where('product_id', $soda->id)->delete();
    $combo->items()->create(['product_id' => $this->burger->id, 'quantity' => 1]);
    $this->menu['pizza']->update(['price_cents' => Money::parse('99')]);
    $soda->update(['name' => 'Refri novo', 'price_cents' => Money::parse('1')]);
    $soda->delete();

    $draft = previewOf($order);
    expect([invoiceLines($draft), $draft->lines[1]->profile->name])->toBe($before)
        ->and(OrderItemProduct::orderBy('id')->get()->map(fn ($p) => [$p->product_id, $p->quantity, $p->unit_price_cents->cents])->all())
        ->toBe([[$this->menu['pizza']->id, 1, 4000], [$soda->id, 3, 1000]]);

    // A venda seguinte guarda o combo novo.
    $next = placeOnline($this->tenant, ['lines' => [['type' => 'combo', 'id' => $combo->id, 'quantity' => 1]]] + onlineOrderInput($this->menu));
    expect(array_column(invoiceLines(previewOf($next)), 0))->toBe([$this->menu['pizza']->name, 'Hambúrguer']);
});

it('pedido antigo, sem os produtos guardados, usa o combo de hoje e avisa', function () {
    $combo = $this->menu['combo'];
    $order = placeOnline($this->tenant, ['lines' => [['type' => 'combo', 'id' => $combo->id, 'quantity' => 2]]] + onlineOrderInput($this->menu));
    OrderItemProduct::query()->delete();
    $this->menu['soda']->update(['price_cents' => Money::zero(), 'name' => 'Refri novo']);

    $draft = previewOf($order);
    expect(invoiceLines($draft))->toBe([[$this->menu['pizza']->name, 2, 9000, 0, 0]])
        ->and(draftMessages($draft->notices)[0])->toContain('ficou fora da nota')->toContain('Refri novo')
        ->and(draftMessages($draft->notices)[1])->toContain('antes de o sistema guardar')->toContain($combo->name);
});

it('a conta da mesa vira uma nota só, com a taxa de serviço em linha própria', function () {
    $this->can->forceFill(['fiscal_profile_id' => $this->drinks->id])->save();
    openCash($this->owner);
    $manage = app(ManageCommand::class);
    $command = $manage->open($this->table, null, 2, $this->owner);
    $first = $manage->addItems($command, [line($this->burger, 2), line($this->can)], $this->owner);
    $manage->addItems($command, [line($this->can, 2)], $this->owner);
    $cancelled = $manage->addItems($command, [line($this->burger, 5)], $this->owner);
    app(ChangeOrderStatus::class)->handle($cancelled, OrderStatus::Cancelled, $this->owner, 'erro');

    // 60 + 24 = 84, + 8,40 de serviço, - 5 de desconto = 87,40.
    $manage->close($command->fresh(), $this->owner, [
        ['method' => 'debit', 'amount' => Money::parse('50')], ['method' => 'cash', 'amount' => Money::parse('50')],
    ], true, Money::parse('5'), PREVIEW_CPF);
    $draft = previewOf($command);

    expect(invoiceLines($draft))->toBe([['Hambúrguer', 2, 6000, 357, 0], ['Refrigerante', 3, 2400, 143, 0], ['Taxa de serviço', 1, 840, 0, 0]])
        ->and($draft->total()->cents)->toBe(8740)
        ->and($draft->lines[2]->profile->only('ncm', 'cfop', 'icms_code'))->toBe(['ncm' => '99', 'cfop' => '5949', 'icms_code' => '900'])
        ->and(array_map(fn ($p) => [$p['code'], $p['amount']->cents], $draft->payments))->toBe([['04', 5000], ['01', 3740]])
        ->and($draft->cpf)->toBe('52998224725')
        ->and($draft->problems)->toBe([])
        ->and(implode(' ', draftMessages($draft->notices)))->toContain('CFOP 5949')->toContain('bandeira')->not->toContain('passou de 10%');

    // O pedido da mesa leva à nota da conta, que mostra os botões e o aviso.
    $this->get(tenantUrl($this->tenant, "/fiscal/previa/pedido/{$first->id}"))->assertRedirect(tenantUrl($this->tenant, "/fiscal/previa/conta/{$command->id}"));
    $this->get(tenantUrl($this->tenant, "/fiscal/previa/conta/{$command->id}"))->assertOk()
        ->assertSee('Sem valor fiscal')->assertSee('529.982.247-25')->assertSee('NCM 2202.10.00')->assertSee('CSOSN 500')->assertSee('R$ 87,40');
    activateTenant($this->tenant); // a visita desliga o restaurante ao terminar
    Livewire::test(CommandPage::class, ['command' => $command->fresh()])->assertSee('Prévia da nota');
});

it('taxa de serviço acima de 10% avisa, e desconto maior que os produtos sai da taxa', function () {
    Setting::write('service_fee_percent', 13);
    openCash($this->owner);
    $manage = app(ManageCommand::class);
    $command = $manage->open($this->table, null, 1, $this->owner);
    $manage->addItems($command, [line($this->burger)], $this->owner); // 30 + 3,90
    $manage->close($command->fresh(), $this->owner, [['method' => 'pix', 'amount' => Money::parse('1')]], true, Money::parse('32,90'));

    $draft = previewOf($command);
    expect(invoiceLines($draft))->toBe([['Hambúrguer', 1, 3000, 3000, 0], ['Taxa de serviço', 1, 390, 290, 0]])
        ->and($draft->total()->cents)->toBe(100)
        ->and(implode(' ', draftMessages($draft->notices)))->toContain('passou de 10%');
});

it('lista o que falta na entrega, no cardápio e na empresa', function () {
    $order = previewDelivery();
    expect(previewOf($order)->problems)->toBe([]);

    Setting::write(CheckoutCpf::SETTING, CheckoutCpf::Off->value);
    $order->forceFill(['customer_cpf' => null, 'address_number' => null, 'address_city' => 'Belo Horizonte', 'address_state' => 'MG', 'address_city_code' => null])->save();
    $this->menu['soda']->forceFill(['fiscal_profile_id' => null])->save();
    $this->menu['category']->forceFill(['fiscal_profile_id' => null])->save();
    $this->settings->update(['state_registration' => null]);

    $problems = previewOf($order)->problems;
    expect(draftMessages($problems))->toBe([
        'Falta o CPF do cliente: a nota de entrega precisa dele.',
        'Falta no endereço de entrega: número, código do município.',
        'A entrega é em outro estado (MG), e a NFC-e só vale para venda dentro de SP. O contador diz qual nota usar.',
        'Sem grupo fiscal, que traz o NCM e os impostos: '.$this->menu['soda']->name,
        'Inscrição estadual: A SEFAZ só autoriza nota de quem tem inscrição estadual.',
    ])->and(array_column($problems, 'fix'))->toBe(['checkout', null, null, 'menu', 'settings']);

    Livewire::test(Preview::class, ['kind' => 'pedido', 'id' => $order->id])
        ->assertSee('Falta o CPF do cliente')->assertSee('Consumidor não identificado')->assertSee('Escolher os grupos')->assertSee('Sem grupo fiscal');
});

it('acusa grupo de outro regime, valores que não fecham, venda cancelada e venda alta sem CPF', function () {
    $order = placeOnline($this->tenant, ['lines' => [['type' => 'product', 'id' => $this->menu['soda']->id, 'quantity' => 1]]] + onlineOrderInput($this->menu));
    $this->settings->update(['tax_regime' => 3]);
    $order->payments()->update(['amount_cents' => 900]);

    expect(draftMessages(previewOf($order)->problems))->toBe([
        'Os valores não fecham: a venda deu R$ 10,00, os pagamentos somam R$ 9,00 e a nota, R$ 10,00.',
        'Grupos fiscais para corrigir: Refrigerantes: usa CSOSN, e o regime atual pede CST, Refrigerantes: falta o código de IBS e CBS (cClassTrib)',
    ]);

    $order->payments()->update(['amount_cents' => 1000]);
    app(ChangeOrderStatus::class)->handle($order, OrderStatus::Cancelled, $this->owner, 'desistiu');
    expect(draftMessages(previewOf($order)->problems)[0])->toBe('O pedido foi cancelado e não gera nota.');
    Livewire::test(Show::class, ['order' => $order->fresh()])->assertDontSee('Prévia da nota');

    $this->settings->update(['tax_regime' => 1]);
    Product::whereKey($this->menu['soda']->id)->update(['price_cents' => 600_00]);
    $big = placeOnline($this->tenant, ['lines' => [['type' => 'product', 'id' => $this->menu['soda']->id, 'quantity' => 17]]] + onlineOrderInput($this->menu));
    expect(draftMessages(previewOf($big)->problems))->toBe(['Venda acima de R$ 10.000,00 precisa do CPF do cliente.']);
});

it('desconto de 100% sai sem pagamento, com aviso', function () {
    openCash($this->owner);
    $order = app(PlaceOrder::class)->handle([
        'lines' => [line($this->menu['soda'])], 'fulfillment' => 'counter', 'payment_method' => 'cash', 'discount' => Money::parse('10'),
    ], OrderSource::Counter, $this->owner);

    $draft = previewOf($order);
    expect($draft->total()->cents)->toBe(0)
        ->and(array_column($draft->payments, 'code'))->toBe(['90'])
        ->and($draft->problems)->toBe([])
        ->and(draftMessages($draft->notices))->toBe(['A venda saiu por R$ 0,00. O contador diz se ela precisa de nota.']);
});

it('abre pela lista de vendas e pela página do pedido', function () {
    $order = previewDelivery();
    $url = tenantUrl($this->tenant, "/fiscal/previa/pedido/{$order->id}");
    $list = tenantUrl($this->tenant, '/fiscal/previa');

    $this->get($list)->assertOk()->assertSee("Pedido #{$order->number}")->assertSee($url, false);
    $this->get($url)->assertOk()->assertSee('Entrega em domicílio')->assertSee('Rua A, 10, Centro, São Paulo/SP')->assertSee('Os dados desta venda estão completos');
    activateTenant($this->tenant);
    Livewire::test(Show::class, ['order' => $order])->assertSee('Prévia da nota');

    Setting::write(FiscalFeature::SETTING, false);
    Livewire::test(Show::class, ['order' => $order])->assertDontSee('Prévia da nota');
});

/** @return array{0: array, 1: ?SimpleXMLElement} resultado do teste e a infNFe para conferir */
function testXml(Order|Command $sale): array
{
    $result = app(TestInvoice::class)->generate(previewOf($sale), $sale->number);

    return [$result, $result['xml'] ? simplexml_load_string($result['xml'])->infNFe : null];
}

it('o XML de teste da entrega passa nas regras oficiais, assinado e marcado sem valor fiscal', function () {
    $this->menu['soda']->update(['name' => 'Refri & Cia "2 L" '.str_repeat('ç', 90)]);
    Establishment::current()->update(['legal_name' => 'Casa & Filhos '.str_repeat('á', 80)]);
    $this->dishes->update(['pis_cofins_cst' => '49']);
    $order = previewDelivery(['lines' => [
        ['type' => 'combo', 'id' => $this->menu['combo']->id, 'quantity' => 1],
        ['type' => 'product', 'id' => $this->menu['soda']->id, 'quantity' => 1],
    ]]);

    libxml_use_internal_errors(false);
    [$result, $nfe] = testXml($order);
    // O modo de erro do leitor de XML volta ao que era (a biblioteca muda o do processo inteiro).
    expect(libxml_use_internal_errors())->toBeFalse()
        ->and($result['errors'])->toBe([])
        ->and($result['key'])->toStartWith('3526121122233300018165001')
        ->and((string) $nfe->ide->tpAmb)->toBe('2')->and((string) $nfe->ide->mod)->toBe('65')
        ->and((string) $nfe->ide->indPres)->toBe('4')->and((string) $nfe->ide->indIntermed)->toBe('0')
        ->and((string) $nfe->ide->dhEmi)->toBe('2026-12-29T15:00:00-03:00')
        ->and((string) $nfe->emit->CNPJ)->toBe('11222333000181')->and((string) $nfe->emit->CRT)->toBe('1')
        ->and((string) $nfe->dest->CPF)->toBe('52998224725')->and((string) $nfe->dest->enderDest->cMun)->toBe('3550308')
        ->and((string) $nfe->dest->xNome)->toContain('HOMOLOGACAO')->and((string) $nfe->det[0]->prod->xProd)->toContain('SEM VALOR FISCAL')
        ->and((string) $nfe->emit->xNome)->toBe('Casa & Filhos '.str_repeat('á', 46))
        ->and(collect($nfe->xpath('*[local-name()="det"]'))->map(fn ($item) => (string) $item->prod->xProd))->toContain('Refri & Cia "2 L" '.str_repeat('ç', 90))
        ->and((string) $nfe->transp->modFrete)->toBe('3')->and((string) $nfe->transp->transporta->CNPJ)->toBe('11222333000181')
        ->and((string) $nfe->total->ICMSTot->vFrete)->toBe('7.00')
        ->and((string) $nfe->total->ICMSTot->vNF)->toBe(number_format($order->total_cents->cents / 100, 2, '.', ''))
        ->and((string) $nfe->infAdic->infCpl)->toContain('Sem valor fiscal')
        ->and($result['xml'])->toContain("{$result['key']}|3|2")
        ->and(Signer::isSigned($result['xml']))->toBeTrue();

    // Soma dos itens igual ao total, com o frete dividido.
    $sum = 0;
    foreach ($nfe->det as $item) {
        $sum += (int) round(((float) $item->prod->vProd + (float) $item->prod->vFrete) * 100);
    }
    expect($sum)->toBe($order->total_cents->cents);
});

it('o XML de teste da conta da mesa leva a taxa de serviço, a bebida com ST e o cartão', function () {
    $manage = app(ManageCommand::class);
    openCash($this->owner);
    $this->can->update(['name' => 'Lata & Gelo']);
    $this->can->forceFill(['fiscal_profile_id' => $this->drinks->id])->save();
    $command = $manage->open($this->table, null, 2, $this->owner);
    $manage->addItems($command, [
        ['type' => 'product', 'id' => $this->burger->id, 'quantity' => 1], ['type' => 'product', 'id' => $this->can->id, 'quantity' => 3],
    ], $this->owner);
    $manage->close($command->fresh(), $this->owner, [['method' => 'credit', 'amount' => Money::parse('54,40')]], true, Money::parse('5')); // 30 + 24 + 10% - 5
    $command->refresh();

    [$result, $nfe] = testXml($command);
    expect($result['errors'])->toBe([])
        ->and(isset($nfe->dest))->toBeFalse()->and((string) $nfe->ide->indPres)->toBe('1')->and((string) $nfe->transp->modFrete)->toBe('9')
        ->and((string) $nfe->pag->detPag->tPag)->toBe('03')->and((string) $nfe->pag->detPag->card->tpIntegra)->toBe('2')
        ->and((string) $nfe->det[1]->prod->xProd)->toBe('Lata & Gelo')->and((string) $nfe->det[1]->prod->CEST)->toBe('0301000')
        ->and((string) $nfe->det[1]->imposto->ICMS->ICMSSN500->CSOSN)->toBe('500')
        ->and((string) $nfe->det[2]->prod->CFOP)->toBe('5949')->and((string) $nfe->det[2]->imposto->ICMS->ICMSSN900->CSOSN)->toBe('900')
        ->and((string) $nfe->total->ICMSTot->vDesc)->toBe('5.00')->and((string) $nfe->total->ICMSTot->vNF)->toBe('54.40')
        ->and($command->total_cents->cents)->toBe(5440);
});

it('sem dados ou sem o cálculo do imposto, explica por que não gera o XML', function () {
    $errors = fn (Order $order) => testXml($order)[0]['errors'];
    $order = previewDelivery();

    // As regras oficiais recusam mesmo: um CEP incompleto não passa.
    Establishment::current()->update(['zip_code' => '01310']);
    expect($errors($order))->toBe(['Campo CEP: as regras oficiais não aceitam o valor "01310".']);
    Establishment::current()->update(['zip_code' => '01310-100']);
    expect($errors($order))->toBe([]);

    $this->drinks->update(['pis_cofins_cst' => '01']);
    expect($errors($order)[0])->toContain('"Refrigerantes" usa PIS/COFINS com alíquota');
    $this->drinks->update(['pis_cofins_cst' => null]);

    $this->travelTo('2027-03-02 12:00');
    FiscalProfile::query()->update(['ibs_cbs_class' => '000001']);
    expect($errors($order)[0])->toContain('já precisa de IBS e CBS');
    $this->travelBack();
    $this->travelTo('2026-12-29 18:00');

    $this->settings->update(['tax_regime' => 3]);
    FiscalProfile::query()->update(['icms_code' => '00']);
    expect($errors($order)[0])->toContain('destaca impostos na nota');

    $this->settings->update(['state_registration' => null]);
    expect($errors($order))->toBe(['Resolva antes o que falta nesta venda.']);
});

it('o botão da prévia baixa o XML de teste, e some quando o teste está desligado', function () {
    $order = previewDelivery();
    $page = fn () => Livewire::test(Preview::class, ['kind' => 'pedido', 'id' => $order->id]);

    $page()->assertSee('Gerar XML de teste')->call('testXml')->assertFileDownloaded()
        ->assertSee('O XML passou nas regras oficiais')->assertSet('xmlErrors', []);

    $this->settings->update(['state_registration' => null]);
    $page()->call('testXml')->assertNoFileDownloaded()->assertSee('O XML não foi gerado')->assertSet('xmlKey', null);

    config(['fiscal.xml_test' => false]);
    $page()->assertDontSee('Gerar XML de teste');
});

it('quem não cuida da parte fiscal não abre a prévia nem vê o botão', function () {
    $order = previewDelivery();
    $this->actingAs(createTenantUser($this->tenant, ['caixa']));

    Livewire::test(Show::class, ['order' => $order])->assertDontSee('Prévia da nota');
    $this->get(tenantUrl($this->tenant, "/fiscal/previa/pedido/{$order->id}"))->assertForbidden();
    $this->get(tenantUrl($this->tenant, '/fiscal/previa'))->assertForbidden();
});

it('não abre desligada, com endereço errado nem com a conta ainda aberta', function () {
    $command = app(ManageCommand::class)->open($this->table, null, 1, $this->owner);
    $get = fn (string $path) => $this->get(tenantUrl($this->tenant, "/fiscal/previa{$path}"));

    $get("/conta/{$command->id}")->assertNotFound();
    $get('/pedido/999999')->assertNotFound();
    $get('/outro/1')->assertNotFound();

    config(['fiscal.enabled' => false]);
    $get('')->assertNotFound();
    $get('/pedido/1')->assertNotFound();
});
