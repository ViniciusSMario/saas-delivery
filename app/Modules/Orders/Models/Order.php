<?php

namespace App\Modules\Orders\Models;

use App\Modules\Access\Models\User;
use App\Modules\Customers\Models\Customer;
use App\Modules\Orders\Enums\Fulfillment;
use App\Modules\Orders\Enums\OrderSource;
use App\Modules\Orders\Enums\OrderStatus;
use App\Modules\Orders\Enums\PaymentStatus;
use App\Modules\Orders\OrderSchedule;
use App\Modules\Push\Models\OrderPushSubscription;
use App\Support\Casts\MoneyCast;
use App\Support\Money;
use App\Tenancy\TenantModel;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Carbon;

class Order extends TenantModel
{
    /** Por quantos dias um pedido concluído ainda pode ser corrigido (cancelar, trocar a forma de pagamento). */
    public const CORRECTION_DAYS = 7;

    /** Motivo gravado quando o próprio cliente desiste, antes de o restaurante aceitar. */
    public const CANCELLED_BY_CUSTOMER = 'Cancelado pelo cliente';

    protected $guarded = ['id', 'number'];

    protected function casts(): array
    {
        return [
            'number' => 'integer',
            'source' => OrderSource::class,
            'fulfillment' => Fulfillment::class,
            'status' => OrderStatus::class,
            'subtotal_cents' => MoneyCast::class,
            'discount_cents' => MoneyCast::class,
            'delivery_fee_cents' => MoneyCast::class,
            'total_cents' => MoneyCast::class,
            'cancelled_at' => 'datetime',
            'completed_at' => 'datetime',
            'courier_settled_at' => 'datetime',
            'dispatched_at' => 'datetime',
            'runner_claimed_at' => 'datetime',
            'via_qr' => 'boolean',
            'scheduled_for' => 'datetime',
            'prepare_at' => 'datetime',
            'schedule_confirmed_at' => 'datetime',
            'schedule_released_at' => 'datetime',
        ];
    }

    /** Garçom que vai levar o pedido de mesa pronto até a mesa. */
    public function runner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'runner_id');
    }

    /** Quem levou o pedido ao último status (ex.: quem entregou ou serviu). */
    public function lastActorName(): ?string
    {
        $userId = $this->history()->reorder('id', 'desc')->value('user_id');

        return $userId ? User::find($userId)?->name : null;
    }

    public function items(): HasMany
    {
        return $this->hasMany(OrderItem::class)->orderBy('id');
    }

    public function history(): HasMany
    {
        return $this->hasMany(OrderStatusHistory::class)->orderBy('id');
    }

    public function review(): HasOne
    {
        return $this->hasOne(OrderReview::class);
    }

    /** O cliente ainda pode avaliar: concluído há no máximo 7 dias e sem avaliação. */
    public function canBeReviewed(): bool
    {
        return $this->status === OrderStatus::Completed
            && $this->completed_at?->greaterThan(now()->subDays(OrderReview::WINDOW_DAYS))
            && ! $this->review()->exists();
    }

    public function payments(): HasMany
    {
        return $this->hasMany(OrderPayment::class)->orderBy('id');
    }

    public function edits(): HasMany
    {
        return $this->hasMany(OrderEdit::class)->orderBy('id');
    }

    /** Última alteração nos itens depois que o pedido entrou. */
    public function lastEdit(): HasOne
    {
        return $this->hasOne(OrderEdit::class)->latestOfMany();
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class)->withTrashed();
    }

    public function createdBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /** Celulares do cliente inscritos para acompanhar este pedido (apagados quando ele termina). */
    public function pushSubscriptions(): HasMany
    {
        return $this->hasMany(OrderPushSubscription::class);
    }

    /**
     * O celular do cliente recebe os avisos deste pedido? null quando não se aplica: pedido
     * terminado, de mesa ou de balcão, ou sem telefone para ligar.
     */
    public function customerGetsPush(): ?bool
    {
        if ($this->status->isFinal() || ! $this->customer_phone || ! in_array($this->fulfillment, [Fulfillment::Delivery, Fulfillment::Pickup], true)) {
            return null;
        }

        return (bool) ($this->push_subscriptions_exists ?? $this->pushSubscriptions()->exists());
    }

    /** Entregador que saiu com o pedido. */
    public function courier(): BelongsTo
    {
        return $this->belongsTo(User::class, 'courier_id');
    }

    /** Em andamento agora: o agendado só entra quando chega a hora de preparar. */
    public function scopeOpen(Builder $query): void
    {
        $query->whereIn('status', array_map(fn (OrderStatus $s) => $s->value, OrderStatus::active()))->due();
    }

    /** Agendado que ainda não foi para a cozinha. */
    public function scopeForLater(Builder $query): void
    {
        $query->where('status', OrderStatus::Received->value)->whereNotNull('scheduled_for')->whereNull('schedule_released_at');
    }

    /** O contrário: pedido comum, ou agendado que já foi para a cozinha (ou foi cancelado). */
    public function scopeDue(Builder $query): void
    {
        $query->where(fn (Builder $q) => $q->whereNull('scheduled_for')->orWhereNotNull('schedule_released_at')->orWhere('status', '!=', OrderStatus::Received->value));
    }

    public function isForLater(): bool
    {
        return $this->status === OrderStatus::Received && $this->scheduled_for !== null && $this->schedule_released_at === null;
    }

    /** Desde quando a equipe precisa cuidar deste pedido. */
    public function waitingSince(): Carbon
    {
        return $this->schedule_released_at ?? $this->created_at;
    }

    /** Situação para o cliente, com o horário marcado quando ainda falta chegar a hora. */
    public function customerLabel(): string
    {
        return $this->isForLater()
            ? 'Agendado para '.OrderSchedule::dateLabel($this->scheduled_for)
            : $this->status->customerLabel($this->fulfillment);
    }

    /** O que a página do cliente acompanha: muda também quando a equipe confirma o horário. */
    public function trackingStatus(): string
    {
        return match (true) {
            ! $this->isForLater() => $this->status->value,
            $this->schedule_confirmed_at !== null => 'schedule_confirmed',
            default => 'scheduled',
        };
    }

    /** Concluído há pouco e com pagamento próprio (o de mesa é pago na conta da comanda, já fechada). */
    public function completedCanBeCorrected(): bool
    {
        return $this->status === OrderStatus::Completed
            && $this->command_id === null
            && (bool) $this->completed_at?->greaterThan(now()->subDays(self::CORRECTION_DAYS));
    }

    /** O que impede o cliente de cancelar sozinho, na página do pedido; null quando ele pode. */
    public function customerCancelProblem(): ?string
    {
        return match (true) {
            $this->status === OrderStatus::Cancelled => 'Este pedido já foi cancelado.',
            $this->source !== OrderSource::Online => 'Para cancelar, fale com o restaurante.',
            $this->status !== OrderStatus::Received => 'O restaurante já aceitou este pedido. Para cancelar, fale com ele.',
            $this->payments()->where('status', PaymentStatus::Paid)->exists() => 'O pagamento já foi confirmado. Para cancelar e receber de volta, fale com o restaurante.',
            default => null,
        };
    }

    public function cancelledByCustomer(): bool
    {
        return $this->status === OrderStatus::Cancelled && $this->cancel_reason === self::CANCELLED_BY_CUSTOMER;
    }

    public function isPaid(): bool
    {
        return $this->payments->isNotEmpty() && $this->payments->every(fn (OrderPayment $p) => $p->status === PaymentStatus::Paid);
    }

    public function amountPaid(): Money
    {
        return $this->sumPayments(PaymentStatus::Paid);
    }

    /** Falta receber: o total ou, em pedido alterado depois de pago, só a diferença. */
    public function amountDue(): Money
    {
        return $this->sumPayments(PaymentStatus::Pending);
    }

    /** Parte já paga e parte a receber (pedido alterado depois do pagamento). */
    public function isPartlyPaid(): bool
    {
        return ! $this->amountPaid()->isZero() && ! $this->amountDue()->isZero();
    }

    private function sumPayments(PaymentStatus $status): Money
    {
        return $this->payments->where('status', $status)->reduce(fn (Money $sum, OrderPayment $p) => $sum->add($p->amount_cents), Money::zero());
    }

    /** Pagamento que falta receber; null se está tudo pago. */
    public function duePayment(): ?OrderPayment
    {
        return $this->payments->firstWhere('status', PaymentStatus::Pending);
    }

    /** Pix que ainda falta confirmar; null se não há, se o pedido terminou ou se é de mesa (paga na comanda). */
    public function pendingPix(): ?OrderPayment
    {
        return $this->pixPayment(PaymentStatus::Pending);
    }

    /** Pix já confirmado, com o pedido em andamento. */
    public function confirmedPix(): ?OrderPayment
    {
        return $this->pixPayment(PaymentStatus::Paid);
    }

    private function pixPayment(PaymentStatus $status): ?OrderPayment
    {
        if ($this->status->isFinal() || $this->command_id !== null) {
            return null;
        }

        return $this->payments->first(fn (OrderPayment $p) => $p->status === $status
            && $p->method->code === PaymentMethod::PIX && ! $p->amount_cents->isZero());
    }

    public function address(): string
    {
        $line = collect([$this->address_street, $this->address_number])->filter()->implode(', ');

        $city = collect([$this->address_city, $this->address_state])->filter()->implode('/');

        return collect([$line, $this->address_complement, $this->address_district, $city])->filter()->implode(' · ');
    }
}
