<?php

use App\Models\Author;
use App\Models\Book;
use App\Models\Category;
use App\Models\Loan;
use App\Models\LoanEvent;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;

/*
| Pruebas de la API usada por LibreApp Mobile: autores, usuarios, filtros e
| historial de préstamos, vencimientos, resumen y portadas.
*/

function apiUser(string $role = 'reader', array $attributes = []): User
{
    return User::factory()->create(array_merge(['role' => $role], $attributes));
}

function catalog(array $bookAttributes = []): Book
{
    $category = Category::create(['name' => 'Novela ' . uniqid(), 'slug' => 'novela-' . uniqid()]);
    $author = Author::create(['name' => 'Autor ' . uniqid()]);

    return Book::create(array_merge([
        'category_id' => $category->id,
        'author_id' => $author->id,
        'title' => 'Libro ' . uniqid(),
        'isbn' => 'ISBN-' . uniqid(),
        'copies_total' => 3,
        'copies_available' => 3,
        'active' => true,
    ], $bookAttributes));
}

function loanFor(User $user, Book $book, array $attributes = []): Loan
{
    return Loan::create(array_merge([
        'book_id' => $book->id,
        'user_id' => $user->id,
        'status' => 'pending',
        'due_date' => now()->addDays(15)->toDateString(),
    ], $attributes));
}

// ------------------------------------------------------------------ autores

test('los autores requieren autenticación', function () {
    $this->getJson('/api/v1/authors')->assertUnauthorized();
});

test('el lector consulta autores pero no puede crearlos', function () {
    catalog();
    Sanctum::actingAs(apiUser('reader'));

    $this->getJson('/api/v1/authors')
        ->assertOk()
        ->assertJsonStructure(['data' => [['id', 'name', 'nationality', 'bio', 'books_count']], 'meta']);

    $this->postJson('/api/v1/authors', ['name' => 'Nuevo'])->assertForbidden();
});

test('el administrador gestiona autores y no puede eliminar uno con libros', function () {
    Sanctum::actingAs(apiUser('admin'));

    $this->postJson('/api/v1/authors', [])->assertUnprocessable()->assertJsonValidationErrors('name');

    $id = $this->postJson('/api/v1/authors', ['name' => 'Gabriela Mistral', 'nationality' => 'Chilena'])
        ->assertCreated()
        ->json('data.id');

    $this->patchJson("/api/v1/authors/{$id}", ['bio' => 'Poeta'])->assertOk()->assertJsonPath('data.bio', 'Poeta');
    $this->getJson('/api/v1/authors?search=Mistral')->assertOk()->assertJsonPath('meta.total', 1);

    $book = catalog();
    $this->deleteJson("/api/v1/authors/{$book->author_id}")->assertStatus(409);
    $this->deleteJson("/api/v1/authors/{$id}")->assertOk();
    $this->getJson("/api/v1/authors/{$id}")->assertNotFound();
});

// ------------------------------------------------------------------ usuarios

test('solo el administrador lista usuarios', function () {
    $reader = apiUser('reader');
    Sanctum::actingAs($reader);
    $this->getJson('/api/v1/users')->assertForbidden();

    Sanctum::actingAs(apiUser('admin'));
    $this->getJson('/api/v1/users?role=reader')
        ->assertOk()
        ->assertJsonPath('data.0.id', $reader->id)
        ->assertJsonStructure(['data' => [['id', 'name', 'email', 'role', 'loans_count']]]);
});

// --------------------------------------------------- historial de préstamos

test('el ciclo del préstamo registra su historial', function () {
    $reader = apiUser('reader');
    $admin = apiUser('admin');
    $book = catalog(['copies_available' => 1]);

    Sanctum::actingAs($reader);
    $loanId = $this->postJson('/api/v1/loans', ['book_id' => $book->id, 'notes' => 'Para clase'])
        ->assertCreated()
        ->assertJsonPath('data.book.category.id', $book->category_id)
        ->assertJsonPath('data.book.author.id', $book->author_id)
        ->json('data.id');
    $this->patchJson("/api/v1/loans/{$loanId}", ['notes' => 'Para el examen'])->assertOk();

    Sanctum::actingAs($admin);
    $this->postJson("/api/v1/loans/{$loanId}/approve")->assertOk()->assertJsonPath('data.status', 'active');
    expect($book->fresh()->copies_available)->toBe(0);
    $this->postJson("/api/v1/loans/{$loanId}/return")->assertOk()->assertJsonPath('data.status', 'returned');
    expect($book->fresh()->copies_available)->toBe(1);

    Sanctum::actingAs($reader);
    $events = $this->getJson("/api/v1/loans/{$loanId}/events")->assertOk()->json('data');

    expect(array_column($events, 'type'))->toBe(['created', 'updated', 'approved', 'returned'])
        ->and($events[2]['user']['id'])->toBe($admin->id)
        ->and($events[3]['from_status'])->toBe('active')
        ->and($events[3]['to_status'])->toBe('returned');
});

test('rechazar una solicitud registra el evento', function () {
    $loan = loanFor(apiUser('reader'), catalog());
    Sanctum::actingAs(apiUser('admin'));

    $this->postJson("/api/v1/loans/{$loan->id}/reject")->assertOk()->assertJsonPath('data.status', 'rejected');

    expect($loan->events()->pluck('type')->all())->toBe(['rejected']);
});

test('un lector no puede ver el historial de préstamos ajenos', function () {
    $loan = loanFor(apiUser('reader'), catalog());
    Sanctum::actingAs(apiUser('reader'));

    $this->getJson("/api/v1/loans/{$loan->id}/events")->assertForbidden();
    $this->getJson('/api/v1/loans/999999/events')->assertNotFound();
});

test('las acciones de la web también quedan en el historial', function () {
    $loan = loanFor(apiUser('reader'), catalog());

    $this->actingAs(apiUser('admin'))
        ->patch(route('loans.approve', $loan))
        ->assertRedirect();

    expect($loan->fresh()->status)->toBe('active')
        ->and($loan->events()->pluck('type')->all())->toBe(['approved']);
});

// ---------------------------------------------------- filtros de préstamos

test('los préstamos se filtran en el servidor', function () {
    $ana = apiUser('reader', ['name' => 'Ana Lectora']);
    $luis = apiUser('reader', ['name' => 'Luis Lector']);
    $poesia = catalog(['title' => 'Antología poética']);
    $ensayo = catalog(['title' => 'Ensayo breve']);

    loanFor($ana, $poesia, ['notes' => 'tarea de literatura', 'due_date' => '2026-01-10']);
    // Activo y en plazo (un activo con fecha pasada se marcaría como vencido).
    loanFor($luis, $ensayo, ['status' => 'active', 'loan_date' => now()->toDateString(), 'due_date' => now()->addDays(10)->toDateString()]);
    loanFor($luis, $poesia, ['status' => 'returned', 'due_date' => '2026-03-20']);

    Sanctum::actingAs(apiUser('admin'));

    $total = fn (string $query) => $this->getJson("/api/v1/loans?{$query}")->assertOk()->json('meta.total');

    expect($total('status=active'))->toBe(1)
        ->and($total('search=literatura'))->toBe(1)
        ->and($total('search=antolog'))->toBe(2)
        ->and($total('search=Luis'))->toBe(2)
        ->and($total('category_id=' . $poesia->category_id))->toBe(2)
        ->and($total('date_field=due_date&date_from=2026-03-01&date_to=' . now()->addDays(30)->toDateString()))->toBe(2)
        ->and($total('user_id=' . $ana->id))->toBe(1);

    $dueDates = array_column($this->getJson('/api/v1/loans?sort=due_date&direction=asc')->json('data'), 'due_date');
    expect($dueDates)->toBe(collect($dueDates)->sort()->values()->all());

    $this->getJson('/api/v1/loans?date_from=10-01-2026')->assertUnprocessable()->assertJsonValidationErrors('date_from');
    $this->getJson('/api/v1/loans?sort=password')->assertUnprocessable();
    $this->getJson('/api/v1/loans?status=perdido')->assertUnprocessable();
});

test('el lector solo encuentra sus préstamos aunque busque a otros usuarios', function () {
    $reader = apiUser('reader');
    $other = apiUser('reader', ['name' => 'Otro Usuario']);
    loanFor($other, catalog());
    loanFor($reader, catalog());

    Sanctum::actingAs($reader);

    expect($this->getJson('/api/v1/loans?search=Otro')->json('meta.total'))->toBe(0)
        ->and($this->getJson('/api/v1/loans?user_id=' . $other->id)->json('meta.total'))->toBe(1);
});

// ---------------------------------------------------------------- vencidos

test('el comando marca como vencidos los préstamos atrasados una sola vez', function () {
    $book = catalog();
    $late = loanFor(apiUser('reader'), $book, ['status' => 'active', 'loan_date' => now()->subDays(20), 'due_date' => now()->subDays(5)]);
    $onTime = loanFor(apiUser('reader'), $book, ['status' => 'active', 'loan_date' => now(), 'due_date' => now()->addDays(10)]);

    $this->artisan('loans:mark-overdue')->expectsOutputToContain('1')->assertSuccessful();
    $this->artisan('loans:mark-overdue')->expectsOutputToContain('0')->assertSuccessful();

    expect($late->fresh()->status)->toBe('overdue')
        ->and($onTime->fresh()->status)->toBe('active')
        ->and($late->events()->pluck('type')->all())->toBe(['overdue']);
});

test('las peticiones mantienen al día los vencidos sin cron', function () {
    $reader = apiUser('reader');
    $late = loanFor($reader, catalog(), ['status' => 'active', 'due_date' => now()->subDay()]);
    Cache::flush();

    Sanctum::actingAs($reader);
    $this->getJson('/api/v1/me')->assertOk();

    expect($late->fresh()->status)->toBe('overdue');
});

// ------------------------------------------------------------------ resumen

test('el resumen incluye autores, distribución, tendencia y datos personales', function () {
    $reader = apiUser('reader');
    $book = catalog();
    loanFor($reader, $book, ['status' => 'active', 'loan_date' => now(), 'due_date' => now()->addDays(3)]);
    loanFor(apiUser('reader'), $book);

    Sanctum::actingAs($reader);
    $data = $this->getJson('/api/v1/resumen')->assertOk()->json('data');

    expect($data['authors']['total'])->toBe(1)
        ->and($data['loans']['total'])->toBe(2)
        ->and($data['me']['loans']['active'])->toBe(1)
        ->and($data['me']['loans']['total'])->toBe(1)
        ->and($data['me']['upcoming_returns'])->toHaveCount(1)
        ->and($data['loans_by_month'])->toHaveCount(6)
        ->and(end($data['loans_by_month'])['total'])->toBe(1)
        ->and($data['books_by_category'][0]['books_count'])->toBe(1)
        ->and($data['recent_loans'])->toHaveCount(1);
});

// ------------------------------------------------------------------ libros

test('los libros exponen la URL de la portada y se pueden ordenar', function () {
    catalog(['title' => 'Zeta', 'cover_image' => 'https://example.com/portada.jpg']);
    catalog(['title' => 'Alfa']);
    Sanctum::actingAs(apiUser('admin'));

    $books = $this->getJson('/api/v1/books?sort=title&direction=asc')->assertOk()->json('data');

    expect(array_column($books, 'title'))->toBe(['Alfa', 'Zeta'])
        ->and($books[0]['cover_url'])->toBeNull()
        ->and($books[1]['cover_url'])->toBe('https://example.com/portada.jpg');
});

test('una portada del bucket privado nunca rompe la respuesta', function () {
    Storage::fake('s3');
    catalog(['cover_image' => 'portadas/prueba.jpg']);
    Sanctum::actingAs(apiUser('reader'));

    $this->getJson('/api/v1/books')->assertOk()->assertJsonStructure(['data' => [['cover_url']]]);
});

test('el administrador puede cambiar la portada con multipart y _method=PATCH', function () {
    Storage::fake('s3');
    $book = catalog();
    Sanctum::actingAs(apiUser('admin'));

    $this->post("/api/v1/books/{$book->id}", [
        '_method' => 'PATCH',
        'title' => 'Con portada',
        // PNG real de 1x1 (UploadedFile::fake()->image() requiere la extensión GD).
        'cover_image' => UploadedFile::fake()->createWithContent('portada.png', base64_decode(
            'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg=='
        )),
    ], ['Accept' => 'application/json'])
        ->assertOk()
        ->assertJsonPath('data.title', 'Con portada');

    expect($book->fresh()->cover_image)->toStartWith('portadas/');
    Storage::disk('s3')->assertExists($book->fresh()->cover_image);

    $this->post("/api/v1/books/{$book->id}", [
        '_method' => 'PATCH',
        'cover_image' => UploadedFile::fake()->create('documento.pdf', 100, 'application/pdf'),
    ], ['Accept' => 'application/json'])->assertUnprocessable()->assertJsonValidationErrors('cover_image');
});
