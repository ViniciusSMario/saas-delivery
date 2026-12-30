<?php

namespace App\Platform\Billing;

use RuntimeException;

/** O gateway recusou ou não respondeu. A mensagem pode ir para a tela; a causa está em getPrevious(). */
class GatewayException extends RuntimeException
{
}
