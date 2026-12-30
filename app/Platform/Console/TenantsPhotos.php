<?php

namespace App\Platform\Console;

use App\Modules\Menu\Actions\ShrinkPhotos;
use App\Tenancy\Console\TenantCommand;
use App\Tenancy\Models\Tenant;
use App\Tenancy\TenantContext;
use Illuminate\Support\Number;

/** Reduz as fotos antigas de cada estabelecimento (as novas já entram reduzidas). */
class TenantsPhotos extends TenantCommand
{
    protected $signature = 'tenants:photos {--tenant= : slug de um único tenant} {--dry-run : só mostra quanto reduziria}';

    protected $description = 'Reduz as fotos antigas do cardápio, do logo e da capa';

    public function handle(TenantContext $context, ShrinkPhotos $shrink): int
    {
        return $this->eachTenant('photos_shrunk', function (Tenant $tenant) use ($context, $shrink) {
            $result = $context->run($tenant, fn () => $shrink->handle((bool) $this->option('dry-run')));

            if ($result['photos'] > 0) {
                $this->line(sprintf('  %d foto(s): de %s para %s', $result['photos'], Number::fileSize($result['before']), Number::fileSize($result['after'])));
            }

            return '';
        });
    }
}
