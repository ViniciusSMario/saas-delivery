<?php

namespace App\Livewire\Tenant;

use App\Livewire\Tenant\Concerns\Toasts;
use App\Modules\Access\Models\AuditLog;
use App\Modules\Access\Models\User;
use App\Modules\Establishment\OpeningSchedule;
use App\Modules\Orders\Actions\ChangeOrderStatus;
use App\Modules\Orders\Actions\ScheduledOrders;
use App\Modules\Orders\Enums\OrderSource;
use App\Modules\Orders\Enums\OrderStatus;
use App\Modules\Orders\Models\Order;
use App\Modules\Orders\PixAccount;
use App\Modules\Printing\Models\PrintJob;
use App\Modules\Tables\CommandStatus;
use App\Modules\Tables\Models\Command;
use App\Support\Plural;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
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
 * - Cupom parado na impressora → quem atende pedidos ("Abrir"). Sem som: o pedido já tocou.
 *
 * Quem fez a ação não é avisado dela. No painel de pedidos os pedidos saem do cartão (já
 * estão na coluna Recebido), mas o som continua.
 */
class OrderAlarm extends Component
{
    use Toasts;

    public const SHOWN = 4;

    /** Pedido de mesa: há casas que só usam a impressão e nunca aceitam no painel; não toca para sempre. */
    public const TABLE_ORDER_MINUTES = 30;

    /** Conta pedida e esquecida (mesa que ninguém fechou no sistema) para de avisar. */
    public const BILL_HOURS = 3;

    public bool $onBoard = false;

    /** Na própria estação de impressão os cupons parados já estão na tela. */
    public bool $onPrinting = false;

    /** @var list<int> pedidos que o cliente cancelou há pouco e que esta tela já contou */
    public array $toldCancelled = [];

    /** Recebendo uma conta ou vendendo no balcão: só a pílula, para não cobrir o pagamento. */
    public bool $compact = false;

    /** Na comanda e ao alterar um pedido, até o tablet, os botões ficam presos embaixo: o aviso sobe. */
    public bool $raised = false;

    public function mount(): void
    {
        $this->onBoard = request()->routeIs('orders.board');
        $this->onPrinting = request()->routeIs('printing.*');
        // Cancelado bem na hora da troca de tela ainda é novidade; antes disso, a outra tela já contou.
        $this->toldCancelled = $this->cancelledByCustomer()->where('cancelled_at', '<', now()->subSeconds(15))->modelKeys();
        $this->raised = request()->routeIs('tables.command', 'orders.edit');
        $this->compact = $this->raised || request()->routeIs('orders.counter', 'orders.show');
    }

    /** Aceitar = iniciar o preparo (ou confirmar o horário, se é para depois). Se outra pessoa aceitou antes, o cartão só atualiza. */
    public function accept(int $orderId, ChangeOrderStatus $change, ScheduledOrders $scheduled): void
    {
        $this->authorize('orders.manage');

        $order = $this->waiting()->find($orderId);

        if (! $order) {
            return;
        }

        if ($order->isForLater()) {
            $scheduled->confirm($order, $this->user());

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
            // O agendado chama duas vezes: para confirmar o horário e na hora de preparar.
            ->where(fn (Builder $q) => $q->where('source', OrderSource::Online->value)->where(fn (Builder $q) => $q->due()->orWhereNull('schedule_confirmed_at')))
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

    private function cancelledByCustomer(): EloquentCollection
    {
        return Order::where('source', OrderSource::Online->value)
            ->where('status', OrderStatus::Cancelled->value)
            ->where('cancel_reason', Order::CANCELLED_BY_CUSTOMER)
            ->where('cancelled_at', '>=', now()->subMinutes(2))
            ->orderBy('id')
            ->get(['id', 'number', 'cancelled_at']);
    }

    /** O pedido some do cartão quando o cliente desiste: diz por quê, para ninguém começar a preparar. */
    private function tellCancelled(): void
    {
        $cancelled = $this->cancelledByCustomer();

        foreach ($cancelled->except($this->toldCancelled) as $order) {
            $this->toast("O cliente cancelou o pedido #{$order->number}. Não precisa preparar.", 'warning');
        }

        $this->toldCancelled = $cancelled->modelKeys();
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

        if ($user->can('orders.manage')) {
            app(ScheduledOrders::class)->releaseDue();
        }

        $waiting = $user->can('orders.manage') ? $this->waiting()->oldest()->get(['id', 'source', 'status', 'scheduled_for', 'schedule_released_at']) : collect();
        // Agendado que chega com a casa fechada aparece no cartão, mas não toca a noite toda.
        $quiet = $waiting->contains(fn (Order $order) => $order->isForLater()) && ! OpeningSchedule::isOpenNow();
        $bills = $user->can('cash.operate') ? $this->bills() : collect();
        $stuck = $user->can('orders.manage') && ! $this->onPrinting ? PrintJob::stuck() : collect();

        if ($user->can('orders.manage')) {
            $this->tellCancelled();
        }

        $this->dispatch('order-alarm',
            // Outra chave na hora de preparar: quem silenciou a chegada do agendado ouve de novo.
            online: $waiting->where('source', OrderSource::Online)->reject(fn (Order $order) => $quiet && $order->isForLater())->map(fn (Order $order) => $order->schedule_released_at ? $order->id.'-preparar' : $order->id)->values()->all(),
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
            'stuck' => $stuck,
            'title' => match (true) {
                ! $billCount && ! $count => 'Pedido sem imprimir',
                ! $billCount => $count === 1 ? 'Pedido novo esperando aceite' : "{$count} pedidos novos esperando aceite",
                ! $count => $billCount === 1 ? $bills[0]['command']->displayName().' pediu a conta' : "{$billCount} mesas pediram a conta",
                default => self::summary($count, $billCount).' esperando',
            },
            'pill' => match (true) {
                ! $billCount && ! $count => Plural::of((int) $stuck->sum('count'), 'cupom sem imprimir', 'cupons sem imprimir'),
                ! $billCount => self::summary($count, 0).' esperando aceite',
                ! $count => $billCount === 1 ? '1 conta pedida' : "{$billCount} contas pedidas",
                default => self::summary($count, $billCount).' esperando',
            },
        ]);
    }
}
