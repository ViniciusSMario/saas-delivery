<?php

namespace App\Modules\Orders\Models;

use App\Modules\Access\Models\User;
use App\Support\Casts\MoneyCast;
use App\Tenancy\TenantModel;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Uma alteração nos itens de um pedido que já tinha entrado. */
class OrderEdit extends TenantModel
{
    public const UPDATED_AT = null;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'items' => 'array',
            'total_before_cents' => MoneyCast::class,
            'total_after_cents' => MoneyCast::class,
        ];
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * O que mudou, uma linha por item.
     *
     * @return list<array{added: bool, text: string, details: string|null}>
     */
    public function lines(): array
    {
        return array_map(fn (array $change) => [
            'added' => $change['quantity'] > 0,
            'text' => abs($change['quantity']).'× '.$change['name'],
            'details' => $change['details'] ?? null,
        ], $this->items);
    }

    /** "+ 1× Coca-Cola, − 1× Calabresa" */
    public function summary(): string
    {
        return implode(', ', array_map(fn (array $line) => ($line['added'] ? '+ ' : '− ').$line['text'], $this->lines()));
    }
}
