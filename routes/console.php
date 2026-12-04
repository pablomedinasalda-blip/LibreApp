<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

// Comando de ejemplo de Laravel.
Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Limpiar diariamente los tokens vencidos
// que lleven al menos 24 horas expirados.
Schedule::command('sanctum:prune-expired --hours=24')
    ->daily();

// Marcar préstamos vencidos cada hora (si la infraestructura ejecuta el scheduler).
// En Render Free, el middleware SyncOverdueLoans cumple esta función.
Schedule::command('loans:mark-overdue')->hourly();
