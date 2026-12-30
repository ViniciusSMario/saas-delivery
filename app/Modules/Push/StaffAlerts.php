<?php

namespace App\Modules\Push;

use App\Modules\Access\Models\User;
use App\Modules\Access\Permission;
use App\Modules\Establishment\Models\Setting;
use App\Modules\Orders\Enums\Fulfillment;
use App\Modules\Orders\Enums\OrderSource;
use App\Modules\Orders\Enums\OrderStatus;
use App\Modules\Orders\Enums\PaymentStatus;
use App\Modules\Orders\Models\Order;
use App\Modules\Orders\Models\OrderReview;
use App\Modules\Orders\OrderSchedule;
use App\Modules\Push\Jobs\SendPush;
use App\Modules\Push\Jobs\WarnWaitingOrder;
use App\Modules\Push\Models\PushSubscription;
use App\Modules\Tables\Actions\ManageCommand;
use App\Modules\Tables\Models\Command;
use App\Modules\Tables\Models\DiningTable;
use Illuminate\Support\Str;

/**
 * Avisos no celular da equipe. Só recebe quem ativou as notificações no aparelho.
 * - Modo app: entrega pronta → entregadores; prato de mesa pronto → garçons;
 *   entrega mandada pela gerência → aquele entregador.
 * - Painel: pedido novo do cardápio online → quem atende pedidos (cozinha, caixa, gerência);
 *   conta pedida → quem recebe no caixa; pedido ainda sem aceite depois de X minutos → gerência;
 *   pedido lançado na mesa → só quem ligar (são muitos por noite, e o painel aberto já toca).
 *   Cada um escolhe em Minha conta.
 */
class StaffAlerts
{
    public const NEW_ORDER = 'new_order';

    public const WAITING_ORDER = 'waiting_order';

    public const BAD_REVIEW = 'bad_review';

    public const BILL = 'bill_requested';

    public const TABLE_ORDER = 'table_order';

    /** Avisos que começam desligados: a pessoa liga em Minha conta. */
    private const OFF_BY_DEFAULT = [self::TABLE_ORDER];

    /** Nota que gera aviso para a gerência (1 ou 2 estrelas). */
    public const BAD_REVIEW_MAX = 2;

    /** Minutos sem aceite até avisar a gerência (0 = não avisa). */
    public const WAITING_MINUTES_SETTING = 'order_waiting_alert_minutes';

    public const WAITING_MINUTES_DEFAULT = 5;

    /** Do que a pessoa é avisada, para completar "O celular avisa ...". */
    public static function summaryFor(User $user): string
    {
        if (! $user->usesFieldMode()) {
            return 'quando chegar um pedido pelo cardápio online';
        }

        return implode(' e ', array_filter([
            $user->hasPermission(Permission::TablesManage) ? 'quando um prato da mesa ficar pronto' : null,
            $user->hasPermission(Permission::DeliveriesOperate) ? 'quando uma entrega ficar pronta ou for mandada para você' : null,
        ]));
    }

    public static function receivesAlerts(User $user): bool
    {
        if ($user->usesFieldMode()) {
            return $user->hasPermission(Permission::TablesManage) || $user->hasPermission(Permission::DeliveriesOperate);
        }

        return $user->hasPermission(Permission::OrdersManage);
    }

    /** @return array<string, string> avisos que a pessoa pode ligar/desligar (tipo => texto) */
    public static function choicesFor(User $user): array
    {
        if ($user->usesFieldMode() || ! $user->hasPermission(Permission::OrdersManage)) {
            return [];
        }

        $minutes = self::waitingMinutes();

        return array_filter([
            self::NEW_ORDER => 'Pedido novo do cardápio online',
            self::BILL => $user->hasPermission(Permission::CashOperate) ? 'Conta pedida na mesa' : null,
            self::TABLE_ORDER => 'Pedido lançado na mesa pelo garçom',
            self::WAITING_ORDER => $minutes && $user->hasPermission(Permission::OrdersCancel)
                ? "Pedido sem aceite depois de {$minutes} min"
                : null,
            self::BAD_REVIEW => $user->hasPermission(Permission::OrdersCancel) ? 'Avaliação ruim (1 ou 2 estrelas)' : null,
        ]);
    }

    public static function wants(User $user, string $type): bool
    {
        return (bool) ($user->alert_preferences[$type] ?? ! in_array($type, self::OFF_BY_DEFAULT, true));
    }

    public static function waitingMinutes(): int
    {
        return max(0, (int) Setting::read(self::WAITING_MINUTES_SETTING, self::WAITING_MINUTES_DEFAULT));
    }

    /** Pedido do cardápio online: avisa quem atende e agenda a cobrança se ninguém aceitar. */
    public function orderPlaced(Order $order): void
    {
        if ($order->via_qr) {
            $this->tableOrder($order);
        }

        if ($order->source === OrderSource::Table && $order->status === OrderStatus::Received) {
            $this->tableOrderToPanel($order);
        }

        if ($order->source !== OrderSource::Online || $order->status !== OrderStatus::Received) {
            return;
        }

        $later = $order->isForLater();

        $this->send($this->panelUsers(Permission::OrdersManage, self::NEW_ORDER), [
            'title' => ($later ? 'Pedido agendado' : 'Pedido novo')." · #{$order->number} · {$order->total_cents->format()}",
            'body' => ($order->scheduled_for ? 'Para '.OrderSchedule::dateLabel($order->scheduled_for).' · ' : '').$this->orderSummary($order),
            'url' => "/pedidos/{$order->id}",
            'tag' => "pedido-{$order->id}",
            'sticky' => true,
        ]);

        // O agendado cobra o aceite quando chega a hora de preparar.
        if (! $later) {
            $this->watchAcceptance($order);
        }
    }

    /** Chegou a hora de preparar um pedido agendado: avisa como se tivesse entrado agora. */
    public function scheduledDue(Order $order): void
    {
        $this->send($this->panelUsers(Permission::OrdersManage, self::NEW_ORDER), [
            'title' => "Hora de preparar · #{$order->number} · {$order->total_cents->format()}",
            'body' => 'Agendado para '.OrderSchedule::dateLabel($order->scheduled_for).' · '.$this->orderSummary($order),
            'url' => "/pedidos/{$order->id}",
            'tag' => "pedido-{$order->id}",
            'sticky' => true,
        ]);

        $this->watchAcceptance($order);
    }

    private function watchAcceptance(Order $order): void
    {
        if ($minutes = self::waitingMinutes()) {
            WarnWaitingOrder::dispatch($order->id)->delay(now()->addMinutes($minutes));
        }
    }

    /** Ninguém aceitou o pedido online: a gerência fica sabendo (substitui o aviso de pedido novo). */
    public function orderWaiting(Order $order): void
    {
        if (! self::isLate($order)) {
            return;
        }

        $minutes = (int) abs($order->waitingSince()->diffInMinutes(now()));

        $this->send($this->panelUsers(Permission::OrdersCancel, self::WAITING_ORDER), [
            'title' => "Pedido #{$order->number} esperando há {$minutes} min",
            'body' => 'Ninguém aceitou ainda · '.$this->orderSummary($order),
            'url' => "/pedidos/{$order->id}",
            'tag' => "pedido-{$order->id}",
            'sticky' => true,
        ]);
    }

    /** Confere o tempo na hora: a fila pode rodar antes (ou o prazo ter mudado nas configurações). */
    public static function isLate(Order $order): bool
    {
        $limit = self::waitingMinutes();

        return $limit > 0
            && $order->source === OrderSource::Online
            && $order->status === OrderStatus::Received
            && ! $order->isForLater()
            && (int) abs($order->waitingSince()->diffInMinutes(now())) >= $limit;
    }

    /** O cliente desistiu antes do aceite: troca o aviso de "pedido novo" que ficou no celular da equipe. */
    public function cancelledByCustomer(Order $order): void
    {
        if (! $order->cancelledByCustomer()) {
            return;
        }

        $this->send($this->panelUsers(Permission::OrdersManage, self::NEW_ORDER), [
            'title' => "O cliente cancelou o pedido #{$order->number}",
            'body' => 'Não precisa preparar · '.$this->orderSummary($order),
            'url' => "/pedidos/{$order->id}",
            'tag' => "pedido-{$order->id}",
        ]);
    }

    /** Cliente deu 1 ou 2 estrelas: a gerência fica sabendo na hora, para resolver enquanto dá tempo. */
    public function badReview(OrderReview $review): void
    {
        if ($review->rating > self::BAD_REVIEW_MAX) {
            return;
        }

        $order = $review->order;

        $this->send($this->panelUsers(Permission::OrdersCancel, self::BAD_REVIEW), [
            'title' => "Avaliação ruim · #{$order->number} · {$review->stars()}",
            'body' => Str::limit(collect([$order->customer_name, implode(', ', $review->tagLabels()), $review->comment ? "“{$review->comment}”" : null])->filter()->implode(' · '), 160),
            'url' => "/pedidos/{$order->id}",
            'tag' => "avaliacao-{$review->id}",
        ]);
    }

    public function orderReady(Order $order): void
    {
        if ($order->status !== OrderStatus::Ready) {
            return;
        }

        if ($order->fulfillment === Fulfillment::Delivery) {
            $this->send($this->fieldUsersWith(Permission::DeliveriesOperate), [
                'title' => "Entrega pronta · #{$order->number}",
                'body' => $this->deliverySummary($order),
                'url' => '/entregas',
                'tag' => "entrega-{$order->id}",
            ]);
        }

        if ($order->fulfillment === Fulfillment::Table && $order->command_id) {
            $place = Command::with('diningTable')->find($order->command_id)?->displayName() ?? 'Mesa';

            $this->send($this->fieldUsersWith(Permission::TablesManage), [
                'title' => "{$place} · pedido pronto",
                'body' => Str::limit($order->items()->get()->map(fn ($item) => "{$item->quantity}× {$item->name}")->implode(', '), 120),
                'url' => '/mesas/prontos',
                'tag' => "mesa-pedido-{$order->id}",
            ]);
        }
    }

    /** Cliente pediu pelo QR code da mesa: o garçom fica sabendo (a cozinha já vê no painel e na impressão). */
    public function tableOrder(Order $order): void
    {
        $place = Command::with('diningTable')->find($order->command_id)?->displayName() ?? 'Mesa';

        $this->send($this->fieldUsersWith(Permission::TablesManage), [
            'title' => "{$place} pediu pelo celular",
            'body' => Str::limit($order->items()->get()->map(fn ($item) => "{$item->quantity}× {$item->name}")->implode(', '), 120),
            'url' => $order->command_id ? "/comandas/{$order->command_id}" : '/mesas',
            'tag' => "mesa-qr-{$order->id}",
        ]);
    }

    /** Pedido lançado na mesa (pelo garçom ou pelo cliente): para quem do painel ligou esse aviso. */
    private function tableOrderToPanel(Order $order): void
    {
        $this->send($this->panelUsers(Permission::OrdersManage, self::TABLE_ORDER, except: $order->created_by), [
            'title' => "{$order->customer_name} · pedido #{$order->number}",
            'body' => Str::limit($order->items()->get()->map(fn ($item) => "{$item->quantity}× {$item->name}")->implode(', '), 120),
            'url' => "/pedidos/{$order->id}",
            'tag' => "pedido-{$order->id}",
        ]);
    }

    /** Pediram a conta: quem recebe no caixa fica sabendo, menos quem pediu. */
    public function billRequested(Command $command, ?User $actor): void
    {
        $total = app(ManageCommand::class)->totals($command)['total'];

        $this->send($this->panelUsers(Permission::CashOperate, self::BILL, except: $actor?->id), [
            'title' => "{$command->displayName()} pediu a conta · {$total->format()}",
            'body' => $actor ? "Pedida por {$actor->name}." : 'Pelo celular do cliente.',
            'url' => "/comandas/{$command->id}",
            'tag' => "conta-{$command->id}",
            'sticky' => true,
        ]);
    }

    /** "Mesa 5 · Chamando o garçom" / "Mesa 5 · Pediu a conta". */
    public function tableCall(DiningTable $table, string $label): void
    {
        $this->send($this->fieldUsersWith(Permission::TablesManage), [
            'title' => "{$table->label()} · {$label}",
            'body' => 'Pelo celular, agora.',
            'url' => '/mesas',
            'tag' => "mesa-chamado-{$table->id}",
            'sticky' => true,
        ]);
    }

    public function courierAssigned(Order $order, User $courier): void
    {
        $this->send([$courier->id], [
            'title' => "Entrega para você · #{$order->number}",
            'body' => $this->deliverySummary($order),
            'url' => '/entregas',
            'tag' => "entrega-{$order->id}",
        ]);
    }

    public function test(User $user): void
    {
        $this->send([$user->id], [
            'title' => 'Notificações ativadas',
            'body' => $user->usesFieldMode()
                ? 'É assim que você vai saber na hora quando um pedido ficar pronto.'
                : 'É assim que você vai saber na hora quando chegar um pedido novo.',
            'url' => '/',
            'tag' => 'teste',
        ]);
    }

    /** "Entrega · Centro · Rita Moura · 3 itens" */
    private function orderSummary(Order $order): string
    {
        $items = (int) $order->items()->sum('quantity');

        return collect([
            $order->fulfillment->label(),
            $order->fulfillment === Fulfillment::Delivery ? $order->address_district : null,
            $order->customer_name,
            $items === 1 ? '1 item' : "{$items} itens",
        ])->filter()->implode(' · ');
    }

    /** "Jardim América · Ana Souza · cobrar R$ 54,00 (Dinheiro)" */
    private function deliverySummary(Order $order): string
    {
        $payment = $order->payments()->with('method')->where('status', PaymentStatus::Pending)->first();
        $charge = $payment
            ? 'cobrar '.$payment->amount_cents->format().($payment->method ? " ({$payment->method->name})" : '')
            : 'pago';

        return collect([$order->address_district, $order->customer_name, $charge])->filter()->implode(' · ');
    }

    /** @return list<int> usuários do modo app com a permissão */
    private function fieldUsersWith(Permission $permission): array
    {
        return $this->subscribedUsers(fn (User $user) => $user->usesFieldMode() && $user->hasPermission($permission));
    }

    /** @return list<int> usuários do painel completo com a permissão e com o aviso ligado */
    private function panelUsers(Permission $permission, string $type, ?int $except = null): array
    {
        return $this->subscribedUsers(fn (User $user) => ! $user->usesFieldMode()
            && $user->id !== $except
            && $user->hasPermission($permission)
            && self::wants($user, $type));
    }

    /** @return list<int> usuários ativos, com pelo menos um aparelho inscrito, que passam no filtro */
    private function subscribedUsers(callable $filter): array
    {
        return User::with('roles')
            ->where('is_active', true)
            ->whereIn('id', PushSubscription::query()->select('user_id'))
            ->get()
            ->filter($filter)
            ->pluck('id')
            ->values()
            ->all();
    }

    /** @param  list<int>  $userIds */
    private function send(array $userIds, array $payload): void
    {
        if ($userIds) {
            SendPush::dispatch($userIds, $payload);
        }
    }
}
