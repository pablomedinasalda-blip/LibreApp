<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Author;
use App\Models\Book;
use App\Models\Category;
use App\Models\Loan;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class SummaryController extends Controller
{
    private const STATUSES = ['pending', 'active', 'overdue', 'returned', 'rejected'];

    public function __invoke(Request $request): JsonResponse
    {
        $user = $request->user();
        $isAdmin = $user->role === 'admin';

        // Préstamos visibles para el usuario: todos (admin) o los propios (lector).
        $scope = fn (): Builder => $isAdmin
            ? Loan::query()
            : Loan::where('user_id', $user->id);

        return response()->json([
            'data' => [
                'books' => [
                    'total' => Book::count(),
                    'active' => Book::where('active', true)->count(),
                    'inactive' => Book::where('active', false)->count(),
                    'available_copies' => (int) Book::sum('copies_available'),
                    'total_copies' => (int) Book::sum('copies_total'),
                    'unavailable' => Book::where('active', true)->where('copies_available', '<', 1)->count(),
                ],

                'categories' => [
                    'total' => Category::count(),
                ],

                'authors' => [
                    'total' => Author::count(),
                ],

                'loans' => $this->statusCounts(Loan::query()),

                'users' => [
                    'total' => User::count(),
                    'administrators' => User::where('role', 'admin')->count(),
                ],

                // Distribución de libros por categoría (PieChart).
                'books_by_category' => Category::withCount('books')
                    ->orderByDesc('books_count')
                    ->orderBy('name')
                    ->get()
                    ->map(fn ($c) => ['id' => $c->id, 'name' => $c->name, 'books_count' => $c->books_count])
                    ->values(),

                // Solicitudes de préstamo por mes, últimos 6 meses (LineChart).
                // Ámbito: todos los préstamos (admin) o los propios (lector).
                'loans_by_month' => $this->loansByMonth($scope()),

                // Resumen personal del usuario autenticado.
                'me' => [
                    'loans' => $this->statusCounts(Loan::where('user_id', $user->id)),
                    'active_limit' => 3,
                    'upcoming_returns' => Loan::with('book')
                        ->where('user_id', $user->id)
                        ->whereIn('status', ['active', 'overdue'])
                        ->orderBy('due_date')
                        ->limit(5)
                        ->get()
                        ->map(fn ($loan) => [
                            'id' => $loan->id,
                            'status' => $loan->status,
                            'due_date' => $loan->due_date,
                            'book' => ['id' => $loan->book->id, 'title' => $loan->book->title],
                        ])
                        ->values(),
                ],

                // Últimos registros visibles para el usuario.
                'recent_loans' => $scope()->with(['book', 'user'])
                    ->latest()
                    ->orderByDesc('id')
                    ->limit(5)
                    ->get()
                    ->map(fn ($loan) => [
                        'id' => $loan->id,
                        'status' => $loan->status,
                        'created_at' => $loan->created_at,
                        'book' => ['id' => $loan->book->id, 'title' => $loan->book->title],
                        'user' => ['id' => $loan->user->id, 'name' => $loan->user->name],
                    ])
                    ->values(),

                'recent_books' => Book::with('author')
                    ->when(!$isAdmin, fn ($q) => $q->where('active', true))
                    ->latest()
                    ->orderByDesc('id')
                    ->limit(5)
                    ->get()
                    ->map(fn ($book) => [
                        'id' => $book->id,
                        'title' => $book->title,
                        'author' => $book->author?->name,
                        'created_at' => $book->created_at,
                    ])
                    ->values(),
            ],
        ]);
    }

    private function statusCounts(Builder $query): array
    {
        $counts = (clone $query)
            ->selectRaw('status, COUNT(*) as total')
            ->groupBy('status')
            ->pluck('total', 'status');

        $result = ['total' => (int) $counts->sum()];

        foreach (self::STATUSES as $status) {
            $result[$status] = (int) ($counts[$status] ?? 0);
        }

        return $result;
    }

    private function loansByMonth(Builder $query): array
    {
        $start = now()->startOfMonth()->subMonths(5);

        $dates = (clone $query)
            ->where('created_at', '>=', $start)
            ->pluck('created_at');

        $months = [];

        for ($i = 0; $i < 6; $i++) {
            $months[$start->copy()->addMonths($i)->format('Y-m')] = 0;
        }

        foreach ($dates as $date) {
            $key = $date->format('Y-m');

            if (array_key_exists($key, $months)) {
                $months[$key]++;
            }
        }

        return collect($months)
            ->map(fn ($total, $month) => ['month' => $month, 'total' => $total])
            ->values()
            ->all();
    }
}
