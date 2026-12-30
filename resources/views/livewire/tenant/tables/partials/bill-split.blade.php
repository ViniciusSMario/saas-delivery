{{-- Divisão da conta: por igual ou pelo que cada um consumiu (App\Modules\Tables\BillSplit). --}}
@if (! $split)
    <button type="button" wire:click="startSplit" class="btn-secondary w-full print:hidden"><x-icon name="users" class="size-4" /> Dividir a conta</button>
@else
    <div class="space-y-3 rounded-xl border border-line p-3 print:hidden" wire:key="split">
        <div class="flex items-center justify-between gap-2">
            <p class="text-sm font-semibold">Dividir por</p>
            <div class="flex items-center gap-1">
                <button type="button" wire:click="splitBetween({{ $split->people - 1 }})" class="btn-icon btn-secondary" aria-label="Menos uma pessoa" @disabled($split->people <= \App\Modules\Tables\BillSplit::MIN)>−</button>
                <span class="min-w-8 text-center text-lg font-black tabular-nums" aria-live="polite">{{ $split->people }}</span>
                <button type="button" wire:click="splitBetween({{ $split->people + 1 }})" class="btn-icon btn-secondary" aria-label="Mais uma pessoa" @disabled($split->people >= \App\Modules\Tables\BillSplit::MAX)>+</button>
            </div>
        </div>

        <ul class="space-y-1.5">
            @foreach (array_keys($split->paid) as $person)
                <li wire:key="paid-{{ $person }}" class="flex items-center gap-2 text-sm text-success-ink">
                    <span class="flex size-7 shrink-0 items-center justify-center rounded-full bg-success-tint text-xs font-bold">{{ $person }}</span>
                    <span class="min-w-0 flex-1 truncate font-semibold">{{ $split->label($person) }}</span>
                    <span class="flex shrink-0 items-center gap-1 font-bold"><x-icon name="check" class="size-4" stroke="2.4" /> Pago</span>
                </li>
            @endforeach
            @foreach ($shares as $person => $share)
                <li wire:key="share-{{ $person }}" class="flex items-center gap-2 text-sm">
                    <span class="flex size-7 shrink-0 items-center justify-center rounded-full bg-surface text-xs font-bold">{{ $person }}</span>
                    <input type="text" value="{{ $split->names[$person] ?? '' }}" wire:change="nameShare({{ $person }}, $event.target.value)" maxlength="30" class="input min-w-0 flex-1 py-1" placeholder="Pessoa {{ $person }}" aria-label="Nome da pessoa {{ $person }}">
                    <span class="shrink-0 text-right font-bold tabular-nums">{{ $share->format() }}</span>
                </li>
            @endforeach
        </ul>

        <details class="border-t border-line pt-2" @if ($split->picks) open @endif wire:ignore.self>
            <summary class="cursor-pointer py-1 text-sm font-semibold">Separar pelo que cada um consumiu</summary>
            <p class="hint">Toque no número de quem consumiu o item. Se forem várias unidades, toque de novo para somar. Item sem ninguém marcado divide entre todos.</p>
            <ul class="mt-2 divide-y divide-line">
                @foreach ($splitItems as $key => $row)
                    <li wire:key="split-{{ $key }}" class="py-2.5">
                        <p class="flex justify-between gap-2 text-sm">
                            <span class="min-w-0"><strong>{{ $row['quantity'] }}×</strong> {{ $row['item']->name }}@if ($row['item']->addons->isNotEmpty())<span class="block text-xs text-muted">{{ $row['item']->addons->pluck('name')->implode(', ') }}</span>@endif</span>
                            <span class="shrink-0 tabular-nums">{{ $row['total']->format() }}</span>
                        </p>
                        <div class="mt-1.5 flex flex-wrap gap-1.5" role="group" aria-label="Quem consumiu {{ $row['item']->name }}">
                            @foreach (range(1, $split->people) as $person)
                                @php($marks = $split->marks($key, $person))
                                <button type="button" wire:key="mark-{{ $key }}-{{ $person }}" wire:click="markConsumed('{{ $key }}', {{ $person }})" aria-pressed="{{ $marks ? 'true' : 'false' }}"
                                    aria-label="{{ $split->label($person) }}{{ $marks ? ': '.$marks.' de '.$row['quantity'] : '' }}"
                                    @class(['flex h-10 min-w-10 items-center justify-center rounded-full border-[1.5px] px-2.5 text-sm font-bold tabular-nums transition', 'border-primary bg-primary text-on-primary' => $marks, 'border-line bg-white text-muted' => ! $marks])>
                                    {{ $person }}@if ($marks && $row['quantity'] > 1)<span class="ml-1 text-xs font-semibold">({{ $marks }})</span>@endif
                                </button>
                            @endforeach
                        </div>
                    </li>
                @endforeach
            </ul>
            @if ($split->picks)
                <button type="button" wire:click="clearConsumed" class="btn-link text-xs">Desmarcar tudo e dividir por igual</button>
            @endif
        </details>

        <button type="button" wire:click="stopSplit" class="btn-link text-xs">Não dividir</button>
    </div>
@endif
