<?php

namespace App\Modules\Menu;

use RuntimeException;

/** Tamanho ou sabor que não pode ser vendido assim. A mensagem é para quem está pedindo. */
class InvalidChoice extends RuntimeException
{
}
