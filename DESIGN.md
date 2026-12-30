# Direção visual do site

Vale para a página inicial (`/`), o cadastro, a entrada (restaurante e admin da plataforma) e os textos legais. O painel e o cardápio seguem o `resources/css/app.css`.

Onde fica:

- **Comum a todas:** `resources/css/mundo.css` (letras, cores, papel, trilho, botões), `resources/views/partials/site-topo.blade.php`, `resources/fonts/` e `public/site/`.
- **Página inicial:** `resources/views/central/home.blade.php`, layout `layouts.landing`, `resources/css/landing.css` e `resources/js/landing.js`.
- **As outras:** `resources/css/site.css`, com os layouts `layouts.site` (cadastro, conta criada, termos, privacidade) e `layouts.guest` (entrar, senha, verificação em duas etapas, convite).

## 1. A história

- **Para quem:** dono de pizzaria, lanchonete ou restaurante, no celular, com pressa. Desconfia de comissão, de ter que cadastrar tudo e de contrato.
- **Frase do topo:** "Receba pedidos sem pagar comissão." Alternativas: "Seu delivery próprio, sem comissão por pedido." e "O pedido cai na cozinha, a comissão não."
- **Ação:** testar grátis (`/cadastro`). Só o botão do topo leva `data-cta="principal"`; os outros levam `data-cta`.
- **Prova:** telas do sistema de verdade e um pedido que a pessoa faz ali mesmo. Não há depoimento, número de clientes nem nota, porque ainda não existem. Não invente: quando houver, entram logo depois do pedido de brincadeira.

| Capítulo | Responde | Como |
|---|---|---|
| Topo | É para mim? | Painel, cardápio e comanda pendurados no trilho |
| Pedido de brincadeira | Funciona mesmo? | O pedido sai do celular e a comanda cai na cozinha |
| Uma sexta cheia | O que ele faz? | Uma noite em cinco horários, na bobina da impressora |
| A conta | Quanto eu ganho? | Os números do visitante, no recibo |
| Planos | Quanto custa? | Comandas no trilho, lidas do banco |
| Conversa | E se der errado? | As quatro dúvidas de sempre |
| Rodapé | Quanto pago hoje? | Cupom que fecha em R$ 0,00 |

## 2. O mundo: o trilho de comandas da cozinha

- **Comanda** (`.papel`): papel térmico com corte serrilhado embaixo. É o cartão da página. Sempre pendurada num trilho ou saindo de algum lugar.
- **Trilho** (`.trilho`): a régua de inox. É a costura entre partes; nunca use linha de 1px para separar seções.
- **Bobina** (`.noite .miolo::before`): entra por cima da seção escura e sai rasgada por baixo.
- **Via amarela** (`.conta`): a segunda via do bloco, termina no corte.
- **Azulejo** (`--azulejo`): textura de fundo, bem fraca, em todas as cores.
- **Tomate**: o mascote. Fica sentado na borda da cozinha e pula quando o pedido sai. Aparece uma vez só.

Travas: sem vidro, sem brilho neon, sem ícone dentro de círculo, sem emoji, sem três cartões iguais lado a lado, sem título todo em maiúsculas.

## 3. Cores (use a variável, nunca o código solto)

| Variável | Valor | Papel |
|---|---|---|
| `--tomate` | `#ee5729` | painel do topo e rodapé |
| `--acao` | `#c8401a` | botão que leva ao cadastro |
| `--fundo` | `#e9ede8` | azulejo claro, fundo da página |
| `--papel` | `#fffefb` | comandas |
| `--amarelo` | `#ffd23f` | via amarela, destaque |
| `--tinta` / `--tinta-2` | `#240f08` / `#5f4238` | texto |
| `--noite` / `--claro` | `#1b0c07` / `#fff4ee` | cozinha e texto sobre ela |

**Marca.** A logo é o nome Commy com a seta amarela em forma de sorriso. Use `<x-marca>`, nunca o nome digitado no lugar dela:

- em cores (`#d9291c`, `#ffc42b`, `#181818`) só sobre branco ou quase branco: folha, painel, cardápio, e-mail;
- `<x-marca negativo>` (letras e ponto brancos, seta amarela) sobre o tomate e o preto. O vermelho da logo some no tomate;
- não estique, não incline, não mude as cores nem separe a seta. Altura mínima de 24px; abaixo disso, use o ícone;
- os arquivos ficam em `public/marca/` (vetor da logo, ícone, PNG do e-mail) e em `public/favicon.ico`. O ícone é o C da logo com a seta; em 16px, só o C.

O restaurante vem primeiro nas telas dele: no painel, na entrada e no cardápio a logo do sistema só assina, pequena, no fim. O app instalado no celular leva o ícone do restaurante.

O branco do título sobre o tomate tem 3,3:1. É o mínimo para letra grande: não clareie o painel e não ponha texto pequeno branco ali.

## 4. Letra

- **Archivo** (peso 400 a 850, largura 64 a 100): títulos estreitos e pesados, texto na largura normal. Corpo de 17px.
- **Sometype Mono**: só dentro das comandas.
- Escala 1,25 a partir de 17px. O arquivo da Archivo foi recortado para latim e para essas faixas; se precisar de outro peso, gere de novo. Licenças em `resources/fonts/LICENCAS.txt`.

## 5. Texto

- Frase curta, como se fala no balcão. Topo com até 35 palavras, seção com até 90.
- Botão diz o que acontece.
- Só prometa o que o sistema faz. **Não prometa nota fiscal** enquanto ela não for enviada à SEFAZ.
- Preços, limites e dias de teste vêm do banco (`Plan::available()`). Não escreva valor na página.

## 6. Imagens

- `public/site/` tem as telas do sistema com um restaurante fictício, sem dado de cliente. Ao trocar uma tela, mantenha a medida e o formato WebP.
- Fotos do Pexels (uso livre): 31596394 (margherita), 15491639 (calabresa), 14510445 (suco), 10260552 (massa e forno).
- `compartilhar.jpg` (1200×630) aparece ao mandar o link no WhatsApp. Refaça se mudar o topo.

## 7. Cadastro, entrada e textos legais

- O `site.css` carrega depois do `app.css` e veste as mesmas classes (`input`, `btn-primary`, `label`...). Tudo fica preso a `.site`, no `<body>`: solto, mudaria o painel.
- Uma folha pendurada no trilho por página, e no máximo uma menor ao lado (resumo do teste, índice das cláusulas).
- Dentro da folha a letra é a Archivo; a de máquina fica nos títulos de grupo e nas comandas.
- O tomate só aparece onde há pouco a ler: entrada (fecha os olhos enquanto se digita a senha), conta criada e e-mail confirmado.
- Na entrada, o botão aparece sem rolar em 360×640.
- O índice dos termos sai dos `<h2>N. Título</h2>` do texto (`components/legal-page.blade.php`): mantenha esse formato.

## 8. Antes de publicar uma mudança

1. Olhe em 360, 390 e 1440px. Nada rola para o lado.
2. O botão principal aparece inteiro na primeira tela de 360×640.
3. Faça o pedido de brincadeira até o fim, com o mouse e só com o teclado.
4. Texto com 4,5:1 de contraste; letra grande com 3:1.
5. Com "reduzir movimento" ligado, nada se mexe.

Feito com as skills chicote, cara-propria, pagecraft e estilo-mongarde. Inspirado no estilo de Matheus Mongarde (deidegraca.com.br); textos, mascote e metáfora são próprios.
