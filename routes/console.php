<?php

use Illuminate\Support\Facades\Schedule;

// Rotina da plataforma (container "scheduler" roda schedule:work).
// Quase tudo roda de hora em hora e pode repetir sem efeito duplicado: se o servidor ficou fora
// do ar no horário, a primeira hora depois recupera (o agendador do Laravel não refaz horário
// perdido). Backups: um por dia, a partir das 02:00/03:00 de Brasília (--catch-up).
Schedule::command('platform:backup-database --catch-up')->hourlyAt(25)->withoutOverlapping();
Schedule::command('tenants:backup --catch-up')->hourlyAt(35)->withoutOverlapping();
Schedule::command('tenants:prune-backups')->dailyAt('04:30')->timezone('America/Sao_Paulo');
Schedule::command('tenants:purge-deleted')->hourlyAt(45)->withoutOverlapping();
// Cobrança: fim do teste, inadimplência e suspensão. O acesso de cada estabelecimento também
// confere a regra (App\Platform\Http\EnforceBilling), sem esperar a rotina.
Schedule::command('billing:check')->hourlyAt(5)->withoutOverlapping();
Schedule::command('platform:collect-activity')->hourlyAt(15)->withoutOverlapping();
