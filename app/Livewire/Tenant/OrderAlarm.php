<?php

namespace App\Livewire\Tenant;

use App\Modules\Access\Models\AuditLog;
use App\Modules\Access\Models\User;
use App\Modules\Orders\Actions\ChangeOrderStatus;
use App\Modules\Orders\Enums\OrderSource;
use App\Modules\Orders\Enums\OrderStatus;
use App\Modules\Orders\Models\Order;
use App\Modules\Orders\PixAccount;
use App\Modules\Tables\CommandStatus;
use App\Modules\Tables\Models\Command;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Livewire\Component;

/**
 * O que está esperando alguém, em qualquer tela do painel: cartão com o botão que resolve e
 * som repetido até resolver ou silenciar (resources/js/alarm.js).
 *
 * - Pedido do cardápio online e pedido lançado na mesa → quem atende pedidos ("Aceitar").
 * - Conta pedida → quem recebe no caixa ("Receber").
 *
 * Quem fez a ação não é avisado dela. No painel de pedidos os pedidos saem do cartão (já
 * estão na coluna Recebido), mas o som continua.
 */
class OrderAlarm extends Component
{
    public const SHOWN = 4;

    /** Pedido de mesa: há casas que só usam a impressão e nunca aceitam no painel; não toca para sempre. */
    public const TABLE_ORDER_MINUTES = 30;

    /** Conta pedida e esquecida (mesa que ninguém fechou no sistema) para de avisar. */
    public const BILL_HOURS = 3;

    public bool $onBoard = false;

    /** Recebendo uma conta ou vendendo no balcão: só a pílula, para não cobrir o pagamento. */
    public bool $compact = false;

    /** Na comanda, até o tablet, os botões de lançar ficam presos embaixo: o aviso sobe. */
    public bool $raised = false;

    public function mount(): void
    {
        $this->onBoard = request()->routeIs('orders.board');
        $this->raised = request()->routeIs('tables.command');
        $this->compact = $this->raised || request()->routeIs('orders.counter', 'orders.show');
    }

    /** Aceitar = iniciar o preparo. Se outra pessoa aceitou antes, o cartão só atualiza. */
    public function accept(int $orderId, ChangeOrderStatus $change): void
    {
        $this->authorize('orders.manage');

        $order = $this->waiting()->find($orderId);

        if (! $order) {
            return;
        }

        try {
            // A transição é conferida com a linha travada: dois cliques juntos aceitam uma vez só.
            $change->handle($order, OrderStatus::Preparing, $this->user());
        } catch (ValidationException) {
            // Já aceito (ou cancelado) por outra pessoa: o cartão só atualiza.
        }
    }

    private function waiting(): Builder
    {
        return Order::query()->where('status', OrderStatus::Received->value)->where(fn (Builder $q) => $q
            ->where('source', OrderSource::Online->value)
            ->orWhere(fn (Builder $q) => $q
                ->where('source', OrderSource::Table->value)
                ->where('created_at', '>=', now()->subMinutes(self::TABLE_ORDER_MINUTES))
                ->where(fn (Builder $q) => $q->whereNull('created_by')->orWhere('created_by', '!=', $this->user()->id))));
    }

    /**
     * Contas pedidas, com quem pediu (da auditoria). Reabrir e pedir de novo avisa de novo:
     * a chave leva o registro do pedido, não só o número da comanda.
     *
     * @return Collection<int, array{key: string, command: Command, by: ?string, at: Carbon, mine: bool}>
     */
    private function bills(): Collection
    {
        $commands = Command::with('diningTable')
            ->where('status', CommandStatus::Closing->value)
            ->where('updated_at', '>=', now()->subHours(self::BILL_HOURS))
            ->oldest('updated_at')
            ->get();

        if ($commands->isEmpty()) {
            return collect();
        }

        $requests = AuditLog::with('user')
            ->where('action', 'command.bill_requested')
            ->where('subject_type', class_basename(Command::class))
            ->whereIn('subject_id', $commands->modelKeys())
            ->orderBy('id')
            ->get()
            ->keyBy('subject_id'); // fica o último de cada comanda

        return $commands
            ->map(fn (Command $command) => [
                'key' => $command->id.'-'.($requests->get($command->id)?->id ?? 0),
                'command' => $command,
                'by' => match (true) {
                    ! $requests->has($command->id) => null, // pedida antes de existir o registro
                    $requests[$command->id]->user !== null => 'por '.Str::before($requests[$command->id]->user->name, ' '),
                    default => 'pelo celular',
                },
                'at' => $requests->get($command->id)?->created_at ?? $command->updated_at,
                'mine' => $requests->get($command->id)?->user_id === $this->user()->id,
            ])
            ->reject(fn (array $bill) => $bill['mine'])
            ->values();
    }

    private function user(): User
    {
        return Auth::guard('web')->user();
    }

    /** "3 pedidos e 1 conta": usado no título do cartão e na pílula. */
    private static function summary(int $orders, int $bills): string
    {
        return collect([
            $orders ? ($orders === 1 ? '1 pedido' : "{$orders} pedidos") : null,
            $bills ? ($bills === 1 ? '1 conta' : "{$bills} contas") : null,
        ])->filter()->implode(' e ');
    }

    public function render()
    {
        $user = $this->user();
        $waiting = $user->can('orders.manage') ? $this->waiting()->oldest()->get(['id', 'source']) : collect();
        $bills = $user->can('cash.operate') ? $this->bills() : collect();

        $this->dispatch('order-alarm',
            online: $waiting->where('source', OrderSource::Online)->pluck('id')->values()->all(),
            table: $waiting->where('source', OrderSource::Table)->pluck('id')->values()->all(),
            bill: $bills->pluck('key')->all(),
        );

        $count = $this->onBoard ? 0 : $waiting->count();
        $billCount = $bills->count();

        return view('livewire.tenant.order-alarm', [
            'orders' => $count
                ? Order::with(['createdBy', 'payments.method'])->withSum('items as items_count', 'quantity')->whereKey($waiting->take(self::SHOWN)->modelKeys())->oldest()->get()
                : collect(),
            'pixAhead' => $count && PixAccount::current() !== null,
            'count' => $count,
            'bills' => $bills->take(self::SHOWN),
            'billCount' => $billCount,
            'title' => match (true) {
                ! $billCount => $count === 1 ? 'Pedido novo esperando aceite' : "{$count} pedidos novos esperando aceite",
                ! $count => $billCount === 1 ? $bills[0]['command']->displayName().' pediu a conta' : "{$billCount} mesas pediram a conta",
                default => self::summary($count, $billCount).' esperando',
            },
            'pill' => match (true) {
                ! $billCount => self::summary($count, 0).' esperando aceite',
                ! $count => $billCount === 1 ? '1 conta pedida' : "{$billCount} contas pedidas",
                default => self::summary($count, $billCount).' esperando',
            },
        ]);
    }
}
