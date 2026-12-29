@props(['title'])
{{-- Página de texto legal (termos e privacidade), com a faixa de rascunho até a revisão. --}}
<x-layouts.site :title="$title">
    <article class="mx-auto max-w-3xl px-4 py-12 text-stone-700 sm:px-6 [&_a]:font-semibold [&_a]:text-brand-700 [&_a]:underline [&_h2]:mt-10 [&_h2]:text-lg [&_h2]:font-bold [&_h2]:text-stone-900 [&_li]:mt-1.5 [&_p]:mt-3 [&_p]:leading-relaxed [&_ul]:mt-3 [&_ul]:list-disc [&_ul]:pl-5">
        <h1 class="text-3xl font-extrabold tracking-tight text-stone-900">{{ $title }}</h1>
        <p class="text-sm text-stone-500">{{ config('app.name') }} · versão de {{ \Illuminate\Support\Carbon::parse(config('platform.legal.version'))->format('d/m/Y') }}</p>
        @unless (config('platform.legal.reviewed'))
            <div class="alert-warning mt-6"><x-icon name="alert" class="mt-0.5 size-5" /> <span><strong>Rascunho.</strong> Este texto ainda não foi revisado por um advogado.</span></div>
        @endunless
        {{ $slot }}
    </article>
</x-layouts.site>
