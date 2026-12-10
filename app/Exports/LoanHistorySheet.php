<?php

namespace App\Exports;

use Illuminate\Support\Collection;
use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithTitle;

class LoanHistorySheet implements FromArray, WithHeadings, WithTitle
{
    public function __construct(private Collection $loans) {}

    public function title(): string
    {
        return 'Historial de préstamos';
    }

    public function headings(): array
    {
        return [
            'ID',
            'Libro',
            'ISBN',
            'Categoría',
            'Usuario',
            'Correo',
            'Estado',
            'Fecha de préstamo',
            'Fecha de vencimiento',
            'Fecha de devolución',
            'Observaciones',
        ];
    }

    public function array(): array
    {
        return $this->loans->map(function ($loan) {
            return [
                $loan->id,
                $loan->book?->title ?? 'Libro no disponible',
                $loan->book?->isbn ?? '',
                $loan->book?->category?->name ?? '',
                $loan->user?->name ?? '',
                $loan->user?->email ?? '',
                $loan->status,
                $loan->loan_date?->format('Y-m-d'),
                $loan->due_date?->format('Y-m-d'),
                $loan->return_date?->format('Y-m-d'),
                $loan->notes ?? '',
            ];
        })->all();
    }
}