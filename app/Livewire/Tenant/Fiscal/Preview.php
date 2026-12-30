<?php

namespace App\Livewire\Tenant\Fiscal;

use App\Modules\Establishment\Models\Establishment;
use App\Modules\Establishment\Models\Setting;
use App\Modules\Fiscal\FiscalFeature;
use App\Modules\Fiscal\InvoiceDraft;
use App\Modules\Fiscal\InvoicePreview;
use App\Modules\Fiscal\Models\FiscalSettings;
use App\Modules\Fiscal\Nfce\TestInvoice;
use App\Modules\Orders\Models\Order;
use App\Modules\Tables\CommandStatus;
use App\Modules\Tables\Models\Command;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Component;

/** A nota que sairia de uma venda (pedido ou conta de mesa fechada). Não grava nem envia nada. */
#[Title('Prévia da nota')]
class Preview extends Component
{
    public const ORDER = 'pedido';

    public const COMMAND = 'conta';

    #[Locked]
    public string $kind;

    #[Locked]
    public int $id;

    /** Chave de acesso do último XML de teste. */
    #[Locked]
    public ?string $xmlKey = null;

    /** @var list<string> */
    #[Locked]
    public array $xmlErrors = [];

    public function boot(): void
    {
        abort_unless(FiscalFeature::enabled(), 404);
    }

    public function mount(string $kind, int $id): void
    {
        $this->kind = $kind;
        $this->id = $id;

        // O que foi pedido na mesa sai na nota da conta, não pedido a pedido.
        if ($kind === self::ORDER && $commandId = Order::findOrFail($id)->command_id) {
            $this->redirectRoute('fiscal.preview', [self::COMMAND, $commandId], navigate: true);
        }
    }

    /** Gera e baixa o XML de teste. Com erro, mostra na tela o que as regras oficiais recusaram. */
    public function testXml(InvoicePreview $preview, TestInvoice $test)
    {
        $this->authorize('fiscal.manage');
        abort_unless(TestInvoice::available(), 404);

        $sale = $this->sale();
        ['xml' => $xml, 'key' => $this->xmlKey, 'errors' => $this->xmlErrors] = $test->generate($this->draft($preview, $sale), $sale->number);

        return $xml ? response()->streamDownload(fn () => print ($xml), "teste-nfce-{$this->xmlKey}.xml", ['Content-Type' => 'application/xml']) : null;
    }

    private function sale(): Order|Command
    {
        return $this->kind === self::ORDER ? Order::findOrFail($this->id) : Command::where('status', CommandStatus::Closed)->findOrFail($this->id);
    }

    private function draft(InvoicePreview $preview, Order|Command $sale): InvoiceDraft
    {
        return $sale instanceof Order ? $preview->forOrder($sale) : $preview->forCommand($sale);
    }

    public function render(InvoicePreview $preview)
    {
        $isOrder = $this->kind === self::ORDER;
        $sale = $this->sale();
        $date = ($isOrder ? $sale->created_at : $sale->closed_at)->timezone(Setting::read('timezone', 'America/Sao_Paulo'));

        return view('livewire.tenant.fiscal.preview', [
            'draft' => $this->draft($preview, $sale),
            'canTestXml' => TestInvoice::available(),
            'sale' => ($isOrder ? "Pedido #{$sale->number}" : "{$sale->displayName()} · conta #{$sale->number}").' · '.$date->format('d/m/Y H:i'),
            'saleUrl' => match (true) {
                $isOrder && auth()->user()->can('orders.view') => route('orders.show', $sale),
                ! $isOrder && auth()->user()->can('tables.manage') => route('tables.command', $sale),
                default => null,
            },
            'establishment' => Establishment::current(),
            'settings' => FiscalSettings::current(),
        ]);
    }
}
