<?php

namespace App\Services;

use App\Models\Loan;
use App\Models\LoanEvent;
use App\Models\User;

/**
 * Registra los eventos del historial de préstamos.
 * Se llama dentro de las mismas transacciones que cambian el préstamo.
 */
class LoanEventRecorder
{
    public static function record(
        Loan $loan,
        string $type,
        ?string $fromStatus,
        ?string $toStatus,
        ?User $actor = null,
        ?string $description = null,
    ): LoanEvent {
        return LoanEvent::create([
            'loan_id' => $loan->id,
            'user_id' => $actor?->id,
            'type' => $type,
            'from_status' => $fromStatus,
            'to_status' => $toStatus,
            'description' => $description,
        ]);
    }
}
