@php
    $legal = config('platform.legal');
    $fill = fn (string $key, string $label) => filled($legal[$key]) ? $legal[$key] : "[preencher: {$label}]";
@endphp
<x-legal-page title="Termos de uso">
    <p>Estes termos valem entre você, que contrata o {{ config('app.name') }} para o seu estabelecimento, e {{ $fill('name', 'razão social ou nome') }}, inscrita no CPF/CNPJ {{ $fill('document', 'CPF ou CNPJ') }}, com endereço em {{ $fill('address', 'endereço') }} ("nós"). Ao criar a conta, você declara que pode responder pelo estabelecimento e que leu e aceita estes termos e a <a href="{{ route('legal.privacy') }}">política de privacidade</a>.</p>

    <h2>1. O que o sistema faz</h2>
    <p>O {{ config('app.name') }} é um sistema pela internet para restaurantes: cardápio online, pedidos, cozinha, mesas, venda no balcão, caixa, estoque e financeiro, conforme o plano escolhido. Não vendemos nem entregamos comida: a venda é sempre entre o seu estabelecimento e o seu cliente.</p>
    <p>O sistema não emite documento fiscal. Os comprovantes impressos são de controle interno e não substituem a nota.</p>

    <h2>2. Conta e acessos</h2>
    <ul>
        <li>Informe dados verdadeiros e mantenha o e-mail de cobrança atualizado: é por ele que avisamos sobre faturas e mudanças.</li>
        <li>Você decide quem da sua equipe tem acesso e o que cada um pode fazer, e responde pelo que for feito com esses acessos.</li>
        <li>Guarde as senhas e avise se suspeitar de uso indevido.</li>
    </ul>

    <h2>3. Teste grátis, preço e pagamento</h2>
    <ul>
        <li>O teste grátis dura o período informado no plano e não pede cartão. Quando ele termina, é preciso escolher um plano para continuar.</li>
        <li>A assinatura é mensal, paga por Pix, boleto ou cartão na fatura do nosso parceiro de pagamentos.</li>
        <li>Fatura vencida: o acesso continua por {{ config('platform.billing.grace_days') }} dias. Depois disso, o painel e o cardápio online ficam suspensos até o pagamento. Os dados não são apagados por causa da suspensão.</li>
        <li>Mudança de preço é avisada por e-mail com pelo menos 30 dias de antecedência e não vale para o período já pago.</li>
    </ul>

    <h2>4. Cancelamento</h2>
    <p>Você pode cancelar quando quiser, pela tela Assinatura, sem multa. O acesso continua até o fim do período pago. Se a contratação foi feita há até 7 dias, você pode desistir e receber de volta o que pagou.</p>
    <p>Antes de sair, baixe os seus dados em Exportar dados. Se você pedir a exclusão da conta, o acesso é bloqueado na hora e os dados são apagados depois de {{ config('platform.deletion_grace_days') }} dias; até lá, dá para voltar atrás. Os backups são apagados em seguida, conforme a política de privacidade.</p>

    <h2>5. O que é responsabilidade do estabelecimento</h2>
    <ul>
        <li>Cardápio, preços, fotos, promoções, qualidade dos produtos, entrega e atendimento ao seu cliente.</li>
        <li>Alvarás, regras sanitárias, impostos e emissão de documentos fiscais.</li>
        <li>Usar os dados dos seus clientes só para atendê-los e respeitar quem não quer receber mensagens.</li>
        <li>Não usar o sistema para atividade ilegal, para enviar spam, nem tentar acessar dados de outros estabelecimentos.</li>
    </ul>

    <h2>6. Seus dados e seu conteúdo</h2>
    <p>O que você cadastra é seu. Usamos esse conteúdo só para prestar o serviço, por exemplo para mostrar o cardápio aos seus clientes. O programa, a marca e o visual do sistema são nossos e a assinatura dá direito de uso enquanto estiver ativa.</p>

    <h2>7. Disponibilidade e suporte</h2>
    <p>Trabalhamos para manter o sistema no ar e fazemos backup diário, mas nenhum serviço pela internet é livre de falhas. Podem ocorrer paradas para manutenção e problemas de terceiros, como internet, energia, WhatsApp e meios de pagamento. Tenha um modo de atender se a conexão cair.</p>
    <p>Para dar suporte, nossa equipe pode acessar o seu painel. Cada acesso fica registrado, com o motivo, e você pode consultar.</p>

    <h2>8. Limite de responsabilidade</h2>
    <p>Respondemos pelos danos que causarmos, na forma da lei. Quando a lei permitir limitar, o total fica limitado ao valor pago por você nos 12 meses anteriores ao fato.</p>

    <h2>9. Suspensão por uso indevido</h2>
    <p>Podemos suspender a conta que violar estes termos ou puser em risco o sistema ou outras pessoas. Salvo urgência, avisamos antes e damos prazo para corrigir.</p>

    <h2>10. Mudanças nestes termos</h2>
    <p>Se mudarmos algo importante, avisamos por e-mail ou no painel com pelo menos 30 dias de antecedência. Se não concordar, você pode cancelar sem custo.</p>

    <h2>11. Lei e foro</h2>
    <p>Valem as leis do Brasil. Fica escolhido o foro de {{ $fill('city', 'cidade/UF') }}, salvo quando a lei garantir outro.</p>

    <h2>12. Contato</h2>
    <p>{{ $fill('email', 'e-mail de contato') }}</p>
</x-legal-page>
