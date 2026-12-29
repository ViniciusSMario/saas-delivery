<?php

namespace App\Modules\Fiscal\Nfce;

use App\Modules\Establishment\Models\Establishment;
use App\Modules\Establishment\Models\Setting;
use App\Modules\Fiscal\FiscalCodes;
use App\Modules\Fiscal\InvoiceDraft;
use App\Modules\Fiscal\InvoiceLine;
use App\Modules\Fiscal\Models\FiscalSettings;
use App\Support\Money;
use App\Support\TaxId;
use NFePHP\NFe\Make;
use RuntimeException;

/**
 * Escreve o XML da NFC-e (modelo 65, leiaute 4.00) a partir da prévia, ainda sem assinatura.
 * Sempre no ambiente de homologação: a nota sai marcada como sem valor fiscal.
 *
 * Só Simples Nacional e MEI, que não destacam imposto na nota. Os outros regimes precisam do
 * cálculo de ICMS, PIS/COFINS, IBS e CBS, que o sistema ainda não faz.
 */
class InvoiceXml
{
    /** Pacote de regras da SEFAZ (pasta em vendor/nfephp-org/sped-nfe/schemes). */
    public const SCHEMA = 'PL_010i';

    public const HOMOLOGATION = 2;

    private const SERIES = 1;

    /** PIS/COFINS com alíquota, que o grupo fiscal ainda não guarda. */
    private const TAXED_PIS_COFINS = ['01', '02'];

    /** Cartão de crédito e débito: a nota pede o grupo do cartão. */
    private const CARDS = ['03', '04'];

    /** @return list<string> o que impede escrever o XML desta venda */
    public function blockers(InvoiceDraft $draft): array
    {
        if ($draft->problems !== []) {
            return ['Resolva antes o que falta nesta venda.'];
        }

        $regime = FiscalSettings::current()->tax_regime;

        if (! $regime->usesCsosn()) {
            return ["O regime \"{$regime->label()}\" destaca impostos na nota, e o sistema ainda não calcula esses valores."];
        }

        if ($regime->requiresIbsCbs()) {
            return ['A nota do Simples Nacional já precisa de IBS e CBS, e o sistema ainda não calcula esses valores.'];
        }

        $taxed = collect($draft->lines)->pluck('profile')->filter(fn ($profile) => in_array($profile->pis_cofins_cst, self::TAXED_PIS_COFINS, true));

        return $taxed->pluck('name')->unique()
            ->map(fn (string $name) => "O grupo \"{$name}\" usa PIS/COFINS com alíquota, que o sistema ainda não guarda. No Simples, confirme esse código com o contador.")
            ->values()->all();
    }

    public function write(InvoiceDraft $draft, int $number): string
    {
        $make = new Make(self::SCHEMA);
        $make->taginfNFe((object) ['versao' => '4.00']);

        $this->identification($make, $draft, $number);
        $this->seller($make);
        $this->buyer($make, $draft);

        foreach ($draft->lines as $i => $line) {
            $this->item($make, $line, $i + 1);
        }

        $this->transport($make, $draft);
        $this->payments($make, $draft);
        $make->taginfAdic((object) ['infCpl' => 'Documento de teste gerado no sistema e nao enviado a SEFAZ. Sem valor fiscal.']);

        $xml = $make->render();

        if ($make->getErrors() !== []) {
            throw new RuntimeException(implode(' ', $make->getErrors()));
        }

        $this->assertTotal($xml, $draft->total());

        return $xml;
    }

    private function identification(Make $make, InvoiceDraft $draft, int $number): void
    {
        $make->tagide((object) [
            'cUF' => FiscalCodes::STATES[mb_strtoupper(Establishment::current()->state)],
            'natOp' => 'VENDA',
            'mod' => 65,
            'serie' => self::SERIES,
            'nNF' => $number,
            'dhEmi' => now(Setting::read('timezone', 'America/Sao_Paulo'))->format('Y-m-d\TH:i:sP'),
            'tpNF' => 1,
            'idDest' => 1,
            'cMunFG' => FiscalSettings::current()->city_code,
            'tpImp' => 4,
            'tpEmis' => 1,
            'tpAmb' => self::HOMOLOGATION,
            'finNFe' => 1,
            'indFinal' => 1,
            'indPres' => $draft->isDelivery ? 4 : 1,
            // Venda pelo próprio cardápio, sem marketplace no meio.
            'indIntermed' => $draft->isDelivery ? 0 : null,
            'procEmi' => 0,
            'verProc' => $this->text(config('app.name'), 20),
        ]);
    }

    private function seller(Make $make): void
    {
        $establishment = Establishment::current();
        $settings = FiscalSettings::current();

        $make->tagemit((object) [
            'CNPJ' => TaxId::normalize($establishment->document),
            'xNome' => $this->text($establishment->legal_name, 60),
            'xFant' => $this->text($establishment->trade_name, 60),
            'IE' => $settings->state_registration,
            'CRT' => $settings->tax_regime->value,
        ]);
        $make->tagenderEmit($this->address($establishment->only(['street', 'number', 'complement', 'district', 'city', 'state', 'zip_code'])
            + ['city_code' => $settings->city_code, 'phone' => $establishment->phone]));
    }

    private function buyer(Make $make, InvoiceDraft $draft): void
    {
        if (blank($draft->cpf)) {
            return;
        }

        $make->tagdest((object) ['CPF' => $draft->cpf, 'xNome' => $this->text($draft->customerName, 60), 'indIEDest' => 9]);

        if ($draft->isDelivery) {
            $make->tagenderDest($this->address($draft->address));
        }
    }

    private function item(Make $make, InvoiceLine $line, int $position): void
    {
        $profile = $line->profile;
        $unitPrice = number_format($line->gross->cents / 100 / $line->quantity, 10, '.', '');

        $make->tagprod((object) [
            'item' => $position,
            'cProd' => $this->text($line->code, 60),
            'cEAN' => 'SEM GTIN',
            'xProd' => $this->text(implode(' + ', [$line->name, ...$line->extras]), 120),
            'NCM' => $profile->ncm,
            'CEST' => $profile->cest,
            'CFOP' => $profile->cfop,
            'uCom' => 'UN',
            'qCom' => $line->quantity,
            'vUnCom' => $unitPrice,
            'vProd' => $this->decimal($line->gross),
            'cEANTrib' => 'SEM GTIN',
            'uTrib' => 'UN',
            'qTrib' => $line->quantity,
            'vUnTrib' => $unitPrice,
            'vFrete' => $line->freight->isZero() ? null : $this->decimal($line->freight),
            'vDesc' => $line->discount->isZero() ? null : $this->decimal($line->discount),
            'indTot' => 1,
        ]);
        $make->tagimposto((object) ['item' => $position]);
        $make->tagICMSSN((object) ['item' => $position, 'orig' => $profile->origin, 'CSOSN' => $profile->icms_code]);

        // Opcional na NFC-e: sai só quando o contador preencheu o código no grupo fiscal.
        if ($cst = $profile->pis_cofins_cst) {
            $make->tagPIS((object) ['item' => $position, 'CST' => $cst, 'vBC' => 0, 'pPIS' => 0, 'vPIS' => 0]);
            $make->tagCOFINS((object) ['item' => $position, 'CST' => $cst, 'vBC' => 0, 'pCOFINS' => 0, 'vCOFINS' => 0]);
        }
    }

    /** Na entrega, o entregador é do restaurante (transporte próprio de quem vende). */
    private function transport(Make $make, InvoiceDraft $draft): void
    {
        $make->tagtransp((object) ['modFrete' => $draft->isDelivery ? 3 : 9]);

        if ($draft->isDelivery) {
            $establishment = Establishment::current();
            $make->tagtransporta((object) [
                'CNPJ' => TaxId::normalize($establishment->document),
                'xNome' => $this->text($establishment->legal_name, 60),
                'IE' => FiscalSettings::current()->state_registration,
                'xEnder' => $this->text("{$establishment->street}, {$establishment->number}", 60),
                'xMun' => $this->text($establishment->city, 60),
                'UF' => mb_strtoupper($establishment->state),
            ]);
        }
    }

    private function payments(Make $make, InvoiceDraft $draft): void
    {
        $make->tagpag((object) ['vTroco' => null]);

        foreach ($draft->payments as $payment) {
            $make->tagdetPag((object) [
                'tPag' => $payment['code'],
                'xPag' => $payment['code'] === '99' ? $this->text($payment['label'], 60) : null,
                'vPag' => $this->decimal($payment['amount']),
                // 2: maquininha separada do sistema. A bandeira ainda não é guardada.
                'tpIntegra' => in_array($payment['code'], self::CARDS, true) ? 2 : null,
            ]);
        }
    }

    /** @param  array<string, ?string>  $data */
    private function address(array $data): object
    {
        return (object) [
            'xLgr' => $this->text($data['street'], 60),
            'nro' => $this->text($data['number'], 60),
            'xCpl' => $this->text($data['complement'], 60),
            'xBairro' => $this->text($data['district'], 60),
            'cMun' => $data['city_code'],
            'xMun' => $this->text($data['city'], 60),
            'UF' => mb_strtoupper($data['state']),
            'CEP' => $this->digits($data['zip_code'] ?? null),
            'cPais' => 1058,
            'xPais' => 'BRASIL',
            'fone' => $this->digits($data['phone'] ?? null),
        ];
    }

    /** A biblioteca soma a nota por conta própria: se não der o valor da venda, algo saiu errado. */
    private function assertTotal(string $xml, Money $expected): void
    {
        $total = preg_match('/<vNF>([\d.]+)<\/vNF>/', $xml, $match) ? $match[1] : 'nenhum';

        if ($total !== $this->decimal($expected)) {
            throw new RuntimeException("O total do XML ({$total}) não é o da venda ({$this->decimal($expected)}).");
        }
    }

    private function decimal(Money $value): string
    {
        return number_format($value->cents / 100, 2, '.', '');
    }

    private function digits(?string $value): ?string
    {
        return preg_replace('/\D/', '', (string) $value) ?: null;
    }

    /** Texto como a SEFAZ aceita: numa linha só, sem espaço nas pontas e no tamanho do campo. */
    private function text(?string $value, int $max): ?string
    {
        return trim(mb_substr(trim(preg_replace('/[\s\p{C}]+/u', ' ', (string) $value)), 0, $max)) ?: null;
    }
}
