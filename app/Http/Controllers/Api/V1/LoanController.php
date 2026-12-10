<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\StoreLoanRequest;
use App\Http\Requests\Api\V1\UpdateLoanRequest;
use App\Http\Resources\Api\V1\LoanEventResource;
use App\Http\Resources\Api\V1\LoanResource;
use App\Models\Book;
use App\Models\Loan;
use App\Models\LoanEvent;
use App\Models\User;
use App\Services\LoanEventRecorder;
use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class LoanController extends Controller
{
    /**
     * Listar prestamos con filtros y paginacion.
     */
    public function index(Request $request)
    {
        Gate::authorize('viewAny', Loan::class);

        $allowedStatuses = ['pending', 'active', 'overdue', 'returned', 'rejected'];

        if ($request->filled('status') && !in_array($request->input('status'), $allowedStatuses, true)) {
            return response()->json([
                'message' => 'Invalid loan status.',
                'allowed_statuses' => $allowedStatuses,
            ], 422);
        }

        $filters = $request->validate([
            'search' => ['nullable', 'string', 'max:191'],
            'category_id' => ['nullable', 'integer'],
            'date_field' => ['nullable', 'in:created_at,loan_date,due_date,return_date'],
            'date_from' => ['nullable', 'date_format:Y-m-d'],
            'date_to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:date_from'],
            'sort' => ['nullable', 'in:id,created_at,loan_date,due_date,return_date,status'],
            'direction' => ['nullable', 'in:asc,desc'],
        ]);

        $query = Loan::with(['book.category', 'book.author', 'user']);

        $isAdmin = $request->user()->role === 'admin';

        if (!$isAdmin) {
            $query->where('user_id', $request->user()->id);
        } elseif ($request->filled('user_id')) {
            $query->where('user_id', $request->integer('user_id'));
        }

        if ($request->filled('book_id')) {
            $query->where('book_id', $request->integer('book_id'));
        }

        if ($request->filled('status')) {
            $query->where('status', $request->input('status'));
        }

        if (!empty($filters['search'])) {
            $search = $filters['search'];

            $query->where(function ($q) use ($search, $isAdmin) {
                $q->where('notes', 'like', "%{$search}%")
                    ->orWhereHas('book', function ($bookQuery) use ($search) {
                        $bookQuery->where('title', 'like', "%{$search}%")
                            ->orWhere('isbn', 'like', "%{$search}%");
                    });

                if ($isAdmin) {
                    $q->orWhereHas('user', function ($userQuery) use ($search) {
                        $userQuery->where('name', 'like', "%{$search}%")
                            ->orWhere('email', 'like', "%{$search}%");
                    });
                }
            });
        }

        if (!empty($filters['category_id'])) {
            $categoryId = (int) $filters['category_id'];
            $query->whereHas('book', fn ($bookQuery) => $bookQuery->where('category_id', $categoryId));
        }

        $dateField = $filters['date_field'] ?? 'created_at';

        if (!empty($filters['date_from'])) {
            $query->whereDate($dateField, '>=', $filters['date_from']);
        }

        if (!empty($filters['date_to'])) {
            $query->whereDate($dateField, '<=', $filters['date_to']);
        }

        $sort = $filters['sort'] ?? 'created_at';
        $direction = $filters['direction'] ?? 'desc';
        $query->orderBy($sort, $direction)->orderBy('id', $direction);

        $perPage = min(max($request->integer('per_page', 15), 1), 100);

        $loans = $query->paginate($perPage)->withQueryString();

        return LoanResource::collection($loans);
    }

    /**
     * Historial de eventos de un prestamo.
     */
    public function events(Request $request, Loan $loan)
    {
        Gate::authorize('view', $loan);

        return LoanEventResource::collection($loan->events()->with('user')->get());
    }

    /**
     * Consultar un prestamo.
     */
    public function show(Request $request, Loan $loan)
    {
        Gate::authorize('view', $loan);

        $loan->load(['book.category', 'book.author', 'user']);

        return new LoanResource($loan);
    }

    /**
     * Crear una solicitud de prestamo con soporte de idempotencia.
     */
    public function store(StoreLoanRequest $request)
    {
        Gate::authorize('create', Loan::class);

        $data = $request->validated();
        $user = $request->user();

        $idempotencyKey = $request->header('Idempotency-Key');

        // La clave debe ser un UUID generado por el cliente móvil.
        if (
            $idempotencyKey !== null
            && !Str::isUuid($idempotencyKey)
        ) {
            return response()->json([
                'message' => 'The Idempotency-Key header must contain a valid UUID.',
            ], 422);
        }

        $result = DB::transaction(function () use (
            $data,
            $user,
            $idempotencyKey
        ) {
            // Serializa las solicitudes del mismo usuario.
            User::whereKey($user->id)
                ->lockForUpdate()
                ->firstOrFail();

            // Si ya se procesó esta operación, devolver el préstamo existente.
            if ($idempotencyKey !== null) {
                $existingLoan = Loan::where('user_id', $user->id)
                    ->where('idempotency_key', $idempotencyKey)
                    ->with(['book.category', 'book.author', 'user'])
                    ->first();

                if ($existingLoan) {
                    $sameBook = (int) $existingLoan->book_id
                        === (int) $data['book_id'];

                    $sameNotes = ($existingLoan->notes ?? null)
                        === ($data['notes'] ?? null);

                    if (!$sameBook || !$sameNotes) {
                        return [
                            'loan' => null,
                            'created' => false,
                            'conflict' => true,
                        ];
                    }

                    return [
                        'loan' => $existingLoan,
                        'created' => false,
                        'conflict' => false,
                    ];
                }
            }

            // Mantener la regla de máximo tres préstamos activos o vencidos.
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

            // Bloquear el libro para evitar solicitudes simultáneas inconsistentes.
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

            $loan = Loan::create([
                'book_id' => $book->id,
                'user_id' => $user->id,
                'idempotency_key' => $idempotencyKey,
                'status' => 'pending',
                'due_date' => now()->addDays(15)->toDateString(),
                'notes' => $data['notes'] ?? null,
            ]);

            LoanEventRecorder::record(
                $loan,
                LoanEvent::CREATED,
                null,
                'pending',
                $user,
                'Solicitud de préstamo creada.'
            );

            return [
                'loan' => $loan,
                'created' => true,
                'conflict' => false,
            ];
        });

        if ($result['conflict']) {
            return response()->json([
                'message' => 'This Idempotency-Key has already been used with different request data.',
            ], 409);
        }

        $loan = $result['loan'];

        $loan->load(['book.category', 'book.author', 'user']);

        // Primera creación: 201. Repetición: 200.
        return (new LoanResource($loan))
            ->response()
            ->setStatusCode($result['created'] ? 201 : 200);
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

        DB::transaction(function () use ($request, $loan) {
            $loan->update($request->validated());

            LoanEventRecorder::record(
                $loan,
                LoanEvent::UPDATED,
                'pending',
                'pending',
                $request->user(),
                'Notas de la solicitud actualizadas.'
            );
        });

        $loan->load(['book.category', 'book.author', 'user']);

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
        $actor = $request->user();

        DB::transaction(function () use ($loan, $actor) {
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

            LoanEventRecorder::record(
                $lockedLoan,
                LoanEvent::APPROVED,
                'pending',
                'active',
                $actor,
                'Solicitud aprobada. Devolución prevista: '
                    . $lockedLoan->due_date->format('d/m/Y') . '.'
            );
        });

        $loan->refresh()->load(['book.category', 'book.author', 'user']);

        return new LoanResource($loan);
    }

    /**
     * Rechazar una solicitud. Solo administrador.
     */
    public function reject(Request $request, Loan $loan)
    {
        Gate::authorize('reject', $loan);
        $actor = $request->user();

        DB::transaction(function () use ($loan, $actor) {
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

            LoanEventRecorder::record(
                $lockedLoan,
                LoanEvent::REJECTED,
                'pending',
                'rejected',
                $actor,
                'Solicitud rechazada.'
            );
        });

        $loan->refresh()->load(['book.category', 'book.author', 'user']);

        return new LoanResource($loan);
    }

    /**
     * Registrar devolucion. Solo administrador.
     */
    public function returnBook(Request $request, Loan $loan)
    {
        Gate::authorize('returnBook', $loan);
        $actor = $request->user();

        DB::transaction(function () use ($loan, $actor) {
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

            $previousStatus = $lockedLoan->status;

            $lockedLoan->update([
                'status' => 'returned',
                'return_date' => now()->toDateString(),
            ]);

            LoanEventRecorder::record(
                $lockedLoan,
                LoanEvent::RETURNED,
                $previousStatus,
                'returned',
                $actor,
                'Devolución registrada.'
            );

            $book->increment('copies_available');
        });

        $loan->refresh()->load(['book.category', 'book.author', 'user']);

        return new LoanResource($loan);
    }
}
