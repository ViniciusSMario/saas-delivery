<?php

use App\Livewire\Tenant\Cash\Report;
use App\Livewire\Tenant\Orders\Show;
use App\Livewire\Tenant\Printing\Settings;
use App\Livewire\Tenant\Printing\Station;
use App\Livewire\Tenant\Tables\CommandPage;
use App\Modules\Cash\CashLedger;
use App\Modules\Establishment\Models\Establishment;
use App\Modules\Orders\Actions\ChangeOrderStatus;
use App\Modules\Orders\Enums\OrderStatus;
use App\Modules\Orders\Models\Order;
use App\Modules\Printing\EscPos;
use App\Modules\Printing\Models\PrintJob;
use App\Modules\Printing\Models\PrintStation;
use App\Modules\Printing\Paper;
use App\Modules\Printing\Ticket;
use App\Modules\Tables\Actions\ManageCommand;
use App\Support\Money;
use Livewire\Livewire;
use Symfony\Component\Finder\Finder;

/** O cupom mandado para a impressora deste aparelho: [colunas do papel, linhas em texto]. */
function printedReceipt($page): array
{
    $html = null;
    $page->assertDispatched('print-tickets', function ($name, $params) use (&$html) {
        $html = $params['html'];

        return true;
    });
    preg_match('/data-columns="(\d+)"/', $html, $paper);
    $text = html_entity_decode(strip_tags(str_replace(['</span><span>', '<hr'], [' => ', '---<hr'], $html)));

    return [(int) $paper[1], collect(explode("\n", $text))->map(fn ($l) => trim($l))->filter()->values()->all()];
}

/** O texto que sai na impressora de rede, sem os comandos. */
function escPosRows(Ticket $ticket, int $columns): array
{
    $bytes = preg_replace('/\x1B@|\x1B[aE].|\x1D!.|\x1DV\x42\x00/s', '', EscPos::encode($ticket->lines(), 1, $columns));

    return array_values(array_filter(explode("\n", $bytes), fn ($row) => $row !== ''));
}

it('na impressora de rede, o cupom ocupa a largura exata do papel, com o valor na direita', function (int $columns) {
    $rows = escPosRows((new Ticket)
        ->pair('Subtotal', 'R$ 40,00')
        ->pair('2x Pizza grande meia calabresa e meia portuguesa com borda', 'R$ 1.240,00', 'bold')
        ->line('   + Borda de catupiry com cheddar e bacon bem crocante em cubos')
        ->big('2x Hambúrguer artesanal da casa', 'left')
        ->line(str_repeat('A', 60))
        ->rule()->rule('='), $columns);

    expect(strlen($rows[0]))->toBe($columns)->and($rows[0])->toStartWith('Subtotal   ')->toEndWith('  R$ 40,00')
        ->and(strlen($rows[1]))->toBe($columns)->and($rows[1])->toStartWith('2x Pizza grande')->toEndWith(' R$ 1.240,00')
        ->and(max(array_map('strlen', $rows)))->toBe($columns)
        ->and($rows)->toContain(str_repeat('-', $columns), str_repeat('=', $columns))
        // Nada some: o nome comprido continua na linha de baixo, e o recuo acompanha.
        ->and(implode(' ', array_map('trim', $rows)))->toContain('borda')->toContain('em cubos')->toContain('da casa')
        ->and(array_filter($rows, fn ($r) => str_contains($r, 'cubos'))[array_key_last(array_filter($rows, fn ($r) => str_contains($r, 'cubos')))])->toStartWith('   ')
        ->and(substr_count(implode('', $rows), 'A'))->toBe(60);

    // Letra dupla: metade das colunas.
    $big = array_values(array_filter($rows, fn ($r) => str_contains($r, 'Hamburguer') || str_contains($r, 'da casa')));
    expect(max(array_map('strlen', $big)))->toBeLessThanOrEqual(intdiv($columns, 2));
})->with([48, 42, 32]);

it('a estação manda cada via no papel do seu setor, e o cupom antigo da fila ainda sai certo', function () {
    $shop = salon();
    $kitchen = PrintStation::create(['name' => 'Cozinha', 'is_default' => true, 'columns' => 32, 'copies' => 2]);
    $full = PrintStation::create(['name' => 'Expedição', 'prints_full_order' => true]);
    app(App\Modules\Orders\Actions\PlaceOrder::class)->handle(['lines' => [line($shop['burger'], 2)], 'fulfillment' => 'pickup', 'payment_method' => 'cash'], App\Modules\Orders\Enums\OrderSource::Counter);
    PrintJob::create(['print_station_id' => $full->id, 'kind' => 'receipt', 'title' => 'Antigo', 'lines' => [
        ['text' => str_repeat('-', 48), 'style' => 'normal', 'align' => 'left'], ['text' => 'TOTAL R$ 9,00', 'style' => 'bold', 'align' => 'left'],
    ]]);

    $this->actingAs(userIn($shop['tenant'], ['cozinha']));
    $claim = Livewire::test(Station::class)->set('stationIds', [$kitchen->id, $full->id])->instance()->claim();

    preg_match_all('/data-columns="(\d+)"\s+data-job="(\d+)"/', $claim['html'], $sheets);
    expect($sheets[1])->toBe(['32', '32', '48', '48'])
        ->and($sheets[2])->toBe([(string) $claim['ids'][0], (string) $claim['ids'][0], (string) $claim['ids'][1], (string) $claim['ids'][2]])
        ->and($claim['html'])->toContain('<span>TOTAL</span><span>R$ 60,00</span>')->toContain('TOTAL R$ 9,00')->not->toContain('-----');
});

it('"Imprimir" do pedido manda um cupom, e não a página, no papel escolhido', function () {
    $shop = salon();
    (Establishment::first() ?? new Establishment)->fill(['trade_name' => 'Lanches da Rita', 'phone' => '1933334444', 'street' => 'Rua Sete', 'number' => '10', 'district' => 'Centro', 'city' => 'Leme', 'state' => 'SP'])->save();
    $order = couponOrder($shop['burger'], null, 2, 'delivery');
    $this->actingAs($dono = createTenantUser($shop['tenant']));

    [$paper, $lines] = printedReceipt(Livewire::test(Show::class, ['order' => $order])->call('printOrder'));
    expect($paper)->toBe(48)
        ->and($lines)->toContain('Lanches da Rita', "PEDIDO #{$order->number}", '2x Hambúrguer => R$ 60,00', 'ENTREGA', 'Não é documento fiscal')
        ->and($lines[1])->toBe('Rua Sete, 10 · Centro · Leme/SP')->and($lines[2])->toBe('(19) 3333-4444')
        ->and(implode("\n", $lines))->toContain('TOTAL => '.$order->total_cents->format())->not->toContain('CANCELADO');

    // Sem escolha, segue o papel do setor que imprime o pedido completo; a escolha vale por cima.
    PrintStation::create(['name' => 'Cozinha', 'is_default' => true]);
    PrintStation::create(['name' => 'Caixa', 'prints_full_order' => true, 'columns' => 32]);
    expect(Paper::receipts())->toBe(32)->and(Paper::width(32))->toBe(58)->and(Paper::width(42))->toBe(80);
    Livewire::test(Settings::class)->assertSet('receiptColumns', 32)
        ->set('receiptColumns', 58)->assertHasErrors('receiptColumns')
        ->set('receiptColumns', 42)->assertHasNoErrors()->assertDispatched('toast');
    expect(Paper::receipts())->toBe(42);
    expect(printedReceipt(Livewire::test(Settings::class)->call('testReceipt'))[0])->toBe(42);

    app(ChangeOrderStatus::class)->handle($order->fresh(), OrderStatus::Cancelled, $dono, 'Desistiu');
    expect(printedReceipt(Livewire::test(Show::class, ['order' => $order])->call('printOrder'))[1])->toContain('*** CANCELADO ***');
});

it('a conta da mesa sai antes de pagar, com os itens iguais somados, e depois com o pagamento', function () {
    $shop = salon();
    $dono = createTenantUser($shop['tenant']);
    $manage = app(ManageCommand::class);
    $command = $manage->open($shop['t1'], null, 2, $dono);
    $manage->addItems($command, [line($shop['burger']), line($shop['soda'])], $dono);
    $manage->addItems($command, [line($shop['soda'], 2)], $dono);
    $cancelled = $manage->addItems($command, [line($shop['burger'], 5)], $dono);
    app(ChangeOrderStatus::class)->handle($cancelled, OrderStatus::Cancelled, $dono, 'Errado');

    // O garçom imprime para o cliente conferir.
    $this->actingAs(userIn($shop['tenant'], ['garcom']));
    [, $lines] = printedReceipt(Livewire::test(CommandPage::class, ['command' => $command])->assertSee('Imprimir conta')->call('printBill'));
    expect($lines)->toContain('Conferência da conta #'.$command->number, '1x Hambúrguer => R$ 30,00', '3x Refrigerante => R$ 24,00', 'Consumo => R$ 54,00', 'TOTAL => R$ 59,40', '2 pessoas, cada uma => R$ 29,70', 'Não é documento fiscal')
        ->and(implode("\n", $lines))->toContain('Taxa de serviço (opcional) => R$ 5,40')->toContain(mb_strtoupper($command->displayName()))->not->toContain('5x');

    openCash($dono);
    $this->actingAs($dono);
    $page = Livewire::test(CommandPage::class, ['command' => $command])->set('serviceFee', false)->set('discount', '4,00')->set('payments', [['method' => 'cash', 'amount' => '60,00']])
        ->call('close')->assertHasNoErrors()->call('printBill');
    [, $lines] = printedReceipt($page);
    expect($lines)->toContain('Conta #'.$command->number, 'Desconto => - R$ 4,00', 'TOTAL => R$ 50,00', 'Troco => R$ 10,00')
        ->and(implode("\n", $lines))->toContain('Dinheiro => R$ ')->not->toContain('Taxa de serviço');
});

it('o caixa sai na bobina com o esperado, o contado e os movimentos', function () {
    $shop = salon();
    $dono = createTenantUser($shop['tenant']);
    $session = openCash($dono, '100');
    $order = couponOrder($shop['burger'], null, 1, 'pickup');
    app(ChangeOrderStatus::class)->markPaid($order, $dono);
    $this->actingAs($dono);

    [$paper, $lines] = printedReceipt(Livewire::test(Report::class, ['session' => $session])->call('printSession'));
    expect($paper)->toBe(48)->and($lines)->toContain('Caixa aberto', 'Operador: '.$dono->name, 'Recebimento => R$ 30,00', 'MOVIMENTOS (2)')
        ->and(implode("\n", $lines))->toContain("Pedido #{$order->number}, ");

    $counted = countedAsExpected($session);
    $counted['cash'] = $counted['cash']->subtract(Money::parse('5'));
    app(CashLedger::class)->close($session, $dono, $counted, 'Faltou troco');
    [, $lines] = printedReceipt(Livewire::test(Report::class, ['session' => $session->fresh()])->call('printSession'));
    expect($lines)->toContain('Fechamento de caixa', 'DIFERENÇA TOTAL => -R$ 5,00', 'Obs.: Faltou troco')->and(implode("\n", $lines))->toContain('Diferença => -R$ 5,00');
});

it('nenhuma tela manda a página inteira para a impressora de cupom', function () {
    // Só a folha de QR codes das mesas é A4; o resto passa pelo resources/js/print.js.
    $files = collect(Finder::create()->files()->in([resource_path('views'), resource_path('js')])->contains('window.print()'))->map(fn ($f) => $f->getFilename())->sort()->values()->all();

    expect($files)->toBe(['print.js', 'qr-codes.blade.php'])
        ->and(Finder::create()->files()->in(resource_path())->contains('/size:\s*\d+mm auto/'))->toHaveCount(0);
});
