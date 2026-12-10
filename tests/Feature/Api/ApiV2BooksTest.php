<?php

use App\Models\Author;
use App\Models\Book;
use App\Models\Category;
use App\Models\User;
use Laravel\Sanctum\Sanctum;

test('la consulta de libros v2 requiere autenticacion', function () {
    $this->getJson('/api/v2/books')
        ->assertUnauthorized();
});

test('v2 utiliza el nuevo contrato y conserva la paginacion sin alterar v1', function () {
    $user = User::factory()->create(['role' => 'reader']);
    Sanctum::actingAs($user);

    $category = Category::create([
        'name' => 'Categoria V2',
        'slug' => 'categoria-v2-' . uniqid(),
    ]);

    $author = Author::create([
        'name' => 'Autor V2',
    ]);

    foreach (['Libro V2 A', 'Libro V2 B'] as $title) {
        Book::create([
            'category_id' => $category->id,
            'author_id' => $author->id,
            'title' => $title,
            'isbn' => 'ISBN-' . uniqid(),
            'copies_total' => 3,
            'copies_available' => 2,
            'active' => true,
        ]);
    }

    Book::create([
        'category_id' => $category->id,
        'author_id' => $author->id,
        'title' => 'Libro V2 Inactivo',
        'isbn' => 'ISBN-' . uniqid(),
        'copies_total' => 2,
        'copies_available' => 2,
        'active' => false,
    ]);

    $response = $this->getJson('/api/v2/books?per_page=1');

    $response->assertOk()
        ->assertJsonPath('meta.version', '2.0.0')
        ->assertJsonPath('meta.current_page', 1)
        ->assertJsonPath('meta.last_page', 2)
        ->assertJsonPath('meta.per_page', 1)
        ->assertJsonPath('meta.total', 2)
        ->assertJsonStructure([
            'data' => [
                '*' => [
                    'id',
                    'type',
                    'attributes' => [
                        'title',
                        'isbn',
                        'publication_year',
                        'description',
                        'is_active',
                    ],
                    'relationships' => [
                        'author' => ['id', 'name'],
                        'category' => ['id', 'name', 'slug'],
                    ],
                    'availability' => [
                        'total_copies',
                        'available_copies',
                        'is_available',
                    ],
                    'cover' => ['path', 'url'],
                ],
            ],
            'meta',
        ]);

    expect($response->json('data'))->toHaveCount(1);

    $v1 = $this->getJson('/api/v1/books');

    $v1->assertOk()
        ->assertJsonStructure([
            'data' => [
                '*' => [
                    'id',
                    'title',
                    'isbn',
                    'year',
                    'copies_total',
                    'copies_available',
                ],
            ],
        ]);

    expect($v1->json('data.0'))->not->toHaveKey('attributes');
});

test('el administrador puede consultar libros activos e inactivos en v2', function () {
    $admin = User::factory()->create(['role' => 'admin']);
    Sanctum::actingAs($admin);

    $category = Category::create([
        'name' => 'Categoria Admin V2',
        'slug' => 'categoria-admin-v2-' . uniqid(),
    ]);

    $author = Author::create([
        'name' => 'Autor Admin V2',
    ]);

    foreach ([true, false] as $active) {
        Book::create([
            'category_id' => $category->id,
            'author_id' => $author->id,
            'title' => 'Libro Admin ' . uniqid(),
            'isbn' => 'ISBN-' . uniqid(),
            'copies_total' => 2,
            'copies_available' => 2,
            'active' => $active,
        ]);
    }

    $this->getJson('/api/v2/books')
        ->assertOk()
        ->assertJsonPath('meta.total', 2);
});

test('v2 aplica busqueda categoria y disponibilidad', function () {
    $user = User::factory()->create(['role' => 'reader']);
    Sanctum::actingAs($user);

    $category = Category::create([
        'name' => 'Categoria Filtros V2',
        'slug' => 'categoria-filtros-v2-' . uniqid(),
    ]);

    $author = Author::create([
        'name' => 'Autor Filtros V2',
    ]);

    Book::create([
        'category_id' => $category->id,
        'author_id' => $author->id,
        'title' => 'Libro Busqueda Especial',
        'isbn' => 'ISBN-' . uniqid(),
        'copies_total' => 3,
        'copies_available' => 2,
        'active' => true,
    ]);

    Book::create([
        'category_id' => $category->id,
        'author_id' => $author->id,
        'title' => 'Libro Sin Disponibilidad',
        'isbn' => 'ISBN-' . uniqid(),
        'copies_total' => 2,
        'copies_available' => 0,
        'active' => true,
    ]);

    $this->getJson('/api/v2/books?search=Especial&category_id=' . $category->id . '&available=1')
        ->assertOk()
        ->assertJsonPath('meta.total', 1)
        ->assertJsonPath('data.0.attributes.title', 'Libro Busqueda Especial')
        ->assertJsonPath('data.0.availability.is_available', true);
});