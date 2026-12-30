<?php

namespace App\Livewire\Tenant\Concerns;

use App\Modules\Printing\Paper;
use App\Modules\Printing\Ticket;

/** Botão "Imprimir": o cupom sai na hora, neste aparelho, no papel de bobina (resources/js/print.js). */
trait PrintsReceipts
{
    protected function printReceipt(Ticket $ticket, ?int $columns = null): void
    {
        $this->dispatch('print-tickets', html: view('printing.tickets', [
            'tickets' => [['lines' => $ticket->lines(), 'columns' => $columns ?? Paper::receipts()]],
        ])->render());
    }
}
