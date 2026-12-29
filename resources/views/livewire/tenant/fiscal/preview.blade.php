@php
    use App\Support\TaxId;

    $regime = $settings->tax_regime;
    $icms = $regime ? ($regime->usesCsosn() ? 'CSOSN' : 'CST') : 'ICMS';
    $hasFreight = ! $draft->freight()->isZero();
    $hasDiscount = ! $draft->discount()->isZero();
    $fixes = [
        'establishment' => auth()->user()->can('establishment.manage') ? [route('establishment.edit'), 'Abrir o cadastro'] : null,
        'settings' => [route('fiscal.index').'#dados-fiscais', 'Preencher os dados fiscais'],
        'checkout' => [route('fiscal.index').'#cpf-no-pedido', 'Pedir o CPF nos próximos pedidos'],
        'profiles' => [route('fiscal.profiles'), 'Ver os grupos'],
        'menu' => [route('fiscal.menu', ['pendentes' => 1]), 'Escolher os grupos'],
    ];
    $address = $draft->address;
@endphp
<div class="space-y-6">
    <x-ui.page-header title="Prévia da nota" :subtitle="$sale" :back="route('fiscal.previews')" back-label="Últimas vendas">
        @if ($saleUrl)
            <a href="{{ $saleUrl }}" class="btn-secondary" wire:navigate>Abrir a venda</a>
        @endif
    </x-ui.page-header>

    {{-- Sai também na impressão: ninguém pode confundir a prévia com a nota. --}}
    <div class="flex items-start gap-3 rounded-2xl border border-sky-200 bg-sky-50 px-4 py-3 text-sm text-sky-900">
        <x-icon name="info" class="mt-0.5 size-5 shrink-0" />
        <p><strong>Sem valor fiscal.</strong> Esta tela só mostra como a NFC-e sairia: nada foi emitido nem enviado à SEFAZ. Os valores dos impostos ainda não são calculados.</p>
    </div>

    <div @class(['grid items-start gap-6', 'lg:grid-cols-2' => $draft->notices])>
        <section class="card">
            <div class="card-header">
                <h2 class="section-title">O que falta</h2>
                <span class="badge-{{ $draft->problems ? 'amber' : 'green' }}">{{ $draft->problems ? count($draft->problems) : 'Nada' }}</span>
            </div>
            <ul class="divide-y divide-stone-100 text-sm">
                @forelse ($draft->problems as $problem)
                    <li class="flex items-start gap-3 px-5 py-3" wire:key="problem-{{ $loop->index }}">
                        <x-icon name="alert" class="mt-0.5 size-4 shrink-0 text-amber-600" />
                        <div class="min-w-0">
                            <p>{{ $problem['message'] }}</p>
                            @if ($problem['details'])
                                <ul class="mt-1 list-disc pl-4 text-stone-600">@foreach ($problem['details'] as $detail)<li>{{ $detail }}</li>@endforeach</ul>
                            @endif
                            @if ($fix = $fixes[$problem['fix']] ?? null)
                                <a href="{{ $fix[0] }}" class="btn-link mt-1 inline-block print:hidden" wire:navigate>{{ $fix[1] }}</a>
                            @endif
                        </div>
                    </li>
                @empty
                    <li class="flex items-start gap-3 px-5 py-3"><x-icon name="check" class="mt-0.5 size-4 shrink-0 text-emerald-600" /> <p>Os dados desta venda estão completos para a nota.</p></li>
                @endforelse
            </ul>
        </section>

        @if ($draft->notices)
            <section class="card">
                <div class="card-header"><h2 class="section-title">Confirme com o contador</h2></div>
                <ul class="divide-y divide-stone-100 text-sm text-stone-700">
                    @foreach ($draft->notices as $notice)
                        <li class="px-5 py-3" wire:key="notice-{{ $loop->index }}">
                            <p>{{ $notice['message'] }}</p>
                            @if ($notice['details'])
                                <ul class="mt-1 list-disc pl-4 text-stone-600">@foreach ($notice['details'] as $detail)<li>{{ $detail }}</li>@endforeach</ul>
                            @endif
                        </li>
                    @endforeach
                </ul>
            </section>
        @endif
    </div>

    @if ($canTestXml)
        <section class="card card-body print:hidden">
            <h2 class="section-title">XML de teste</h2>
            <p class="hint">Monta o arquivo da nota desta venda, assina com um certificado de teste e confere com as regras oficiais. Nada é enviado à SEFAZ, e o arquivo não vale como nota.</p>
            @if ($xmlErrors)
                <div class="alert-error mt-4" role="alert">
                    <x-icon name="alert" class="mt-0.5 size-4" />
                    <div class="min-w-0">
                        <p class="font-semibold">O XML não foi gerado.</p>
                        <ul class="mt-1 list-disc pl-4 break-words">@foreach ($xmlErrors as $error)<li>{{ $error }}</li>@endforeach</ul>
                    </div>
                </div>
            @elseif ($xmlKey)
                <div class="mt-4 flex items-start gap-3 rounded-2xl border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm text-emerald-900" role="status">
                    <x-icon name="check" class="mt-0.5 size-5 shrink-0" />
                    <p class="min-w-0 break-words"><strong>O XML passou nas regras oficiais e foi baixado.</strong> Chave de teste: <span class="tabular-nums">{{ implode(' ', str_split($xmlKey, 4)) }}</span></p>
                </div>
            @endif
            <div class="mt-4">
                <button type="button" wire:click="testXml" class="btn-secondary" wire:loading.attr="disabled" wire:target="testXml"><x-icon name="download" class="size-4" /> Gerar XML de teste</button>
            </div>
        </section>
    @endif

    <section class="card">
        <div class="grid gap-4 p-5 text-sm sm:grid-cols-2">
            <div>
                <h2 class="section-title">Quem vende</h2>
                <p class="mt-1 font-medium">{{ $establishment->legal_name ?: $establishment->trade_name }}</p>
                <p>CNPJ {{ $establishment->document ? TaxId::format($establishment->document) : 'não informado' }} · IE {{ $settings->state_registration ?: 'não informada' }}</p>
                <p class="text-stone-600">{{ collect([$establishment->street, $establishment->number, $establishment->district, collect([$establishment->city, $establishment->state])->filter()->implode('/')])->filter()->implode(', ') }}</p>
                <p class="text-stone-600">{{ $regime?->label() ?? 'Regime tributário não informado' }}</p>
            </div>
            <div>
                <h2 class="section-title">Quem compra</h2>
                @if ($draft->cpf)
                    <p class="mt-1 font-medium">{{ $draft->customerName ?: 'Cliente' }}</p>
                    <p>CPF {{ TaxId::format($draft->cpf) }}</p>
                @else
                    <p class="mt-1">Consumidor não identificado</p>
                @endif
                @if ($draft->isDelivery)
                    <p class="text-stone-600">{{ collect([$address['street'], $address['number'], $address['complement'], $address['district'], collect([$address['city'], $address['state']])->filter()->implode('/')])->filter()->implode(', ') }}</p>
                    <p class="text-stone-600">Código do município: {{ $address['city_code'] ?? 'não informado' }}</p>
                @endif
                <p class="text-stone-600">{{ $draft->isDelivery ? 'Entrega em domicílio (indPres 4)' : 'Venda presencial (indPres 1)' }}</p>
            </div>
        </div>

        <div class="overflow-x-auto border-t border-stone-100">
            <table class="table table-cards">
                <thead>
                    <tr>
                        <th>Item</th><th class="text-right">Qtd.</th><th class="text-right">Preço</th><th class="text-right">Valor</th>
                        @if ($hasDiscount)<th class="text-right">Desconto</th>@endif
                        @if ($hasFreight)<th class="text-right">Frete</th>@endif
                    </tr>
                </thead>
                <tbody>
                    @foreach ($draft->lines as $line)
                        <tr wire:key="line-{{ $loop->index }}" class="tabular-nums">
                            <td class="min-w-56">
                                <p class="font-medium text-stone-900">{{ implode(' + ', [$line->name, ...$line->extras]) }}</p>
                                @if ($line->combo)<p class="text-xs text-stone-500">Do combo: {{ $line->combo }}</p>@endif
                                @if ($profile = $line->profile)
                                    <p class="text-xs font-normal text-stone-500">{{ collect([
                                        'NCM '.preg_replace('/^(\d{4})(\d{2})(\d{2})$/', '$1.$2.$3', $profile->ncm),
                                        $profile->cest ? "CEST {$profile->cest}" : null,
                                        "CFOP {$profile->cfop}",
                                        "{$icms} {$profile->icms_code}",
                                        "origem {$profile->origin}",
                                        $profile->pis_cofins_cst ? "PIS/COFINS {$profile->pis_cofins_cst}" : null,
                                        $profile->ibs_cbs_class ? "IBS/CBS {$profile->ibs_cbs_class}" : null,
                                    ])->filter()->implode(' · ') }}</p>
                                @else
                                    <p class="text-xs font-medium text-amber-700">Sem grupo fiscal</p>
                                @endif
                            </td>
                            <td class="text-right">{{ $line->quantity }}</td>
                            <td class="text-right whitespace-nowrap">{{ $line->unitPrice() }}</td>
                            <td class="text-right whitespace-nowrap">{{ $line->gross->format() }}</td>
                            @if ($hasDiscount)<td class="text-right whitespace-nowrap">{{ $line->discount->isZero() ? '—' : '- '.$line->discount->format() }}</td>@endif
                            @if ($hasFreight)<td class="text-right whitespace-nowrap">{{ $line->freight->isZero() ? '—' : $line->freight->format() }}</td>@endif
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>

        <div class="grid gap-4 border-t border-stone-100 p-5 text-sm sm:grid-cols-2">
            <div>
                <h2 class="section-title">Pagamento</h2>
                @forelse ($draft->payments as $payment)
                    <p class="mt-1 flex justify-between gap-3"><span>{{ $payment['code'] }} · {{ $payment['label'] }}</span><span class="tabular-nums">{{ $payment['amount']->format() }}</span></p>
                @empty
                    <p class="mt-1 text-stone-600">Nenhum pagamento registrado.</p>
                @endforelse
            </div>
            <div class="space-y-1 tabular-nums">
                <p class="flex justify-between"><span>Itens</span><span>{{ $draft->gross()->format() }}</span></p>
                @if ($hasDiscount)<p class="flex justify-between"><span>Desconto</span><span>- {{ $draft->discount()->format() }}</span></p>@endif
                @if ($hasFreight)<p class="flex justify-between"><span>Frete (taxa de entrega)</span><span>{{ $draft->freight()->format() }}</span></p>@endif
                <p class="flex justify-between pt-1 text-base font-semibold"><span>Total da nota</span><span>{{ $draft->total()->format() }}</span></p>
            </div>
        </div>
    </section>
</div>
