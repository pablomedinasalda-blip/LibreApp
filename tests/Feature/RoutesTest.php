<?php

use App\Models\User;
use Illuminate\Support\Facades\Route;

test('todas las rutas usadas en vistas y controladores existen', function () {
    $used = [];

    foreach (['resources/views', 'app'] as $directory) {
        $iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator(base_path($directory)));

        foreach ($iterator as $file) {
            if ($file->isFile() && str_ends_with($file->getFilename(), '.php')) {
                // Ignora $request->route('param'), que lee parámetros de la URL.
                preg_match_all("/(?<!->)\broute\(\s*'([a-z._]+)'/", file_get_contents($file->getPathname()), $matches);
                $used = array_merge($used, $matches[1]);
            }
        }
    }

    $missing = array_values(array_filter(
        array_unique($used),
        fn (string $name) => ! Route::has($name)
    ));

    expect($missing)->toBe([]);
});

test('todas las rutas apuntan a métodos existentes del controlador', function () {
    $missing = [];

    foreach (Route::getRoutes() as $route) {
        $action = $route->getActionName();

        if (str_starts_with($action, 'App\\') && str_contains($action, '@')) {
            [$controller, $method] = explode('@', $action);

            if (! method_exists($controller, $method)) {
                $missing[] = $action;
            }
        }
    }

    expect($missing)->toBe([]);
});

test('las páginas principales cargan para un lector', function (string $uri) {
    $this->actingAs(User::factory()->create(['role' => 'reader']))
        ->get($uri)
        ->assertOk();
})->with(['/dashboard', '/profile', '/catalogo', '/mis-prestamos', '/prestamos/solicitar']);

test('las páginas principales cargan para un administrador', function (string $uri) {
    $this->actingAs(User::factory()->create(['role' => 'admin']))
        ->get($uri)
        ->assertOk();
})->with(['/dashboard', '/mis-prestamos', '/libros', '/autores', '/categorias']);

test('los nombres de ruta usados en las vistas apuntan a la web, no a la API', function () {
    $iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator(resource_path('views')));
    $toApi = [];

    foreach ($iterator as $file) {
        if ($file->isFile() && str_ends_with($file->getFilename(), '.blade.php')) {
            preg_match_all("/(?<!->)\broute\(\s*'([a-z._]+)'/", file_get_contents($file->getPathname()), $matches);

            foreach ($matches[1] as $name) {
                if (str_starts_with(Route::getRoutes()->getByName($name)?->uri() ?? '', 'api/')) {
                    $toApi[] = $name;
                }
            }
        }
    }

    expect(array_values(array_unique($toApi)))->toBe([]);
});

test('el menú lateral del administrador enlaza los módulos web', function () {
    $response = $this->actingAs(User::factory()->create(['role' => 'admin']))->get('/dashboard');

    foreach (['/libros', '/autores', '/categorias', '/mis-prestamos'] as $uri) {
        $response->assertSee('href="' . url($uri) . '"', false);
    }
    $response->assertDontSee('/api/v1/', false);
});

test('el menú lateral del lector enlaza sus módulos web', function () {
    $this->actingAs(User::factory()->create(['role' => 'reader']))
        ->get('/dashboard')
        ->assertSee('href="' . url('/mis-prestamos') . '"', false)
        ->assertSee('href="' . url('/prestamos/solicitar') . '"', false)
        ->assertSee('href="' . url('/catalogo') . '"', false)
        ->assertDontSee('/api/v1/', false);
});

test('el administrador abre, edita y actualiza una categoría y un autor existentes', function () {
    $admin = User::factory()->create(['role' => 'admin']);
    $category = App\Models\Category::create(['name' => 'Poesía', 'slug' => 'poesia']);
    $author = App\Models\Author::create(['name' => 'Gabriela Mistral']);

    $this->actingAs($admin)->get("/categorias/{$category->id}")->assertOk()->assertSee('Poesía');
    $this->actingAs($admin)->get("/categorias/{$category->id}/edit")->assertOk()->assertSee(url("/categorias/{$category->id}"), false);
    $this->actingAs($admin)->put("/categorias/{$category->id}", ['name' => 'Poesía clásica'])->assertRedirect();
    expect($category->fresh()->name)->toBe('Poesía clásica');

    $this->actingAs($admin)->get("/autores/{$author->id}")->assertOk()->assertSee('Gabriela Mistral');
    $this->actingAs($admin)->get("/autores/{$author->id}/edit")->assertOk()->assertSee(url("/autores/{$author->id}"), false);
});

test('el lector no accede a la gestión de categorías ni de autores', function (string $uri) {
    $this->actingAs(User::factory()->create(['role' => 'reader']))->get($uri)->assertForbidden();
})->with(['/categorias', '/categorias/create', '/autores']);
