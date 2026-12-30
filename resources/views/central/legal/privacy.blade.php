@php
    $legal = config('platform.legal');
    $fill = fn (string $key, string $label) => filled($legal[$key]) ? $legal[$key] : "[preencher: {$label}]";
@endphp
<x-legal-page title="Política de privacidade">
    <p>Esta política explica quais dados pessoais passam pelo {{ config('app.name') }}, para quê e quais são os seus direitos, conforme a Lei Geral de Proteção de Dados (Lei 13.709/2018).</p>

    <h2>1. Quem é responsável</h2>
    <ul>
        <li><strong>Dados de quem contrata o sistema</strong> (o dono e a cobrança): o responsável é {{ $fill('name', 'razão social ou nome') }}, CPF/CNPJ {{ $fill('document', 'CPF ou CNPJ') }}, {{ $fill('address', 'endereço') }}.</li>
        <li><strong>Dados de quem faz um pedido</strong> e da equipe do restaurante: o responsável é o restaurante. Nós guardamos e processamos esses dados em nome dele.</li>
    </ul>

    <h2>2. Se você fez um pedido</h2>
    <p>O restaurante recebe o seu nome, telefone, itens, observações, forma de pagamento e, na entrega, o endereço. Se ele emitir nota fiscal, pode pedir também o CPF, que fica só no registro daquela compra. Se você avaliar o pedido, recebe também a nota e o comentário. Esses dados servem para:</p>
    <ul>
        <li>preparar, entregar e cobrar o pedido, e falar com você sobre ele;</li>
        <li>lembrar do seu cadastro no próximo pedido, contar o cartão fidelidade e oferecer cupons do próprio restaurante;</li>
        <li>cumprir obrigações legais do restaurante.</li>
    </ul>
    <p>Não pedimos número de cartão: o pagamento do pedido é feito direto ao restaurante. Os restaurantes não veem os dados uns dos outros.</p>

    <h2>3. Se você tem um restaurante ou trabalha em um</h2>
    <p>Guardamos nome, e-mail, telefone, senha (criptografada), CPF ou CNPJ de quem paga a assinatura, faturas e um registro das ações importantes feitas no sistema, com data e endereço IP. Usamos para dar acesso, cobrar, dar suporte, avisar sobre o serviço e manter a segurança.</p>

    <h2>4. Com quem os dados são compartilhados</h2>
    <p>Não vendemos dados. Eles passam por empresas que fazem o sistema funcionar:</p>
    <ul>
        <li>hospedagem do servidor, armazenamento dos backups e envio de e-mails: {{ $fill('providers', 'nome dos provedores') }};</li>
        <li>Asaas, que emite e recebe as faturas da assinatura (nome, e-mail e CPF ou CNPJ de quem paga);</li>
        <li>WhatsApp, quando o restaurante liga os avisos do pedido por lá (telefone e texto do aviso);</li>
        <li>Google, Apple ou Mozilla, que entregam as notificações de quem as ativou no aparelho;</li>
        <li>ViaCEP, que recebe o CEP digitado para completar o endereço, e Bunny Fonts, que fornece a letra das páginas (recebem o endereço IP do aparelho);</li>
        <li>autoridades, quando a lei ou uma ordem judicial exigir.</li>
    </ul>
    <p>Alguns desses serviços podem guardar dados fora do Brasil, com as proteções que a lei exige.</p>

    <h2>5. Cookies e dados no aparelho</h2>
    <p>Usamos só cookies necessários para o login e a segurança. A sacola, a lista dos seus pedidos e os dados de entrega ficam guardados no seu próprio navegador; o CPF, só se você marcar essa opção. Não usamos cookies de propaganda.</p>

    <h2>6. Por quanto tempo guardamos</h2>
    <ul>
        <li>Pedidos e cadastros de clientes: enquanto o restaurante usar o sistema.</li>
        <li>Conta excluída: os dados são apagados {{ config('platform.deletion_grace_days') }} dias depois do pedido, e os backups em até {{ config('platform.backups.keep_other_days') }} dias depois disso.</li>
        <li>Faturas e registros exigidos por lei: pelo prazo da lei.</li>
    </ul>

    <h2>7. Segurança</h2>
    <p>A conexão é criptografada, os dados de cada restaurante ficam separados, o acesso da equipe é por perfil e há backup diário. Se acontecer um incidente com risco para você, avisamos o restaurante, os atingidos e a Autoridade Nacional de Proteção de Dados (ANPD), como manda a lei.</p>

    <h2>8. Seus direitos</h2>
    <p>Você pode pedir para confirmar se temos dados seus, ver, corrigir, receber uma cópia, apagar o que não precisa ser guardado por lei e retirar um consentimento. Se fez um pedido, fale primeiro com o restaurante. Você também pode escrever para nós e reclamar à ANPD.</p>

    <h2>9. Contato</h2>
    <p>Encarregado pelos dados pessoais: {{ $fill('email', 'e-mail de contato') }}</p>
</x-legal-page>
