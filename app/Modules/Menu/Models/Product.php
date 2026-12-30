<?php

namespace App\Modules\Menu\Models;

use App\Modules\Fiscal\Models\FiscalProfile;
use App\Modules\Menu\Concerns\HasMenuHours;
use App\Modules\Menu\PromoPrice;
use App\Support\Casts\MoneyCast;
use App\Support\Money;
use App\Tenancy\TenantModel;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Collection;

/**
 * @property Money $price
 */
class Product extends TenantModel
{
    use HasMenuHours {
        offHours as private ownOffHours;
    }
    use SoftDeletes;

    protected $fillable = [
        'category_id', 'code', 'name', 'description', 'price_cents', 'promo',
        'is_active', 'is_available', 'is_featured', 'position',
    ];

    protected $attributes = ['is_active' => true, 'is_available' => true, 'is_featured' => false, 'position' => 0];

    protected function casts(): array
    {
        return [
            'price_cents' => MoneyCast::class,
            'promo' => 'array',
            'is_active' => 'boolean',
            'is_available' => 'boolean',
            'is_featured' => 'boolean',
            'position' => 'integer',
        ];
    }

    public function getPriceAttribute(): Money
    {
        return $this->price_cents;
    }

    public function promoPrice(): ?PromoPrice
    {
        return PromoPrice::fromArray($this->promo);
    }

    /**
     * Preço cobrado agora, com a promoção se ela estiver valendo.
     *
     * @param  ?Money  $regular  preço normal do tamanho; sem ele, o do produto
     */
    public function priceNow(?Money $regular = null, ?CarbonImmutable $moment = null): Money
    {
        $regular ??= $this->price_cents;
        $promo = $this->promoPrice();

        return $promo?->isOn($moment) ? $promo->apply($regular) : $regular;
    }

    /** Está em promoção agora? Devolve o desconto em % (arredondado, no mínimo 1). */
    public function promoPercentNow(?CarbonImmutable $moment = null): ?int
    {
        $price = $this->priceNow(moment: $moment);

        return $this->price_cents->greaterThan($price) ? max(1, (int) round(100 - $price->cents * 100 / $this->price_cents->cents)) : null;
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(Category::class);
    }

    /** Grupo fiscal próprio; sem um, vale o da categoria. */
    public function fiscalProfile(): BelongsTo
    {
        return $this->belongsTo(FiscalProfile::class);
    }

    public function effectiveFiscalProfile(): ?FiscalProfile
    {
        return $this->fiscalProfile ?? $this->category?->fiscalProfile;
    }

    /** Sem grupo fiscal próprio nem na categoria: não dá para emitir nota dele. */
    public function scopeWithoutFiscalProfile(Builder $query): void
    {
        $query->whereNull('fiscal_profile_id')
            ->whereHas('category', fn (Builder $q) => $q->whereNull('fiscal_profile_id'));
    }

    public function images(): HasMany
    {
        return $this->hasMany(ProductImage::class)->orderBy('position')->orderBy('id');
    }

    public function cover(): HasOne
    {
        return $this->hasOne(ProductImage::class)->ofMany(['position' => 'min', 'id' => 'min']);
    }

    public function addonGroups(): BelongsToMany
    {
        return $this->belongsToMany(AddonGroup::class, 'product_addon_groups')
            ->withPivot('position')
            ->orderByPivot('position');
    }

    /** Preço em cada tamanho da categoria. Vazio = preço único (price_cents). */
    public function sizes(): HasMany
    {
        return $this->hasMany(ProductSize::class);
    }

    public function isSized(): bool
    {
        return $this->sizes->isNotEmpty();
    }

    /** @return Collection<int, ProductSize> tamanhos à venda agora, na ordem da categoria */
    public function sizeOptions(): Collection
    {
        return $this->sizes->filter(fn (ProductSize $row) => $row->size->is_active)
            ->sortBy(fn (ProductSize $row) => [$row->size->position, $row->size->id])->values()->toBase();
    }

    /** Em quantos sabores este produto pode ser dividido no tamanho escolhido (1 = não divide). */
    public function maxFlavors(?CategorySize $size): int
    {
        return match (true) {
            $size !== null => $size->max_flavors,
            // Produto de preço único numa categoria com tamanhos (o calzone entre as pizzas).
            $this->category->sizes->contains('is_active', true) => 1,
            default => $this->category->max_flavors,
        };
    }

    /** Ativo, não esgotado e, se tem tamanhos, com algum à venda. */
    public function canBeSold(): bool
    {
        return $this->is_active && $this->is_available && (! $this->isSized() || $this->sizeOptions()->isNotEmpty());
    }

    /** Fora do horário da categoria ou do próprio produto? Devolve quando dá para pedir. */
    public function offHours(CarbonImmutable $moment): ?string
    {
        return $this->category?->offHours($moment) ?? $this->ownOffHours($moment);
    }

    /** O mesmo que canBeSold(), na consulta. */
    public function scopeOnSale(Builder $query): void
    {
        $query->where('is_active', true)->where('is_available', true)
            ->where(fn (Builder $q) => $q->whereDoesntHave('sizes')->orWhereHas('sizes.size', fn (Builder $size) => $size->where('is_active', true)));
    }

    /**
     * Preço e gasto da ficha técnica de cada tamanho; uma linha sem nome quando o preço é único.
     *
     * @return Collection<int, array{size: string|null, price: Money, stock_percent: int}>
     */
    public function priceRows(): Collection
    {
        return $this->isSized()
            ? $this->sizes->sortBy(fn (ProductSize $row) => [$row->size->position, $row->size->id])->values()->toBase()
                ->map(fn (ProductSize $row) => ['size' => $row->size->name, 'price' => $row->price_cents, 'stock_percent' => $row->size->stock_percent])
            : collect([['size' => null, 'price' => $this->price_cents, 'stock_percent' => 100]]);
    }

    /** "R$ 10,00" ou "A partir de R$ 29,90", quando o preço muda com o tamanho. */
    public function priceLabel(): string
    {
        return ($this->isSized() ? 'A partir de ' : '').$this->price_cents->format();
    }

    public function scopeActive(Builder $query): void
    {
        $query->where('is_active', true);
    }

    /** Busca do PDV/admin: código exato ou parte do nome (índice trigram). */
    public function scopeSearch(Builder $query, string $term): void
    {
        $term = trim($term);

        if ($term === '') {
            return;
        }

        $like = '%'.str_replace(['\\', '%', '_'], ['\\\\', '\%', '\_'], $term).'%';

        $query->where(fn (Builder $q) => $q
            ->where('name', 'ilike', $like)
            ->orWhereRaw('lower(code) = lower(?)', [$term]));
    }
}
