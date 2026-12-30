@php($tz = \App\Modules\Establishment\Models\Setting::read('timezone', 'America/Sao_Paulo'))
<div class="space-y-6">
    <x-ui.page-header title="Caixa" :subtitle="$session ? $session->register->name.' · aberto às '.$session->opened_at->timezone($tz)->format('H:i') : 'Abra o caixa para receber pagamentos no balcão e nas mesas.'">
        @can('cash.manage')
            <a href="{{ route('cash.sessions') }}" class="btn-secondary" wire:navigate><x-icon name="list" class="size-4" /> Todos os caixas</a>
        @endcan
        @can('pos.use')
            <a href="{{ route('orders.counter') }}" class="btn-primary" wire:navigate><x-icon name="pos" class="size-4" /> Ir para o PDV</a>
        @endcan
    </x-ui.page-header>

    <livewire:tenant.cash.couriers />

    @if (! $session)
        {{-- Abertura --}}
        <form wire:submit="open" class="card max-w-xl overflow-hidden">
            <div class="flex items-center gap-4 border-b border-line bg-success-tint p-6">
                <span class="flex size-12 items-center justify-center rounded-full bg-success-strong text-white"><x-icon name="wallet" class="size-6" /></span>
                <div>
                    <h2 class="section-title">Abrir caixa</h2>
                    <p class="text-sm text-muted">Informe o fundo de troco em dinheiro.</p>
                </div>
            </div>
            <div class="space-y-4 p-6">
                <div class="grid gap-4 sm:grid-cols-2">
                    <div>
                        <label for="registerId" class="label">Caixa</label>
                        <select wire:model="registerId" id="registerId" class="input">
                            <option value="">Escolha</option>
                            @foreach ($registers as $register)
                                <option value="{{ $register->id }}" @disabled($register->sessions->isNotEmpty())>
                                    {{ $register->name }}{{ $register->sessions->isNotEmpty() ? ' · aberto por '.$register->sessions->first()->operator->name : '' }}
                                </option>
                            @endforeach
                        </select>
                        @error('register') <p class="field-error">{{ $message }}</p> @enderror
                    </div>
                    <div>
                        <label for="opening" class="label">Fundo de troco (R$)</label>
                        <input wire:model="opening" id="opening" type="text" inputmode="decimal" class="input" placeholder="0,00">
                        @error('opening') <p class="field-error">{{ $message }}</p> @enderror
                    </div>
                </div>
                <button type="submit" class="btn-success w-full" @disabled(! $registers->contains(fn ($r) => $r->sessions->isEmpty()))>
                    <x-icon name="check" class="size-4" /> Abrir caixa
                </button>
            </div>
        </form>
    @else
        <div class="grid gap-6 lg:grid-cols-3">
            <section class="card lg:col-span-2">
                <div class="card-header">
                    <h2 class="section-title flex items-center gap-2">
                        <span class="size-2 animate-pulse rounded-full bg-success-strong"></span> Esperado no caixa
                    </h2>
                    <span class="badge-gray">Fundo {{ $session->opening_cents->format() }}</span>
                </div>
                <dl class="grid gap-3 p-5 sm:grid-cols-3 sm:p-6">
                    @foreach ($expected as $code => $amount)
                        @if (! $amount->isZero() || $code === 'cash')
                            <div @class(['rounded-xl border p-4', 'border-success bg-success-tint' => $code === 'cash', 'border-line bg-surface' => $code !== 'cash'])>
                                <dt class="stat-label">{{ $methods[$code]->name }}</dt>
                                <dd class="mt-1 text-xl font-bold tabular-nums">{{ $amount->format() }}</dd>
                            </div>
                        @endif
                    @endforeach
                </dl>
                <div class="flex flex-wrap gap-x-5 gap-y-1 border-t border-line px-5 py-3 text-xs text-muted sm:px-6">
                    <span>Recebimentos <strong class="text-ink">{{ $totals['sale']->format() }}</strong></span>
                    <span>Sangrias <strong class="text-ink">{{ $totals['withdrawal']->format() }}</strong></span>
                    <span>Suprimentos <strong class="text-ink">{{ $totals['deposit']->format() }}</strong></span>
                    <span>Estornos <strong class="text-ink">{{ $totals['refund']->format() }}</strong></span>
                </div>
            </section>

            <form wire:submit="addMovement" class="card card-body space-y-3">
                <h2 class="section-title">Sangria ou suprimento</h2>
                <div class="segmented">
                    @foreach (['withdrawal' => 'Sangria', 'deposit' => 'Suprimento'] as $value => $label)
                        <label @class(['segment cursor-pointer', 'segment-active' => $movementType === $value])>
                            <input type="radio" wire:model.live="movementType" value="{{ $value }}" class="sr-only"> {{ $label }}
                        </label>
                    @endforeach
                </div>
                <p class="text-xs text-muted">{{ $movementType === 'withdrawal' ? 'Retirar dinheiro do caixa.' : 'Reforçar o troco do caixa.' }}</p>
                <input wire:model="movementAmount" type="text" inputmode="decimal" class="input" placeholder="Valor em dinheiro" aria-label="Valor">
                @error('movementAmount') <p class="field-error">{{ $message }}</p> @enderror
                @error('amount') <p class="field-error">{{ $message }}</p> @enderror
                <input wire:model="movementReason" type="text" class="input" placeholder="Motivo (ex.: depósito no banco)" aria-label="Motivo">
                @error('reason') <p class="field-error">{{ $message }}</p> @enderror
                <button type="submit" class="btn-secondary w-full">Registrar</button>
            </form>
        </div>

        {{-- Fechamento --}}
        <section class="card card-body">
            @if ($stillOpen['commands'] || $stillOpen['orders'])
                <div class="alert-warning mb-4">
                    <x-icon name="alert" class="mt-0.5 size-4" />
                    <div>
                        <p class="font-semibold">Ainda falta receber antes de fechar:</p>
                        <ul class="mt-1 space-y-0.5">
                            @if ($stillOpen['commands'])<li><a href="{{ route('tables.map') }}" wire:navigate class="font-semibold underline">{{ \App\Support\Plural::of($stillOpen['commands'], 'conta de mesa aberta', 'contas de mesa abertas') }}</a></li>@endif
                            @if ($stillOpen['orders'])<li><a href="{{ route('orders.board') }}" wire:navigate class="font-semibold underline">{{ \App\Support\Plural::of($stillOpen['orders'], 'pedido em andamento sem receber', 'pedidos em andamento sem receber') }}</a></li>@endif
                        </ul>
                        <p class="mt-1">{{ $stillOpen['other'] ? "Se você fechar agora, o que entrar depois vai para o caixa {$stillOpen['other']}." : 'Se você fechar agora, o que entrar depois não aparece em nenhum caixa até alguém abrir outro.' }}</p>
                    </div>
                </div>
            @endif
            @unless ($stillOpen['couriers']->isZero())
                <div class="alert-warning mb-4">
                    <x-icon name="truck" class="mt-0.5 size-4" />
                    <p><strong>{{ $stillOpen['couriers']->format() }} do esperado ainda estão com os entregadores.</strong> <a href="#entregadores" class="font-semibold underline">Receba deles</a> antes de contar o dinheiro.</p>
                </div>
            @endunless
            @if (! $closing)
                <div class="flex flex-wrap items-center justify-between gap-3">
                    <div class="flex items-start gap-3">
                        <span class="flex size-10 shrink-0 items-center justify-center rounded-full bg-surface text-muted"><x-icon name="check" class="size-5" /></span>
                        <div>
                            <p class="font-semibold">Fechamento do caixa</p>
                            <p class="text-sm text-muted">Você informa quanto contou de cada forma de pagamento, e o sistema mostra a diferença.</p>
                        </div>
                    </div>
                    <button type="button" wire:click="startClosing" class="btn-primary">Fechar caixa</button>
                </div>
            @else
                <form wire:submit="close" class="space-y-4">
                    <h2 class="section-title">Fechar caixa: conferência</h2>
                    <div class="grid gap-3 sm:grid-cols-3">
                        @foreach ($counted as $code => $value)
                            <div wire:key="count-{{ $code }}" class="rounded-xl border border-line p-4">
                                <label class="label" for="count-{{ $code }}">{{ $methods[$code]->name }} contado</label>
                                <input wire:model="counted.{{ $code }}" id="count-{{ $code }}" type="text" inputmode="decimal" class="input" placeholder="0,00">
                                <p class="hint">Esperado: <strong>{{ ($expected[$code] ?? \App\Support\Money::zero())->format() }}</strong></p>
                                @error("counted.$code") <p class="field-error">{{ $message }}</p> @enderror
                            </div>
                        @endforeach
                    </div>
                    <textarea wire:model="closingNotes" rows="2" class="input" placeholder="Observações (opcional)"></textarea>
                    @error('cash') <p class="field-error">{{ $message }}</p> @enderror
                    <div class="flex justify-end gap-2">
                        <button type="button" wire:click="$set('closing', false)" class="btn-secondary">Voltar</button>
                        <button type="submit" class="btn-primary" wire:confirm="{{ ! $stillOpen['couriers']->isZero() ? 'Fechar o caixa com dinheiro ainda na mão dos entregadores? Esse valor vai aparecer como falta.' : ($stillOpen['commands'] || $stillOpen['orders'] ? 'Ainda há contas ou pedidos sem receber. Fechar o caixa mesmo assim?' : 'Fechar o caixa? Depois de fechado, ele não recebe mais lançamentos.') }}">Confirmar fechamento</button>
                    </div>
                </form>
            @endif
        </section>

        {{-- Movimentos --}}
        <section class="card overflow-hidden">
            <div class="card-header"><h2 class="section-title">Movimentos</h2><span class="text-xs text-muted">{{ \App\Support\Plural::of($movements->count(), 'lançamento', 'lançamentos') }}</span></div>
            <div class="overflow-x-auto">
                <table class="table">
                    <thead><tr><th>Hora</th><th>Tipo</th><th>Forma</th><th>Origem</th><th class="text-right">Valor</th></tr></thead>
                    <tbody>
                        @forelse ($movements as $movement)
                            <tr wire:key="mv-{{ $movement->id }}">
                                <td class="text-muted tabular-nums">{{ $movement->created_at->timezone($tz)->format('H:i') }}</td>
                                <td><span @class(['badge-red' => $movement->type->sign() < 0, 'badge-green' => $movement->type->sign() >= 0])>{{ $movement->type->label() }}</span></td>
                                <td>{{ $movement->method->name }}</td>
                                <td class="text-muted">
                                    @if ($movement->order) Pedido #{{ $movement->order->number }}
                                    @elseif ($movement->command) {{ $movement->command->displayName() }} (#{{ $movement->command->number }}){{ $movement->reason ? ' · '.$movement->reason : '' }}
                                    @else {{ $movement->reason }} @endif
                                </td>
                                <td @class(['text-right font-semibold whitespace-nowrap tabular-nums', 'text-accent' => $movement->type->sign() < 0])>{{ $movement->type->sign() < 0 ? '- ' : '' }}{{ $movement->amount_cents->format() }}</td>
                            </tr>
                        @empty
                            <tr><td colspan="5"><x-ui.empty icon="cash" title="Nenhum movimento ainda" text="Recebimentos, sangrias e suprimentos aparecem aqui." /></td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </section>
    @endif
</div>
