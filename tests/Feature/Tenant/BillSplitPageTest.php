<?php

use App\Livewire\Tenant\Tables\CommandPage;
use App\Modules\Orders\Models\OrderItem;
use App\Modules\Printing\Receipts;
use App\Modules\Tables\Actions\ManageCommand;
use App\Modules\Tables\CommandStatus;
use App\Support\Money;
use Livewire\Livewire;

beforeEach(function () {
    ['tenant' => $this->tenant, 'burger' => $this->burger, 'soda' => $this->soda, 't1' => $this->mesa] = salon();
    $this->garcom = userIn($this->tenant, ['garcom']);
    $this->caixa = userIn($this->tenant, ['caixa']);
    $this->manage = app(ManageCommand::class);
    // 2 hambúrgueres (60) + 3 refrigerantes em duas rodadas (24) = 84; com 10%, 92,40.
    $this->command = $this->manage->open($this->mesa, null, 3, $this->garcom);
    $this->manage->addItems($this->command, [line($this->burger, 2), line($this->soda, 1)], $this->garcom);
    $this->manage->addItems($this->command, [line($this->soda, 2)], $this->garcom);
});

it('o garçom divide na mesa e o caixa recebe com o valor de cada um', function () {
    $items = $this->command->billItems();
    expect($items)->toHaveCount(2);
    [$burger, $soda] = $items->keys()->all();
    expect($items[$soda]['quantity'])->toBe(3);

    $this->actingAs($this->garcom);
    Livewire::test(CommandPage::class, ['command' => $this->command])->assertSee('R$ 30,80')->assertSee('Dividir a conta')
        ->call('startSplit')->assertSee('Dividir por')->assertSee('R$ 30,80')
        ->call('splitBetween', 2)->assertSee('R$ 46,20')
        ->call('nameShare', 1, 'Ana')
        // Ana: um hambúrguer e um refrigerante; a outra pessoa, um hambúrguer e dois refrigerantes.
        ->call('markConsumed', $burger, 1)->call('markConsumed', $burger, 2)
        ->call('markConsumed', $soda, 1)->call('markConsumed', $soda, 2)->call('markConsumed', $soda, 2)
        ->assertHasNoErrors()->assertSee('R$ 41,80')->assertSee('R$ 50,60');

    $session = openCash($this->caixa);
    $this->actingAs($this->caixa);
    Livewire::test(CommandPage::class, ['command' => $this->command->refresh()])
        ->assertSet('payments.0.amount', '41,80')->assertSet('payments.1.amount', '50,60')->assertSeeInOrder(['Receber', 'Ana', 'Pessoa 2'])
        ->set('payments.0.method', 'pix')
        ->set('payments.1.amount', '60')->assertSee('Troco R$ 9,40')
        ->call('close')->assertHasNoErrors()->assertSet('change', 'R$ 9,40')->assertDontSee('Dividir por');

    expect($this->command->refresh()->status)->toBe(CommandStatus::Closed)
        ->and($session->expectedByMethod()['pix']->format())->toBe('R$ 41,80')->and($session->expectedByMethod()['cash']->format())->toBe('R$ 50,60');
});

it('os valores acompanham desconto, item novo e a forma de pagamento já escolhida', function () {
    openCash($this->caixa);
    $gerente = userIn($this->tenant, ['gerente']);
    openCash($gerente);
    $this->actingAs($gerente);
    $page = Livewire::test(CommandPage::class, ['command' => $this->command])->call('startSplit')->call('splitBetween', 2)
        ->set('payments.1.method', 'pix')->set('discount', '12,40')->assertSet('payments.0.amount', '40,00')->assertSet('payments.1.method', 'pix')
        ->set('serviceFee', false)->assertSet('payments.1.amount', '35,80')->assertDontSee('Faltam')
        ->call('stopSplit')->assertCount('payments', 1)->assertSet('payments.0.amount', '')->assertSee('Dividir a conta');
    expect($this->command->refresh()->split)->toBeNull();
    $page->call('fillRemaining')->call('close')->assertHasNoErrors();
});

it('quem não consumiu nada não ganha linha de pagamento', function () {
    openCash($this->caixa);
    $this->actingAs($this->caixa);
    [$burger, $soda] = $this->command->billItems()->keys()->all();
    Livewire::test(CommandPage::class, ['command' => $this->command])->call('startSplit')
        ->call('markConsumed', $burger, 1)->call('markConsumed', $soda, 3)
        ->assertCount('payments', 2)->assertSet('payments.0.person', 1)->assertSet('payments.1.person', 3)
        ->call('clearConsumed')->assertCount('payments', 3)->call('markConsumed', 'nao-existe', 1)->assertHasNoErrors()->assertCount('payments', 3);
});

it('a conta impressa mostra quanto cada um paga', function () {
    $this->actingAs($this->garcom);
    Livewire::test(CommandPage::class, ['command' => $this->command])->call('startSplit')->call('nameShare', 2, 'Bia')->call('printBill')->assertHasNoErrors();
    $command = $this->command->refresh();
    $totals = $this->manage->totals($command);
    $text = collect(app(Receipts::class)->bill($command, $totals, null, $command->billSplit()->shares($command->billItems(), $totals['total']))->lines())->toJson(JSON_UNESCAPED_UNICODE);
    expect($text)->toContain('Conta dividida')->toContain('Pessoa 1')->toContain('Bia')->toContain('3x Refrigerante')->not->toContain('pessoas, cada uma');
});

it('conta fechada por outra pessoa não aceita mais divisão', function () {
    $this->actingAs($this->garcom);
    $page = Livewire::test(CommandPage::class, ['command' => $this->command])->call('startSplit');
    openCash($this->caixa);
    $this->manage->close($this->command, $this->caixa, [['method' => 'cash', 'amount' => Money::parse('92,40')]], true);
    $page->call('splitBetween', 4)->assertHasErrors('command');
    expect(OrderItem::count())->toBe(3)->and($this->command->refresh()->billSplit()->people)->toBe(3);
});
