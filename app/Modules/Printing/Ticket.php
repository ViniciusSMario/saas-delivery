<?php

namespace App\Modules\Printing;

/**
 * Monta um cupom de bobina, linha a linha, sem saber onde ele vai sair. Quem quebra o texto na
 * largura do papel é a saída: o navegador (resources/views/printing/tickets.blade.php) ou o
 * ESC/POS da impressora de rede. Espaços no começo do texto viram recuo.
 */
final class Ticket
{
    /** @var list<array{text: string, style: string, align: string, right?: string}> */
    private array $lines = [];

    /** Letra dupla: o que se lê de longe na cozinha. */
    public function big(string $text, string $align = 'center'): self
    {
        return $this->add($text, 'big', $align);
    }

    public function bold(string $text, string $align = 'left'): self
    {
        return $this->add($text, 'bold', $align);
    }

    public function line(string $text = '', string $align = 'left'): self
    {
        return $this->add($text, 'normal', $align);
    }

    /**
     * Texto à esquerda e valor encostado na direita (ex.: "Subtotal          R$ 40,00").
     *
     * @param  'normal'|'bold'|'tall'  $style  tall: total em destaque
     */
    public function pair(string $left, string $right, string $style = 'normal'): self
    {
        $this->lines[] = ['text' => $left, 'style' => $style, 'align' => 'left', 'right' => $right];

        return $this;
    }

    /** Linha de ponta a ponta do papel. */
    public function rule(string $char = '-'): self
    {
        return $this->add($char, 'rule', 'left');
    }

    /** @return list<array{text: string, style: string, align: string, right?: string}> */
    public function lines(): array
    {
        return $this->lines;
    }

    private function add(string $text, string $style, string $align): self
    {
        $this->lines[] = ['text' => $text, 'style' => $style, 'align' => $align];

        return $this;
    }
}
