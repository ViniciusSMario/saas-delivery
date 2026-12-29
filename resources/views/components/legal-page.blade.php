@props(['title'])
{{-- Página de texto legal (termos e privacidade), com a faixa de rascunho até a revisão. O índice sai dos <h2> numerados. --}}
@php
    $clauses = [];
    $text = preg_replace_callback('/<h2>(\d+)\. (.*?)<\/h2>/', function (array $match) use (&$clauses) {
        $clauses[$match[1]] = $match[2];

        return "<h2 id=\"clausula-{$match[1]}\">{$match[1]}. {$match[2]}</h2>";
    }, $slot->toHtml());
@endphp
<x-layouts.site :title="$title" :lead="config('app.name').' · versão de '.\Illuminate\Support\Carbon::parse(config('platform.legal.version'))->format('d/m/Y')">
    <div class="legal miolo">
        <nav class="papel-saida clausulas" aria-label="Neste texto">
            <div class="papel">
                <p class="papel-centro">NESTE TEXTO</p>
                <ol class="papel-itens">
                    @foreach ($clauses as $number => $clause)
                        <li><b aria-hidden="true">{{ $number }}</b><a href="#clausula-{{ $number }}">{!! $clause !!}</a></li>
                    @endforeach
                </ol>
            </div>
        </nav>
        <article class="papel-saida prosa">
            <div class="papel ficha">
                @unless (config('platform.legal.reviewed'))
                    <div class="alert-warning"><x-icon name="alert" class="mt-0.5 size-5" /> <span><strong>Rascunho.</strong> Este texto ainda não foi revisado por um advogado.</span></div>
                @endunless
                {!! $text !!}
            </div>
        </article>
    </div>
</x-layouts.site>
