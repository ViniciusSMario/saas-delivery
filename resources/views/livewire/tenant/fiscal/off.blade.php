<div class="space-y-6">
    <x-ui.page-header title="Dados fiscais" subtitle="Opcional: só para quem quer CPF na nota ou vai emitir a nota fiscal do consumidor (NFC-e)." />

    <section class="card card-body max-w-3xl">
        <div class="flex items-center gap-2">
            <h2 class="section-title">Parte fiscal</h2>
            <span class="badge-gray">Desligada</span>
        </div>
        <p class="mt-2 text-sm text-stone-600">Seu restaurante funciona normalmente assim: o cardápio online, o PDV e as mesas não pedem CPF nem nada a mais ao cliente.</p>

        <h3 class="mt-5 text-sm font-semibold text-stone-900">Ao ligar, você ganha:</h3>
        <ul class="mt-2 space-y-2 text-sm text-stone-600">
            @foreach ([
                'CPF do cliente' => 'você escolhe entre não pedir, pedir sem obrigar ou exigir só na entrega.',
                'Cadastro para a nota' => 'dados da empresa e impostos do cardápio, com a lista do que falta.',
                'Prévia da nota' => 'mostra como sairia a nota de cada venda.',
            ] as $title => $text)
                <li class="flex items-start gap-2">
                    <x-icon name="check" class="mt-0.5 size-4 shrink-0 text-emerald-600" />
                    <span><strong class="font-semibold text-stone-900">{{ $title }}:</strong> {{ $text }}</span>
                </li>
            @endforeach
        </ul>
        <p class="mt-4 text-sm text-stone-600">Na entrega, o endereço passa a pedir também a UF. O sistema ainda não emite a nota: por enquanto, ligar deixa tudo pronto para quando a emissão chegar.</p>

        <div class="mt-5 flex flex-wrap items-center gap-3">
            <button type="button" wire:click="setEnabled(true)" class="btn-primary" wire:loading.attr="disabled" wire:target="setEnabled">Ligar a parte fiscal</button>
            <span class="text-xs text-stone-500">Dá para desligar quando quiser.</span>
        </div>
    </section>
</div>
