<?php

namespace App\Modules\Menu;

use App\Modules\Menu\Models\Product;
use Illuminate\Support\Collection;

/**
 * Próximo código livre para o PDV, seguindo a numeração que o restaurante já usa:
 * categoria com 101 a 104 continua no 105; categoria nova, quando as outras usam centenas
 * (101, 201, 301), abre a próxima (401); numeração corrida (1, 2, 3) só continua.
 */
class NextProductCode
{
    private const FIRST = 101;

    /** @var Collection<int, object{category_id: int|null, code: string, number: int}> */
    private Collection $codes;

    public function __construct()
    {
        $this->codes = self::numbered();
    }

    public static function for(?int $categoryId): string
    {
        return (new self)->next($categoryId);
    }

    /** Reserva o código, para numerar vários produtos de uma vez sem gravar um a um. */
    public function take(int $categoryId): string
    {
        $code = $this->next($categoryId);
        $this->codes->push((object) ['category_id' => $categoryId, 'code' => $code, 'number' => (int) $code]);

        return $code;
    }

    private function next(?int $categoryId): string
    {
        $codes = $this->codes;
        $own = $codes->where('category_id', $categoryId);
        $last = (int) ($own->isNotEmpty() ? $own : $codes)->max('number');

        $next = match (true) {
            $codes->isEmpty() => self::FIRST,
            $own->isEmpty() && $codes->min('number') >= 100 => intdiv($last, 100) * 100 + 101,
            default => $last + 1,
        };

        $used = $codes->pluck('number')->flip();
        while ($used->has($next)) {
            $next++;
        }

        // "007" continua em "008".
        $model = (string) ($own->isNotEmpty() ? $own : $codes)->firstWhere('number', $last)?->code;

        return str_starts_with($model, '0') ? str_pad((string) $next, strlen($model), '0', STR_PAD_LEFT) : (string) $next;
    }

    public static function isTaken(string $code): bool
    {
        return Product::query()->whereRaw('lower(code) = lower(?)', [$code])->exists();
    }

    /**
     * Só os códigos curtos e numéricos: código de barras e "PZ-01" não dizem qual é o próximo.
     * Os produtos excluídos contam, para quem decorou o número não vender outra coisa por ele.
     *
     * @return Collection<int, object{category_id: int, code: string, number: int}>
     */
    private static function numbered(): Collection
    {
        return Product::withTrashed()->whereRaw("code ~ '^[0-9]{1,6}$'")->toBase()->get(['category_id', 'code'])
            ->each(fn (object $row) => $row->number = (int) $row->code);
    }
}
