<?php

namespace App\Modules\Orders\Actions;

use App\Modules\Access\Audit;
use App\Modules\Access\Models\User;
use App\Modules\Access\Permission;
use App\Modules\Cash\CashLedger;
use App\Modules\Orders\Enums\OrderStatus;
use App\Modules\Orders\Enums\PaymentStatus;
use App\Modules\Orders\Models\Order;
use App\Modules\Orders\Models\OrderPayment;
use App\Modules\Orders\Models\PaymentMethod;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Troca a forma de pagamento de um pedido (o cliente disse cartão e pagou em Pix). Se o valor já
 * entrou no caixa, sai de uma forma e entra na outra. A permissão é conferida por quem chama.
 */
class ChangePaymentMethod
{
    public function __construct(private readonly CashLedger $ledger) {}

    /** Ainda dá para trocar neste pedido? (de mesa não: a conta é da comanda) */
    public static function allowed(Order $order): bool
    {
        return $order->command_id === null
            && ($order->completedCanBeCorrected() || ! $order->status->isFinal());
    }

    public function handle(Order $order, int $paymentId, string $methodCode, User $actor): OrderPayment
    {
        return DB::connection('tenant')->transaction(function () use ($order, $paymentId, $methodCode, $actor) {
            // Trava o pedido: concluir, cancelar e trocar a forma não acontecem ao mesmo tempo.
            $locked = Order::query()->lockForUpdate()->findOrFail($order->id);
            $payment = $locked->payments()->with('method')->findOrFail($paymentId);

            if (! self::allowed($locked) || $payment->status === PaymentStatus::Refunded) {
                throw ValidationException::withMessages(['newMethod' => $locked->status === OrderStatus::Completed
                    ? 'Só dá para trocar até '.Order::CORRECTION_DAYS.' dias depois de concluído.'
                    : 'A forma de pagamento deste pedido não pode mais mudar.']);
            }

            // Conferido com o pedido travado: ele pode ter sido concluído enquanto a tela estava aberta.
            if ($payment->status === PaymentStatus::Paid && ! $actor->hasPermission(Permission::CashOperate)) {
                throw ValidationException::withMessages(['newMethod' => 'Este pagamento já foi recebido. Peça a quem opera o caixa.']);
            }

            $method = PaymentMethod::active()->where('code', $methodCode)->first()
                ?? throw ValidationException::withMessages(['newMethod' => 'Escolha a forma de pagamento.']);

            if ($method->id === $payment->payment_method_id) {
                throw ValidationException::withMessages(['newMethod' => "O pagamento já está em {$method->name}."]);
            }

            $from = $payment->method->name;
            $this->ledger->changePaymentMethod($payment, $method, $actor);

            Audit::record('order.payment_changed', $locked, [
                'numero' => $locked->number, 'valor' => $payment->amount_cents->format(), 'de' => $from, 'para' => $method->name,
            ], $actor);

            return $payment;
        });
    }
}
