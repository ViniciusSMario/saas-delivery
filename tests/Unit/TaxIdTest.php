<?php

use App\Support\TaxId;

it('confere CPF e CNPJ, com ou sem pontuação e com letras no CNPJ', function (string $value, bool $valid) {
    expect(TaxId::isValid($value))->toBe($valid);
})->with([
    'CPF' => ['529.982.247-25', true],
    'CPF sem pontuação' => ['52998224725', true],
    'CNPJ' => ['11.222.333/0001-81', true],
    'CNPJ com letras (exemplo da Receita)' => ['12.ABC.345/01DE-35', true],
    'CNPJ com letras minúsculas' => ['12abc34501de35', true],
    'CPF com dígito errado' => ['529.982.247-24', false],
    'CNPJ com dígito errado' => ['12.345.678/0001-90', false],
    'CNPJ com letras e dígito errado' => ['12.ABC.345/01DE-36', false],
    'tudo igual' => ['111.111.111-11', false],
    'zeros' => ['00.000.000/0000-00', false],
    'letra no dígito verificador' => ['12ABC34501DEA5', false],
    'curto' => ['123', false],
    'vazio' => ['', false],
]);

it('formata CPF e CNPJ e devolve o resto como veio', function () {
    expect(TaxId::format('52998224725'))->toBe('529.982.247-25')
        ->and(TaxId::format('11222333000181'))->toBe('11.222.333/0001-81')
        ->and(TaxId::format('12abc34501de35'))->toBe('12.ABC.345/01DE-35')
        ->and(TaxId::format('123'))->toBe('123')
        ->and(TaxId::format(null))->toBe('');
});
