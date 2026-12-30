<?php

use App\Livewire\Tenant\Tables\CommandPage;
use App\Modules\Cash\Models\CashMovement;
use App\Modules\Cash\MovementType;
use App\Modules\Orders\Actions\ChangeOrderStatus;
use App\Modules\Orders\Enums\OrderStatus;
use App\Modules\Printing\Receipts;
use App\Modules\Tables\Actions\ManageCommand;
use App\Modules\Tables\CommandStatus;
use App\Support\Money;
use Livewire\Livewire;

beforeEach(function () {
    ['tenant' => $this->tenant, 'burger' => $this->burger, 'soda' => $this->soda, 't1' => $this->mesa, 't2' => $this->outra] = salon();
    $this->garcom = userIn($this->tenant, ['garcom']);
    $this->caixa = userIn($this->tenant, ['caixa']);
    $this->manage = app(ManageCommand::class);
    // 3 hambúrgueres = 90; com 10%, 99.
    $this->command = $this->manage->open($this->mesa, null, 3, $this->garcom);
    $this->order = $this->manage->addItems($this->command, [line($this->burger, 3)], $this->garcom);
    $this->session = openCash($this->caixa, '50');
    $this->actingAs($this->caixa);
});

function inDrawer($session): array
{
    return array_filter(array_map(fn (Money $money) => $money->cents, $session->refresh()->expectedByMethod()));
}

it('uma pessoa paga a sua parte e vai embora; a mesa continua e fecha só com o que falta', function () {
    $page = Livewire::test(CommandPage::class, ['command' => $this->command])->call('startSplit')->call('nameShare', 1, 'Ana')
        ->set('payments.0.method', 'pix')->call('receiveLine', 0)->assertHasNoErrors()
        ->assertSee('Falta receber')->assertSee('R$ 66,00')->assertCount('payments', 2)->assertSet('payments.0.person', 2)->assertSet('payments.0.amount', '33,00')
        ->assertSeeInOrder(['Ana', 'Pago']);
    expect($this->command->refresh()->status)->toBe(CommandStatus::Open)->and(inDrawer($this->session))->toBe(['cash' => 5000, 'pix' => 3300]);

    // Os que ficaram pedem mais: a Ana não paga por isso.
    $this->manage->addItems($this->command, [line($this->soda, 2)], $this->garcom);
    Livewire::test(CommandPage::class, ['command' => $this->command])
        ->assertCount('payments', 2)->assertSet('payments.0.amount', '41,80')->assertSet('payments.1.amount', '41,80')
        ->call('close')->assertHasNoErrors();

    expect($this->command->refresh()->total_cents->format())->toBe('R$ 116,60')->and($this->command->received()->format())->toBe('R$ 116,60')
        ->and(inDrawer($this->session))->toBe(['cash' => 13360, 'pix' => 3300]);
});

it('recebe um valor qualquer sem dividir a conta, e nunca mais do que falta', function () {
    Livewire::test(CommandPage::class, ['command' => $this->command])
        ->call('receiveLine', 0)->assertHasErrors('payments')
        ->set('payments.0.amount', '100')->call('receiveLine', 0)->assertHasErrors('payments')->assertSee('Só faltam R$ 99,00')
        ->set('payments.0.amount', '40')->call('receiveLine', 0)->assertHasNoErrors()->assertSet('payments.0.amount', '')->assertSee('R$ 59,00')
        ->call('fillRemaining')->assertSet('payments.0.amount', '59,00')->call('receiveLine', 0)->assertHasNoErrors()->assertSee('Tudo recebido')
        ->call('close')->assertHasNoErrors();
    expect($this->command->refresh()->status)->toBe(CommandStatus::Closed)->and(inDrawer($this->session))->toBe(['cash' => 14900]);
});

it('estorna um recebimento uma vez só, e a pessoa volta para a divisão', function () {
    $page = Livewire::test(CommandPage::class, ['command' => $this->command])->call('startSplit')->call('receiveLine', 0);
    $receipt = $this->command->receipts()->sole();
    $page->call('refundReceipt', $receipt->id)->assertHasNoErrors()->assertCount('payments', 3)->assertDontSee('Falta receber')
        ->call('refundReceipt', $receipt->id)->assertHasErrors('payments');
    expect(inDrawer($this->session))->toBe(['cash' => 5000])->and(CashMovement::where('type', MovementType::Refund)->count())->toBe(1);
});

it('recebeu e depois tiraram itens: pede o estorno antes de fechar', function () {
    $extra = $this->manage->addItems($this->command, [line($this->soda, 1)], $this->garcom);
    $receipt = $this->manage->receivePart($this->command, $this->caixa, 'cash', Money::parse('100'), true);
    app(ChangeOrderStatus::class)->handle($extra, OrderStatus::Cancelled, $this->caixa, 'não quis');

    $page = Livewire::test(CommandPage::class, ['command' => $this->command])->assertSee('Foram recebidos R$ 1,00 a mais')->assertDontSee('Tudo recebido')->call('close')->assertHasErrors('payments')->assertSee('mais que o total da conta (R$ 99,00)');
    $page->call('refundReceipt', $receipt->id)->call('fillRemaining')->assertSet('payments.0.amount', '99,00')->call('close')->assertHasNoErrors();
    expect(inDrawer($this->session))->toBe(['cash' => 14900]);
});

it('juntar mesas leva o que já foi pago; comanda com pagamento não é cancelada', function () {
    $this->manage->receivePart($this->command, $this->caixa, 'pix', Money::parse('30'), true);
    $outra = $this->manage->open($this->outra, null, 1, $this->garcom);
    $this->manage->addItems($outra, [line($this->soda, 1)], $this->garcom);
    $this->manage->merge($outra, $this->command->refresh(), $this->garcom);
    expect($outra->received()->format())->toBe('R$ 30,00')->and($this->manage->totals($outra)['total']->format())->toBe('R$ 107,80');

    foreach ($outra->orders as $order) {
        app(ChangeOrderStatus::class)->handle($order, OrderStatus::Cancelled, $this->caixa, 'engano');
    }
    expect(errorOf(fn () => $this->manage->cancel($outra->refresh(), $this->caixa, 'engano')))->toContain('Estorne antes de cancelar');
});

it('a conta impressa mostra o que já foi pago e o que falta', function () {
    $this->manage->receivePart($this->command, $this->caixa, 'pix', Money::parse('33'), true);
    $text = json_encode(app(Receipts::class)->bill($this->command, $this->manage->totals($this->command))->lines(), JSON_UNESCAPED_UNICODE);
    expect($text)->toContain('Já pago: Pix')->toContain('FALTA PAGAR')->toContain('R$ 66,00')->not->toContain('pessoas, cada uma');
});

it('só quem opera o caixa recebe ou estorna, e com o caixa aberto', function () {
    $receipt = $this->manage->receivePart($this->command, $this->caixa, 'pix', Money::parse('33'), true);
    $this->actingAs($this->garcom);
    Livewire::test(CommandPage::class, ['command' => $this->command])->set('payments.0.amount', '10')->assertDontSee('Receber só esta parte')->assertDontSee('Estornar')->call('receiveLine', 0)->assertForbidden();
    Livewire::test(CommandPage::class, ['command' => $this->command])->call('refundReceipt', $receipt->id)->assertForbidden();
    $semCaixa = userIn($this->tenant, ['caixa']);
    $this->actingAs($semCaixa);
    Livewire::test(CommandPage::class, ['command' => $this->command])->set('payments.0.amount', '10')->call('receiveLine', 0)->assertHasErrors('cash');
});
