{{--
    Página de erro. Não usa o CSS do sistema nem consulta o banco: precisa abrir mesmo quando
    um dos dois é o problema. Textos e botões: App\Http\ErrorPage.
--}}
@php
    $page = \App\Http\ErrorPage::for(request(), $exception ?? null);
    // Só o caminho: a página de manutenção é uma só para todos os domínios.
    $font = rescue(fn () => parse_url(Vite::asset('resources/fonts/archivo-ui.woff2'), PHP_URL_PATH), null, false);
@endphp
<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <meta name="robots" content="noindex">
    <meta name="theme-color" content="#ffc72c">
    <title>{{ $page['title'] }}{{ $page['name'] ? ' · '.$page['name'] : '' }}</title>
    <link rel="icon" href="/favicon.ico" sizes="32x32">
    <link rel="icon" href="/marca/icone.svg" type="image/svg+xml">
    <style>
        @if ($font) @font-face { font-family: 'Archivo UI'; src: url('{{ $font }}') format('woff2'); font-weight: 100 900; font-display: swap; } @endif
        * { box-sizing: border-box; margin: 0; }
        body { min-height: 100vh; min-height: 100dvh; display: flex; flex-direction: column; background: #fff; color: #1a1a1a; font: 400 1rem/1.5 'Archivo UI', -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, Helvetica, Arial, sans-serif; }
        header { background: #ffc72c; padding: calc(env(safe-area-inset-top) + 1rem) 1.5rem 1rem; text-align: center; font-weight: 800; }
        main { flex: 1; display: flex; flex-direction: column; align-items: center; justify-content: center; padding: 3rem 1.5rem; text-align: center; }
        h1 { max-width: 24rem; font-size: 1.75rem; font-weight: 800; line-height: 1.15; letter-spacing: -.018em; text-wrap: balance; }
        main > p { max-width: 24rem; margin-top: .75rem; color: #5c5c5c; text-wrap: pretty; }
        nav { display: flex; flex-direction: column; gap: .75rem; width: 100%; max-width: 20rem; margin-top: 2rem; }
        a { display: block; border: 1.5px solid #1a1a1a; border-radius: 999px; padding: .8rem 1.5rem; color: #1a1a1a; font-weight: 700; text-decoration: none; }
        a:hover { background: #f4f4f5; }
        a:first-child { border-color: #ffc72c; background: #ffc72c; }
        a:first-child:hover { border-color: #ffd75e; background: #ffd75e; }
        a:focus-visible { outline: 3px solid #1a1a1a; outline-offset: 2px; }
        footer { padding: 0 1.5rem calc(env(safe-area-inset-bottom) + 1.5rem); text-align: center; }
        footer img { height: 1.75rem; width: auto; }
        footer small { display: block; margin-top: .5rem; color: #5c5c5c; font-size: .75rem; }
    </style>
</head>
<body>
    @if ($page['name'])
        <header>{{ $page['name'] }}</header>
    @endif
    <main data-error-page>
        <h1>{{ $page['title'] }}</h1>
        <p>{{ $page['text'] }}</p>
        @if ($page['actions'])
            <nav>
                @foreach ($page['actions'] as [$label, $url])
                    <a href="{{ $url }}">{{ $label }}</a>
                @endforeach
            </nav>
        @endif
    </main>
    <footer>
        <img src="/marca/commy.svg" width="500" height="164" alt="{{ config('app.name') }}">
        <small>Erro {{ $page['status'] }}</small>
    </footer>
</body>
</html>
