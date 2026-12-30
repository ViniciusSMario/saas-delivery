# Design do painel, do garçom, do entregador e do cardápio

Vale para tudo que usa `resources/css/app.css`: painel do estabelecimento, modo app do garçom e do
entregador, cardápio online e admin da plataforma. O site (página inicial, cadastro, entrada, termos)
tem direção própria, no [`DESIGN.md`](../DESIGN.md) da raiz.

É um design de app de pedidos: branco, uma cor forte para agir e números grandes. A referência é o
"Lifestyle & Consumo" do pacote Trato Fino, **só como estilo**: nada de logotipo, nome, foto ou texto
da marca que inspirou.

## Regras

1. **Amarelo é a ação.** Botão principal, item ativo do menu, escolha marcada. Um por bloco.
2. **Sobre o amarelo, texto escuro** (`on-primary`). Amarelo nunca é cor de texto em fundo branco:
   não dá leitura. Para isso existem `warning-ink` e o vermelho dos links.
3. **Vermelho é oferta e urgência:** "mais pedido", atraso, conta pedida, excluir.
4. **O resto é neutro.** Cartão branco com linha fina, sem sombra. Sombra só no que flutua: barra do
   carrinho, avisos, folhas e janelas.
5. **Nenhuma cor, letra ou canto solto na tela.** Só as variáveis do `@theme`. A paleta padrão do
   Tailwind está desligada: `bg-red-500` não gera nada (nem erro).
6. **Ícone de traço** (`<x-icon>`), nunca emoji.
7. **Desligado, cancelado ou esgotado** usa a classe `dim`: texto cinza que ainda se lê e foto sem cor.
   Não use `opacity-*` em texto.

## Variáveis

| Papel | Nome | Valor |
|---|---|---|
| Fundo / superfície / linha | `white` `surface` `line` | `#ffffff` `#f4f4f5` `#e3e3e5` |
| Texto / apoio | `ink` `muted` | `#1a1a1a` `#5c5c5c` |
| Ação (e pressionado, claro, fundo) | `primary` `-press` `-light` `-tint` | `#ffc72c` `#e6b015` `#ffd75e` `#fffbee` |
| Oferta e urgência | `accent` `-press` `-deep` `-tint` | `#da291c` `#b71f14` `#b0210e` `#fceeed` |
| Deu certo / atenção / informação | `success` `warning` `info` | `#2b8a3e` `#e6a700` `#2e6db4` |
| Fundo escuro (topo do admin, vendas do dia) | `night` `-1` `-2` | `#121212` `#1c1c1e` `#2a2a2a` |

- **Letra:** Archivo (`resources/fonts/archivo-ui.woff2`, no próprio servidor). Títulos em peso 900.
- **Cantos:** cartão 16 px, campo e opção 12 px, chip 8 px, bandeirinha 6 px, folha 20 px, botão em pílula.
- `faint` não passa no contraste para texto: só para enfeite e botão desativado.

## Onde o projeto se afasta do pacote

O pacote tem um `DESIGN.md` (a regra) e um `tokens.css` (o ponto de partida), e eles discordam em três
pontos. Vale o `DESIGN.md`: letra Archivo em vez de Inter, texto `#1a1a1a` sobre o amarelo em vez de
`#111111`, cartão de 16 px em vez de 12.

Ficou de fora, de propósito: o botão redondo central na barra de abas (criaria uma função nova) e o
modo escuro (o sistema não tem).

## Avisos com som

O cartão de aviso é o mesmo no painel e nos apps (`partials/alarm-header`): topo amarelo, uma linha por
item e o botão que resolve. Cada tipo tem um toque próprio, para reconhecer sem olhar
(`resources/js/alarm.js`). Nas telas de cobrança (comanda, PDV e página do pedido) ele encolhe para uma pílula no centro,
para nunca cobrir "Fechar conta" e "Finalizar pedido".

## Ao mudar uma tela

Confira em 360 e 1440 px: sem rolagem lateral, texto com contraste de 4,5 ou mais, e os estados de
foco, desativado, vazio, carregando e erro. Em grade, coluna que tem tabela ou texto comprido precisa
de `min-w-0`, senão estica a página no celular.

## Origem

Baseado em [awesome-ios-design-md](https://github.com/meliwat/awesome-ios-design-md), licença MIT,
Copyright (c) 2026 Muhammed Eliwat. Nomes e marcas pertencem aos seus donos.

## Menu lateral

- Recolhido (`data-collapsed` no `[data-sidebar]`, cookie `menu_recolhido`), mostra só os ícones. Item novo no menu precisa de `data-tip` com o nome e do texto dentro de um `<span>` com `lg:group-data-collapsed/menu:sr-only`.
- A largura está em `--menu` (`app.css`): o que fica preso ao lado do menu usa `lg:left-(--menu)`, nunca um número fixo.
- Lista que não pode voltar ao topo ao trocar de tela leva `data-keep-scroll="nome"`, e o item da tela atual, `aria-current="page"`.
