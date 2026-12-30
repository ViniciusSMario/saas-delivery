<?php

namespace App\Modules\Menu\Models;

use App\Modules\Menu\Concerns\HasMenuHours;
use App\Support\Casts\MoneyCast;
use App\Support\Money;
use App\Tenancy\TenantModel;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Combo extends TenantModel
{
    use HasMenuHours {
        offHours as private ownOffHours;
    }
    use SoftDeletes;

    protected $fillable = ['name', 'description', 'price_cents', 'image_path', 'is_active', 'position'];

    protected $attributes = ['is_active' => true, 'position' => 0];

    protected function casts(): array
    {
        return ['price_cents' => MoneyCast::class, 'is_active' => 'boolean', 'position' => 'integer'];
    }

    /** Relações que a composição, o preço avulso e a disponibilidade usam. */
    public const RELATIONS = ['items.product.sizes', 'items.product.category', 'items.size'];

    public function items(): HasMany
    {
        return $this->hasMany(ComboItem::class)->orderBy('id');
    }

    /** Soma dos produtos avulsos (para mostrar a economia). */
    public function regularPrice(): Money
    {
        return $this->items->reduce(
            fn (Money $total, ComboItem $item) => $total->add(($item->price() ?? Money::zero())->multiply($item->quantity)),
            Money::zero(),
        );
    }

    /** Ex.: "1× Pizza, 2× Refrigerante". O pedido guarda este texto no momento da venda. */
    public function composition(): string
    {
        return $this->items->map(fn (ComboItem $item) => "{$item->quantity}× {$item->label()}")->implode(', ');
    }

    /**
     * Os produtos do combo como estão agora, para o pedido guardar.
     *
     * @return list<array{product_id: int, name: string, quantity: int, unit_price_cents: Money, stock_percent: int}>
     */
    public function soldProducts(): array
    {
        return $this->items->map(fn (ComboItem $item) => [
            'product_id' => $item->product_id,
            'name' => $item->label(),
            'quantity' => $item->quantity,
            'unit_price_cents' => $item->price() ?? $item->product->price_cents,
            'stock_percent' => $item->size?->stock_percent ?? 100,
        ])->values()->all();
    }

    public function savings(): Money
    {
        $diff = $this->regularPrice()->subtract($this->price_cents);

        return $diff->cents > 0 ? $diff : Money::zero();
    }

    /** O combo segue o próprio horário e o dos produtos dele: o prato do almoço não sai à noite. */
    public function offHours(CarbonImmutable $moment): ?string
    {
        return $this->ownOffHours($moment)
            ?? $this->items->map(fn (ComboItem $item) => $item->product?->offHours($moment))->filter()->first();
    }

    /** Disponível só se todos os produtos do combo estão ativos e não esgotados. */
    public function isAvailable(): bool
    {
        return $this->items->every(fn (ComboItem $item) => $item->isAvailable());
    }
}
