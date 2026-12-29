<?php

// Operação da plataforma: backups, exclusão de estabelecimentos, planos e cobrança.

return [

    'backups' => [
        // Quantos backups diários manter e por quantas semanas guardar o de domingo.
        'keep_daily' => (int) env('BACKUPS_KEEP_DAILY', 7),
        'keep_weekly' => (int) env('BACKUPS_KEEP_WEEKLY', 4),
        // Manuais, "antes da restauração" e todos os de conta excluída (prazo prometido em /privacidade).
        'keep_other_days' => (int) env('BACKUPS_KEEP_OTHER_DAYS', 30),
        'timeout' => (int) env('BACKUPS_TIMEOUT', 900),
        // Disco da cópia fora do servidor (ex.: "s3", configurado em filesystems.php). Vazio = desligado.
        'offsite_disk' => env('BACKUPS_OFFSITE_DISK', ''),
        // Backups do banco inteiro (platform:backup-database) mantidos.
        'keep_database' => (int) env('BACKUPS_KEEP_DATABASE', 14),
    ],

    // Dias entre "agendar exclusão" e a remoção definitiva dos dados.
    'deletion_grace_days' => (int) env('TENANT_DELETION_GRACE_DAYS', 30),

    'billing' => [
        // fake (desenvolvimento/testes, nada sai da máquina) ou asaas.
        'driver' => env('BILLING_DRIVER', 'fake'),
        // Dias com fatura vencida antes de suspender o acesso.
        'grace_days' => (int) env('BILLING_GRACE_DAYS', 7),
        // Aviso de fim do teste grátis, N dias antes.
        'trial_reminder_days' => 3,
    ],

    // Termos de uso (/termos) e política de privacidade (/privacidade), aceitos no cadastro.
    'legal' => [
        // Data do texto: fica guardada no aceite de cada cadastro. Mudou o texto? Mude a data.
        'version' => '2026-12-28',
        // Ligue depois que um advogado revisar: tira a faixa de rascunho das páginas.
        'reviewed' => (bool) env('LEGAL_REVIEWED', false),
        // Quem responde pelo sistema. O que estiver vazio aparece como "[preencher: ...]".
        'name' => env('LEGAL_NAME'),
        'document' => env('LEGAL_DOCUMENT'),
        'address' => env('LEGAL_ADDRESS'),
        'city' => env('LEGAL_CITY'),
        'email' => env('LEGAL_EMAIL'),
        // Hospedagem, backup externo e e-mail (a lei pede para dizer com quem os dados passam).
        'providers' => env('LEGAL_PROVIDERS'),
    ],

    // Segredo compartilhado com o Caddy (/caddy/ask): só ele consulta quais domínios são nossos.
    'caddy_ask_token' => env('CADDY_ASK_TOKEN', ''),

    // Cadastro self-service: tentativas por IP por hora.
    'signup_per_hour' => (int) env('SIGNUP_PER_HOUR', 5),

];
