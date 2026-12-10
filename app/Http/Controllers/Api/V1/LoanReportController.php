<?php

namespace App\Http\Controllers\Api\V1;

use App\Exports\LoansReportExport;
use App\Http\Controllers\Controller;
use App\Models\Loan;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Maatwebsite\Excel\Facades\Excel;

class LoanReportController extends Controller
{
    private const DATE_FIELDS = [
        'created_at',
        'loan_date',
        'due_date',
        'return_date',
    ];

    public function excel(Request $request)
    {
        $loans = $this->filteredLoans($request);

        $summary = $this->buildSummary($loans);

        return Excel::download(
            new LoansReportExport($loans, $summary),
            'reporte-prestamos-' . now()->format('Ymd-His') . '.xlsx'
        );
    }

    public function pdf(Request $request)
    {
        $loans = $this->filteredLoans($request);

        $summary = $this->buildSummary($loans);

        $pdf = Pdf::loadView('reports.loans-pdf', [
            'loans' => $loans,
            'summary' => $summary,
            'filters' => $request->only([
                'search',
                'status',
                'category_id',
                'date_field',
                'date_from',
                'date_to',
                'user_id',
            ]),
            'generatedAt' => now(),
        ])->setPaper('a4', 'landscape');

        return $pdf->download(
            'reporte-prestamos-' . now()->format('Ymd-His') . '.pdf'
        );
    }

    private function filteredLoans(Request $request)
    {
        $filters = $request->validate([
            'search' => ['nullable', 'string', 'max:191'],
            'status' => [
                'nullable',
                Rule::in([
                    'pending',
                    'active',
                    'overdue',
                    'returned',
                    'rejected',
                ]),
            ],
            'category_id' => ['nullable', 'integer', 'exists:categories,id'],
            'book_id' => ['nullable', 'integer', 'exists:books,id'],
            'user_id' => ['nullable', 'integer', 'exists:users,id'],
            'date_field' => ['nullable', Rule::in(self::DATE_FIELDS)],
            'date_from' => ['nullable', 'date'],
            'date_to' => ['nullable', 'date', 'after_or_equal:date_from'],
        ]);

        $user = $request->user();

        $query = Loan::query()
            ->with(['book.category', 'user']);

        // Los lectores solo pueden consultar sus propios préstamos.
        if ($user->role !== 'admin') {
            $query->where('user_id', $user->id);
        } elseif (!empty($filters['user_id'])) {
            $query->where('user_id', $filters['user_id']);
        }

        if (!empty($filters['status'])) {
            $query->where('status', $filters['status']);
        }

        if (!empty($filters['category_id'])) {
            $query->whereHas('book', function ($bookQuery) use ($filters) {
                $bookQuery->where('category_id', $filters['category_id']);
            });
        }

        if (!empty($filters['book_id'])) {
            $query->where('book_id', $filters['book_id']);
        }

        if (!empty($filters['search'])) {
            $search = $filters['search'];

            $query->where(function ($subQuery) use ($search, $user) {
                $subQuery
                    ->where('notes', 'like', "%{$search}%")
                    ->orWhereHas('book', function ($bookQuery) use ($search) {
                        $bookQuery
                            ->where('title', 'like', "%{$search}%")
                            ->orWhere('isbn', 'like', "%{$search}%");
                    });

                if ($user->role === 'admin') {
                    $subQuery->orWhereHas('user', function ($userQuery) use ($search) {
                        $userQuery
                            ->where('name', 'like', "%{$search}%")
                            ->orWhere('email', 'like', "%{$search}%");
                    });
                }
            });
        }

        if (!empty($filters['date_from']) || !empty($filters['date_to'])) {
            $dateField = $filters['date_field'] ?? 'created_at';

            if (!empty($filters['date_from'])) {
                $query->whereDate($dateField, '>=', $filters['date_from']);
            }

            if (!empty($filters['date_to'])) {
                $query->whereDate($dateField, '<=', $filters['date_to']);
            }
        }

        return $query
            ->orderByDesc('created_at')
            ->get();
    }

    private function buildSummary($loans): array
    {
        return [
            'total' => $loans->count(),
            'pending' => $loans->where('status', 'pending')->count(),
            'active' => $loans->where('status', 'active')->count(),
            'overdue' => $loans->where('status', 'overdue')->count(),
            'returned' => $loans->where('status', 'returned')->count(),
            'rejected' => $loans->where('status', 'rejected')->count(),
        ];
    }
}