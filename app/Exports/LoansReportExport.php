<?php

namespace App\Exports;

use Illuminate\Support\Collection;
use Maatwebsite\Excel\Concerns\Export;
use Maatwebsite\Excel\Concerns\WithMultipleSheets;

class LoansReportExport implements Export, WithMultipleSheets
{
    public function __construct(
        private Collection $loans,
        private array $summary
    ) {}

    public function sheets(): array
    {
        return [
            new LoanHistorySheet($this->loans),
            new LoanSummarySheet($this->summary),
        ];
    }
}