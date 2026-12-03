<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\StoreLoanRequest;
use App\Http\Requests\Api\V1\UpdateLoanRequest;
use App\Http\Resources\Api\V1\LoanResource;
use App\Models\Book;
use App\Models\Loan;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

class LoanController extends Controller
{
    /**
     * Listar prestamos con filtros y paginacion.
     */
    public function index(Request $request)
    {
        Gate::authorize('viewAny', Loan::class);

        $query = Loan::with(['book', 'user']);

        // Los lectores solo consultan sus propios prestamos.
        if ($request->user()->role !== 'admin') {
            $query->where('user_id', $request->user()->id);
        } elseif ($request->filled('user_id')) {
            $query->where('user_id', $request->integer('user_id'));
        }

        if ($request->filled('book_id')) {
            $query->where('book_id', $request->integer('book_id'));
        }

        $allowedStatuses = [
            'pending',
            'active',
            'overdue',
            'returned',
            'rejected',
        ];

        if ($request->filled('status')) {
            if (!in_array($request->input('status'), $allowedStatuses, true)) {
                return response()->json([
                    'message' => 'Invalid loan status.',
                    'allowed_statuses' => $allowedStatuses,
                ], 422);
            }

            $query->where('status', $request->input('status'));
        }

        $perPage = min(max($request->integer('per_page', 15), 1), 100);

        $loans = $query->latest()->paginate($perPage)->withQueryString();

        return LoanResource::collection($loans);
    }

    /**
     * Consultar un prestamo.
     */
    public function show(Request $request, Loan $loan)
    {
        Gate::authorize('view', $loan);

        $loan->load(['book', 'user']);

        return new LoanResource($loan);
    }

    /**
     * Crear una solicitud de prestamo.
     */
    public function store(StoreLoanRequest $request)
    {
        Gate::authorize('create', Loan::class);

        $data = $request->validated();
        $user = $request->user();

        $loan = DB::transaction(function () use ($data, $user) {

            User::whereKey($user->id)
                ->lockForUpdate()
                ->firstOrFail();

            $activeLoans = Loan::where('user_id', $user->id)
                ->whereIn('status', ['active', 'overdue'])
                ->count();

            if ($activeLoans >= 3) {
                throw ValidationException::withMessages([
                    'loan' => [
                        'You already have three active loans.',
                    ],
                ]);
            }

            $book = Book::whereKey($data['book_id'])
                ->lockForUpdate()
                ->firstOrFail();

            if (!$book->active || $book->copies_available < 1) {
                throw ValidationException::withMessages([
                    'book_id' => [
                        'This book is currently unavailable.',
                    ],
                ]);
            }

            return Loan::create([
                'book_id' => $book->id,
                'user_id' => $user->id,
                'status' => 'pending',
                'due_date' => now()->addDays(15)->toDateString(),
                'notes' => $data['notes'] ?? null,
            ]);
        });

        $loan->load(['book', 'user']);

        return (new LoanResource($loan))
            ->response()
            ->setStatusCode(201);
    }

    /**
     * Actualizar notas de una solicitud pendiente.
     */
    public function update(UpdateLoanRequest $request, Loan $loan)
    {
        Gate::authorize('update', $loan);

        if ($loan->status !== 'pending') {
            return response()->json([
                'message' => 'Only pending loans can be updated.',
            ], 409);
        }

        $loan->update($request->validated());
        $loan->load(['book', 'user']);

        return new LoanResource($loan);
    }

    /**
     * Eliminar una solicitud pendiente o rechazada.
     */
    public function destroy(Request $request, Loan $loan): JsonResponse
    {
        Gate::authorize('delete', $loan);

        if (!in_array($loan->status, ['pending', 'rejected'], true)) {
            return response()->json([
                'message' => 'Only pending or rejected loans can be deleted.',
            ], 409);
        }

        $loan->delete();

        return response()->json([
            'message' => 'Loan deleted successfully.',
        ]);
    }

    /**
     * Aprobar una solicitud. Solo administrador.
     */
    public function approve(Request $request, Loan $loan)
    {
        Gate::authorize('approve', $loan);

        DB::transaction(function () use ($loan) {

            $user = User::whereKey($loan->user_id)
                ->lockForUpdate()
                ->firstOrFail();

            $lockedLoan = Loan::whereKey($loan->id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($lockedLoan->status !== 'pending') {
                throw ValidationException::withMessages([
                    'loan' => ['This request has already been processed.'],
                ]);
            }

            $activeLoans = Loan::where('user_id', $user->id)
                ->whereIn('status', ['active', 'overdue'])
                ->count();

            if ($activeLoans >= 3) {
                throw ValidationException::withMessages([
                    'loan' => ['The user already has three active loans.'],
                ]);
            }

            $book = Book::whereKey($lockedLoan->book_id)
                ->lockForUpdate()
                ->firstOrFail();

            if (!$book->active || $book->copies_available < 1) {
                throw ValidationException::withMessages([
                    'book' => ['No available copies to approve this loan.'],
                ]);
            }

            $book->decrement('copies_available');

            $lockedLoan->update([
                'status' => 'active',
                'loan_date' => now()->toDateString(),
                'due_date' => now()->addDays(15)->toDateString(),
            ]);
        });

        $loan->refresh()->load(['book', 'user']);

        return new LoanResource($loan);
    }

    /**
     * Rechazar una solicitud. Solo administrador.
     */
    public function reject(Request $request, Loan $loan)
    {
        Gate::authorize('reject', $loan);

        DB::transaction(function () use ($loan) {
            $lockedLoan = Loan::whereKey($loan->id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($lockedLoan->status !== 'pending') {
                throw ValidationException::withMessages([
                    'loan' => ['Only pending requests can be rejected.'],
                ]);
            }

            $lockedLoan->update([
                'status' => 'rejected',
                'notes' => trim(
                    ($lockedLoan->notes ?? '') . ' Request rejected.'
                ),
            ]);
        });

        $loan->refresh()->load(['book', 'user']);

        return new LoanResource($loan);
    }

    /**
     * Registrar devolucion. Solo administrador.
     */
    public function returnBook(Request $request, Loan $loan)
    {
        Gate::authorize('returnBook', $loan);

        DB::transaction(function () use ($loan) {
            $lockedLoan = Loan::whereKey($loan->id)
                ->lockForUpdate()
                ->firstOrFail();

            if (!in_array($lockedLoan->status, ['active', 'overdue'], true)) {
                throw ValidationException::withMessages([
                    'loan' => ['This loan is not currently active.'],
                ]);
            }

            $book = Book::whereKey($lockedLoan->book_id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($book->copies_available >= $book->copies_total) {
                throw ValidationException::withMessages([
                    'book' => ['The book inventory is inconsistent.'],
                ]);
            }

            $lockedLoan->update([
                'status' => 'returned',
                'return_date' => now()->toDateString(),
            ]);

            $book->increment('copies_available');
        });

        $loan->refresh()->load(['book', 'user']);

        return new LoanResource($loan);
    }
}
