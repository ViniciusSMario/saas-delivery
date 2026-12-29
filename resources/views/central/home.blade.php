{{--
    Site do sistema (landing). Direção visual, tokens e regras: DESIGN.md.
    Metáfora: o trilho de comandas da cozinha. Estilos em resources/css/landing.css, sem Tailwind.
    As telas em public/site são do sistema de verdade, com um restaurante fictício.
--}}
@php
    use App\Platform\Models\Plan;

    $trial = (int) ($plans->min('trial_days') ?? 14);
    $cta = "Testar {$trial} dias grátis";
    $cheapest = $plans->first();
    $menu = [
        ['margherita', 'Margherita', 4990],
        ['calabresa', 'Calabresa', 5290],
        ['suco', 'Suco de laranja', 1200],
    ];
    $calc = $plans->map(fn (Plan $plan) => ['name' => $plan->name, 'cents' => (int) $plan->price_cents, 'orders' => $plan->limit('orders_per_month')])->values();
@endphp
<x-layouts.landing :cta="$cta" :plans="$plans">
    <section class="capa" id="conteudo">
        <div class="hero miolo">
            <h1>Receba pedidos <span>sem pagar comissão.</span></h1>
            <p class="apoio">Cardápio online, cozinha, mesas e caixa num lugar só, por mensalidade fixa.</p>
            <div class="acoes">
                <a href="{{ route('signup.create') }}" class="botao botao-tinta" data-cta="principal">{{ $cta }}</a>
                <a href="#pedido" class="botao botao-contorno" data-cta>Fazer um pedido aqui</a>
            </div>
            <p class="miudo">Sem cartão. Sem multa para sair.</p>
        </div>

        <div class="cena" aria-label="Telas do sistema penduradas no trilho de comandas da cozinha">
            <div class="trilho" aria-hidden="true"></div>
            <div class="miolo cena-pecas">
                <figure class="peca peca-painel">
                    <img src="/site/painel-1440.webp" srcset="/site/painel-800.webp 800w, /site/painel-1440.webp 1440w" sizes="(min-width: 900px) 70vw, 1px" width="1440" height="900" alt="Painel de pedidos com as colunas Recebido, Em preparo, Pronto e Saiu para entrega" loading="lazy">
                </figure>
                <figure class="peca peca-fone">
                    <img src="/site/cardapio.webp" width="560" height="1212" alt="Cardápio online da Pizzaria Modelo no celular, com foto da pizza margherita">
                </figure>
                <div class="peca peca-via">
                    <div class="papel">
                        <p class="papel-numero">#15</p>
                        <p class="papel-centro">ENTREGA · JD. AMÉRICA</p>
                        <ul class="papel-itens">
                            <li><b>1</b> Margherita <small>borda catupiry</small></li>
                            <li><b>1</b> Calabresa <small>bem assada</small></li>
                            <li><b>1</b> Refrigerante 2 L</li>
                        </ul>
                        <p class="papel-linha"><span>Total</span><span>131,80</span></p>
                        <p class="papel-linha papel-forte"><span>Comissão</span><span>0,00</span></p>
                    </div>
                </div>
            </div>
        </div>
    </section>

    {{-- O visitante faz um pedido de brincadeira e vê a comanda cair na cozinha. --}}
    <section class="demo miolo" id="pedido">
        <div class="cabeca">
            <h2>Peça uma pizza. Veja a cozinha receber.</h2>
            <p>É de brincadeira: nada é cobrado nem enviado.</p>
        </div>
        <div class="palco" data-demo data-passo="pedir">
            <div class="fone">
                <div class="fone-tela">
                    <p class="fone-loja"><b>Pizzaria Modelo</b><span>Aberto agora</span></p>
                    <div class="fone-menu" data-quando="pedir">
                        @foreach ($menu as [$photo, $name, $cents])
                            <div class="fone-item">
                                <img src="/site/{{ $photo }}.webp" width="240" height="240" alt="" loading="lazy">
                                <p><b>{{ $name }}</b><span>R$ {{ number_format($cents / 100, 2, ',', '.') }}</span></p>
                                <button type="button" data-item="{{ $name }}" data-cents="{{ $cents }}" aria-label="Pôr {{ $name }} no pedido"><span data-qtd></span><x-icon name="plus" stroke="2.6" /></button>
                            </div>
                        @endforeach
                        <button type="button" class="botao botao-acao" data-enviar disabled><span>Enviar pedido</span> <span data-soma>R$ 0,00</span></button>
                    </div>
                    <ol class="fone-etapas" data-quando="acompanhar" hidden>
                        <li data-etapa="aceitar"><b>Pedido recebido</b><span>O restaurante já viu</span></li>
                        <li data-etapa="preparar"><b>Em preparo</b><span>Na cozinha</span></li>
                        <li data-etapa="sair"><b>Saiu para entrega</b><span>Chegando aí</span></li>
                    </ol>
                </div>
            </div>

            <div class="cozinha">
                <img class="tomate" src="/site/tomate.webp" data-feliz="/site/tomate-feliz.webp" width="320" height="339" alt="" loading="lazy">
                <div class="trilho" aria-hidden="true"></div>
                <div class="cozinha-corpo">
                    <div class="cozinha-via">
                        <p class="cozinha-vazia" data-vazia>A comanda cai aqui</p>
                        <div class="papel-saida" data-via hidden>
                            <div class="papel">
                                <p class="papel-numero">#17</p>
                                <p class="papel-centro">ENTREGA · CENTRO</p>
                                <ul class="papel-itens" data-itens></ul>
                                <p class="papel-linha"><span>Total</span><span data-total></span></p>
                                <p class="papel-centro">PIX NA ENTREGA</p>
                            </div>
                        </div>
                    </div>
                    <div class="cozinha-acao" aria-live="polite">
                        <p class="cozinha-fala" data-fala tabindex="-1">Escolha algo no cardápio e envie o pedido.</p>
                        <button type="button" class="botao botao-acao" data-avancar hidden></button>
                        <div data-fim hidden>
                            <p class="cozinha-zero">R$ 0,00 <span>de comissão neste pedido</span></p>
                            <a href="{{ route('signup.create') }}" class="botao botao-acao" data-cta>Quero no meu restaurante</a>
                            <button type="button" class="link" data-de-novo>Pedir outra vez</button>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </section>

    {{-- Uma noite inteira, impressa na bobina. --}}
    <section class="noite" id="noite">
        <picture class="noite-foto" aria-hidden="true">
            <source media="(max-width: 700px)" srcset="/site/forno-700.webp">
            <img src="/site/forno-1400.webp" width="1400" height="2100" alt="" loading="lazy">
        </picture>
        <div class="miolo">
            <h2>Uma sexta cheia, do primeiro pedido ao caixa.</h2>
            <ol class="bobina">
                <li>
                    <time datetime="18:40">18:40</time>
                    <div class="hora-texto"><h3>O cliente pede pelo seu link.</h3><p>Com foto, adicionais e a taxa do bairro já somada.</p></div>
                    <figure class="visual visual-fones"><img src="/site/produto.webp" width="560" height="1212" alt="Pizza margherita aberta no cardápio, com a borda catupiry somada ao preço" loading="lazy"><img src="/site/sacola.webp" width="560" height="1212" alt="Sacola do cliente com a escolha entre entrega e retirada" loading="lazy"></figure>
                </li>
                <li>
                    <time datetime="18:41">18:41</time>
                    <div class="hora-texto"><h3>A cozinha ouve na hora.</h3><p>O painel toca, conta a espera e imprime por setor.</p></div>
                    <figure class="visual visual-largo"><img src="/site/cozinha.webp" width="1200" height="840" alt="Painel de pedidos da cozinha com o tempo de espera de cada pedido" loading="lazy"></figure>
                </li>
                <li>
                    <time datetime="19:15">19:15</time>
                    <div class="hora-texto"><h3>O entregador sai com a rota.</h3><p>E o cliente acompanha sozinho, sem ligar para perguntar.</p></div>
                    <figure class="visual visual-fones"><img src="/site/entregas.webp" width="560" height="1212" alt="Tela do entregador com endereço, valor a cobrar e botão de rota" loading="lazy"><img src="/site/acompanhar.webp" width="560" height="1212" alt="Tela do cliente mostrando que o pedido saiu para entrega" loading="lazy"></figure>
                </li>
                <li>
                    <time datetime="21:00">21:00</time>
                    <div class="hora-texto"><h3>O salão roda junto.</h3><p>Mesa, comanda, conta dividida e pedido por QR code.</p></div>
                    <figure class="visual visual-largo"><img src="/site/mesas.webp" width="1200" height="546" alt="Mapa de mesas com valor e tempo de cada mesa ocupada" loading="lazy"></figure>
                </li>
                <li>
                    <time datetime="23:50">23:50</time>
                    <div class="hora-texto"><h3>O caixa fecha conferido.</h3><p>Você conta o dinheiro. O sistema mostra a diferença.</p></div>
                    <figure class="visual visual-largo"><img src="/site/caixa.webp" width="1200" height="676" alt="Tela do caixa com o esperado em dinheiro, Pix e cartões" loading="lazy"></figure>
                </li>
            </ol>
        </div>
    </section>

    @if ($cheapest)
        {{-- A conta da comissão, com os números do visitante. --}}
        <section class="conta" data-conta data-planos="{{ $calc->toJson() }}">
            <div class="miolo conta-grade">
                <div class="conta-campos">
                    <h2>Quanto a comissão leva por mês?</h2>
                    <label>Pedidos por mês <output data-de="pedidos">300</output><input type="range" name="pedidos" min="50" max="3000" step="50" value="300"></label>
                    <label>Valor médio do pedido <output data-de="medio">R$ 60</output><input type="range" name="medio" min="20" max="150" step="5" value="60"></label>
                    <label>Comissão que você paga hoje <output data-de="taxa">12%</output><input type="range" name="taxa" min="5" max="30" step="1" value="12"></label>
                </div>
                <div class="papel-saida conta-papel">
                    <div class="papel" aria-live="polite">
                        <p class="papel-centro">EXEMPLO COM OS SEUS NÚMEROS</p>
                        <p class="papel-linha"><span>Vendas</span><span data-vendas>18.000,00</span></p>
                        <p class="papel-linha"><span>Comissão</span><span data-comissao>-2.160,00</span></p>
                        <p class="papel-linha"><span>Aqui: <span data-plano>{{ $cheapest->name }}</span></span><span data-mensal>{{ number_format($cheapest->price_cents / 100, 2, ',', '.') }}</span></p>
                        <p class="papel-total"><span data-rotulo>Fica com você</span><strong data-fica>R$ {{ number_format(2160 - $cheapest->price_cents / 100, 2, ',', '.') }}</strong><span>por mês</span></p>
                    </div>
                </div>
            </div>
        </section>

        <section class="planos" id="planos">
            <div class="cabeca miolo">
                <h2>Escolha pelo tamanho da casa.</h2>
                <p>{{ $trial }} dias grátis. Depois, Pix, boleto ou cartão.</p>
            </div>
            <div class="trilho" aria-hidden="true"></div>
            <div @class(['vias', 'vias-tres' => $plans->count() === 3])>
                @foreach ($plans as $plan)
                    @php($featured = $loop->count === 3 ? $loop->index === 1 : $loop->first)
                    <article @class(['papel-saida', 'via-destaque' => $featured])>
                        <div class="papel">
                            @if ($featured)<p class="via-selo">Nossa indicação</p>@endif
                            <h3>{{ $plan->name }}</h3>
                            <p class="via-preco"><span>R$</span> {{ number_format($plan->price_cents / 100, 2, ',', '.') }}</p>
                            <p class="papel-centro">POR MÊS</p>
                            <dl>
                                @foreach (Plan::LIMIT_LABELS as $key => [$label])
                                    <div><dt>{{ ucfirst(str_replace(' por ', '/', $label)) }}</dt><dd>{{ $plan->limit($key) === null ? 'ilimitado' : number_format($plan->limit($key), 0, ',', '.') }}</dd></div>
                                @endforeach
                                @foreach (['stock' => 'Estoque', 'finance' => 'Financeiro', 'custom_domain' => 'Domínio próprio'] as $key => $label)
                                    <div @class(['via-nao' => ! $plan->hasFeature($key)])><dt>{{ $label }}</dt><dd>{{ $plan->hasFeature($key) ? 'sim' : 'não' }}</dd></div>
                                @endforeach
                            </dl>
                            <a href="{{ route('signup.create', ['plano' => $plan->slug]) }}" @class(['botao', 'botao-acao' => $featured, 'botao-contorno' => ! $featured]) data-cta>Testar {{ $plan->name }}</a>
                        </div>
                    </article>
                @endforeach
            </div>
        </section>
    @endif

    <section class="duvidas miolo">
        <h2>O que todo dono pergunta antes.</h2>
        <dl class="conversa">
            <div><dt>Vou cadastrar tudo na mão?</dt><dd>Não. Importe sua planilha ou comece por um cardápio pronto de pizzaria, hamburgueria, açaí ou marmita.</dd></div>
            <div><dt>Preciso comprar equipamento?</dt><dd>Não. Abre no celular, no tablet ou no computador que você já tem. Impressora é opcional.</dd></div>
            <div><dt>O dinheiro passa por vocês?</dt><dd>Não. O cliente paga direto a você: Pix, cartão ou dinheiro.</dd></div>
            <div><dt>E se eu não gostar?</dt><dd>Cancele na tela, sem multa, e leve seus dados.</dd></div>
        </dl>
    </section>

    <footer class="rodape">
        <div class="papel-saida rodape-papel">
            <div class="papel">
                <h2>Abra a casa hoje.</h2>
                <p class="papel-linha"><span>Teste, {{ $trial }} dias</span><span>0,00</span></p>
                <p class="papel-linha"><span>Cartão de crédito</span><span>não pede</span></p>
                <p class="papel-linha"><span>Multa para sair</span><span>0,00</span></p>
                <p class="papel-total"><span>Total hoje</span><strong>R$ 0,00</strong></p>
                <a href="{{ route('signup.create') }}" class="botao botao-acao" data-cta>{{ $cta }}</a>
            </div>
        </div>
        <div class="miolo rodape-pe">
            <a href="{{ route('home') }}"><x-marca negativo class="marca-logo" /></a>
            <p>© {{ now()->year }} {{ config('app.name') }}. Telas com um restaurante fictício. Fotos: Pexels.</p>
            <nav aria-label="Rodapé">
                <a href="{{ route('legal.terms') }}">Termos de uso</a>
                <a href="{{ route('legal.privacy') }}">Privacidade</a>
            </nav>
        </div>
    </footer>
</x-layouts.landing>
