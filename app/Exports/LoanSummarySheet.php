<?php

namespace App\Exports;

use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Concerns\WithTitle;

class LoanSummarySheet implements FromArray, WithTitle
{
    public function __construct(private array $summary) {}

    public function title(): string
    {
        return 'Indicadores';
    }

    public function array(): array
    {
        return [
            ['Indicador', 'Cantidad'],
            ['Total de préstamos', $this->summary['total']],
            ['Pendientes', $this->summary['pending']],
            ['Activos', $this->summary['active']],
            ['Vencidos', $this->summary['overdue']],
            ['Devueltos', $this->summary['returned']],
            ['Rechazados', $this->summary['rejected']],
            ['Fecha de generación', now()->format('Y-m-d H:i:s')],
        ];
    }
}