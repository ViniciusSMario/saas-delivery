{{--
    Como pôr o app na tela do celular, para cada aparelho.
    $platform: expressão Alpine que diz o aparelho (ios | android | inapp | desktop); $after: o que fazer depois de abrir pelo ícone.
--}}
@php($dot = 'flex size-7 shrink-0 items-center justify-center rounded-full bg-ink text-xs font-bold text-white')
<div class="text-sm">
    <template x-if="{{ $platform }} === 'ios'">
        <ol class="space-y-3">
            <li class="flex items-start gap-3"><span class="{{ $dot }}">1</span> <span class="pt-1">Toque em <strong>Compartilhar</strong> <x-icon name="share" class="inline size-4 align-text-bottom" />. Se não aparecer, toque antes nos três pontinhos <strong>⋯</strong> do navegador.</span></li>
            <li class="flex items-start gap-3"><span class="{{ $dot }}">2</span> <span class="pt-1">Escolha <strong>Adicionar à Tela de Início</strong> e deixe ligada a opção de abrir como app.</span></li>
            <li class="flex items-start gap-3"><span class="{{ $dot }}">3</span> <span class="pt-1">{{ $after }}</span></li>
        </ol>
    </template>
    <template x-if="{{ $platform }} === 'android'">
        <ol class="space-y-3">
            <li class="flex items-start gap-3"><span class="{{ $dot }}">1</span> <span class="pt-1">Abra esta página no <strong>Chrome</strong> e toque no menu <strong>⋮</strong>, no canto de cima.</span></li>
            <li class="flex items-start gap-3"><span class="{{ $dot }}">2</span> <span class="pt-1">Escolha <strong>Adicionar à tela inicial</strong> ou <strong>Instalar app</strong>.</span></li>
            <li class="flex items-start gap-3"><span class="{{ $dot }}">3</span> <span class="pt-1">{{ $after }}</span></li>
        </ol>
    </template>
    <template x-if="{{ $platform }} === 'inapp'">
        <ol class="space-y-3">
            <li class="flex items-start gap-3"><span class="{{ $dot }}">1</span> <span class="pt-1">Toque nos três pontinhos (<strong>⋯</strong> ou <strong>⋮</strong>), no canto da tela.</span></li>
            <li class="flex items-start gap-3"><span class="{{ $dot }}">2</span> <span class="pt-1">Escolha <strong>Abrir no navegador</strong>.</span></li>
            <li class="flex items-start gap-3"><span class="{{ $dot }}">3</span> <span class="pt-1">No navegador, a página mostra como ligar os avisos.</span></li>
        </ol>
    </template>
    <template x-if="{{ $platform }} === 'desktop'">
        <p class="text-muted">No computador, use o ícone de instalar na barra de endereço do Chrome ou do Edge.</p>
    </template>
</div>
