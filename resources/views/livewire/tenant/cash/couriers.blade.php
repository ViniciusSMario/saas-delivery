@php($tz = \App\Modules\Establishment\Models\Setting::read('timezone', 'America/Sao_Paulo'))
<div wire:poll.30s @class(['hidden' => $pending->isEmpty() && $recent->isEmpty()])>
    @if ($pending->isNotEmpty() || $recent->isNotEmpty())
        <section class="card overflow-hidden" id="entregadores">
            <div class="card-header">
                <h2 class="section-title flex items-center gap-2"><x-icon name="truck" class="size-5" /> Dinheiro com os entregadores</h2>
                @can('settings.manage')
                    <a href="{{ route('settings.edit') }}#entregadores" class="btn-link text-xs" wire:navigate>Não uso isto</a>
                @endcan
            </div>
            @if ($pending->isEmpty())
                <p class="px-5 py-4 text-sm text-muted sm:px-6">Nenhum entregador está com dinheiro agora.</p>
            @else
                <ul class="divide-y divide-line">
                    @foreach ($pending as $id => $row)
                        <li wire:key="courier-{{ $id }}" class="flex flex-wrap items-center gap-x-4 gap-y-2 px-5 py-3 sm:px-6">
                            <span class="min-w-0 flex-1">
                                <span class="block font-semibold">{{ $row['courier']->name }}</span>
                                <span class="block text-sm text-muted">{{ \App\Support\Plural::of($row['orders']->count(), 'entrega em dinheiro', 'entregas em dinheiro') }}, desde {{ $row['orders']->first()->completed_at->timezone($tz)->format($row['orders']->first()->completed_at->timezone($tz)->isToday() ? 'H:i' : 'd/m H:i') }}{{ $row['change']->isZero() ? '' : ' · levou '.$row['change']->format().' de troco' }}</span>
                            </span>
                            <span class="text-lg font-bold tabular-nums">{{ $row['total']->format() }}</span>
                            <button type="button" wire:click="start({{ $id }})" class="btn-primary btn-sm">Receber</button>
                        </li>
                    @endforeach
                </ul>
            @endif
            @if ($recent->isNotEmpty())
                <details class="border-t border-line text-sm" wire:ignore.self>
                    <summary class="cursor-pointer px-5 py-3 font-semibold sm:px-6">Últimos acertos</summary>
                    <ul class="divide-y divide-line border-t border-line">
                        @foreach ($recent as $settlement)
                            <li wire:key="settlement-{{ $settlement->id }}" class="flex flex-wrap items-baseline justify-between gap-x-4 px-5 py-2.5 sm:px-6">
                                <span>{{ $settlement->created_at->timezone($tz)->format('d/m H:i') }} · <strong>{{ $settlement->courier?->name ?? 'Usuário removido' }}</strong> <span class="text-muted">para {{ $settlement->receiver?->name ?? 'usuário removido' }}{{ $settlement->notes ? ' · '.$settlement->notes : '' }}</span></span>
                                <span class="tabular-nums">{{ $settlement->received_cents->format() }}
                                    @if ($settlement->difference()->cents < 0)<span class="badge-red ml-1">faltou {{ \App\Support\Money::cents(-$settlement->difference()->cents)->format() }}</span>
                                    @elseif ($settlement->difference()->cents > 0)<span class="badge-amber ml-1">sobrou {{ $settlement->difference()->format() }}</span>@endif
                                </span>
                            </li>
                        @endforeach
                    </ul>
                </details>
            @endif
        </section>
    @endif

    @if ($courier)
        <div class="fixed inset-0 z-50 flex items-end justify-center bg-ink/50 p-4 sm:items-center" wire:click.self="cancel" x-data @keydown.escape.window="$wire.cancel()">
            <form wire:submit="settle" class="card max-h-full w-full max-w-md space-y-4 overflow-y-auto p-5" role="dialog" aria-modal="true" aria-label="Receber de {{ $courier->name }}">
                <div>
                    <h3 class="text-lg font-extrabold">Receber de {{ $courier->name }}</h3>
                    <p class="text-sm text-muted">Confira o dinheiro das entregas que ele já concluiu.</p>
                </div>
                <ul class="max-h-56 divide-y divide-line overflow-y-auto rounded-xl border border-line text-sm">
                    @foreach ($orders as $order)
                        <li wire:key="settle-{{ $order->id }}" class="flex justify-between gap-3 px-4 py-2.5">
                            <span class="min-w-0">
                                <span class="font-semibold">#{{ $order->number }}</span> <span class="text-muted">{{ $order->address_district ?: $order->customer_name }}</span>
                                @unless (\App\Modules\Cash\CourierCash::change($order)->isZero())<span class="block text-xs text-muted">troco de {{ \App\Modules\Cash\CourierCash::change($order)->format() }}</span>@endunless
                            </span>
                            <span class="shrink-0 font-semibold tabular-nums">{{ \App\Modules\Cash\CourierCash::cash($order)->format() }}</span>
                        </li>
                    @endforeach
                </ul>
                @unless ($change->isZero())
                    <label class="flex items-start gap-2 text-sm"><input type="checkbox" wire:model.live="withChange" class="checkbox mt-0.5"> <span>O troco que ele levou ({{ $change->format() }}) saiu do caixa e volta junto</span></label>
                @endunless
                <p class="flex items-baseline justify-between border-t border-line pt-3"><span class="font-semibold">Ele deve entregar</span><span class="text-xl font-black tabular-nums">{{ $expected->format() }}</span></p>
                <div>
                    <label for="courier-received" class="label">Quanto ele entregou (R$)</label>
                    <input wire:model.live.debounce.300ms="received" id="courier-received" type="text" inputmode="decimal" class="input" required>
                    @error('received') <p class="field-error">{{ $message }}</p> @enderror
                    @if ($difference && ! $difference->isZero())
                        <p class="hint font-semibold text-ink">{{ $difference->cents < 0 ? 'Faltam '.\App\Support\Money::cents(-$difference->cents)->format() : 'Sobram '.$difference->format() }}. A diferença fica registrada e aparece no fechamento do caixa.</p>
                    @endif
                </div>
                <div>
                    <label for="courier-notes" class="label">Observação <span class="font-normal text-muted">(opcional)</span></label>
                    <input wire:model="notes" id="courier-notes" type="text" maxlength="255" class="input">
                    @error('notes') <p class="field-error">{{ $message }}</p> @enderror
                </div>
                <div class="flex justify-end gap-2">
                    <button type="button" wire:click="cancel" class="btn-secondary">Cancelar</button>
                    <button type="submit" class="btn-primary" wire:loading.attr="disabled"><x-icon name="check" class="size-4" /> Confirmar</button>
                </div>
            </form>
        </div>
    @endif
</div>
