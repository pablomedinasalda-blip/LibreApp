<?php

namespace App\Services;

use App\Models\Loan;
use App\Models\LoanEvent;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Marca como vencidos (overdue) los préstamos activos cuya fecha de
 * devolución ya pasó y registra el evento correspondiente.
 *
 * Se ejecuta de dos formas:
 * - Con el comando programado `loans:mark-overdue` (si la infraestructura tiene cron).
 * - De forma automática desde el middleware SyncOverdueLoans, como máximo una
 *   vez cada SYNC_INTERVAL segundos. Render Free no ofrece cron jobs, así que
 *   esta segunda vía garantiza que los estados estén al día cuando se usa la app.
 */
class OverdueLoanService
{
    public const SYNC_INTERVAL = 600;

    private const CACHE_KEY = 'loans:overdue-sync';

    public function markOverdue(): int
    {
        $marked = 0;

        Loan::where('status', 'active')
            ->whereDate('due_date', '<', today())
            ->orderBy('id')
            ->chunkById(100, function ($loans) use (&$marked) {
                foreach ($loans as $loan) {
                    $marked += DB::transaction(function () use ($loan) {
                        $locked = Loan::whereKey($loan->id)->lockForUpdate()->first();

                        if (! $locked || $locked->status !== 'active' || ! $locked->due_date?->lt(today())) {
                            return 0;
                        }

                        $locked->update(['status' => 'overdue']);

                        LoanEventRecorder::record(
                            $locked,
                            LoanEvent::OVERDUE,
                            'active',
                            'overdue',
                            null,
                            'Venció el ' . $locked->due_date->format('d/m/Y') . ' sin registrar la devolución.',
                        );

                        return 1;
                    });
                }
            });

        return $marked;
    }

    /**
     * Ejecuta markOverdue si no se ejecutó en los últimos SYNC_INTERVAL segundos.
     * Nunca interrumpe la petición en curso: los errores se reportan y se ignoran.
     */
    public function syncIfDue(): void
    {
        try {
            if (Cache::add(self::CACHE_KEY, now()->timestamp, self::SYNC_INTERVAL)) {
                $this->markOverdue();
            }
        } catch (Throwable $exception) {
            report($exception);
        }
    }
}
