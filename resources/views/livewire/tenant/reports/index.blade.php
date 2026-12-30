@php $max = 1; @endphp
<div class="space-y-6">
    <x-ui.page-header title="Relatórios" subtitle="Vendas, produtos, caixas e estoque no período escolhido." />

    <div class="card flex flex-wrap items-center gap-2 p-3">
        <div class="flex flex-wrap gap-2">
            @foreach (['today' => 'Hoje', 'week' => '7 dias', 'month' => 'Este mês', 'last_month' => 'Mês passado'] as $key => $label)
                <button type="button" wire:click="preset('{{ $key }}')" class="chip">{{ $label }}</button>
            @endforeach
        </div>
        <div class="flex w-full flex-wrap items-center gap-2 text-sm text-muted sm:ml-auto sm:w-auto">
            <x-icon name="calendar" class="hidden size-4 sm:block" />
            <input wire:model.live="from" type="date" class="input w-auto min-w-32 flex-1 sm:flex-none" aria-label="De">
            <span>até</span>
            <input wire:model.live="to" type="date" class="input w-auto min-w-32 flex-1 sm:flex-none" aria-label="Até">
        </div>
    </div>

    {{-- Resumo do período --}}
    <div class="grid gap-4 *:min-w-0 sm:grid-cols-2 xl:grid-cols-4">
        <x-ui.stat label="Vendas" :value="$summary['revenue']->format()" icon="trending" tone="brand" />
        <x-ui.stat label="Pedidos / contas" :value="$summary['count']" icon="orders" tone="blue" />
        <x-ui.stat label="Ticket médio" :value="$summary['average']->format()" icon="cash" tone="green" />
        <x-ui.stat label="Taxa de serviço" :value="$summary['service_fee']->format()" icon="tag" tone="violet" :hint="'Descontos: '.$summary['discounts']->format()" />
    </div>

    <nav class="flex flex-wrap gap-1 border-b border-line">
        @foreach ($tabs as $key => $label)
            <button type="button" wire:click="$set('tab', '{{ $key }}')" @class(['tab', 'tab-active' => $tab === $key])>{{ $label }}</button>
        @endforeach
    </nav>

    @if ($tab === 'sales')
        <div class="grid gap-6 *:min-w-0 lg:grid-cols-3">
            <section class="card overflow-x-auto lg:col-span-2">
                <div class="flex items-center justify-between px-5 pt-5">
                    <h2 class="section-title">Por dia</h2>
                    <a href="{{ route('reports.export', ['type' => 'vendas'] + $query) }}" class="btn-link text-sm">Exportar CSV</a>
                </div>
                @php($max = max(1, $daily->max(fn ($d) => $d['total']->cents)))
                <table class="table">
                    <thead><tr><th>Dia</th><th class="w-1/3"></th><th class="text-right">Pedidos</th><th class="text-right">Ticket</th><th class="text-right">Vendas</th></tr></thead>
                    <tbody>
                        @foreach ($daily as $day)
                            <tr>
                                <td class="whitespace-nowrap">{{ $day['date']->locale('pt_BR')->isoFormat('ddd, DD/MM') }}</td>
                                <td><div class="h-2 rounded bg-primary" style="width: {{ round($day['total']->cents / $max * 100) }}%"></div></td>
                                <td class="text-right">{{ $day['count'] }}</td>
                                <td class="text-right whitespace-nowrap">{{ $day['average']->format() }}</td>
                                <td class="text-right font-medium whitespace-nowrap">{{ $day['total']->format() }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </section>
            <div class="space-y-6">
                <section class="card card-body">
                    <h2 class="section-title">Por canal</h2>
                    <dl class="mt-2 space-y-1 text-sm">
                        @foreach ($summary['channels'] as $channel)
                            <div class="flex justify-between"><dt>{{ $channel['label'] }} ({{ $channel['count'] }})</dt><dd class="font-medium">{{ $channel['total']->format() }}</dd></div>
                        @endforeach
                    </dl>
                </section>
                <section class="card card-body">
                    <h2 class="section-title">Recebido por forma de pagamento</h2>
                    <dl class="mt-2 space-y-1 text-sm">
                        @forelse ($methods as $row)
                            <div class="flex justify-between"><dt>{{ $row['method'] }}</dt><dd class="font-medium">{{ $row['total']->format() }}</dd></div>
                        @empty
                            <p class="text-muted">Nada recebido no caixa no período.</p>
                        @endforelse
                    </dl>
                    <p class="hint mt-2">Pelo livro do caixa: entrega/retirada entra quando é concluída.</p>
                </section>
            </div>
        </div>
    @elseif ($tab === 'products')
        <section class="card overflow-x-auto">
            <div class="flex items-center justify-between px-5 pt-5">
                <h2 class="section-title">Mais vendidos</h2>
                <a href="{{ route('reports.export', ['type' => 'produtos'] + $query) }}" class="btn-link text-sm">Exportar CSV</a>
            </div>
            <table class="table">
                <thead><tr><th>Produto</th><th class="text-right">Qtd.</th><th class="text-right">Faturamento</th><th class="text-right">Custo (ficha)</th><th class="text-right">Margem</th></tr></thead>
                <tbody>
                    @forelse ($products as $row)
                        <tr>
                            <td class="font-medium">{{ $row['name'] }}</td>
                            <td class="text-right">{{ rtrim(rtrim(number_format($row['quantity'], 2, ',', '.'), '0'), ',') }}</td>
                            <td class="text-right whitespace-nowrap">{{ $row['revenue']->format() }}</td>
                            <td class="text-right whitespace-nowrap">{{ $row['cost']?->format() ?? '—' }}</td>
                            <td class="text-right">{{ $row['margin'] !== null ? number_format($row['margin'], 1, ',', '.').'%' : '—' }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="5"><x-ui.empty icon="trending" title="Nenhuma venda no período" /></td></tr>
                    @endforelse
                </tbody>
            </table>
            <p class="hint px-5 pb-4">Inclui itens lançados nas mesas. Custo pelo custo médio atual dos insumos.</p>
        </section>
    @elseif ($tab === 'hours')
        @php($max = max(1, max($hours)))
        @php($maxRevenue = max(1, collect($revenue)->max(fn ($m) => $m->cents)))
        @php($busy = array_keys(array_filter($hours)))
        @php([$firstHour, $lastHour] = $busy ? [min($busy), max($busy)] : [11, 23])
        <div class="grid gap-6 *:min-w-0 lg:grid-cols-2">
            <section class="card card-body">
                <h2 class="section-title">Pedidos por hora</h2>
                <div class="mt-4 flex h-48 items-end gap-1">
                    @foreach ($hours as $hour => $count)
                        <div class="flex min-w-0 flex-1 flex-col items-center gap-1" title="{{ $hour }}h: {{ \App\Support\Plural::of($count, 'pedido', 'pedidos') }}">
                            <span class="text-2xs text-muted">{{ $count ?: '' }}</span>
                            <div class="w-full rounded-t-sm bg-primary" style="height: {{ round($count / $max * 140) }}px"></div>
                            <span @class(['text-2xs text-muted', 'max-sm:invisible' => $hour % 3])>{{ $hour }}</span>
                        </div>
                    @endforeach
                </div>
            </section>
            <section class="card card-body">
                <h2 class="section-title">Vendas por hora</h2>
                <div class="mt-4 flex h-48 items-end gap-1">
                    @foreach ($revenue as $hour => $total)
                        <div class="flex min-w-0 flex-1 flex-col items-center gap-1" title="{{ $hour }}h: {{ $total->format() }}">
                            <div class="w-full rounded-t-sm bg-success-strong" style="height: {{ round($total->cents / $maxRevenue * 156) }}px"></div>
                            <span @class(['text-2xs text-muted', 'max-sm:invisible' => $hour % 3])>{{ $hour }}</span>
                        </div>
                    @endforeach
                </div>
                <p class="hint mt-2">Pedidos pela hora em que entraram; contas de mesa pela hora do fechamento.</p>
            </section>
        </div>

        {{-- Mapa de calor: dia da semana × hora --}}
        @php($heatMax = max(1, max(array_map('max', $heatmap))))
        @php($weekdays = [1 => 'Seg', 2 => 'Ter', 3 => 'Qua', 4 => 'Qui', 5 => 'Sex', 6 => 'Sáb', 0 => 'Dom'])
        <section class="card card-body">
            <h2 class="section-title">Movimento por dia da semana e horário</h2>
            <p class="hint">Quanto mais escuro, mais pedidos. Ajuda a montar a escala da equipe e dos entregadores.</p>
            <div class="mt-4 overflow-x-auto">
                <table class="w-full border-separate border-spacing-1 text-xs">
                    <thead>
                        <tr>
                            <th class="w-10"></th>
                            @for ($h = $firstHour; $h <= $lastHour; $h++)
                                <th class="min-w-7 font-medium text-muted">{{ $h }}h</th>
                            @endfor
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($weekdays as $dow => $label)
                            <tr>
                                <th class="pr-1 text-left font-semibold text-muted">{{ $label }}</th>
                                @for ($h = $firstHour; $h <= $lastHour; $h++)
                                    @php($n = $heatmap[$dow][$h])
                                    <td title="{{ $label }} {{ $h }}h: {{ \App\Support\Plural::of($n, 'pedido', 'pedidos') }}" @class(['h-7 rounded-md text-center font-semibold', 'bg-surface text-faint' => ! $n, 'text-ink' => $n])
                                        @if ($n) style="background-color: color-mix(in oklab, var(--color-primary) {{ 15 + round($n / $heatMax * 85) }}%, white)" @endif>{{ $n ?: '' }}</td>
                                @endfor
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </section>
    @elseif ($tab === 'operation')
        @php($t = $timings['all'])
        @php($duration = fn ($s) => \App\Modules\Reports\OperationsReport::duration($s))
        <div class="grid gap-4 *:min-w-0 sm:grid-cols-2 xl:grid-cols-4">
            <x-ui.stat label="Aceite do pedido online" :value="$duration($t['accept'])" icon="bell" tone="blue" hint="Da chegada até alguém aceitar" />
            <x-ui.stat label="Preparo" :value="$duration($t['prep'])" icon="flame" tone="brand" hint="De Em preparo até Pronto" />
            <x-ui.stat label="Entrega (na rua)" :value="$duration($t['road'])" icon="truck" tone="violet" hint="De Saiu para entrega até Entregue" />
            <x-ui.stat label="Até o cliente" :value="$duration($t['door'])" icon="clock" tone="green" hint="Do pedido até concluir" />
        </div>

        <div class="grid gap-6 *:min-w-0 lg:grid-cols-2">
            <section class="card overflow-x-auto">
                <div class="card-header"><h2 class="section-title">Por tipo de pedido</h2></div>
                <table class="table">
                    <thead><tr><th>Tipo</th><th class="text-right">Pedidos</th><th class="text-right">Aceite</th><th class="text-right">Preparo</th><th class="text-right">Na rua</th><th class="text-right">Total</th></tr></thead>
                    <tbody>
                        @forelse ($timings['by_fulfillment'] as $row)
                            <tr>
                                <td class="font-medium">{{ $row['label'] }}</td>
                                <td class="text-right">{{ $row['orders'] }}</td>
                                <td class="text-right whitespace-nowrap">{{ $duration($row['accept']) }}</td>
                                <td class="text-right whitespace-nowrap">{{ $duration($row['prep']) }}</td>
                                <td class="text-right whitespace-nowrap">{{ $duration($row['road']) }}</td>
                                <td class="text-right font-medium whitespace-nowrap">{{ $duration($row['door']) }}</td>
                            </tr>
                        @empty
                            <tr><td colspan="6"><x-ui.empty icon="clock" title="Nenhum pedido no período" /></td></tr>
                        @endforelse
                    </tbody>
                </table>
            </section>

            @php($prepMax = max(1, collect($prepByHour)->max('prep') ?? 1))
            <section class="card card-body">
                <h2 class="section-title">Preparo médio por hora</h2>
                <p class="hint">Barra mais alta = cozinha mais lenta naquele horário.</p>
                <div class="mt-4 flex h-40 items-end gap-1">
                    @foreach ($prepByHour as $hour => $row)
                        <div class="flex min-w-0 flex-1 flex-col items-center gap-1" title="{{ $hour }}h: {{ \App\Support\Plural::of($row['count'], 'pedido', 'pedidos') }} · preparo {{ $duration($row['prep']) }}">
                            <div @class(['w-full rounded-t', 'bg-accent' => $row['prep'] / $prepMax > 0.75, 'bg-primary' => $row['prep'] / $prepMax <= 0.75])
                                 style="height: {{ $row['prep'] ? round($row['prep'] / $prepMax * 130) : 0 }}px"></div>
                            <span @class(['text-2xs text-muted', 'max-sm:invisible' => $hour % 3])>{{ $hour }}</span>
                        </div>
                    @endforeach
                </div>
            </section>
        </div>

        <section class="card overflow-x-auto">
            <div class="flex items-center justify-between px-5 pt-5">
                <h2 class="section-title">Entregadores</h2>
                <a href="{{ route('reports.export', ['type' => 'entregadores'] + $query) }}" class="btn-link text-sm">Exportar CSV</a>
            </div>
            <table class="table">
                <thead><tr><th>Entregador</th><th class="text-right">Entregas</th><th class="text-right">Taxas de entrega</th><th class="text-right">Valor dos pedidos</th><th class="text-right">Na rua (média)</th><th class="text-right">Até o cliente</th><th class="text-right">Mais de 45 min na rua</th></tr></thead>
                <tbody>
                    @forelse ($couriers as $row)
                        <tr>
                            <td class="font-medium">{{ $row['name'] }}</td>
                            <td class="text-right">{{ $row['deliveries'] }}</td>
                            <td class="text-right whitespace-nowrap">{{ $row['fees']->format() }}</td>
                            <td class="text-right whitespace-nowrap">{{ $row['total']->format() }}</td>
                            <td class="text-right whitespace-nowrap">{{ $duration($row['road']) }}</td>
                            <td class="text-right whitespace-nowrap">{{ $duration($row['door']) }}</td>
                            <td @class(['text-right', 'font-semibold text-accent-deep' => $row['slow'] > 0])>{{ $row['slow'] }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="7"><x-ui.empty icon="truck" title="Nenhuma entrega concluída no período" /></td></tr>
                    @endforelse
                </tbody>
            </table>
            <p class="hint px-5 pb-4">Entregas concluídas de pedidos feitos no período. Intervalos acima de 4 horas (pedido esquecido aberto) não entram nas médias.</p>
        </section>
    @elseif ($tab === 'reviews')
        <div class="grid gap-4 *:min-w-0 sm:grid-cols-3">
            <x-ui.stat label="Nota média" :value="$reviews['average'] !== null ? number_format($reviews['average'], 1, ',', '').' ★' : '—'" icon="trending" tone="brand" />
            <x-ui.stat label="Clientes satisfeitos" :value="$reviews['satisfied'] !== null ? $reviews['satisfied'].'%' : '—'" icon="check" tone="green" hint="4 ou 5 estrelas" />
            <x-ui.stat label="Avaliações" :value="$reviews['count']" icon="users" tone="blue" />
        </div>

        <div class="grid gap-6 *:min-w-0 lg:grid-cols-3">
            @php($maxStars = max(1, max($reviews['distribution'])))
            <section class="card card-body">
                <h2 class="section-title">Notas</h2>
                <dl class="mt-3 space-y-2 text-sm">
                    @foreach ($reviews['distribution'] as $stars => $count)
                        <div class="flex items-center gap-2">
                            <dt class="w-10 shrink-0 font-semibold text-warning-ink">{{ $stars }} ★</dt>
                            <dd class="h-2.5 flex-1 overflow-hidden rounded-full bg-surface"><div @class(['h-full rounded-full', 'bg-success-strong' => $stars >= 4, 'bg-primary' => $stars === 3, 'bg-accent' => $stars <= 2]) style="width: {{ round($count / $maxStars * 100) }}%"></div></dd>
                            <dd class="w-8 text-right tabular-nums text-muted">{{ $count }}</dd>
                        </div>
                    @endforeach
                </dl>
            </section>
            <section class="card card-body">
                <h2 class="section-title">Motivos citados</h2>
                <ul class="mt-3 space-y-1.5 text-sm">
                    @forelse ($reviewTags as $tag)
                        <li class="flex items-center justify-between gap-2">
                            <span class="flex items-center gap-2"><span @class(['size-2 rounded-full', 'bg-accent' => $tag['negative'], 'bg-success-strong' => ! $tag['negative']])></span> {{ $tag['label'] }}</span>
                            <span class="font-semibold tabular-nums">{{ $tag['count'] }}</span>
                        </li>
                    @empty
                        <li class="text-muted">Nenhum motivo marcado no período.</li>
                    @endforelse
                </ul>
            </section>
            <section class="card card-body">
                <h2 class="section-title">Por entregador</h2>
                <ul class="mt-3 space-y-1.5 text-sm">
                    @forelse ($reviewCouriers as $row)
                        <li class="flex items-center justify-between gap-2">
                            <span class="min-w-0 truncate">{{ $row['name'] }} <span class="text-xs text-muted">({{ $row['count'] }})</span></span>
                            <span class="shrink-0 font-semibold tabular-nums">{{ number_format($row['average'], 1, ',', '') }} ★ @if ($row['bad'])<span class="text-xs font-medium text-accent-deep">· {{ $row['bad'] }} ruim</span>@endif</span>
                        </li>
                    @empty
                        <li class="text-muted">Nenhuma entrega avaliada no período.</li>
                    @endforelse
                </ul>
            </section>
        </div>

        <section class="card overflow-x-auto">
            <div class="card-header"><h2 class="section-title">Últimas avaliações</h2></div>
            <table class="table">
                <tbody>
                    @forelse ($latestReviews as $review)
                        <tr wire:key="review-{{ $review->id }}">
                            <td class="whitespace-nowrap text-muted">{{ $review->created_at->timezone($timezone)->format('d/m H:i') }}</td>
                            <td class="whitespace-nowrap text-lg tracking-wider @if ($review->rating <= 2) text-accent @elseif ($review->rating === 3) text-warning @else text-success-ink @endif">{{ $review->stars() }}</td>
                            <td class="min-w-64">
                                <a href="{{ route('orders.show', $review->order_id) }}" class="font-semibold hover:text-accent" wire:navigate>#{{ $review->order?->number }}</a>
                                <span class="text-muted">· {{ $review->order?->customer_name }}{{ $review->courier ? ' · entregue por '.$review->courier->name : '' }}</span>
                                @if ($review->tags)<span class="mt-1 flex flex-wrap gap-1">@foreach ($review->tagLabels() as $label)<span class="badge-gray">{{ $label }}</span>@endforeach</span>@endif
                                @if ($review->comment)<span class="mt-1 block text-sm text-ink">“{{ $review->comment }}”</span>@endif
                            </td>
                        </tr>
                    @empty
                        <tr><td><x-ui.empty icon="users" title="Nenhuma avaliação no período" text="Depois da entrega, o cliente avalia o pedido pela página de acompanhamento." /></td></tr>
                    @endforelse
                </tbody>
            </table>
        </section>
    @elseif ($tab === 'losses')
        <div class="grid gap-6 *:min-w-0 lg:grid-cols-2">
            <section class="card overflow-x-auto">
                <div class="card-header"><h2 class="section-title">Cancelamentos ({{ $cancellations->count() }})</h2></div>
                <table class="table">
                    <tbody>
                        @forelse ($cancellations as $order)
                            <tr>
                                <td class="whitespace-nowrap text-muted">{{ $order->cancelled_at->timezone($timezone)->format('d/m H:i') }}</td>
                                <td>#{{ $order->number }} · {{ $order->cancel_reason }}<span class="block text-xs text-muted">{{ $order->history->first()?->user?->name }}</span></td>
                                <td class="text-right whitespace-nowrap">{{ $order->total_cents->format() }}</td>
                            </tr>
                        @empty
                            <tr><td class="py-6 text-center text-muted">Nenhum cancelamento.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </section>
            <section class="card overflow-x-auto">
                <div class="card-header"><h2 class="section-title">Descontos e taxa de serviço retirada</h2></div>
                <table class="table">
                    <tbody>
                        @forelse ($discounts as $row)
                            <tr>
                                <td class="whitespace-nowrap text-muted">{{ $row['when']?->timezone($timezone)->format('d/m H:i') }}</td>
                                <td>{{ $row['what'] }}{{ $row['note'] ? ' · '.$row['note'] : '' }}<span class="block text-xs text-muted">{{ $row['by'] }}</span></td>
                                <td class="text-right whitespace-nowrap">{{ $row['amount']->isZero() ? '—' : $row['amount']->format() }}</td>
                            </tr>
                        @empty
                            <tr><td class="py-6 text-center text-muted">Nenhum desconto.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </section>
        </div>
    @elseif ($tab === 'cash')
        <section class="card overflow-x-auto">
            <table class="table">
                <thead><tr><th>Caixa</th><th>Operador</th><th>Período</th><th class="text-right">Diferença</th><th></th></tr></thead>
                <tbody>
                    @forelse ($sessions as $session)
                        <tr>
                            <td>{{ $session->register->name }}</td>
                            <td>{{ $session->operator->name }}</td>
                            <td class="text-muted">{{ $session->opened_at->timezone($timezone)->format('d/m H:i') }} – {{ $session->closed_at->timezone($timezone)->format('H:i') }}</td>
                            <td @class(['text-right font-medium', 'text-accent-deep' => $session->difference_cents?->cents < 0, 'text-success-ink' => $session->difference_cents?->cents > 0])>{{ $session->difference_cents?->format() }}</td>
                            <td class="text-right"><a href="{{ route('cash.report', $session) }}" class="btn-link" wire:navigate>Relatório</a></td>
                        </tr>
                    @empty
                        <tr><td colspan="5"><x-ui.empty icon="wallet" title="Nenhum caixa fechado no período" /></td></tr>
                    @endforelse
                </tbody>
            </table>
        </section>
    @endif
</div>
