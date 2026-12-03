<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Book;
use App\Models\Category;
use App\Models\Loan;
use App\Models\User;
use Illuminate\Http\JsonResponse;

class SummaryController extends Controller
{
    public function __invoke(): JsonResponse
    {
        return response()->json([
            'data' => [
                'books' => [
                    'total' => Book::count(),
                    'active' => Book::where('active', true)->count(),
                    'inactive' => Book::where('active', false)->count(),
                    'available_copies' => Book::sum('copies_available'),
                    'total_copies' => Book::sum('copies_total'),
                ],

                'categories' => [
                    'total' => Category::count(),
                ],

                'loans' => [
                    'total' => Loan::count(),
                    'pending' => Loan::where('status', 'pending')->count(),
                    'active' => Loan::where('status', 'active')->count(),
                    'overdue' => Loan::where('status', 'overdue')->count(),
                    'returned' => Loan::where('status', 'returned')->count(),
                    'rejected' => Loan::where('status', 'rejected')->count(),
                ],

                'users' => [
                    'total' => User::count(),
                    'administrators' => User::where('role', 'admin')->count(),
                ],
            ],
        ]);
    }
}
