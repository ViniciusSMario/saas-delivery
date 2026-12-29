<?php

return [

    // Oferece a parte fiscal (/fiscal) aos restaurantes. Ela é opcional: vem desligada em cada um,
    // e o dono liga se quiser. FISCAL_ENABLED=false tira do sistema inteiro.
    'enabled' => (bool) env('FISCAL_ENABLED', true),

    // Botão "Gerar XML de teste" na prévia da nota: confere o XML com as regras oficiais, sem enviar.
    // Fica fora de produção, para ninguém confundir o teste com uma nota emitida.
    'xml_test' => (bool) env('FISCAL_XML_TEST', env('APP_ENV') !== 'production'),

    // Quando o Simples Nacional passa a informar IBS e CBS na NFC-e (Ato Conjunto RFB/CGIBS
    // 7/2026). O regime normal já informa desde 03/08/2026; o MEI não informa.
    'ibs_cbs_simples_from' => '2027-03-01',

];
