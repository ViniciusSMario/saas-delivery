<?php

namespace App\Modules\Cash\Actions;

use App\Modules\Access\Audit;
use App\Modules\Access\Models\User;
use App\Modules\Cash\CashLedger;
use App\Modules\Cash\CourierCash;
use App\Modules\Cash\Models\CashSession;
use App\Modules\Cash\Models\CourierSettlement;
use App\Modules\Cash\MovementType;
use App\Modules\Orders\Models\Order;
use App\Modules\Orders\Models\OrderPayment;
use App\Support\Money;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** O entregador voltou e entregou o dinheiro das entregas: dá baixa e guarda a diferença, se houver. */
class SettleCourier
{
    public function __construct(private readonly CashLedger $ledger)
    {
    }

    /**
     * @param  list<int>  $orderIds  as entregas que quem recebe viu na tela
     * @param  bool  $withChange  o troco que ele levou saiu do caixa, então volta junto
     */
    public function handle(User $courier, array $orderIds, Money $received, bool $withChange, User $actor, ?string $notes = null): CourierSettlement
    {
        if ($received->cents < 0) {
            throw ValidationException::withMessages(['received' => 'O valor não pode ser negativo.']);
        }

        return DB::connection('tenant')->transaction(function () use ($courier, $orderIds, $received, $withChange, $actor, $notes) {
            $session = $this->ledger->sessionForPayment($actor)
                ?? throw ValidationException::withMessages(['received' => 'Abra o caixa antes de receber do entregador.']);

            $orders = CourierCash::query()->where('courier_id', $courier->id)->whereKey($orderIds)->lockForUpdate()->with('payments.method')->get();

            // Outra pessoa já recebeu, ou uma das entregas foi cancelada ou trocou de pagamento.
            if ($orders->isEmpty() || $orders->count() !== count(array_unique($orderIds))) {
                throw ValidationException::withMessages(['received' => "As entregas de {$courier->name} mudaram enquanto você conferia. Confira de novo."]);
            }

            $change = $withChange ? CourierCash::sum($orders->toBase(), CourierCash::change(...)) : Money::zero();
            $expected = CourierCash::sum($orders->toBase(), CourierCash::cash(...))->add($change);

            $settlement = CourierSettlement::create([
                'courier_id' => $courier->id,
                'received_by' => $actor->id,
                'orders_count' => $orders->count(),
                'expected_cents' => $expected,
                'change_cents' => $change,
                'received_cents' => $received,
                'notes' => trim((string) $notes) ?: null,
            ]);

            foreach ($orders->toBase()->groupBy(fn (Order $order) => CourierCash::payments($order)->first()->cash_session_id ?? 0) as $origin => $group) {
                $this->bringTo($session, $origin, $group, $withChange, $courier, $actor);
            }

            $orders->toQuery()->update(['courier_settlement_id' => $settlement->id, 'courier_settled_at' => now()]);

            Audit::record('courier.settled', $settlement, array_filter([
                'entregador' => $courier->name,
                'entregas' => $orders->count(),
                'esperado' => $expected->format(),
                'recebido' => $received->format(),
                'diferenca' => $settlement->difference()->isZero() ? null : $settlement->difference()->format(),
            ]), $actor);

            return $settlement;
        });
    }

    /**
     * Quem recebe o dinheiro pode não ser o caixa onde a venda entrou. Sem este ajuste, um caixa
     * fecharia com falta e o outro com sobra. Suprimento e sangria não contam como receita.
     *
     * @param  int  $origin  caixa onde a venda entrou (0: concluída com todos os caixas fechados)
     * @param  Collection<int, Order>  $orders
     */
    private function bringTo(CashSession $session, int $origin, Collection $orders, bool $withChange, User $courier, User $actor): void
    {
        if ($origin === $session->id) {
            return;
        }

        $amount = $withChange ? CourierCash::sum($orders, CourierCash::change(...)) : Money::zero();

        if ($origin === 0) {
            $orders->flatMap(fn (Order $order) => CourierCash::payments($order))
                ->each(fn (OrderPayment $payment) => $this->ledger->recordOrderPayment($payment, $actor, $session));
        } else {
            $amount = $amount->add(CourierCash::sum($orders, CourierCash::cash(...)));
        }

        if ($amount->isZero()) {
            return;
        }

        $from = $origin ? CashSession::lockForUpdate()->findOrFail($origin) : null;

        if ($from?->isOpen()) {
            $this->ledger->move($from, MovementType::Withdrawal, $this->ledger->cash(), $amount, $actor, reason: "Entregas de {$courier->name}, recebidas no {$session->register->name}");
        }

        $this->ledger->move($session, MovementType::Deposit, $this->ledger->cash(), $amount, $actor, reason: "Entregas de {$courier->name}, de outro caixa");
    }
}
