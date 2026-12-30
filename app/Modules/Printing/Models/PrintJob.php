<?php

namespace App\Modules\Printing\Models;

use App\Modules\Orders\Models\Order;
use App\Tenancy\TenantModel;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * Um cupom na fila de uma impressora. lines: [{text, style: normal|bold|big, align: left|center}].
 *
 * @property string $status pending | printing | printed | failed
 */
class PrintJob extends TenantModel
{
    /** Cupom "pegado" por uma estação que sumiu (aba fechada) volta para a fila depois disso. */
    public const CLAIM_TIMEOUT_SECONDS = 120;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'lines' => 'array',
            'attempts' => 'integer',
            'claimed_at' => 'datetime',
            'printed_at' => 'datetime',
        ];
    }

    public function station(): BelongsTo
    {
        return $this->belongsTo(PrintStation::class, 'print_station_id');
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    /** Cupom na fila há mais tempo que isto: a estação está fechada ou travada. */
    public const STUCK_MINUTES = 2;

    /** Passado isto, o papel não ajuda mais ninguém: para de avisar. */
    public const STUCK_HOURS = 3;

    /**
     * Impressoras com cupom de pedido parado, para o aviso do painel. A que nunca imprime (a casa
     * cadastrou e não usa) fica de fora: só conta a que imprimiu nos últimos dias.
     *
     * @return Collection<int, array{station: PrintStation, count: int, since: Carbon}>
     */
    public static function stuck(): Collection
    {
        return self::query()
            ->whereNotNull('order_id')
            ->whereIn('status', ['pending', 'printing', 'failed'])
            ->whereBetween('created_at', [now()->subHours(self::STUCK_HOURS), now()->subMinutes(self::STUCK_MINUTES)])
            ->whereHas('station', fn (Builder $q) => $q->where('is_active', true)
                ->whereHas('jobs', fn (Builder $q) => $q->where('status', 'printed')->where('printed_at', '>=', now()->subDays(7))))
            ->with('station')
            ->oldest('id')
            ->get(['id', 'print_station_id', 'status', 'claimed_at', 'created_at'])
            // Pegado agora pela estação: está saindo.
            ->reject(fn (self $job) => $job->status === 'printing' && $job->claimed_at?->gt(now()->subSeconds(self::CLAIM_TIMEOUT_SECONDS)))
            ->groupBy('print_station_id')
            ->map(fn ($jobs) => ['station' => $jobs[0]->station, 'count' => $jobs->count(), 'since' => $jobs[0]->created_at])
            ->values();
    }

    /** Na fila: pendente, ou "pegado" há tempo demais sem confirmação. */
    public function scopeWaiting(Builder $query): void
    {
        $query->where(fn ($q) => $q->where('status', 'pending')
            ->orWhere(fn ($q) => $q->where('status', 'printing')->where('claimed_at', '<', now()->subSeconds(self::CLAIM_TIMEOUT_SECONDS))));
    }
}
