<?php

namespace App\Modules\Menu\Models;

use App\Support\Photo;
use App\Tenancy\TenantModel;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Foto de produto no disco do tenant. O caminho é gerado pelo sistema. */
class ProductImage extends TenantModel
{
    protected $fillable = ['product_id', 'path', 'position'];

    /** Endereço no cardápio público; $base é o começo do endereço do restaurante. */
    public function url(string $base, bool $small = false): string
    {
        return $base.'/imagens/'.$this->id.'?v='.Photo::version($this->path).($small ? '&p=1' : '');
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }
}
