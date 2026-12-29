<?php

// Só o que muda em relação ao padrão do pacote (vendor/sentry/sentry-laravel/config/sentry.php).
return [

    // O padrão anexa ao erro o que a pessoa digitou (nome, telefone, endereço, CPF). Não enviamos.
    'max_request_body_size' => 'none',

];
