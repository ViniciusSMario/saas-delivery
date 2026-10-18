<?php

namespace App\Platform\Models;

use Illuminate\Database\Eloquent\Model;

/** Alguém de um estabelecimento fechou o aviso ("Entendi"). */
class AnnouncementDismissal extends Model
{
    public const UPDATED_AT = null;

    public $incrementing = false;

    protected $connection = 'central';

    protected $primaryKey = null;

    protected $guarded = [];
}
