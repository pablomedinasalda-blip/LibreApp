<?php

use App\Models\Author;
use App\Models\Book;
use App\Models\Category;
use App\Models\Loan;
use App\Models\LoanEvent;
use App\Models\User;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;

/**
 * Crear un usuario para las pruebas de idempotencia.
 */
function idempotencyTestUser(): User
{
    return User::factory()->create([
        'role' => 'reader',
    ]);
}

/**
 * Crear un libro disponible para las pruebas.
 */
function idempotencyTestBook(): Book
{
    $unique = Str::uuid()->toString();

    $category = Category::create([
        'name' => 'Categoría ' . $unique,
        'slug' => 'categoria-' . $unique,
    ]);

    $author = Author::create([
        'name' => 'Autor ' . $unique,
    ]);

    return Book::create([
        'category_id' => $category->id,
        'author_id' => $author->id,
        'title' => 'Libro ' . $unique,
        'isbn' => 'ISBN-' . $unique,
        'copies_total' => 3,
        'copies_available' => 3,
        'active' => true,
    ]);
}

// ------------------------------------------------------------
// CREACIÓN

test('una clave de idempotencia permite crear un préstamo', function () {
    $user = idempotencyTestUser();
    $book = idempotencyTestBook();
    $key = Str::uuid()->toString();

    Sanctum::actingAs($user);

    $response = $this->postJson(
        '/api/v1/loans',
        [
            'book_id' => $book->id,
            'notes' => 'Préstamo de prueba',
        ],
        [
            'Idempotency-Key' => $key,
        ]
    );

    $response
        ->assertCreated()
        ->assertJsonPath('data.status', 'pending');

    $loanId = $response->json('data.id');

    expect(Loan::where('user_id', $user->id)->count())->toBe(1)
        ->and(Loan::find($loanId)->idempotency_key)->toBe($key)
        ->and(LoanEvent::where('loan_id', $loanId)
            ->where('type', LoanEvent::CREATED)
            ->count())->toBe(1);
});

// ------------------------------------------------------------
// REPETICIÓN DE LA MISMA SOLICITUD

test('repetir una clave de idempotencia devuelve el mismo préstamo', function () {
    $user = idempotencyTestUser();
    $book = idempotencyTestBook();
    $key = Str::uuid()->toString();

    Sanctum::actingAs($user);

    $payload = [
        'book_id' => $book->id,
        'notes' => 'Solicitud offline',
    ];

    $firstResponse = $this->postJson(
        '/api/v1/loans',
        $payload,
        ['Idempotency-Key' => $key]
    );

    $firstResponse->assertCreated();

    $firstLoanId = $firstResponse->json('data.id');

    $secondResponse = $this->postJson(
        '/api/v1/loans',
        $payload,
        ['Idempotency-Key' => $key]
    );

    $secondResponse
        ->assertOk()
        ->assertJsonPath('data.id', $firstLoanId);

    expect(Loan::where('user_id', $user->id)->count())->toBe(1)
        ->and(
            LoanEvent::where('loan_id', $firstLoanId)
                ->where('type', LoanEvent::CREATED)
                ->count()
        )->toBe(1);
});

// ------------------------------------------------------------
// CONFLICTO POR DATOS DIFERENTES

test('reutilizar una clave con datos diferentes devuelve conflicto', function () {
    $user = idempotencyTestUser();
    $book = idempotencyTestBook();
    $key = Str::uuid()->toString();

    Sanctum::actingAs($user);

    $this->postJson(
        '/api/v1/loans',
        [
            'book_id' => $book->id,
            'notes' => 'Primera solicitud',
        ],
        ['Idempotency-Key' => $key]
    )->assertCreated();

    $this->postJson(
        '/api/v1/loans',
        [
            'book_id' => $book->id,
            'notes' => 'Solicitud diferente',
        ],
        ['Idempotency-Key' => $key]
    )
        ->assertStatus(409)
        ->assertJsonPath(
            'message',
            'This Idempotency-Key has already been used with different request data.'
        );

    expect(Loan::where('user_id', $user->id)->count())->toBe(1);
});

// ------------------------------------------------------------
// VALIDACIÓN DE UUID

test('una clave de idempotencia que no es UUID devuelve error 422', function () {
    $user = idempotencyTestUser();
    $book = idempotencyTestBook();

    Sanctum::actingAs($user);

    $this->postJson(
        '/api/v1/loans',
        [
            'book_id' => $book->id,
            'notes' => 'Prueba de UUID inválido',
        ],
        ['Idempotency-Key' => 'clave-invalida']
    )
        ->assertUnprocessable()
        ->assertJsonPath(
            'message',
            'The Idempotency-Key header must contain a valid UUID.'
        );

    expect(Loan::where('user_id', $user->id)->count())->toBe(0);
});

// ------------------------------------------------------------
// COMPATIBILIDAD CON CLIENTES ANTERIORES

test('crear un préstamo sin clave de idempotencia sigue funcionando', function () {
    $user = idempotencyTestUser();
    $book = idempotencyTestBook();

    Sanctum::actingAs($user);

    $this->postJson('/api/v1/loans', [
        'book_id' => $book->id,
        'notes' => 'Solicitud sin clave',
    ])
        ->assertCreated()
        ->assertJsonPath('data.status', 'pending');

    expect(Loan::where('user_id', $user->id)->count())->toBe(1)
        ->and(
            Loan::where('user_id', $user->id)
                ->first()
                ->idempotency_key
        )->toBeNull();
});
