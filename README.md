# Commy

SaaS multi-tenant para restaurantes: Laravel 12, Livewire 3, PostgreSQL 17 (um schema por estabelecimento), Redis e Docker.

Entregue até agora:

- **Fase 1 (Fundação):** camada de tenancy, comandos `tenants:*` e suíte de isolamento.
- **Fase 2 (Acesso e estabelecimento):** login, recuperação de senha, usuários, perfis e permissões, auditoria, dados do estabelecimento, horários e configurações. Admin da plataforma com 2FA, lista, criação, suspensão e reativação de estabelecimentos.

- **Fase 3 (Cardápio):** categorias, produtos com fotos e código de PDV, grupos de adicionais, combos e cardápio público (vitrine).

- **Fase 4 (Pedidos e balcão):** pedido online pelo cardápio (carrinho, checkout e acompanhamento), venda de balcão e painel de pedidos com status.

- **Fase 5 (Mesas e PDV):** mesas e comandas, PDV com busca rápida e caixa (abertura, sangria, suprimento, fechamento com conferência).

- **Fase 6 (Estoque):** insumos, movimentações (compra, venda, perda, ajuste), ficha técnica com custo e margem, e baixa automática na venda.

- **Fase 7 (Clientes, financeiro e dashboard):** cadastro de clientes com histórico e LGPD, contas a pagar e receber integradas ao caixa e ao estoque, painel do dia e relatórios com exportação CSV.

- **Fase 8 (Interface):** cardápio online como app web (mobile first, navegação inferior, folha de produto, busca, "meus pedidos" e instalável na tela inicial) e painel padronizado (design system, ícones, barra lateral, cozinha com tempo de espera e tela cheia).

- **Fase 9 (Operação da plataforma):** backup diário e restauração por estabelecimento, exclusão com carência, site com planos, cadastro self-service com teste grátis, limites por plano e cobrança recorrente (Asaas ou gateway de teste).

- **Fase 11 (Produção):** imagens Docker de produção com HTTPS automático (Caddy, certificado sob demanda), deploy por script e GitHub Actions, backups fora do servidor e do banco inteiro, Sentry, acesso de suporte auditado, domínio próprio e papel do PostgreSQL por estabelecimento. Guia em [docs/PRODUCAO.md](docs/PRODUCAO.md).

- **Fase 10 (Operação do restaurante):** impressão na cozinha por setor (estação no navegador ou impressora de rede), entregas com taxa por bairro, tela do entregador e rota no mapa, e avisos ao cliente pelo WhatsApp.

## Subir o ambiente

```bash
cp .env.example .env
docker compose build
docker compose run --rm app composer install
docker compose run --rm -u root app php artisan key:generate
docker compose up -d
docker compose exec app php artisan central:migrate --seed
```

| Serviço | Endereço |
|---|---|
| Site central | http://localhost:8080 |
| Admin da plataforma | http://admin.localhost:8080 |
| Estabelecimento | http://&lt;slug&gt;.localhost:8080 |
| Mailpit (e-mails) | http://localhost:8025 |
| PostgreSQL (DBeaver etc.) | localhost:5433, usuário `saas`, senha `secret`, bancos `saas` e `saas_test` |

Use a pasta dentro do Ubuntu (WSL), com a integração WSL do Docker Desktop ligada. O `www-data` dos containers PHP usa o uid/gid 1000, o mesmo do seu usuário; se o seu for outro, rode `UID=$(id -u) GID=$(id -g) docker compose build`. `vendor/` e `node_modules/` ficam em volumes Docker. Rode `composer` e `artisan` sempre dentro do container. Navegadores resolvem `*.localhost` sozinhos, sem editar o `hosts`.

## Primeiro acesso

**Admin da plataforma** (equipe do SaaS):

```bash
docker compose exec app php artisan platform:create-user voce@exemplo.com "Seu Nome"
```

Entre em http://admin.localhost:8080. No primeiro login, escaneie o QR code com um app autenticador (Google Authenticator, Authy, 1Password...). O 2FA é obrigatório. Perfis: `admin` (gerencia estabelecimentos) e `support` (só consulta, `--role=support`).

**Estabelecimento com dono:** pelo admin (botão "Novo estabelecimento") ou pelo terminal:

```bash
docker compose exec app php artisan tenants:create pizzaria "Pizzaria Exemplo" --owner-email=dono@pizzaria.test --owner-name="Dono"
```

O dono recebe um e-mail com o link para definir a senha. Em desenvolvimento, o e-mail aparece no Mailpit (http://localhost:8025). Depois, ele entra em `http://pizzaria.localhost:8080/login`. Para um tenant que ainda não tem usuários:

```bash
docker compose exec app php artisan tenants:invite-user pizzaria outro@pizzaria.test "Nome" --role=dono
```

- **Primeiros passos** (`/primeiros-passos`, `establishment.manage`; `App\Modules\Establishment\Onboarding`): no primeiro acesso do dono (restaurante sem produto nem pedido) o Início abre o assistente sozinho; quem já usa o sistema e a equipe em modo suporte nunca são levados para lá. Oito etapas, cada uma salvando de verdade:
  1. **Sua loja:** nome, telefone com máscara, endereço pelo CEP (ViaCEP) e logo.
  2. **Horário:** atalhos ("todos os dias 18h às 23h30", "segunda a sábado 11h às 15h"...) e ajuste por dia.
  3. **Entrega e pagamento:** entrega e/ou retirada, taxa (ou link para os bairros), pedido mínimo, tempos estimados e formas de pagamento.
  4. **Cardápio:** importar planilha, cadastrar à mão ou um **modelo pronto** (pizzaria, hamburgueria, açaí, restaurante/marmitas, bar), que entra pelo importador e pode ser desfeito em Importar planilha.
  5. **Mesas** (opcional): cria as mesas 1 a N e leva aos QR codes.
  6. **Equipe** (opcional): convida gerente, caixa, cozinha, garçom ou entregador por e-mail.
  7. **Pedido de teste:** cria um pedido do cardápio online (vale fora do horário, sem pedido mínimo e sem cliente) para ver o alarme, o aceite e a impressão; ao encerrar, ele é cancelado e não entra nas vendas.
  8. **Divulgar:** link do cardápio, QR code para baixar e envio pelo WhatsApp.
- **Checklist no Início:** "Primeiros passos: 5 de 8", com barra de progresso e atalho para a próxima etapa, até concluir ou esconder. Cada etapa é conferida pelo estado real (telefone e endereço, horário alterado, configurações salvas, produto ativo, mesa, segundo usuário) ou marcada pelo assistente (pedido de teste, divulgação). O estado fica na configuração `onboarding`.

## Cardápio

- **Gestão** (permissão `menu.manage`, perfis Dono e Gerente): `/produtos`, `/categorias`, `/adicionais` e `/combos` no endereço do estabelecimento.
- **Vitrine pública:** `http://<slug>.localhost:8080/cardapio` ou `http://localhost:8080/cardapio/<slug>`. Mostra se está aberto agora, conforme o horário e o fuso do estabelecimento (turnos depois da meia-noite incluídos).
- **App do cardápio:** feito para o celular, com quatro abas na barra inferior (`#cardapio`, `#buscar`, `#pedidos`, `#loja`). O "voltar" do celular troca de aba e fecha a folha do produto. As categorias acompanham a rolagem. A busca roda no navegador, sem ida ao servidor. A aba Pedidos lista os pedidos feitos naquele aparelho (`localStorage`) com a situação atualizada por `/pedido/{token}/status`. O manifesto (`/cardapio/manifest.webmanifest`, em todas as páginas do cliente) permite "Adicionar à tela inicial". No computador, o app aparece como uma coluna centralizada.
- **Layout da vitrine:**
  - **Capa:** foto do topo enviada em Estabelecimento → "Foto de capa do cardápio" (`establishment.cover_path`, servida em `/cardapio/capa`); sem foto, fica o degradê da marca. O cartão da loja mostra entrega/retirada com o tempo estimado (Configurações).
  - **Barra fixa no topo:** busca (os resultados tomam o lugar das seções enquanto se digita), carrinho com a quantidade de itens e as categorias, que acompanham a rolagem.
  - **Vitrine com foto grande:** os produtos marcados como destaque; sem destaques, os **mais pedidos** (os 3 produtos mais vendidos nos últimos 30 dias, com pelo menos 3 unidades; cache de 10 minutos). Esses produtos levam o selo "Mais pedido" também na lista.
  - Cada produto mostra quantas unidades já estão no carrinho, e a barra "Ver carrinho" (com itens e total) fica sempre à vista no celular quando há itens.
- **Dinheiro** sempre em centavos (`bigint`), com `App\Support\Money` e o cast `MoneyCast`. O formulário aceita "39,90", "1.234,56" ou "R$ 9,90".
- **Busca** por parte do nome usa índice trigram (`pg_trgm`, schema `extensions`); o código do produto é buscado por igualdade. O código é único entre os produtos não excluídos.
- **Produto excluído** é soft delete: sai do cardápio, mas pedidos antigos continuam apontando para ele. **Esgotado** mantém o produto visível, sem permitir pedido. Combo com item indisponível sai do cardápio.
- **Fotos** ficam em `storage/app/tenants/<id>/products/<produto>/` (até 5 por produto) e são servidas por id, nunca por caminho vindo da URL.
- **Cardápio de demonstração:** `docker compose exec app php artisan tenants:seed --tenant=empresa1 --class="Database\Seeders\Tenant\DemoMenuSeeder"`
- **Importar cardápio por planilha** (Produtos → Importar planilha, `/produtos/importar`, `menu.manage`; `App\Modules\Menu\Import`):
  - **Modelo** em Excel (abas Produtos, Adicionais e Como preencher) ou CSV só de produtos. "Baixar meu cardápio" gera o cardápio atual no mesmo formato, para mudar preços e descrições em massa e importar de volta.
  - **Produtos:** Categoria, Nome e Preço obrigatórios; Descrição, Código, Disponível, Destaque, Adicionais (nomes dos grupos separados por `;`) e Foto. Os títulos podem variar ("Produto", "Valor (R$)", "Seção"...), o preço aceita "R$ 1.234,56", "29.9" ou número, e o CSV do Excel brasileiro (`;` e Windows-1252) é lido certo. Categoria que não existe é criada.
  - **Adicionais:** uma linha por opção (Grupo, Mínimo, Máximo, Opção, Preço); grupo existente ganha as opções novas e o preço atualizado (nenhuma é apagada).
  - **Fotos:** um .zip opcional; cada foto é achada pela coluna Foto, pelo código ou pelo nome do produto. Só JPG/PNG/WebP de até 4 MB, conferidos como imagem; produto que já tem foto não ganha outra. Até 500 fotos e 20 MB por envio (`config/livewire.php`).
  - **Já existe?** O produto é reconhecido pelo código ou, sem código, pelo nome. Modo "Atualizar" (célula em branco não muda nada) ou "Não mexer" (só cria os novos).
  - **Prévia antes de gravar:** totais, categorias e grupos novos, o que muda em cada produto ("preço: R$ 30,00 → R$ 32,00") e os erros por linha. Com erro, nada é gravado. Confirmar confere tudo de novo e grava numa transação só, dentro do limite de produtos do plano (até 1000 por planilha).
  - **Desfazer:** cada importação fica no histórico (`data_imports` com o tipo `menu`, e os registros em `data_import_items` com os valores de antes). A última pode ser desfeita: o que ela criou sai (produto já vendido fica só excluído) e o que alterou volta ao que era.

- **Importar dados** (Administração → Importar dados, `/importar-dados`; `App\Modules\Imports`): o mesmo fluxo da planilha do cardápio para **clientes**, **bairros e taxas**, **insumos do estoque** e **fichas técnicas**, cada um com a sua permissão (`customers.manage`, `settings.manage`, `stock.manage`). Modelo em Excel (com a aba Como preencher) ou CSV, "Baixar ... atuais" para editar em massa, prévia com erros por linha, modo atualizar ou só criar, gravação tudo ou nada e desfazer a última importação de cada tipo. Cada tipo implementa `TabularImport` e o `TabularImporter` faz a leitura, a transação e o histórico.
  - **Clientes:** reconhecidos pelo telefone (sem duplicar); e-mail e observações; endereço completo (rua, número e bairro) entra como mais um endereço. Ao desfazer, quem já fez pedido depois da importação fica.
  - **Bairros:** taxa, pedido mínimo, tempo e ativo, pelo nome; avisa quando a entrega ainda está com taxa única.
  - **Insumos:** unidade (un, kg, g, l, ml, também "quilo", "litro"...), mínimo, saldo e custo. O saldo passa pelo livro do estoque: insumo novo vira uma compra com o custo; existente, uma contagem. A unidade não muda depois de ter movimento ou ficha.
  - **Fichas técnicas:** uma linha por insumo de cada produto (pelo código ou nome) ou adicional (com o grupo se o nome se repete), em qualquer unidade compatível; as linhas de cada produto substituem a ficha dele.

## Pedidos

- **Pedido online:** no cardápio público, o cliente monta o carrinho (fica no navegador), escolhe entrega ou retirada e o pagamento na entrega (dinheiro com troco, Pix, cartão, vale). Depois acompanha o status em `.../cardapio/pedido/<token>`, que se atualiza sozinho. Funciona no subdomínio e em `localhost:8080/cardapio/<slug>`.
- **Alterar pedido feito**: até sair para entrega, quem atende inclui itens e quem pode cancelar tira (`/pedidos/{id}/alterar`, regra em `EditOrder`). O que já estava no pedido mantém o preço da venda; total, cupom, pagamento, caixa e estoque são acertados juntos. Pago antes: fica a receber ou a devolver só a diferença. A cozinha recebe um cupom com o que mudou, e o cliente vê na página do pedido.
- **Acompanhamento pelo cliente** (`.../cardapio/pedido/<token>`): etapas com o horário de cada uma, previsão de entrega ou de retirada (Configurações → "Tempo estimado de entrega/retirada"; com taxa por bairro vale o tempo do bairro; 0 esconde), o primeiro nome do entregador quando sai, e o contato da loja. Confere a situação a cada 10 s e ao voltar para a aba.
  - **Avisos no celular do cliente** (Web Push, sem conta) são o aviso principal: o convite "Receber avisos" fica no topo da página, pede a permissão e grava a inscrição em `order_push_subscriptions`, ligada só àquele pedido (até 5 aparelhos; `POST/DELETE .../pedido/<token>/avisos`, mesmos serviços de push permitidos da equipe). A cada etapa sai um aviso (aceito, pronto/pronto para retirada, saiu para entrega com o entregador e a previsão, entregue, cancelado com o motivo) pelo job `SendOrderPush`; tocar abre a página do pedido no mesmo endereço em que o cliente se inscreveu. Quando o pedido termina, as inscrições são apagadas. Quem aceitou uma vez naquele aparelho e restaurante não é perguntado de novo: o próximo pedido já se inscreve (`localStorage` `avisos:<restaurante>`, só na volta do envio, nunca ao abrir o link de outra pessoa); "Desligar" volta a perguntar. O aviso espera até 1 hora se o celular estiver sem internet (`PUSH_CUSTOMER_TTL`), e o envio é repetido uma vez se o serviço de push falhar. No painel de pedidos, nas entregas e na página do pedido, a equipe vê quem recebe avisos (`Order::customerGetsPush()`) e, na retirada pronta sem aviso, o botão de ligar. No iPhone, só com o cardápio adicionado à Tela de Início (iOS 16.4+); sem suporte, a página explica que se atualiza sozinha.
  - **Convite para instalar o cardápio** (`resources/js/menu-app.js`, `$store.device`): no topo do cardápio, conforme o aparelho. iPhone: "Quer que o iPhone avise do pedido?", com o passo a passo (o iPhone só avisa com o cardápio instalado, por isso o convite vem antes do pedido). Android: "Instalar" quando o navegador permite. Link aberto por dentro do Instagram ou Facebook: como abrir no navegador. App já instalado: ligar os avisos. Fechado, volta em 30 dias; a aba **Loja → No seu celular** guarda as mesmas opções. Não aparece no computador, na mesa (QR code) nem com os pedidos fechados.
- **Tudo é conferido no servidor** (`App\Modules\Orders\Actions\PlaceOrder`): preço, item ativo e não esgotado, regras de mínimo e máximo dos adicionais, horário de funcionamento, pedido mínimo, opções de entrega, troco e desconto (só no balcão, com a permissão `orders.discount`).
- **Preço que mudou na sacola:** ao abrir a sacola (site ou mesa), o navegador manda os itens para `POST .../cardapio/pedido/conferir` (`PlaceOrder::checkCart`), que devolve nome e preços de agora ou o motivo de o item não poder ser vendido. A tela atualiza o total, mostra o valor de antes e pede para tirar o item indisponível. No envio vai também a soma que o cliente viu (`seen_subtotal`): se os itens ficaram mais caros nesse meio-tempo, o pedido não entra e ele confere o novo total; se ficaram mais baratos, entra pelo preço novo. A taxa de entrega segue a mesma regra (`seen_fee`). No toque em enviar, uma tela cobre tudo (`partials/send-splash`) e mostra o resultado: pedido enviado, com o número, ou o motivo de não ter entrado. A sacola envia em JSON para a mesma rota do formulário; se a resposta não vier em 25 segundos, a tela oferece tentar de novo.
- **Reenvio não duplica:** o celular do cliente manda um código junto com o pedido (`orders.request_key`). Se a resposta se perder e ele enviar de novo em até 60 minutos, o servidor leva ao pedido que já entrou e avisa na tela. Vale também para o pedido pela mesa. Envios ao mesmo tempo do mesmo telefone passam um de cada vez.
- **Correção de pedido concluído** (página do pedido, até 7 dias depois; não vale para mesa, que é paga na comanda): "Cancelar pedido" (`orders.cancel`) estorna no caixa e tira a venda dos relatórios, sem avisar o cliente; "Trocar forma de pagamento" (`orders.manage` se ainda a receber, `cash.operate` se já recebido) tira o valor de uma forma e põe na outra. Se o caixa da venda já fechou, o acerto entra no que estiver aberto; sem caixa aberto, é recusado. Tudo fica na auditoria.
- **Tamanhos e sabores (meio a meio):** cada sabor é um produto; a categoria tem os tamanhos (`category_sizes`: nome, quantos sabores cabem, quanto da ficha técnica gasta) e a regra de preço (`flavor_price_rule`: média, que é o padrão, ou sabor mais caro). O preço em cada tamanho fica em `product_sizes`; produto sem nenhum continua com preço único. Tudo se cadastra em `/categorias/<id>/tamanhos`, no formulário do produto ou na coluna Tamanhos da planilha. `App\Modules\Menu\ItemChoice` confere e precifica a escolha para o cardápio online, o PDV, a mesa e o "pedir de novo". O pedido guarda o tamanho e os sabores (`order_item_flavors`); o estoque baixa a fração de cada sabor, e o relatório conta meia pizza como 0,5. Limites: os adicionais são os do primeiro sabor, com um preço só para todos os tamanhos, e o combo leva um sabor fixo.
- **Retrato:** o pedido copia nome, preço e adicionais do momento da venda. Mudar o cardápio depois não altera o histórico.
- **Número do pedido:** sequência do schema (`order_number_seq`), então cada estabelecimento começa do 1.
- **Painel** (`/pedidos`, permissão `orders.view`): colunas Recebido → Em preparo → Pronto → Saiu para entrega → Concluído. Atualiza a cada 10 s (`wire:poll`), avisa pedido novo (título da aba e som opcional) e registra cada mudança em `order_status_history`. Avançar exige `orders.manage`; cancelar exige `orders.cancel` e motivo. Concluir registra o pagamento como recebido.
- **Hora do sufoco** (faixa no topo do painel de pedidos, `App\Modules\Orders\RushMode`; botões para quem tem `orders.manage`):
  - **Previsão +15/+30/+45 min:** soma o tempo à previsão de entrega e de retirada que o cliente vê no cardápio, com o aviso "Estamos com muitos pedidos agora". Cada pedido guarda o extra de quando entrou (`orders.eta_extra_minutes`), então voltar ao normal não adianta a previsão de quem pediu no pico. Volta ao normal sozinho depois de 3 horas.
  - **Pausar online por 15 min, 30 min ou 1 h:** o cardápio e o checkout mostram "pausamos os pedidos online por alguns minutos. Voltamos às 20:45" e o `PlaceOrder` recusa pedidos online até lá; PDV e mesas continuam. Retoma sozinho na hora marcada ou em "Retomar agora".
  - Tudo fica na auditoria (quem ligou, quanto tempo).
- **Venda no balcão** (`/balcao`, permissão `pos.use`): busca por nome ou código, adicionais, balcão/retirada/entrega por telefone. No balcão, o pagamento é registrado na hora. Aceita o cupom do cliente (campo "Cupom de desconto") no lugar do desconto manual; cupom com limite por cliente pede o telefone.
- **Rascunho que não se perde** (`App\Livewire\Tenant\Concerns\KeepsDraft`): o pedido em andamento no PDV (itens, cliente, endereço, pagamento, cupom, observação) e os itens ainda não enviados de cada comanda ficam guardados na sessão do usuário a cada mudança. Atualizar a página, fechar a aba sem querer ou cair a internet não perde nada: a tela abre com "Recuperamos o pedido que estava em andamento" e o botão "Começar do zero". Finalizar ou enviar apaga o rascunho; ele vale por 12 horas.
- **Histórico** (`/pedidos/historico`): por dia, status, número, nome ou telefone. O detalhe do pedido tem impressão.
- **Configurações:** liga/desliga pedidos online e escolhe as formas de pagamento aceitas.
- **Pix com a chave do restaurante** (Configurações → Pix no pedido online; `App\Modules\Orders\PixAccount`): opcional. Com chave, titular e WhatsApp cadastrados, a página do pedido mostra o QR code e o "Pix Copia e Cola" já com o valor (`App\Support\PixCode`, BR Code estático) e o botão que abre o WhatsApp com a mensagem do comprovante pronta. No painel, o pedido fica "Pix a conferir" até alguém tocar em "Pix recebido" (`orders.manage`), que lança no caixa, atualiza a página do cliente e manda o aviso no celular dele. O pedido não fica preso: a loja decide se aceita antes ou depois. Não há aviso do banco; para confirmação automática seria preciso um serviço de pagamento. Sem chave, o Pix é pago na entrega ou na retirada.
- **Cupons de desconto** (Cardápio → Cupons, `/cupons`, permissão `menu.manage`; módulo `App\Modules\Promotions`):
  - **Tipos:** porcentagem (com teto opcional), valor fixo ou entrega grátis (desconta a taxa; o entregador continua com ela nos relatórios). O desconto incide sobre os itens e nunca passa deles.
  - **Regras:** pedido mínimo (sobre os itens), início e fim (dias inteiros no fuso do restaurante), usos no total, usos por cliente (pelo telefone; padrão 1) e "só no primeiro pedido". Pedido cancelado devolve o uso. Tudo é conferido em `CouponRules` e de novo em `PlaceOrder` com o cupom travado (`FOR UPDATE`), então dois pedidos ao mesmo tempo não passam do limite.
  - **Checkout:** campo "Cupom de desconto" com "Aplicar": a prévia (`POST .../cardapio/pedido/cupom`, limite de 20 por minuto contra tentativa de códigos) diz se vale e o desconto é recalculado na tela conforme o carrinho, a entrega e o mínimo. O valor final é sempre o do servidor. Também vale no PDV (nunca junto com o desconto manual); não vale em pedido de mesa.
  - **Divulgação:** "Divulgar no cardápio" mostra o cupom no topo do cardápio com o botão "Usar" (o checkout aplica sozinho). "Volte e ganhe" oferece o cupom na página do pedido entregue, com "Copiar" e "Pedir de novo", para quem ainda pode usar.
  - O pedido guarda o código (`orders.coupon_code`) e cada uso fica em `coupon_redemptions` (desconto e telefone). O código aparece no pedido do painel, no cupom impresso, na página do cliente e nos descontos dos relatórios. A tela de cupons mostra usos, clientes, desconto dado e vendas de cada um. Excluir libera o código e mantém o histórico.
- **Pedir de novo** (aba Pedidos do cardápio e página do pedido concluído ou cancelado): `GET .../pedido/<token>/repetir` (`App\Modules\Orders\Reorder`) devolve os itens conferidos contra o cardápio de hoje, com o preço atual. Produto fora do cardápio ou esgotado, combo indisponível e adicional que saiu ficam de fora, e o checkout avisa quais. O "volte e ganhe" usa o mesmo botão e já leva o cupom.
- **Avaliação do pedido** (`order_reviews`, uma por pedido, até 7 dias depois de concluído): na página do pedido o cliente dá de 1 a 5 estrelas, marca motivos (até 3 estrelas, "o que deu errado": demorou, chegou frio, faltou item...; 4 e 5, "o que gostou") e escreve um comentário. Nota 1 ou 2 avisa no celular da gerência na hora (preferência "Avaliação ruim" em Minha conta). Relatórios → **Avaliações**: nota média, % de satisfeitos (4–5), distribuição, motivos mais citados, média por entregador e as últimas avaliações; o detalhe do pedido no painel também mostra a avaliação.
- **Cartão fidelidade** (Cardápio → Fidelidade, `/fidelidade`, `menu.manage`; `App\Modules\Promotions\Loyalty`): "a cada N pedidos, ganhe um prêmio" (valor fixo, porcentagem ou entrega grátis), com pedido mínimo opcional (sobre os itens) e validade do prêmio.
  - **Conta:** pedidos concluídos do cardápio online e do balcão com telefone, a partir do dia em que o programa foi ligado (os antigos não entram). Mesa não conta.
  - **Prêmio:** ao concluir o pedido que completa o cartão (listener `AwardLoyalty`, com a linha do cliente travada), nasce um cupom pessoal `FIEL-XXXXX` (`coupons.customer_id`, uso único) registrado em `loyalty_rewards`. Outro telefone recebe "Este cupom é de outro cliente"; os prêmios não aparecem na lista de cupons, na vitrine nem no "volte e ganhe".
  - **Onde aparece:** convite no topo do cardápio; selos e "faltam N pedidos" na página do pedido; o prêmio com "Copiar" e "Usar" (abre o cardápio com o cupom guardado); o aviso de entregue no celular vira "Você ganhou R$ 20,00 de desconto!" com o código; no PDV, ao digitar o telefone, "Fidelidade: 2 de 10" e o prêmio com "Usar"; na ficha do cliente. A tela mostra clientes no programa, prêmios ganhos e usados, vendas com prêmio e os últimos prêmios.
- Fica para fases seguintes: pagamento online.

## Mesas, PDV e caixa

- **Mesas** (`/mesas`, permissão `tables.manage`): mapa do salão (livre / ocupada com valor / conta pedida), atualizado a cada 15 s. Cadastro em `/mesas/cadastro`, inclusive em lote ("1-20").
- **Pedido pela mesa (QR code)** (`App\Modules\Tables\TableOrdering`): cada mesa tem um QR próprio (`tables.qr_token`) que abre `.../cardapio/mesa/<token>`, o cardápio no modo mesa (carrinho separado, sem entrega, cupom ou pagamento).
  - **Modos** (Mesas → QR codes, `/mesas/qrcodes`, `establishment.manage`): "Só mesas abertas pelo garçom" (padrão: evita pedido de quem fotografou o QR), "O cliente abre a mesa" (o primeiro pedido abre a comanda, só no horário de funcionamento) ou "Só ver o cardápio". A página imprime um cartão por mesa (2 por folha A4) e gera QR novo, que invalida o impresso.
  - **Pedido:** vai para a comanda como pedido de mesa (`orders.via_qr`, selo "pelo celular" no painel e na comanda), com o nome opcional do cliente ("Mesa 5 · Rita"), cozinha e impressão como sempre, e aviso no celular dos garçons. Conferido como o pedido online (item ativo, categoria ativa, esgotado) e limitado a 6 pedidos por mesa a cada 10 min.
  - **Conta e chamados:** a aba "Conta" mostra os pedidos da mesa com a situação, taxa de serviço e total. "Chamar garçom" e "Pedir a conta" avisam os garçons no celular e aparecem no topo do mapa de mesas até alguém tocar em "Atendi"; pedir a conta coloca a comanda em "conta pedida" (o PDV mostra) e bloqueia novos pedidos pelo celular.
- **Comanda** (`/comandas/<id>`): de uma mesa ou avulsa ("Cartão 15"). Cada lançamento vira um pedido de mesa (`orders.command_id`) e aparece no painel da cozinha. Dá para pedir a conta, reabrir, trocar de mesa, juntar comandas e cancelar itens com motivo.
- **Fechamento:** taxa de serviço configurável (padrão 10%; tirar exige `orders.discount`), desconto, valor por pessoa e pagamento dividido em várias formas. Só dinheiro pode passar do total (troco). O fechamento trava a comanda (`SELECT ... FOR UPDATE`) e conclui os itens que ainda estavam na cozinha.
- **Caixa** (`/caixa`, permissão `cash.operate`): abertura com fundo de troco, sangria e suprimento com motivo, e fechamento com conferência por forma de pagamento, mostrando sobra ou falta. Há relatório imprimível. Um caixa físico só tem uma sessão aberta, e cada operador só abre um caixa (índices únicos parciais). A gerência (`cash.manage`) vê todos em `/caixa/sessoes`, cadastra caixas e pode fechar o caixa de outro.
- **Livro do caixa** (`cash_movements`): tudo entra aqui.
  - Venda de balcão: exige caixa aberto e entra no caixa do operador.
  - Entrega/retirada concluída: entra no caixa aberto (o do operador ou o mais recente).
  - Fechamento de comanda: entra no caixa de quem fechou.
  - Cancelamento de venda já paga: gera estorno.
- **PDV** (`/balcao`): `/` foca a busca, Enter adiciona o primeiro resultado (código exato tem prioridade). Mostra as contas pedidas aguardando pagamento; o caixa abre a comanda dali (ou do aviso) para receber, mesmo sem a permissão de mesas, que continua exigida para lançar, reabrir e trocar de mesa.

## Estoque

- **Insumos** (`/estoque`, permissão `stock.manage`): unidade (`un`, `kg`, `g`, `l`, `ml`), estoque mínimo, custo médio e valor em estoque. Na mesma tela: entrada (quantidade + valor pago, que recalcula o custo médio ponderado), perda com motivo e contagem (lança a diferença como ajuste).
- **O saldo nunca é editado direto:** cada mudança grava uma linha em `stock_movements` e atualiza o saldo materializado na mesma transação, com o insumo travado (`SELECT ... FOR UPDATE`). Isso fica num único ponto, `App\Modules\Stock\StockLedger`. As quantidades são `numeric(14,3)` e as contas usam bcmath (`App\Support\Quantity`).
- **Ficha técnica** (`/estoque/fichas`): o que um produto ou adicional consome, em qualquer unidade compatível (ex.: 200 g de um insumo em kg). Combos usam a ficha de cada produto. A visão geral mostra custo, preço e margem de cada produto.
- **Baixa automática:** quando o pedido entra em preparo (ou é concluído no fechamento da comanda), uma vez só (`orders.stock_deducted_at`). Cancelado antes disso não mexe; depois, os insumos viram perda. Estoque negativo é permitido (a venda não trava) e o insumo fica em alerta. Em Configurações há a opção de esgotar o produto quando um insumo da ficha zerar.
- **Consumo** (`/estoque/consumo`): entradas, vendas, perdas e ajustes por período, com o custo do que saiu. Insumos abaixo do mínimo aparecem no Início.
- **Demonstração:** `docker compose exec app php artisan tenants:seed --tenant=empresa1 --class="Database\Seeders\Tenant\DemoStockSeeder"` (aditivo: não mexe no que já existe).

## Clientes, financeiro e relatórios

- **Clientes** (`/clientes`, `customers.manage`): lista com total gasto e ticket médio; ficha com endereços, observações (aparecem no PDV) e pedidos. No PDV, o telefone preenche nome e endereço. "Apagar dados pessoais" (LGPD) anonimiza o cliente e os pedidos dele, mantendo os valores.
- **Clientes sumidos** (`/clientes/sumidos`, `customers.manage`; `App\Modules\Customers\Winback`): quem fez pelo menos N pedidos (padrão 2) e está há 30, 45, 60 ou 90 dias sem pedir, com total gasto, ticket, há quantos dias sumiu e o que mais pedia. Ordena por quem mais gastou.
  - **Mensagem pronta:** "Chamar no WhatsApp" abre o WhatsApp do restaurante (link `wa.me`, nada é enviado sozinho) com o texto editável e as variáveis `{nome}`, `{restaurante}`, `{cupom}`, `{desconto}`, `{validade}`, `{produto}` e `{link}`. O link leva ao cardápio com `?cupom=CÓDIGO`, que já guarda o cupom para o checkout.
  - **Cupom:** escolha um cupom ativo (os de "só primeiro pedido" ficam de fora) ou, com `menu.manage`, crie na hora um cupom de volta (10%, 15%, 20% ou entrega grátis; uso único por cliente, 15 dias, fora da vitrine). Quem já usou o cupom escolhido aparece marcado.
  - **Sem insistir:** cada contato fica em `customer_winbacks`; quem foi chamado nos últimos 15 dias sai da lista (dá para mostrar), e "Não chamar" tira a pessoa de vez (`customers.winback_opt_out_at`, na auditoria). O topo mostra quantos foram chamados nos últimos 30 dias, quantos voltaram a pedir e quanto venderam.
- **Financeiro** (`/financeiro`; `finance.view` para ver, `finance.manage` para lançar): contas (caixa da loja, banco/Pix, maquininha), contas a pagar e a receber com categoria, vencimento, baixa e repetição mensal, saldos, vencidos e próximos 7 dias.
  - Fechamento do caixa: cada forma de pagamento vira um recebimento já baixado na conta ligada a ela (configurável em `/financeiro/contas`). Não duplica.
  - Entrada de estoque: opção "gerar conta a pagar".
- **Relatórios** (`/relatorios`, `reports.view`): vendas por dia e canal, recebido por forma de pagamento, produtos mais vendidos com custo e margem pela ficha (combos inclusive), horários (pedidos e vendas por hora, mapa de calor dia da semana × hora), cancelamentos, descontos e taxa retirada (por quem), caixas fechados. Exportação CSV (`;`, abre no Excel). "Venda" = pedido online/balcão não cancelado + conta de mesa fechada, sem contar duas vezes os lançamentos de mesa. As consultas vão direto no schema do tenant (`App\Modules\Reports\SalesReport`).
  - **Tempos e entregas** (`App\Modules\Reports\OperationsReport`, pelo histórico de status): tempo médio de aceite do pedido online (chegou → Em preparo), de preparo (Em preparo → Pronto), na rua (Saiu → Entregue) e até o cliente (pedido → concluído), no geral, por tipo de pedido e preparo por hora do dia. Por entregador: entregas, taxas, valor dos pedidos, tempo médio na rua e até o cliente e quantas passaram de 45 min na rua (CSV). Intervalos acima de 4 horas (pedido esquecido aberto) ficam fora das médias.
- **Início:** painel do dia conforme o perfil: vendas, pedidos e ticket médio contra o mesmo dia da semana passada, canais, recebido, pedidos em andamento, mesas ocupadas, contas vencendo e estoque baixo.

## Garçom e entregador no celular ("modo app")

- Quem só tem mesas e/ou entregas (perfis Garçom e Entregador, ou um perfil próprio sem nada além de pedidos, mesas e entregas) usa o painel como um app de celular: topo simples, abas grandes embaixo e nada de barra lateral. Ao entrar, vai direto para Mesas (garçom) ou Entregas (entregador). Dono, gerência, caixa e cozinha seguem no painel completo. A regra é `User::usesFieldMode()`.
- **Garçom:** mesas em 3 colunas com filtro (livres, ocupadas, conta pedida); abrir mesa com botões − / + de pessoas; na comanda, produtos em grade com a quantidade já escolhida, barra "Ver pedido · Enviar" embaixo e "Pedir conta / Lançar itens" ao alcance do polegar. Aba **Prontos** (`/mesas/prontos`): pedidos de mesa que a cozinha marcou como prontos, com o botão "Servido".
- **Entregador:** abas "Para pegar" e "Comigo", valor a cobrar e troco em destaque, botões grandes de mapa, ligar e WhatsApp, "Entregue e recebi" e o resumo do dia.
- **Dois funcionários no mesmo pedido:** toda ação (pegar entrega, "Vou levar", "Servido", "Entregue", trocar entregador) é decidida com a linha do pedido travada no banco (`SELECT ... FOR UPDATE`). Só o primeiro leva; o outro recebe "Fulano já pegou o pedido #N" e o pedido some da tela dele. Toque duplo conta como um só (o pagamento na entrega entra no caixa uma vez). Pegar a entrega grava entregador, hora e status num passo só (`ChangeOrderStatus` aceita `guard` e `attributes` dentro da trava).
- **Garçom reserva antes de buscar:** em "Prontos", "Vou levar" reserva o prato (os outros veem "Com Fulano" e a aba deles não conta esse prato); só quem reservou marca "Servido" ou solta ("Não vou mais levar"). Quem usa o painel completo (gerência) pode liberar ou concluir a reserva de outro. Regras em `App\Modules\Tables\ServeQueue`.
- As abas mostram quantos pedidos estão prontos, e um aviso com som e vibração aparece em qualquer tela quando chega um novo (veja "Avisos com som"; abas a cada 10 s; telas de Prontos e Entregas a cada 5 s, e na hora depois de cada ação). No celular, os campos usam letra de 16 px para o iPhone não dar zoom, e a busca de produtos não abre o teclado sozinha.

## App no celular e notificações

- **Marca do sistema:** a logo entra pelo componente `<x-marca>` (e `<x-marca negativo>` em fundo escuro ou tomate) e os arquivos ficam em `public/marca/`; regras na seção 3 do `DESIGN.md`. O app instalado e a aba do cardápio usam o ícone do restaurante, não o da Commy.
- **App instalável por restaurante:** cada estabelecimento tem o próprio manifesto (`/manifest.webmanifest`, com o nome fantasia) e ícones (`/app-icon/{192,512,maskable,apple,badge}.png`). Com logo, o ícone é o logo em fundo branco; sem logo, uma cloche no amarelo do sistema. Em **Minha conta → App no celular**: botão "Instalar app" (Android/Chrome) ou o passo a passo do iPhone (Compartilhar → Adicionar à Tela de Início). Dá para instalar já pela tela de login.
- **Notificações (Web Push):**
  - **Entregador** (modo app): "Entrega pronta · #N" (bairro, cliente e quanto cobrar) quando a cozinha marca uma entrega como pronta, e "Entrega para você · #N" quando a gerência escolhe ou troca o entregador.
  - **Garçom** (modo app): "Mesa 1 · pedido pronto" com os itens quando um pedido de mesa fica pronto.
  - **Cozinha, caixa e gerência** (painel, quem tem "Criar e atualizar pedidos"): "Pedido novo · #N · R$ 54,00" (entrega/retirada, bairro, cliente e itens) quando chega pedido do cardápio online. Pedido lançado na mesa é um aviso à parte, desligado de início (são muitos por noite); venda no balcão não avisa. No computador, a notificação fica na tela até alguém clicar.
  - **Caixa e gerência** (quem opera o caixa): "Mesa 5 pediu a conta · R$ 196,70" quando o garçom, ou o cliente pelo QR code, pede a conta. Quem pediu não é avisado.
  - **Gerência** (quem pode cancelar pedidos): "Pedido #N esperando há 5 min" se ninguém aceitou o pedido online no prazo de **Configurações → Cardápio online** (padrão 5 minutos; 0 desliga). Substitui o aviso de pedido novo daquele pedido.
  - Tocar na notificação abre a tela certa (Entregas, Prontos ou o pedido). Ao abrir o app, as notificações dele saem da bandeja.
- **Prepare este celular** (`resources/views/partials/push-banner.blade.php`, `resources/js/pwa.js`): na primeira vez que o garçom ou o entregador abre o app no celular, uma folha mostra o que falta: instalar o app, ligar os avisos (com teste) e conferir o som, com o passo a passo do iPhone, do Android e de quem abriu por dentro de outro aplicativo. "Agora não" adia por 3 dias, e o aviso no topo continua; fechado, volta depois de 12 horas (no painel, depois de 7 dias). A folha não abre com pedido tocando, fecha se um pedido novo tocar e nunca aparece com uma comanda aberta. O que cada aparelho consegue fazer fica em `resources/js/device.js`, usado também pelo cardápio.
- **Ativar:** aviso no topo do modo app e do painel ("Ativar") ou em Minha conta, onde também há "Enviar teste" e "Desativar neste celular". Quem usa o painel escolhe ali quais avisos quer (pedido novo, conta pedida, pedido lançado na mesa, pedido sem aceite, avaliação ruim), valendo para todos os aparelhos dele (`users.alert_preferences`). Cada aparelho é uma inscrição (`push_subscriptions`, no schema do estabelecimento) ligada a quem está logado: outra pessoa entrando no mesmo celular passa a receber os avisos dela, e sair da conta desliga o aparelho. Celular que desinstalou o app sai da lista no próximo envio.
- **Avisos com som** (`resources/js/alarm.js`): cartão na tela e som repetido até alguém resolver ou tocar em "Silenciar", com um toque diferente para cada tipo. Atualiza a cada 10 s.
  - **Painel** (`App\Livewire\Tenant\OrderAlarm`, em qualquer tela): pedido do cardápio online e pedido lançado na mesa, para quem atende pedidos, com o botão **Aceitar** (inicia o preparo; dois cliques juntos aceitam uma vez só); conta pedida, para quem opera o caixa, com o botão **Receber** (abre a comanda). Quem fez a ação não é avisado dela. O título da aba mostra a contagem ("(2) Início"). No painel de pedidos os pedidos saem do cartão (já estão em Recebido), mas o som continua; na comanda e no PDV o cartão vira uma pílula, para não cobrir o pagamento. Pedido de mesa sem aceite para de tocar depois de 30 minutos (há casas que só usam a impressão) e conta esquecida, depois de 3 horas.
  - **Garçom e entregador** (`App\Livewire\Tenant\FieldAlarm`, também com uma comanda aberta): pedido de mesa pronto que ninguém pegou ("Vou levar") e entrega pronta ("Pegar"), com som e vibração.
  - "Silenciar" vale para o que já estava esperando, naquele aparelho: o que chegar depois toca. O som é ligado ou desligado por aparelho, no cartão ou no botão "Som ligado" do painel de pedidos. O navegador só libera som depois do primeiro toque na página (o cartão avisa) e, com o celular bloqueado, quem avisa é a notificação. Venda nova no balcão dá um bipe curto no painel de pedidos.
- **Como funciona:** os eventos do pedido (`OrderPlaced`, `OrderStatusChanged`, `CourierAssigned`) e da comanda (`BillRequested`) chamam `App\Modules\Push\StaffAlerts`, que enfileira `SendPush` (sai depois do commit, pela fila, dentro do estabelecimento). O aviso de pedido sem aceite é o job `WarnWaitingOrder`, agendado com atraso na chegada do pedido; ele confere de novo o status e o tempo antes de avisar. A biblioteca é `minishlink/web-push`. Só são aceitos endereços dos serviços de push conhecidos (Google, Mozilla, Apple, Microsoft), com HTTPS. Falha no envio nunca atrapalha o pedido.
- **Configuração:** gere as chaves uma vez com `php artisan push:vapid` e coloque `VAPID_PUBLIC_KEY`, `VAPID_PRIVATE_KEY` e `VAPID_SUBJECT` (`mailto:` seu e-mail) no `.env`. O domínio desse e-mail precisa existir: a Apple recusa `.test` e `localhost` (nesse caso o sistema usa um contato de exemplo, para o iPhone funcionar também no ambiente local). Trocar as chaves invalida as inscrições: cada celular precisa ativar de novo. Nos testes, `PUSH_DRIVER=fake` guarda os envios em memória.
- **Limites:** exige HTTPS (em `localhost` o navegador libera para desenvolvimento). No iPhone, só com iOS 16.4+ e o app adicionado à Tela de Início. Notificação bloqueada no celular só volta pelas configurações dele.

## Impressão, entregas e WhatsApp

- **Impressão na cozinha** (Administração → Impressoras, `/impressoras`): cadastre os setores (Cozinha, Bar, Expedição) e diga em qual setor sai cada categoria. Todo pedido novo (online, balcão ou lançamento de mesa) vira um cupom por setor, só com os itens dele (combos são separados por componente). Itens de categoria sem setor vão para o setor padrão. Setor marcado como "pedido completo" recebe o pedido inteiro com valores, troco e endereço (expedição/caixa). Há reimpressão no painel de pedidos e na página do pedido.
  - **Estação no navegador** (`/impressao`): deixe aberta no computador da impressora, marque os setores e clique em Começar. Ela pega os cupons (nenhuma outra estação pega o mesmo) e imprime em 80 ou 58 mm. Para imprimir sem a janela de impressão, abra o Chrome com `--kiosk-printing` e a térmica como impressora padrão, com o papel da bobina escolhido nas preferências dela.
  - **Botões "Imprimir"** (pedido, conta da mesa e caixa): saem na hora, no aparelho de quem clicou, em cupom de bobina. O papel (80 ou 58 mm) é o de "Papel dos comprovantes" em `/impressoras`; sem escolha, vale o do setor de pedido completo. A conta sai antes de pagar (conferência) e depois, com os pagamentos.
  - **Papel:** `resources/js/print.js` mede cada cupom e manda o navegador imprimir uma folha do tamanho exato dele (largura e altura em mm); `size: 80mm auto` não existe em CSS e cai no A4. Só a folha de QR codes das mesas é A4. O conteúdo é montado em `App\Modules\Printing\Ticket` e serve para o navegador e para o ESC/POS.
  - **Impressora de rede (ESC/POS, porta 9100):** só para instalação na rede do restaurante (`PRINTING_NETWORK_ENABLED=true`). Na nuvem fica desligada: o servidor não alcança a rede da loja. Aceita só as portas 9100-9109.
- **Entregas** (`/entregas`, permissão "Fazer entregas", dada a Entregador e Gerente): pedidos prontos para sair, "Pegar entrega" (o primeiro que tocar leva), mapa de cada endereço, rota no Google Maps com todas as paradas, ligar/WhatsApp para o cliente e "Entregue" (o pagamento na entrega entra no caixa aberto). A gerência escolhe ou troca o entregador e vê as entregas e as taxas do dia por entregador. O painel de pedidos mostra o entregador.
  - **Taxa por bairro** (`/entregas/bairros`): valor único (Configurações) ou por bairro, com pedido mínimo e tempo por bairro. Por bairro, o checkout mostra a lista e recusa bairro fora da área; o nome é comparado sem acento e sem diferenciar maiúsculas.
- **WhatsApp, opcional** (Administração → Avisos ao cliente, `/avisos-ao-cliente`): vem desligado, porque o aviso principal é a notificação no celular. Desligado, os botões de WhatsApp somem dos pedidos e das entregas. No envio automático, por padrão só vai mensagem para quem não ativou as notificações. Avisos de pedido recebido, em preparo, pronto para retirada, saiu para entrega, entregue e cancelado, cada um ligável e com texto editável (`{nome}`, `{numero}`, `{estabelecimento}`, `{total}`, `{link}`, `{motivo}`). Pedido de mesa e pedido sem telefone não recebem aviso. O mesmo aviso nunca sai duas vezes.
  - **Manual** (padrão, grátis): botão "Avisar no WhatsApp" na página do pedido e nas entregas, com a mensagem pronta.
  - **Evolution API:** envio automático pelo seu número (QR code), sem custo por mensagem, mas com servidor próprio e fora das regras oficiais do WhatsApp (o número pode ser bloqueado). O endereço precisa ser https público.
  - **Cloud API (Meta):** oficial. Mensagem iniciada pela empresa exige um modelo aprovado com uma variável (ex.: "Atualização do seu pedido: {{1}}"). O texto do aviso vai nela. A versão da API fica em `config/services.php` (`WHATSAPP_GRAPH_VERSION`, hoje v27.0); a Meta tira cada uma do ar uns dois anos depois de lançada.
  - Credenciais ficam criptografadas. Os envios saem pela fila (`queue`) e aparecem em "Últimos avisos".

## Dados fiscais

O sistema **ainda não emite nota**. Esta parte guarda o que a NFC-e vai precisar, para qualquer emissor, em Administração → Dados fiscais (`/fiscal`, permissão `fiscal.manage`, dada a Dono e Gerente; dá para criar um perfil só com ela para o contador). Código em `App\Modules\Fiscal`.

- **Opcional em cada restaurante** (`FiscalFeature`, configuração `fiscal_enabled`): vem desligada, e quem tem `fiscal.manage` liga e desliga em `/fiscal`. Desligada, o cardápio online, o PDV e as mesas não pedem CPF nem UF, a cidade da entrega não é obrigatória e as outras telas fiscais somem; o que foi preenchido fica guardado. `FISCAL_ENABLED=false` no servidor tira a parte fiscal de todos.
- **Situação** (`/fiscal`): lista do que falta (`FiscalChecklist`) na empresa (razão social, CNPJ, endereço, regime, inscrição estadual, código IBGE do município) e no cardápio. Regime, inscrição e município ficam em `fiscal_settings`; o resto vem do cadastro do estabelecimento.
- **Grupos fiscais** (`/fiscal/grupos`, tabela `fiscal_profiles`): NCM, CEST, origem, CFOP, ICMS (CSOSN ou CST, conforme o regime), PIS/COFINS e cClassTrib de vários produtos de uma vez. A tela recusa as combinações que a SEFAZ recusa: CST no Simples, ST com CFOP diferente de 5405, ST sem CEST. Os modelos só preenchem o formulário, são uma sugestão e precisam do contador.
- **Cardápio** (`/fiscal/cardapio`): o grupo é escolhido por categoria; produto diferente pode ter um próprio (`products.fiscal_profile_id`; vazio segue a categoria). Adicional segue o produto, a não ser que o grupo de adicionais tenha um próprio. Combo não tem grupo: o valor é dividido entre os produtos dele.
- **CPF do cliente** (`/fiscal`, `CheckoutCpf`): a nota de entrega precisa dele. O restaurante escolhe não pedir (padrão), pedir sem obrigar ou exigir na entrega (nas outras vendas fica opcional). Vale para o cardápio online, o PDV e o fechamento da conta da mesa (campo "CPF na nota", F8). O servidor confere os dígitos e guarda só em `orders.customer_cpf` ou `commands.customer_cpf`, nunca no cadastro do cliente; aparece na página do pedido ou da comanda para quem tem `pos.use`, `cash.operate` (só na comanda) ou `fiscal.manage`, não sai na impressão e some junto com os dados do cliente (LGPD). No aparelho do cliente, só fica se ele marcar "Lembrar".
- **Cidade, UF e código do município na entrega** (`DeliveryCity`): a nota precisa dos três. O cardápio online e o PDV já abrem com a cidade do restaurante; com a parte fiscal ligada, cidade e UF são obrigatórias, a não ser que o próprio restaurante ainda não tenha as dele no cadastro. O código IBGE fica em `orders.address_city_code`: na cidade do restaurante vem dos dados fiscais; em outra, do CEP (só vale se for do mesmo estado). Entrega em outra cidade sem CEP fica sem o código.
- **Prévia da nota** (`/fiscal/previa`, e o botão na página do pedido e da conta fechada): monta a NFC-e de uma venda real (`InvoicePreview`) e lista o que falta e o que o contador precisa confirmar. Só lê: não grava, não numera e não envia nada, e ainda não calcula o valor dos impostos.
  - O combo é dividido entre os seus produtos na proporção do preço avulso, com os produtos, as quantidades e os preços da hora da venda (`order_item_products`, gravado pelo `PlaceOrder`). A baixa de estoque e o custo no relatório de vendas usam os mesmos produtos. Pedido anterior a esse registro usa o combo de hoje; a prévia avisa. Adicional entra no preço do produto; com grupo fiscal próprio, vira outra linha. Itens iguais se juntam.
  - Desconto e taxa de entrega (frete) são divididos por item sem perder centavo (`Money::split`). A conta da mesa é uma nota só, com a taxa de serviço em linha própria (CFOP 5949, orientação da SEFAZ-SP; muda conforme o estado).
  - Entrega exige CPF, endereço completo e o mesmo estado do restaurante. Pix sai como chave ou QR fixo (código 20). A bandeira do cartão, que a nota pede, ainda não é guardada.
- **XML de teste** (botão na prévia, `App\Modules\Fiscal\Nfce`, só fora de produção; `FISCAL_XML_TEST` muda): escreve a NFC-e da venda com a biblioteca [nfephp-org/sped-nfe](https://github.com/nfephp-org/sped-nfe) (`InvoiceXml`), assina com um certificado inventado na hora e confere com as regras oficiais (`TestInvoice`). Sempre em homologação, não envia nem grava nada, e o número é o do pedido ou da conta, não uma numeração fiscal. Por enquanto só para Simples Nacional e MEI: os outros regimes, e o Simples a partir da data do IBS/CBS, precisam do cálculo dos impostos.
- **IBS e CBS:** obrigatório para o regime normal; para o Simples, a partir de `config/fiscal.php` → `ibs_cbs_simples_from`; o MEI não informa.

## Produção

Num servidor Ubuntu ou Debian vazio, `scripts/instalar.sh` faz a instalação toda, perguntando só o domínio, o e-mail e as chaves dos serviços. Passo a passo completo (servidor, DNS, `.env`, primeira subida, backups, monitoramento) em **[docs/PRODUCAO.md](docs/PRODUCAO.md)**.

- **Imagens** (`docker/production/Dockerfile`): `app` (PHP-FPM com opcache, vendor sem dev e assets compilados; também roda a fila e o agendador) e `web` (Caddy). `docker-compose.production.yml` sobe app, fila, agendador, web, PostgreSQL e Redis, com reinício automático e sem portas de banco abertas.
- **HTTPS automático:** o Caddy emite certificado na primeira visita a cada host. Antes, pergunta ao app (`/caddy/ask`, protegido por `CADDY_ASK_TOKEN`) se o domínio é do sistema: domínio central, admin, subdomínio de estabelecimento ou domínio próprio verificado. Basta um registro DNS curinga (`*.seudominio.com.br`).
- **Deploy:** `./scripts/deploy.sh` (código, imagens, manutenção, migrations da plataforma e de todos os estabelecimentos, papéis, containers e conferência de `/saude`). O GitHub Actions (`.github/workflows/ci.yml`) roda os testes a cada push e, na `main`, faz o deploy por SSH quando os segredos `DEPLOY_*` existem.
- **Saúde:** `/saude` (qualquer host) responde 200 com banco, Redis e disco em ordem; 503 se algo falhar.
- **Backups fora do servidor:** com `BACKUPS_OFFSITE_DISK=s3` (S3, Backblaze B2, Cloudflare R2, Wasabi...), cada backup de estabelecimento vai também para o bucket; restaurar busca de lá se a cópia local sumiu. `platform:backup-database` (um por dia, a partir das 02:00) salva o banco inteiro, mantém os 14 mais recentes e também vai para o bucket.
- **Erros:** `SENTRY_LARAVEL_DSN` liga o Sentry; cada erro chega marcado com o estabelecimento.
- **Entrar como suporte** (admin → estabelecimento): escolhe o usuário e o motivo; um link de uso único (2 minutos) abre o sistema do estabelecimento logado como ele. Uma faixa avisa o modo suporte; cada ação na auditoria leva `via_suporte`; entrada e saída ficam registradas no estabelecimento e na plataforma.
- **Domínio próprio** (`/dominio`, planos Profissional e Completo): o dono cadastra, cria no DNS o CNAME (para o subdomínio dele) e o TXT `_saas-verify.<domínio>` com o código, e verifica. Só domínio verificado abre o sistema e recebe certificado; pode virar o endereço principal (links de e-mail e WhatsApp).
- **Papel do PostgreSQL por estabelecimento** (`TENANCY_DATABASE_ROLES=true`): cada schema pertence a um papel próprio, e a conexão faz `SET ROLE` ao ativar o tenant. Mesmo uma consulta com outro schema escrito por extenso é recusada pelo banco, assim como as tabelas da plataforma. `tenants:roles` cria/ajusta os papéis (roda no deploy). O usuário da aplicação precisa de `CREATEROLE` (já no `docker/postgres/init`; num banco existente: `ALTER ROLE saas CREATEROLE` e `GRANT USAGE ON SCHEMA extensions TO PUBLIC` como superusuário). A suíte de testes passa com os papéis ligados e desligados.

## Operação da plataforma

- **Backups** (`public.tenant_backups`, disco `backups` em `storage/app/backups/<tenant>/`): `pg_dump` só do schema do estabelecimento + `tar.gz` das fotos e do logo + `manifest.json`. Diário a partir das 03:00 (o agendador tenta de hora em hora: se o servidor estava fora do ar às 03:00, o backup do dia sai na primeira hora em que voltar). Retenção: 7 diários, o de domingo das últimas 4 semanas, e os demais (manual, "antes da restauração", final) por 30 dias. No admin da plataforma (página do estabelecimento): "Fazer backup agora", baixar (.zip) e restaurar.
- **Restauração:** salva o estado atual como backup "antes da restauração" (dá para desfazer), deixa o app em manutenção (503), tira o schema atual do caminho, restaura o dump e os arquivos e roda as migrations pendentes. Se o `pg_restore` falhar, o schema original volta e nada muda.
- **Exclusão com carência:** "Agendar exclusão" (digitando o slug) bloqueia o acesso na hora ("Conta em exclusão") e avisa o dono por e-mail. Até a data (30 dias) dá para cancelar. Depois, `tenants:purge-deleted` faz um backup final e apaga schema, arquivos e domínios.
- **Site e cadastro** (`http://localhost:8080`): página com os planos e `/cadastro`. O restaurante escolhe o endereço (verificado enquanto digita), cria o dono com senha e entra com 14 dias grátis. Proteções: campo escondido contra robôs, limite de cadastros por IP e slugs reservados.
- **Planos** (criados por `database/seeders/Central/CentralDatabaseSeeder.php`, que não mexe nos que já existem; depois, edite em Admin → Planos): Essencial, Profissional e Completo, com limites de usuários, mesas, produtos e pedidos/mês e recursos (estoque, financeiro). Passar do limite bloqueia o cadastro com aviso; recurso fora do plano aparece com cadeado para o dono. Sem plano = cortesia (estabelecimentos antigos, como empresa1 e empresa2): sem limites e sem cobrança.
- **Assinatura** (`/assinatura`, só o dono): plano, uso dos limites, troca de plano (não deixa ir para um plano menor que o uso), faturas e cancelamento. Durante o teste, a primeira cobrança vence no fim dele.
- **Cobrança:** teste grátis → ativa (fatura paga) → pagamento pendente (fatura vencida ou teste acabou) → suspensa depois de 7 dias. Pagou, reativa sozinha. Cancelada: acesso até o fim do período pago. A tela de conta suspensa mostra "Pagar fatura".
  - `billing:check` roda de hora em hora e pode repetir sem efeito duplicado (cada estabelecimento muda de situação e recebe o e-mail uma vez só): se o servidor ficou fora do ar, a primeira hora depois recupera.
  - Segunda trava no acesso (`App\Platform\Http\EnforceBilling`, antes de conferir se o estabelecimento está ativo): teste vencido já vira "devendo" e carência vencida já suspende na hora, sem esperar a rotina. Em dia, não faz consulta.
  - Faixa no painel do dono: dias que faltam (e "termina hoje, às HH:MM" no último dia); depois, "Seu teste grátis terminou" ou "Fatura em aberto" com a data limite (`Tenant::billingDeadline()`).
  - `BILLING_DRIVER=fake` (padrão): nada sai da máquina; o link da fatura abre uma página com "Simular pagamento". Só vale fora de produção: com `APP_ENV=production` a assinatura é recusada com aviso (`UnavailableGateway`) e Admin → Saúde mostra o que falta configurar.
  - CPF ou CNPJ de quem paga: pedido na tela Assinatura (já vem com o do cadastro do estabelecimento), porque o Asaas não cria o cliente sem ele. Se o gateway recusar ou cair, a tela mostra o motivo.
  - `BILLING_DRIVER=asaas`: configure `ASAAS_API_KEY` (sandbox por padrão) e `ASAAS_WEBHOOK_TOKEN`, e cadastre no Asaas o webhook `https://<seu-domínio>/webhooks/billing/asaas`. O cliente paga por Pix, boleto ou cartão na fatura do Asaas. Webhooks repetidos são ignorados; os que falharam são processados quando o Asaas manda de novo (`billing_events`).
- **Admin da plataforma → Assinaturas:** receita recorrente (MRR), recebido no mês, em aberto, estabelecimentos por situação, faturas e planos. Na página do estabelecimento: trocar plano, +7 dias de teste e cortesia.

- **Admin da plataforma → Início** (`/`): o que pede ação, com o número e o link para a lista já filtrada (recortes em `App\Platform\TenantSegments`): novos na semana, teste acabando (até 7 dias), inadimplentes, e-mail não confirmado, travados no começo (mais de 2 dias e nenhum pedido) e pararam de vender (sem pedido há mais de 14 dias). Também: ativos, MRR, pedidos e vendas dos restaurantes nos últimos 30 dias e os cadastros recentes com o progresso dos primeiros passos.
- **Uso de cada estabelecimento** (`public.tenant_activity`, `App\Platform\TenantActivityCollector`): pedidos no mês e em 30 dias, vendido, último pedido, produtos, usuários ativos, primeiros passos e último acesso, lidos do schema de cada um por `platform:collect-activity` (de hora em hora, aos 15 minutos; "Atualizar agora" no Início) e ao abrir o estabelecimento no admin. A lista filtra e ordena por esses números sem abrir schema por schema.
- **Admin → Estabelecimentos** (`/tenants`): recortes prontos, busca por nome, slug, e-mail ou CNPJ, ordem (recentes, mais pedidos, último pedido, nome) e "Exportar CSV" com os mesmos filtros. Colunas: assinatura, primeiros passos, pedidos em 30 dias, último pedido e e-mail não confirmado.
- **Admin → estabelecimento:** "Como está indo" (números e cada etapa dos primeiros passos: feita, pulada ou faltando) e "Editar dados" (nome, CNPJ e e-mail do responsável, registrado nos eventos). Trocar o e-mail de quem não confirmou reenvia o link para o endereço novo; o aviso de e-mail pendente tem "Reenviar link", "Corrigir e-mail" e "Marcar como confirmado". O e-mail de cobrança no gateway (Asaas) não muda por aqui.
- **Admin → busca rápida** (Ctrl+K ou "Buscar estabelecimento" no topo, `GET /busca`): estabelecimentos por nome, slug, e-mail ou CNPJ, as telas e os recortes. O admin também tem os avisos rápidos e as tabelas em cartões no celular.

- **Admin → Planos** (`/planos`): criar e editar planos na tela (preço, dias de teste, limites, recursos, vitrine, ativo e ordem); o identificador (link do cadastro) não muda depois de criado. Preço novo vale para novas assinaturas e trocas: as que já estão no gateway seguem com o valor antigo. Suporte só consulta.
- **Admin → Equipe** (`/equipe`, só admin): convite por e-mail com link assinado (72 h, `App\Platform\TeamInvites`) para a pessoa escolher a senha; o link morre quando a senha muda. Perfil admin ou suporte, desativar, reenviar convite e zerar o 2FA (celular perdido). Ninguém tira o próprio acesso e sempre sobra um admin ativo. `platform:create-user` continua para o primeiro admin.
- **Admin → Registro** (`/registro`, `public.platform_audit_logs`): o que cada pessoa da equipe fez, com filtro por pessoa e por ação. Ações num estabelecimento entram sozinhas (`Tenant::recordEvent` com alguém logado no admin); planos, equipe, avisos e fila usam `PlatformAuditLog::record()`.
- **Admin → Saúde** (`/sistema`, `App\Platform\SystemHealth`): tarefas com falha na fila (com "Tentar de novo" e "Descartar"), tamanho da fila, agendador parado (rotina de hora em hora atrasada), estabelecimentos sem backup em 36 h, backup do banco inteiro, cópia externa dos backups, avisos do gateway não processados, termos e privacidade por preencher ou revisar, estabelecimentos presos na criação ou restauração e espaço em disco. Problema ou atenção aparece também no Início. (`/saude` sem login é o health check JSON da infraestrutura.)
- **Admin → Avisos** (`/avisos`, só admin; `public.announcements`): faixa no topo do painel dos estabelecimentos, com tipo (informação, novidade, atenção), público (todos ou só o dono), planos, link, início e fim, e "Entendi" (opcional; fica em `announcement_dismissals` por pessoa). Prévia na hora de escrever e quantos já fecharam.

## Interface

- **Design system** em `resources/css/app.css` (painel, garçom, entregador, cardápio e admin), com as regras em `docs/DESIGN-PAINEL.md`: variáveis de cor, letra (Archivo), cantos e sombras no `@theme`, e as classes `card`, `btn-*`, `input`, `badge-*`, `table`, `alert-*`, `tab`, `chip`, `segment`, `stat-*` e `dim`. A paleta padrão do Tailwind está desligada: só existem as cores do projeto. Mudar ali muda o sistema inteiro.
- **Site do sistema** (a página inicial, `/`): tem direção visual própria, descrita em `DESIGN.md`. Fica em `resources/views/central/home.blade.php`, no layout `layouts.landing` e em `resources/css/landing.css`/`resources/js/landing.js` (sem Tailwind, Livewire nem Alpine, para abrir rápido no celular). Preços, limites e dias de teste vêm dos planos do banco; as telas mostradas ficam em `public/site/` e são de um restaurante fictício. Cadastro, entrada, termos e privacidade usam o mesmo visual por `resources/css/site.css` (layouts `layouts.site` e `layouts.guest`); o que é comum está em `resources/css/mundo.css`.
- **Componentes:** `<x-icon name="..."/>` (ícones de traço, caminhos em `App\Support\Icons`), `<x-ui.page-header>`, `<x-ui.stat>` e `<x-ui.empty>`.
- **Layouts:** `layouts.app` (painel com barra lateral, itens em `App\Support\PanelMenu`; gaveta no celular), `layouts.public` (casca do app do cardápio), `layouts.guest` (login) e `layouts.platform` (admin). Telas de operação (cozinha, PDV, mesas) usam a largura toda com `#[Layout('components.layouts.app', ['wide' => true])]`.
- **Confirmação** (`resources/js/dialogs.js`): modal próprio no lugar do `confirm()` do navegador (no celular, sobe de baixo). O `wire:confirm` do Livewire já usa o modal sem mudar as telas: o texto até o primeiro "?" vira o título, o resto a explicação, e o verbo inicial vira o botão ("Excluir o cupom X?" → botão "Excluir", vermelho para ações destrutivas, com o foco no "Cancelar"). Ajustes opcionais: `data-confirm-button="..."` e `data-confirm-tone="danger|default"`. Fora do Livewire: `confirmDialog('Texto?').then((ok) => ...)`.
- **Máscaras** (`resources/js/masks.js`): `data-mask="phone|cpf|cnpj|doc|cep"` em qualquer campo (wire:model, x-model ou formulário comum). Estão no telefone do checkout, do PDV, da ficha do cliente, do cadastro e do teste de WhatsApp; no CNPJ e telefone do estabelecimento e da plataforma; e nos CEPs. O servidor aceita com ou sem pontuação e guarda o telefone só com os dígitos.
- **CEP pelo ViaCEP** (`data-cep` + `data-cep-field="street|number|district|city|state|city_code"` no mesmo `[data-cep-scope]`): ao completar o CEP, o navegador consulta `viacep.com.br` e preenche rua, bairro, cidade e UF, e leva o cursor ao número. Com taxa por bairro, escolhe o bairro da lista (sem diferenciar acento e maiúsculas) e avisa quando ele não está na área de entrega. Está no checkout online, no PDV (o CEP fica no pedido e no cadastro do cliente) e no cadastro do estabelecimento.
- **E-mails** (`resources/views/vendor/mail` e `vendor/notifications/email.blade.php`): marca no alto (quadradinho laranja com a inicial; nos e-mails do restaurante, o nome dele), cartão branco com faixa colorida pelo tipo, título, caixa de detalhes "campo · valor", botão laranja e rodapé em português, com versão só texto. Nas notificações: `->level('success'|'error')` (faixa verde "Tudo certo" ou âmbar "Atenção") e `$message->viewData['details']`/`['brand']`. Os avisos da plataforma usam `TenantNotice($assunto, $linhas, $botão, $link, details: [...], level: 'warning', title: ...)`. Para ver: Mailpit em `http://localhost:8025`.
- **Avisos rápidos** (`resources/js/toasts.js`): "Produto salvo", "Pedido #12: Pronto" e erros aparecem num aviso que some sozinho (no celular no alto; no computador embaixo à esquerda, longe do alarme de pedido). No Livewire, `$this->toast('Texto', 'success|error|warning|info')` (trait `App\Livewire\Tenant\Concerns\Toasts`); com `undo: 'metodo', params: [...]` o aviso ganha "Desfazer" (esgotar produto, pausar cupom, bairro e categoria). Antes de redirecionar, `session()->flash('status'|'error', ...)` vira aviso na tela seguinte. Fora do Livewire: `window.toast('Texto', { tone })`.
- **Botão ocupado** (`resources/js/busy.js`): todo `wire:click` e `wire:submit` trava o botão no clique até a resposta (o segundo clique é ignorado, sem pedido ou lançamento repetido) e mostra a rodinha depois de 150 ms; formulários comuns travam até a página seguinte. Botão que pode ser tocado várias vezes seguidas (adicionar produto no PDV) leva `data-busy="off"`. Erro de validação fora da tela: a página rola até o primeiro campo com erro.
- **Busca rápida** (Ctrl+K ou "Buscar" no menu; `partials/command-palette`, `resources/js/palette.js`, `GET /busca`): telas e ações (filtradas no navegador, sem diferenciar acento, com palavras-chave: "balcão" acha o PDV) e pedidos (#número, nome ou telefone), clientes, produtos e insumos, cada grupo só para quem tem a permissão.
- **Atalhos de teclado** (`resources/js/shortcuts.js`): `data-hotkey="F9 ctrl+enter"` num botão, link ou campo faz a tecla clicar nele (ou focar o campo); letras não disparam enquanto se digita, F1–F12, Esc e Ctrl/Alt sim. Com uma janela aberta (`role="dialog" aria-modal="true"`), só valem os atalhos de dentro dela. `?` mostra a lista da tela (botão "Atalhos" no PDV e no painel). PDV: `/` ou F3 busca (Enter adiciona o primeiro, Esc limpa), F2 telefone, F4 pagamento, Alt+1/2/3 balcão/retirada/entrega, F9 ou Ctrl+Enter finaliza, Alt+Backspace limpa; na janela de adicionais, Ctrl+Enter adiciona. Comanda: F9 envia para a cozinha. Painel de pedidos: setas escolhem o pedido, Enter avança, I reimprime, X cancela, S som, F tela cheia, N venda no balcão.
- **Telas vazias que ensinam** (`<x-ui.empty>` com ações no slot): lista vazia diz o que fazer e leva lá (cardápio vazio: criar categoria ou produto, importar planilha ou usar um modelo pronto; clientes, insumos e bairros: importar planilha; combos e adicionais: criar o primeiro). Busca ou filtro sem resultado é outro aviso, com "Limpar filtros".
- **Tabelas em cartões no celular** (`<table class="table table-cards">`, `resources/js/table-cards.js`): abaixo de 640 px cada linha vira um cartão, com a primeira coluna de título, o nome da coluna ao lado de cada valor e a coluna de ações no rodapé. Para mudar o papel de uma coluna, `data-card="title|actions|field|hide"` no `<th>`. Está nas listas de produtos, categorias, combos, cupons, clientes, pedidos, estoque, fichas, financeiro, caixas, bairros, mesas, usuários, perfis e auditoria.
- **Cozinha** (`/pedidos`): o cartão muda de cor com o tempo de espera (10 e 20 minutos). Tem tela cheia para TV ou tablet e aviso sonoro de pedido novo (o pedido online e o de mesa tocam até ser aceitos; veja "Avisos com som").

## Comandos

| Comando | O que faz |
|---|---|
| `central:migrate [--fresh] [--seed]` | migra o schema `public` (plataforma) |
| `platform:collect-activity` | lê o uso de cada estabelecimento para o Início e a lista do admin (agendado de hora em hora) |
| `tenants:create {slug} {nome} [--owner-email=] [--owner-name=] [--domain=] [--document=]` | provisiona schema, migrations, seed, dados iniciais e dono |
| `tenants:invite-user {slug} {email} {nome} [--role=dono]` | cria usuário no estabelecimento e envia o convite |
| `tenants:migrate [--tenant=slug] [--pretend]` | migra todos os tenants ativos e suspensos, ou um só |
| `tenants:rollback [--tenant=slug] [--step=1]` | desfaz migrations de tenant |
| `tenants:seed [--tenant=slug] [--class=]` | roda seeders de tenant (idempotente) |
| `tenants:status` | status, schema, versão e migrations pendentes de cada tenant |
| `tenants:roles [--tenant=slug]` | cria/ajusta o papel do PostgreSQL de cada estabelecimento |
| `tenants:photos [--tenant=slug] [--dry-run]` | reduz as fotos antigas do cardápio, do logo e da capa (as novas já entram reduzidas) |
| `platform:backup-database [--catch-up]` | backup do banco inteiro, com cópia no bucket se configurado (agendado de hora em hora com `--catch-up`: um por dia, a partir das 02:00) |
| `platform:create-user {email} {nome} [--role=admin]` | cria usuário da equipe do SaaS |
| `tenants:backup [--tenant=slug] [--kind=manual] [--catch-up]` | backup do schema e dos arquivos (agendado de hora em hora com `--catch-up`: o diário de quem ainda não tem um hoje, a partir das 03:00) |
| `tenants:restore {slug} [--backup=id] [--force]` | sem `--backup`, lista os backups; com ele, restaura |
| `tenants:prune-backups` | apaga backups fora da retenção (04:30) |
| `tenants:purge-deleted` | remove de vez quem passou da carência de exclusão (05:00) |
| `billing:check` | fim de teste, inadimplência, suspensão e reativação (de hora em hora) |

Ordem do deploy: `central:migrate`, `tenants:migrate`, `tenants:seed`. Se a migration falhar em um tenant, os outros seguem, a falha vai para `tenant_events` e o comando termina com erro; o `scripts/deploy.sh` então para, sai da manutenção e deixa a versão anterior no ar.

## Testes

```bash
docker compose exec app php artisan test
```

Os testes rodam contra PostgreSQL e Redis reais (banco `saas_test`, Redis DB 14/15). A cada execução, o `public` é recriado e os tenants `teste1` e `teste2` são provisionados.

## Acesso e permissões

- **Usuários** vivem na tabela `users` do schema do tenant. O mesmo e-mail em dois estabelecimentos são contas independentes. Ninguém digita a senha de outra pessoa: usuário novo recebe um convite por e-mail.
- **Permissões** são o enum `App\Modules\Access\Permission`. **Perfis** são dados do tenant que agrupam permissões; os padrões são Dono, Gerente, Caixa, Garçom, Cozinha e Entregador, e o dono pode criar outros. A checagem usa `Gate::before`, então rotas usam `can:users.manage`, o Livewire usa `$this->authorize('users.manage')` e as views usam `@can`.
- **Contra escalada de privilégio:** só um dono concede o perfil de dono ou edita outro dono. Ninguém concede um perfil ou permissão que não tem. Sempre resta pelo menos um dono ativo.
- **Desativar** um usuário derruba a sessão dele na próxima requisição. Trocar a senha encerra as outras sessões (`AuthenticateSession`).
- **Login:** rate limit por tenant + e-mail + IP. Tokens de redefinição ficam no schema do tenant, e um token de A não vale em B.
- **Auditoria:** `audit_logs` registra login, logout, senhas, usuários, perfis, estabelecimento, horários e configurações, e aparece em `/auditoria`.
- **Admin da plataforma:** guard `platform` (tabela `public.platform_users`), só em `admin.localhost`, com 2FA TOTP obrigatório. No host de um tenant, o guard é sempre o `web`; no admin, sempre o `platform`.

## Como a tenancy funciona

- **Conexões:** `central` sempre em `public`; `tenant` é a padrão e, sem tenant ativo, aponta para `tenant_none`, um schema que não existe. Assim, qualquer query sem tenant falha.
- **search_path do tenant:** `"<schema>,extensions"`, nunca `public`. Só `App\Tenancy\SchemaManager` mexe nele (há um teste de arquitetura que garante isso).
- **Schema:** o nome é `tenant_<ulid>`, gerado pelo sistema e imutável. Ele vem sempre de `public.tenants`, nunca da URL, e é validado por `/^tenant_[a-z0-9]{6,40}$/`.
- **Requisição:** `IdentifyTenant` resolve o tenant pelo host (`tenant_domains`) ou pelo slug (`/cardapio/{slug}`). Depois, `EnsureTenantIsActive` bloqueia suspenso (403) e provisioning/excluído (404) e ativa o contexto. Só então a sessão inicia. `EnsureSessionBelongsToTenant` derruba sessões de outro tenant. No `terminate`, o estado fechado volta.
- **Contexto auxiliar:** o prefixo de cache vira `tenant:<id>:`, o disco `tenant` aponta para `storage/app/tenants/<id>` (logo do estabelecimento, uploads do Livewire) e os logs ganham `tenant_id`. A sessão usa um store próprio com prefixo fixo e fica isolada pelo cookie por host.
- **Jobs:** use o trait `App\Tenancy\Jobs\TenantAware`. O id do tenant vai no payload, e o worker reativa esse tenant e reseta no fim. Despachar sem tenant ativo é erro.
- **Livewire:** `/livewire/update`, upload e preview passam pelo grupo `tenant`. No `admin.localhost`, existe uma rota de update própria no grupo `platform`, registrada antes da do tenant.
- **Role do PostgreSQL por tenant:** está preparado (`config('tenancy.database_roles')`, ponto marcado em `SchemaManager::switchTo`), mas não ativado.

Estrutura: `app/Tenancy` (camada de tenancy), `app/Platform` (admin da plataforma, onboarding), `app/Modules/{Access,Establishment,Menu,Orders,Customers,Tables,Cash,Stock,Finance,Reports}` (negócio; não pode usar `Platform`), `app/Support` (Money, Quantity), `app/Livewire/{Tenant,Platform}` (telas), `database/migrations/{central,tenant}`.
