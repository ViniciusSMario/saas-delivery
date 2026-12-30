<?php

namespace App\Modules\Tables\Events;

use App\Modules\Access\Models\User;
use App\Modules\Tables\Models\Command;
use Illuminate\Foundation\Events\Dispatchable;

/** Pediram a conta: o garçom na comanda ou o cliente pelo QR code da mesa (sem $actor). */
class BillRequested
{
    use Dispatchable;

    public function __construct(public readonly Command $command, public readonly ?User $actor) {}
}
