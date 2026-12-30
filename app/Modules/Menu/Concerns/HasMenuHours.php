<?php

namespace App\Modules\Menu\Concerns;

use App\Modules\Menu\MenuHours;
use Carbon\CarbonImmutable;

/** Item (ou categoria) que o cliente só pode pedir em alguns dias ou horários: coluna menu_hours. */
trait HasMenuHours
{
    public function initializeHasMenuHours(): void
    {
        $this->mergeFillable(['menu_hours']);
        $this->mergeCasts(['menu_hours' => 'array']);
    }

    public function menuHours(): ?MenuHours
    {
        return MenuHours::fromArray($this->menu_hours);
    }

    /** Fora do horário neste momento? Devolve quando dá para pedir; null = dá para pedir agora. */
    public function offHours(CarbonImmutable $moment): ?string
    {
        $hours = $this->menuHours();

        return $hours && ! $hours->includes($moment) ? $hours->label() : null;
    }
}
