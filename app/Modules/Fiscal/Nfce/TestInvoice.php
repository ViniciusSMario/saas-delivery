<?php

namespace App\Modules\Fiscal\Nfce;

use App\Modules\Establishment\Models\Establishment;
use App\Modules\Fiscal\InvoiceDraft;
use App\Support\TaxId;
use NFePHP\Common\Certificate;
use NFePHP\Common\Exception\ValidatorException;
use NFePHP\NFe\Tools;
use RuntimeException;

/**
 * Nota de teste, feita toda aqui: assina com um certificado inventado na hora e confere o XML com
 * as regras oficiais (XSD). Não envia nada à SEFAZ, que recusaria este certificado, e não grava nada.
 */
class TestInvoice
{
    public function __construct(private readonly InvoiceXml $writer) {}

    public static function available(): bool
    {
        return (bool) config('fiscal.xml_test');
    }

    /** @return array{xml: ?string, key: ?string, errors: list<string>} sem erros, o XML está assinado e dentro das regras */
    public function generate(InvoiceDraft $draft, int $number): array
    {
        if ($blockers = $this->writer->blockers($draft)) {
            return ['xml' => null, 'key' => null, 'errors' => $blockers];
        }

        $previous = libxml_use_internal_errors(true);

        try {
            $tools = $this->tools();
            $xml = $tools->signNFe($this->writer->write($draft, $number));
        } catch (ValidatorException $e) {
            return ['xml' => null, 'key' => null, 'errors' => $this->explain($e->getMessage())];
        } finally {
            // A biblioteca muda o modo de erro do leitor de XML para o processo inteiro.
            libxml_clear_errors();
            libxml_use_internal_errors($previous);
        }

        return ['xml' => $xml, 'key' => preg_match('/Id="NFe([0-9A-Z]{44})"/', $xml, $match) ? $match[1] : null, 'errors' => []];
    }

    /**
     * Troca o texto técnico do conferidor ("Element '{...}CEP': [facet 'pattern'] The value '1372'...") pelo campo e o valor.
     *
     * @return list<string>
     */
    private function explain(string $message): array
    {
        $lines = array_filter(array_map('trim', explode("\n", str_replace('Este XML não é válido.', '', $message))));

        return array_values(array_unique(array_map(fn (string $line) => match (true) {
            (bool) preg_match("/Element '\{[^}]*\}(\w+)'.*The value '([^']*)'/", $line, $m) => "Campo {$m[1]}: as regras oficiais não aceitam o valor \"{$m[2]}\".",
            (bool) preg_match("/Element '\{[^}]*\}(\w+)'/", $line, $m) => "Campo {$m[1]}: {$line}",
            default => $line,
        }, $lines)));
    }

    private function tools(): Tools
    {
        $establishment = Establishment::current();
        $tools = new Tools(json_encode([
            'tpAmb' => InvoiceXml::HOMOLOGATION,
            'razaosocial' => $establishment->legal_name,
            'cnpj' => TaxId::normalize($establishment->document),
            'siglaUF' => mb_strtoupper($establishment->state),
            'schemes' => InvoiceXml::SCHEMA,
            'versao' => '4.00',
        ]), $this->certificate());
        $tools->model(65);
        // O QR Code versão 3 não usa o código de segurança (CSC) que a SEFAZ dá a cada empresa.
        $tools->forceQRCodeVersion('300');

        // Sem o arquivo de regras, a biblioteca pula a conferência em silêncio.
        if (! is_file($tools->pathschemes.'nfe_v4.00.xsd')) {
            throw new RuntimeException('As regras oficiais da nota ('.InvoiceXml::SCHEMA.') não estão instaladas.');
        }

        return $tools;
    }

    /** Certificado autoassinado, válido por um dia e jogado fora depois do uso. Só serve para testar a assinatura. */
    private function certificate(): Certificate
    {
        $key = openssl_pkey_new(['private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA]);
        $request = openssl_csr_new(['commonName' => 'CERTIFICADO DE TESTE SEM VALOR', 'organizationName' => 'Teste'], $key, ['digest_alg' => 'sha256']);
        $certificate = openssl_csr_sign($request, null, $key, 1, ['digest_alg' => 'sha256']);
        $password = bin2hex(random_bytes(16));

        openssl_pkcs12_export($certificate, $pfx, $key, $password);

        return Certificate::readPfx($pfx, $password);
    }
}
