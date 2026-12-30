{{--
    Cupons de bobina em HTML: um .ticket por via, cada um impresso como uma folha do tamanho exato
    (resources/js/print.js). O tamanho da letra e a largura estão no app.css.
    $tickets: list<array{lines, columns, copies?, job?}>
--}}
@foreach ($tickets as $ticket)
    @for ($copy = 0; $copy < max(1, $ticket['copies'] ?? 1); $copy++)
        <div class="ticket" data-columns="{{ $ticket['columns'] }}" @isset($ticket['job']) data-job="{{ $ticket['job'] }}" @endisset>
            @foreach ($ticket['lines'] as $line)
                @php($indent = min(8, strspn($line['text'], ' ')))
                @if ($line['style'] === 'rule' || preg_match('/^[-=]{10,}$/', $line['text']))
                    <hr @class(['ticket-double' => str_starts_with($line['text'], '=')])>
                @elseif (isset($line['right']))
                    <p @class(['ticket-pair', "ticket-{$line['style']}"]) @style(["padding-left: {$indent}ch" => $indent])><span>{{ trim($line['text']) }}</span><span>{{ $line['right'] }}</span></p>
                @else
                    <p @class(["ticket-{$line['style']}", 'ticket-center' => $line['align'] === 'center']) @style(["padding-left: {$indent}ch" => $indent])>{{ trim($line['text']) }}</p>
                @endif
            @endforeach
        </div>
    @endfor
@endforeach
