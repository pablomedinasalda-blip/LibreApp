<?php

namespace App\Console\Commands;

use App\Services\OverdueLoanService;
use Illuminate\Console\Command;

class MarkOverdueLoans extends Command
{
    protected $signature = 'loans:mark-overdue';

    protected $description = 'Marca como vencidos los préstamos activos cuya fecha de devolución ya pasó';

    public function handle(OverdueLoanService $service): int
    {
        $marked = $service->markOverdue();
        $this->info("Préstamos marcados como vencidos: {$marked}");

        return self::SUCCESS;
    }
}
