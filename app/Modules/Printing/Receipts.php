<?php

namespace App\Modules\Printing;

use App\Modules\Cash\Models\CashSession;
use App\Modules\Cash\MovementType;
use App\Modules\Customers\Models\Customer;
use App\Modules\Establishment\Models\Establishment;
use App\Modules\Establishment\Models\Setting;
use App\Modules\Orders\Enums\OrderStatus;
use App\Modules\Orders\Models\PaymentMethod;
use App\Modules\Tables\CommandStatus;
use App\Modules\Tables\Models\Command;
use App\Support\Money;
use Carbon\CarbonInterface;

/** Comprovantes dos botões "Imprimir": a conta da mesa e o caixa. O do pedido é o OrderTickets::customerCopy. */
class Receipts
{
    /** Quem vende: vai no alto do que é entregue ao cliente. */
    public static function shop(Ticket $ticket): Ticket
    {
        $shop = Establishment::current();
        $ticket->bold($shop->trade_name ?: '', 'center');

        foreach (array_filter([$shop->street ? $shop->address() : '', $shop->phone ? Customer::formatPhone($shop->phone) : '']) as $line) {
            $ticket->line($line, 'center');
        }

        return $ticket;
    }

    /**
     * Conta da mesa: antes de pagar, é para conferir; depois de fechada, mostra como foi paga.
     *
     * @param  array{subtotal: Money, service_fee: Money, discount: Money, total: Money}  $totals
     * @param  array<int, Money>  $shares  conta dividida: pessoa => valor
     */
    public function bill(Command $command, array $totals, ?Money $change = null, array $shares = []): Ticket
    {
        $open = $command->status->isOpen();
        $command->loadMissing('diningTable');

        $ticket = self::shop(new Ticket)->rule()
            ->big(mb_strtoupper($command->displayName()))
            ->line(($open ? 'Conferência da conta' : 'Conta').' #'.$command->number, 'center')
            ->line($this->when($open ? now() : ($command->closed_at ?? $command->updated_at)), 'center');

        if ($command->status === CommandStatus::Cancelled) {
            $ticket->bold('*** CANCELADA ***', 'center');
        }

        $ticket->rule();

        foreach ($command->billItems() as ['item' => $item, 'quantity' => $quantity, 'total' => $subtotal]) {
            $ticket->pair("{$quantity}x {$item->name}", $subtotal->format());

            if ($item->addons->isNotEmpty()) {
                $ticket->line('   + '.$item->addons->pluck('name')->implode(', '));
            }
        }

        $ticket->rule()->pair('Consumo', $totals['subtotal']->format());

        if (! $totals['service_fee']->isZero()) {
            $ticket->pair('Taxa de serviço (opcional)', $totals['service_fee']->format());
        }

        if (! $totals['discount']->isZero()) {
            $ticket->pair('Desconto', '- '.$totals['discount']->format());
        }

        $ticket->pair('TOTAL', $totals['total']->format(), 'tall');

        // Quem foi embora antes já pagou a sua parte.
        if ($open && ! $command->received()->isZero()) {
            foreach ($command->receipts()->with('method')->get() as $receipt) {
                $ticket->pair('Já pago: '.($receipt->reason ?: $receipt->method->name), '- '.$receipt->amount_cents->format());
            }

            $ticket->pair('FALTA PAGAR', Money::cents(max(0, $totals['total']->cents - $command->received()->cents))->format(), 'tall');
        }

        if ($shares && $split = $command->billSplit()) {
            $ticket->rule()->bold('Conta dividida', 'center');

            foreach ($shares as $person => $share) {
                $ticket->pair($split->label($person), $share->format());
            }
        } elseif ($command->people > 1 && (! $open || $command->received()->isZero())) {
            $ticket->pair("{$command->people} pessoas, cada uma", Money::cents((int) ceil($totals['total']->cents / $command->people))->format());
        }

        if (! $open) {
            $payments = $command->receipts()->with('method')->get();

            if ($payments->isNotEmpty()) {
                $ticket->rule();
            }

            foreach ($payments as $payment) {
                $ticket->pair($payment->method->name, $payment->amount_cents->format());
            }

            if ($change && ! $change->isZero()) {
                $ticket->pair('Troco', $change->format());
            }
        }

        return self::unofficial($ticket);
    }

    /** Conferência ou fechamento do caixa: o esperado, o contado e a lista dos movimentos. */
    public function cash(CashSession $session): Ticket
    {
        $session->loadMissing(['register', 'operator', 'closer']);
        $zero = Money::zero();
        $expected = $session->isOpen() ? $session->expectedByMethod() : array_map(fn ($c) => Money::cents((int) $c), $session->expected ?? []);
        $counted = array_map(fn ($c) => Money::cents((int) $c), $session->counted ?? []);

        $ticket = (new Ticket)
            ->bold(Establishment::current()->trade_name ?: '', 'center')
            ->big(mb_strtoupper($session->register->name))
            ->line($session->isOpen() ? 'Caixa aberto' : 'Fechamento de caixa', 'center')
            ->rule()
            ->line('Operador: '.$session->operator->name)
            ->pair('Abertura', $this->when($session->opened_at))
            ->pair($session->isOpen() ? 'Impresso em' : 'Fechamento', $this->when($session->closed_at ?? now()));

        if ($session->closer && ! $session->closer->is($session->operator)) {
            $ticket->line('Fechado por: '.$session->closer->name);
        }

        $ticket->rule();

        foreach (PaymentMethod::orderBy('position')->get() as $method) {
            $should = $expected[$method->code] ?? $zero;
            $has = $counted[$method->code] ?? null;

            if ($should->isZero() && (! $has || $has->isZero())) {
                continue;
            }

            if (! $has) {
                $ticket->pair($method->name, $should->format(), 'bold');

                continue;
            }

            $ticket->bold($method->name)->pair('  Esperado', $should->format())->pair('  Contado', $has->format());

            if (! $has->subtract($should)->isZero()) {
                $ticket->pair('  Diferença', $has->subtract($should)->format(), 'bold');
            }
        }

        if ($session->difference_cents) {
            $ticket->pair('DIFERENÇA TOTAL', $session->difference_cents->format(), 'tall');
        }

        $ticket->rule();

        foreach ($session->totalsByType() as $type => $total) {
            if (! $total->isZero()) {
                $ticket->pair(MovementType::from($type)->label(), $total->format());
            }
        }

        if ($session->notes) {
            $ticket->rule()->line('Obs.: '.$session->notes);
        }

        $movements = $session->movements()->with(['method', 'order', 'command.diningTable'])->get();
        $ticket->rule()->bold("MOVIMENTOS ({$movements->count()})");

        foreach ($movements as $movement) {
            $what = match (true) {
                (bool) $movement->order => 'Pedido #'.$movement->order->number,
                (bool) $movement->command => $movement->command->displayName(),
                default => $movement->type->label().($movement->reason ? ': '.$movement->reason : ''),
            };

            // Estorno de pedido também leva o número: a palavra diz que o dinheiro saiu.
            $out = $movement->type === MovementType::Refund && ($movement->order || $movement->command) ? 'Estorno ' : '';

            $ticket->pair(
                $movement->created_at->timezone($this->timezone())->format('H:i')." {$out}{$what}, {$movement->method->name}",
                ($movement->type->sign() < 0 ? '- ' : '').$movement->amount_cents->format(),
            );
        }

        return $ticket->rule('=');
    }

    /** Para conferir o papel: a linha tem de ir de ponta a ponta, sem cortar o valor da direita. */
    public static function test(string $name): Ticket
    {
        return (new Ticket)
            ->big('TESTE')
            ->line($name, 'center')
            ->line(now()->timezone(Setting::read('timezone', 'America/Sao_Paulo'))->format('d/m/Y H:i'), 'center')
            ->rule()
            ->line('Acentos: ação, pão, café, maçã')
            ->pair('Item', 'R$ 0,00')
            ->pair('TOTAL', 'R$ 0,00', 'tall')
            ->rule()
            ->line('Se as linhas e os valores aparecem inteiros, sem cortar dos lados, o papel está certo.', 'center');
    }

    public static function unofficial(Ticket $ticket): Ticket
    {
        return $ticket->rule()->line('Não é documento fiscal', 'center');
    }

    private function when(CarbonInterface $at): string
    {
        return $at->copy()->timezone($this->timezone())->format('d/m/Y H:i');
    }

    private function timezone(): string
    {
        return Setting::read('timezone', 'America/Sao_Paulo');
    }
}
