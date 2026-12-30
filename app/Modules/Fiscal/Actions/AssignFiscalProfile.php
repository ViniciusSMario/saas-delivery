<?php

namespace App\Modules\Fiscal\Actions;

use App\Modules\Access\Audit;
use App\Modules\Fiscal\Models\FiscalProfile;
use App\Modules\Menu\Models\AddonGroup;
use App\Modules\Menu\Models\Category;
use App\Modules\Menu\Models\Product;

class AssignFiscalProfile
{
    /** Sem grupo (null): o produto segue a categoria e o adicional segue o produto. */
    public function handle(Category|Product|AddonGroup $item, ?FiscalProfile $profile): void
    {
        $item->fiscal_profile_id = $profile?->getKey();

        if (! $item->isDirty('fiscal_profile_id')) {
            return;
        }

        $item->save();
        Audit::record('fiscal_profile.assigned', $item, ['item' => $item->name, 'grupo' => $profile?->name ?? 'nenhum']);
    }
}
