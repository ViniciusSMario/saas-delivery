@php
    $scrollTo ??= 'body';
    $scroll = $scrollTo !== false ? "(\$el.closest('{$scrollTo}') || document.querySelector('{$scrollTo}')).scrollIntoView()" : '';
    $page = $paginator->getPageName();
@endphp
{{-- Paginação do painel (no lugar da padrão do Livewire). Regras do visual: docs/DESIGN-PAINEL.md. --}}
<div>
    @if ($paginator->hasPages())
        <nav role="navigation" aria-label="Páginas" class="flex items-center justify-between gap-3">
            <p class="hidden text-sm text-muted sm:block">
                {{ $paginator->firstItem() }} a {{ $paginator->lastItem() }} de <strong class="text-ink">{{ $paginator->total() }}</strong>
            </p>
            <div class="flex flex-1 items-center justify-between gap-1 sm:flex-none">
                <button type="button" wire:click="previousPage('{{ $page }}')" x-on:click="{{ $scroll }}" wire:loading.attr="disabled" class="btn-ghost px-3" @disabled($paginator->onFirstPage()) aria-label="Página anterior">
                    <x-icon name="chevron-left" class="size-5" />
                </button>
                <span class="text-sm font-bold sm:hidden">{{ $paginator->currentPage() }} de {{ $paginator->lastPage() }}</span>
                <span class="hidden items-center gap-1 sm:flex">
                    @foreach ($elements as $element)
                        @if (is_string($element))
                            <span class="px-1 text-sm text-muted" aria-hidden="true">{{ $element }}</span>
                        @endif
                        @if (is_array($element))
                            @foreach ($element as $number => $url)
                                <span wire:key="paginator-{{ $page }}-page{{ $number }}">
                                    @if ($number === $paginator->currentPage())
                                        <span aria-current="page" class="flex h-10 min-w-10 items-center justify-center rounded-full bg-primary px-3 text-sm font-extrabold text-on-primary">{{ $number }}</span>
                                    @else
                                        <button type="button" wire:click="gotoPage({{ $number }}, '{{ $page }}')" x-on:click="{{ $scroll }}" class="flex h-10 min-w-10 items-center justify-center rounded-full px-3 text-sm font-bold hover:bg-surface" aria-label="Ir para a página {{ $number }}">{{ $number }}</button>
                                    @endif
                                </span>
                            @endforeach
                        @endif
                    @endforeach
                </span>
                <button type="button" wire:click="nextPage('{{ $page }}')" x-on:click="{{ $scroll }}" wire:loading.attr="disabled" class="btn-ghost px-3" @disabled(! $paginator->hasMorePages()) aria-label="Próxima página">
                    <x-icon name="chevron-right" class="size-5" />
                </button>
            </div>
        </nav>
    @endif
</div>
