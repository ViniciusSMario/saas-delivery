<?php

namespace App\Modules\Fiscal;

/**
 * Pontos de partida para o formulário de grupo fiscal (nada é gravado sem a pessoa salvar).
 * Bebida comprada pronta vem sem CFOP e sem ICMS: ter ou não ST depende do estado.
 */
final class FiscalTemplates
{
    public const ALL = [
        'dishes' => ['name' => 'Pratos e lanches', 'ncm' => '21069090', 'cfop' => '5101', 'ibs_cbs_class' => '200047'],
        'bakery' => ['name' => 'Pizzas, salgados e bolos', 'ncm' => '19059090', 'cfop' => '5101', 'ibs_cbs_class' => '200047'],
        'juices' => ['name' => 'Sucos naturais', 'ncm' => '20098990', 'cfop' => '5101', 'ibs_cbs_class' => '200047'],
        'sodas' => ['name' => 'Refrigerantes', 'ncm' => '22021000', 'cfop' => '', 'ibs_cbs_class' => '000001'],
        'water' => ['name' => 'Água mineral', 'ncm' => '22011000', 'cfop' => '', 'ibs_cbs_class' => '000001'],
        'beers' => ['name' => 'Cervejas', 'ncm' => '22030000', 'cfop' => '', 'ibs_cbs_class' => '000001'],
    ];
}
