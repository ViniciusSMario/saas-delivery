<?php

namespace App\Platform\Models;

use App\Modules\Access\Models\User;
use App\Tenancy\Models\Tenant;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\DB;

/**
 * Aviso da equipe no painel dos estabelecimentos (manutenção, novidades). Público: todos ou
 * só quem cuida da conta (permissão billing.manage); opcionalmente só alguns planos.
 */
class Announcement extends Model
{
    public const TONES = [
        'info' => 'Informação',
        'success' => 'Novidade',
        'warning' => 'Atenção (manutenção, instabilidade)',
    ];

    public const AUDIENCES = [
        'all' => 'Toda a equipe dos estabelecimentos',
        'owners' => 'Só quem cuida da conta (dono)',
    ];

    protected $connection = 'central';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'plan_ids' => 'array',
            'starts_at' => 'datetime',
            'ends_at' => 'datetime',
            'dismissible' => 'boolean',
        ];
    }

    public function dismissals(): HasMany
    {
        return $this->hasMany(AnnouncementDismissal::class);
    }

    public function scopeLive(Builder $query): void
    {
        $query->where(fn ($q) => $q->whereNull('starts_at')->orWhere('starts_at', '<=', now()))
            ->where(fn ($q) => $q->whereNull('ends_at')->orWhere('ends_at', '>', now()));
    }

    /** scheduled | live | ended */
    public function state(): string
    {
        return match (true) {
            $this->ends_at !== null && $this->ends_at->lte(now()) => 'ended',
            $this->starts_at !== null && $this->starts_at->gt(now()) => 'scheduled',
            default => 'live',
        };
    }

    public function appliesTo(Tenant $tenant, User $user): bool
    {
        if ($this->plan_ids && ! in_array($tenant->plan_id, array_map('intval', $this->plan_ids), true)) {
            return false;
        }

        return $this->audience !== 'owners' || $user->can('billing.manage');
    }

    /**
     * Avisos no ar para esta pessoa, sem os que ela já fechou.
     *
     * @return Collection<int, self>
     */
    public static function for(Tenant $tenant, User $user): Collection
    {
        // Tabela pequena no banco central (o cache é separado por estabelecimento e não
        // seria limpo quando a equipe muda um aviso).
        $live = self::query()->live()->latest()->get();
        $mine = $live->filter(fn (self $a) => $a->appliesTo($tenant, $user));

        if ($mine->isEmpty()) {
            return new Collection;
        }

        $dismissed = DB::connection('central')->table('announcement_dismissals')
            ->where('tenant_id', $tenant->id)->where('user_id', $user->id)
            ->whereIn('announcement_id', $mine->pluck('id'))->pluck('announcement_id')->all();

        return $mine->reject(fn (self $a) => $a->dismissible && in_array($a->id, $dismissed))->values();
    }
}
