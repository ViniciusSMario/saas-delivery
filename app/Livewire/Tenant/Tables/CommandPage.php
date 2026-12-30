<?php

namespace App\Livewire\Tenant\Tables;

use App\Livewire\Tenant\Concerns\KeepsDraft;
use App\Livewire\Tenant\Concerns\PicksMenuItems;
use App\Livewire\Tenant\Concerns\PrintsReceipts;
use App\Livewire\Tenant\Concerns\Toasts;
use App\Modules\Access\Models\User;
use App\Modules\Cash\CashLedger;
use App\Modules\Fiscal\CheckoutCpf;
use App\Modules\Orders\Actions\ChangeOrderStatus;
use App\Modules\Orders\Enums\OrderStatus;
use App\Modules\Orders\Models\Order;
use App\Modules\Orders\Models\PaymentMethod;
use App\Modules\Printing\Receipts;
use App\Modules\Tables\Actions\ManageCommand;
use App\Modules\Tables\BillSplit;
use App\Modules\Tables\Models\Command;
use App\Modules\Tables\Models\DiningTable;
use App\Support\Money;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Locked;
use Livewire\Attributes\On;
use Livewire\Component;

class CommandPage extends Component
{
    use KeepsDraft, PicksMenuItems, PrintsReceipts, Toasts;

    #[Locked]
    public int $commandId;

    public bool $adding = false;

    public string $sendNotes = '';

    // Ações da comanda
    public ?int $transferTo = null;

    public ?int $mergeWith = null;

    public ?int $cancellingOrderId = null;

    public string $cancelReason = '';

    // Fechamento
    public bool $serviceFee = true;

    public string $discount = '';

    /** @var list<array{method: string, amount: string, person?: int}> person: parte da conta dividida */
    public array $payments = [];

    /** CPF para a nota, opcional: fica só nesta conta. */
    public string $customerCpf = '';

    public ?string $change = null;

    /** O garçom lança e pede a conta; o caixa (sem a permissão de mesas) abre para receber. */
    public function boot(): void
    {
        abort_unless($this->user()->canAny(['tables.manage', 'cash.operate']), 403);
    }

    public function mount(Command $command): void
    {
        $this->commandId = $command->id;
        $this->serviceFee = $command->service_fee_enabled;
        $this->adding = $command->status->isOpen() && $command->orders()->doesntExist() && $this->user()->can('tables.manage');
        $this->payments = [$this->blankPayment()];
        $this->chargeShares($command);

        // Itens escolhidos e ainda não enviados à cozinha voltam se a página recarregar.
        if ($command->status->isOpen() && $this->user()->can('tables.manage')) {
            $this->restoreDraft();
            $this->adding = $this->adding || $this->draftRestored;
        }
    }

    /** Pegou um pedido pronto pelo aviso (FieldAlarm): a lista mostra na hora a situação nova. */
    #[On('field-refresh')]
    public function refresh(): void {}

    protected function draftKey(): string
    {
        return "comanda-draft:{$this->commandId}";
    }

    protected function draftFields(): array
    {
        return ['cart', 'sendNotes'];
    }

    /** "Começar do zero": descarta os itens recuperados. */
    public function discardDraft(): void
    {
        $this->reset('cart', 'sendNotes');
        $this->forgetDraft();
    }

    private function command(): Command
    {
        return Command::with('diningTable')->findOrFail($this->commandId);
    }

    private function user(): User
    {
        return Auth::guard('web')->user();
    }

    public function send(ManageCommand $manage): void
    {
        $this->authorize('tables.manage');

        if (! $this->cart) {
            return;
        }

        $this->attempt(function () use ($manage) {
            $order = $manage->addItems($this->command(), $this->cartLines(), $this->user(), $this->sendNotes);
            $this->reset('cart', 'sendNotes');
            $this->adding = false;
            $this->chargeShares($this->command());
            $this->toast("Itens enviados para a cozinha (pedido #{$order->number}).");
        });
    }

    public function requestBill(ManageCommand $manage): void
    {
        $this->authorize('tables.manage');
        $this->attempt(fn () => $manage->requestBill($this->command(), $this->user()));
    }

    public function reopen(ManageCommand $manage): void
    {
        $this->authorize('tables.manage');
        $this->attempt(fn () => $manage->reopen($this->command()));
    }

    public function transfer(ManageCommand $manage): void
    {
        $this->authorize('tables.manage');
        $this->attempt(function () use ($manage) {
            $manage->transfer($this->command(), DiningTable::findOrFail($this->transferTo), $this->user());
            $this->transferTo = null;
        });
    }

    public function merge(ManageCommand $manage): void
    {
        $this->authorize('tables.manage');
        $this->attempt(function () use ($manage) {
            $manage->merge($this->command(), Command::findOrFail($this->mergeWith), $this->user());
            $this->mergeWith = null;
            $this->chargeShares($this->command());
        });
    }

    public function cancelOrder(ChangeOrderStatus $change): void
    {
        $this->authorize('orders.cancel');
        $order = Order::where('command_id', $this->commandId)->findOrFail($this->cancellingOrderId);

        $this->attempt(function () use ($change, $order) {
            $change->handle($order, OrderStatus::Cancelled, $this->user(), $this->cancelReason);
            $this->reset('cancellingOrderId', 'cancelReason');
            $this->chargeShares($this->command());
        });
    }

    public function cancelCommand(ManageCommand $manage): void
    {
        $this->authorize('tables.manage');
        $this->attempt(function () use ($manage) {
            $manage->cancel($this->command(), $this->user(), $this->cancelReason ?: 'Comanda aberta por engano');
            $this->redirectRoute('tables.map', navigate: true);
        });
    }

    public function addPayment(): void
    {
        $this->payments[] = $this->blankPayment();
    }

    private function blankPayment(): array
    {
        return ['method' => (string) PaymentMethod::active()->value('code'), 'amount' => ''];
    }

    // --- Dividir a conta -----------------------------------------------------------------------

    public function startSplit(): void
    {
        $this->saveSplit(fn () => BillSplit::between($this->command()->people));
    }

    public function splitBetween(int $people): void
    {
        $this->saveSplit(fn (BillSplit $split) => $split->withPeople($people));
    }

    public function nameShare(int $person, string $name): void
    {
        $this->saveSplit(fn (BillSplit $split) => $split->withName($person, $name));
    }

    public function markConsumed(string $item, int $person): void
    {
        $row = $this->command()->billItems()->get($item);
        $this->saveSplit(fn (BillSplit $split) => $row ? $split->toggle($item, $person, $row['quantity']) : $split);
    }

    public function clearConsumed(): void
    {
        $this->saveSplit(fn (BillSplit $split) => $split->withoutPicks());
    }

    public function stopSplit(): void
    {
        $this->attempt(function () {
            app(ManageCommand::class)->split($this->command(), null);
            $this->payments = [$this->blankPayment()];
        });
    }

    /** Taxa ou desconto mudou o total: os valores de cada um acompanham. */
    public function updated(string $property): void
    {
        if (in_array($property, ['serviceFee', 'discount'], true)) {
            $this->chargeShares($this->command());
        }
    }

    /** @param  callable(BillSplit): BillSplit  $change */
    private function saveSplit(callable $change): void
    {
        $this->attempt(function () use ($change) {
            $command = $this->command();
            app(ManageCommand::class)->split($command, $change($command->billSplit() ?? BillSplit::between($command->people)));
            $this->chargeShares($command->refresh());
        });
    }

    /** Conta dividida: uma linha de pagamento por pessoa, já com o valor e a forma que estava escolhida. */
    private function chargeShares(Command $command): void
    {
        $split = $command->status->isOpen() ? $command->billSplit() : null;

        if (! $split) {
            return;
        }

        $chosen = collect($this->payments)->whereNotNull('person')->pluck('method', 'person');
        $lines = collect($this->shares($command))
            ->reject(fn (Money $share) => $share->isZero())
            ->map(fn (Money $share, int $person) => [
                'method' => $chosen[$person] ?? $this->blankPayment()['method'],
                'amount' => $share->decimal(),
                'person' => $person,
            ])->values()->all();

        $this->payments = $lines ?: [$this->blankPayment()];
    }

    public function removePayment(int $index): void
    {
        unset($this->payments[$index]);
        $this->payments = array_values($this->payments);
    }

    /** Preenche o valor que falta na última linha de pagamento. */
    public function fillRemaining(): void
    {
        $total = $this->due($this->command());
        $paid = $this->paidValue(except: array_key_last($this->payments));
        $remaining = $total->subtract($paid);
        $this->payments[array_key_last($this->payments)]['amount'] = $remaining->cents > 0 ? $remaining->decimal() : '';
    }

    /** Recebe só esta linha e deixa a mesa aberta para os outros. */
    public function receiveLine(int $index, ManageCommand $manage): void
    {
        $this->authorize('cash.operate');
        $line = $this->payments[$index] ?? abort(404);

        if (! Money::isValid($line['amount']) || Money::parse($line['amount'])->cents <= 0) {
            $this->addError('payments', 'Informe o valor que vai receber agora.');

            return;
        }

        $this->attempt(function () use ($manage, $line, $index) {
            $receipt = $manage->receivePart($this->command(), $this->user(), $line['method'], Money::parse($line['amount']), $this->serviceFee, $this->discountValue(), $line['person'] ?? null);
            $this->removePayment($index);
            $this->payments = $this->payments ?: [$this->blankPayment()];
            $this->chargeShares($this->command());
            $this->toast('Recebido '.$receipt->amount_cents->format().($receipt->reason ? " de {$receipt->reason}" : '').'. A mesa continua aberta.');
        });
    }

    public function refundReceipt(int $receiptId, ManageCommand $manage): void
    {
        $this->authorize('cash.operate');
        $this->attempt(function () use ($manage, $receiptId) {
            $manage->refundPart($this->command(), $receiptId, $this->user());
            $this->chargeShares($this->command());
            $this->toast('Recebimento estornado. Devolva o valor ao cliente.', 'warning');
        });
    }

    public function close(ManageCommand $manage): void
    {
        $this->authorize('cash.operate');

        // Já receberam tudo em partes: é só fechar.
        $payments = $this->due($this->command())->isZero() ? [] : $this->payments;

        foreach ($payments as $p) {
            if (! Money::isValid($p['amount']) || Money::parse($p['amount'])->cents <= 0) {
                $this->addError('payments', 'Informe o valor de cada pagamento.');

                return;
            }
        }

        if ($this->discount !== '' && ! Money::isValid($this->discount)) {
            $this->addError('discount', 'Valor inválido.');

            return;
        }

        $this->attempt(function () use ($manage, $payments) {
            $result = $manage->close(
                $this->command(),
                $this->user(),
                array_map(fn ($p) => ['method' => $p['method'], 'amount' => Money::parse($p['amount'])], $payments),
                $this->serviceFee,
                $this->discountValue(),
                $this->customerCpf,
            );

            $this->change = $result['change']->isZero() ? null : $result['change']->format();
            $this->toast('Conta fechada.'.($this->change ? " Troco: {$this->change}." : ''));
        });
    }

    /** Imprime a conta: antes de fechar, para o cliente conferir; depois, com os pagamentos. */
    public function printBill(Receipts $receipts): void
    {
        $command = $this->command();
        $this->printReceipt($receipts->bill($command, $this->totals($command), $this->change ? Money::parse($this->change) : null, $this->shares($command)));
    }

    /** @return array{subtotal: Money, service_fee: Money, discount: Money, total: Money} */
    private function totals(Command $command): array
    {
        return $command->status->isOpen()
            ? app(ManageCommand::class)->totals($command, $this->serviceFee, $this->discountValue())
            : ['subtotal' => $command->subtotal_cents, 'service_fee' => $command->service_fee_cents, 'discount' => $command->discount_cents, 'total' => $command->total_cents];
    }

    /** @return array<int, Money> quanto cada pessoa paga; vazio se a conta não está dividida */
    private function shares(Command $command): array
    {
        $split = $command->status->isOpen() ? $command->billSplit() : null;

        return $split ? $split->shares($command->billItems(), $this->due($command)) : [];
    }

    /** O que falta receber (nunca negativo). */
    private function due(Command $command): Money
    {
        return Money::cents(max(0, $this->totals($command)['total']->cents - $command->received()->cents));
    }

    private function discountValue(): Money
    {
        return $this->discount !== '' && Money::isValid($this->discount) ? Money::parse($this->discount) : Money::zero();
    }

    private function paidValue(?int $except = null): Money
    {
        $total = Money::zero();

        foreach ($this->payments as $i => $p) {
            if ($i !== $except && Money::isValid($p['amount'])) {
                $total = $total->add(Money::parse($p['amount']));
            }
        }

        return $total;
    }

    private function attempt(callable $callback): void
    {
        $this->resetErrorBag();

        try {
            $callback();
        } catch (ValidationException $e) {
            foreach ($e->errors() as $key => $messages) {
                $this->addError(str_starts_with($key, 'lines') ? 'cart' : $key, $messages[0]);
            }
        }
    }

    public function render()
    {
        $command = $this->command();

        return view('livewire.tenant.tables.command-page', $this->pickerData() + [
            'command' => $command,
            'orders' => $command->orders()->with('items.addons', 'createdBy', 'runner')->get(),
            'totals' => $this->totals($command),
            'paid' => $this->paidValue(),
            'split' => $split = $command->status->isOpen() ? $command->billSplit() : null,
            'shares' => $this->shares($command),
            'splitItems' => $split ? $command->billItems() : collect(),
            'asksCpf' => CheckoutCpf::current() !== CheckoutCpf::Off,
            'serviceFeePercent' => Command::serviceFeePercent(),
            'freeTables' => DiningTable::where('is_active', true)->whereDoesntHave('openCommand')->ordered()->get(),
            'otherCommands' => Command::open()->whereKeyNot($command->id)->with('diningTable')->get(),
            'paymentMethods' => PaymentMethod::active()->get(),
            'hasCash' => app(CashLedger::class)->currentFor($this->user()) !== null,
            'receipts' => $command->receipts()->with('method')->get(),
            'received' => $command->received(),
            'due' => $this->due($command),
            'cartSubtotal' => $this->cartSubtotal(),
        ])->title($command->displayName());
    }
}
