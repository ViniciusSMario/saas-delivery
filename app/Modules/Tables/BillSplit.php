<?php

namespace App\Modules\Tables;

use App\Modules\Orders\Models\OrderItem;
use App\Support\Money;
use Illuminate\Support\Collection;

/**
 * Divisão da conta da mesa: por igual ou pelo que cada um consumiu. Fica guardada na comanda,
 * para o garçom dividir na mesa e o caixa receber com os valores prontos.
 */
final readonly class BillSplit
{
    public const MIN = 2;

    public const MAX = 20;

    /**
     * @param  array<int, string>  $names  pessoa (1, 2, 3…) => nome, se alguém escreveu
     * @param  array<string, array<int, int>>  $picks  item => [pessoa => unidades que consumiu]
     * @param  array<int, int>  $paid  pessoa => recebimento que ela já pagou (cash_movements.id)
     */
    private function __construct(public int $people, public array $names = [], public array $picks = [], public array $paid = [])
    {
    }

    public static function between(int $people): self
    {
        return new self(max(self::MIN, min(self::MAX, $people)));
    }

    public static function fromArray(?array $data): ?self
    {
        return $data ? (new self((int) $data['people'], $data['names'] ?? [], $data['picks'] ?? [], $data['paid'] ?? [])) : null;
    }

    public function toArray(): array
    {
        return ['people' => $this->people, 'names' => $this->names, 'picks' => $this->picks, 'paid' => $this->paid];
    }

    /** Muda o número de pessoas; quem sai da conta leva junto o que estava marcado para ela. Quem já pagou fica. */
    public function withPeople(int $people): self
    {
        $people = max(self::MIN, min(self::MAX, $people), ...array_keys($this->paid));
        $stays = fn (int $person) => $person <= $people;

        return new self(
            $people,
            array_filter($this->names, $stays, ARRAY_FILTER_USE_KEY),
            array_filter(array_map(fn (array $marks) => array_filter($marks, $stays, ARRAY_FILTER_USE_KEY), $this->picks)),
            $this->paid,
        );
    }

    public function withName(int $person, string $name): self
    {
        $name = mb_substr(trim($name), 0, 30);
        $names = $this->names;
        unset($names[$person]);

        return $this->has($person) ? new self($this->people, $name === '' ? $names : $names + [$person => $name], $this->picks, $this->paid) : $this;
    }

    /** Um toque marca a pessoa no item; outros toques somam unidades e, depois da última, desmarcam. */
    public function toggle(string $item, int $person, int $quantity): self
    {
        if (! $this->has($person)) {
            return $this;
        }

        $marks = $this->picks[$item] ?? [];
        $next = ($marks[$person] ?? 0) + 1;
        unset($marks[$person]);

        if ($next <= $quantity) {
            $marks[$person] = $next;
        }

        return new self($this->people, $this->names, array_filter([...$this->picks, $item => $marks]), $this->paid);
    }

    public function withoutPicks(): self
    {
        return new self($this->people, $this->names, paid: $this->paid);
    }

    /** A pessoa pagou a parte dela: o que falta divide entre os outros. */
    public function withPaid(int $person, int $receiptId): self
    {
        return $this->has($person) ? new self($this->people, $this->names, $this->picks, $this->paid + [$person => $receiptId]) : $this;
    }

    public function withoutPaid(int $receiptId): self
    {
        return new self($this->people, $this->names, $this->picks, array_filter($this->paid, fn (int $id) => $id !== $receiptId));
    }

    public function hasPaid(int $person): bool
    {
        return isset($this->paid[$person]);
    }

    public function marks(string $item, int $person): int
    {
        return (int) ($this->picks[$item][$person] ?? 0);
    }

    public function label(int $person): string
    {
        return $this->names[$person] ?? "Pessoa {$person}";
    }

    /**
     * Quanto cada um paga. Item sem ninguém marcado divide entre todos; taxa de serviço e desconto
     * acompanham o consumo. Quem já pagou fica de fora. A soma dá sempre o que falta, sem sobrar centavo.
     *
     * @param  Collection<string, array{total: Money}>  $items  de self::items()
     * @param  Money  $due  total da conta menos o que já foi recebido
     * @return array<int, Money> pessoa => valor; vazio se todos já pagaram
     */
    public function shares(Collection $items, Money $due): array
    {
        $everyone = range(1, $this->people);
        // Pesos em frações de centavo: arredondar item por item pesaria sempre para os mesmos.
        $weights = array_fill_keys($everyone, 0);

        foreach ($items as $key => $item) {
            $marks = $this->picks[$key] ?? [] ?: array_fill_keys($everyone, 1);

            foreach ($marks as $person => $units) {
                $weights[$person] += intdiv($item['total']->cents * 10_000 * $units, array_sum($marks));
            }
        }

        $weights = array_diff_key($weights, $this->paid);

        return $weights ? $due->split($weights) : [];
    }

    /**
     * O mesmo item pedido em rodadas diferentes conta como uma linha só.
     *
     * @param  Collection<int, OrderItem>  $items
     * @return Collection<string, array{item: OrderItem, quantity: int, total: Money}>
     */
    public static function items(Collection $items): Collection
    {
        return $items->toBase()
            ->groupBy(fn (OrderItem $item) => substr(md5(json_encode([
                $item->name, $item->description, $item->addons->pluck('name'), $item->unit_price_cents->cents, $item->addons_cents->cents,
            ])), 0, 12))
            ->map(fn (Collection $group) => [
                'item' => $group->first(),
                'quantity' => (int) $group->sum('quantity'),
                'total' => Money::cents($group->sum(fn (OrderItem $item) => $item->total_cents->cents)),
            ]);
    }

    private function has(int $person): bool
    {
        return $person >= 1 && $person <= $this->people;
    }
}
