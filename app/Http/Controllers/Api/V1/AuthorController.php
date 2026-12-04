<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\StoreAuthorRequest;
use App\Http\Requests\Api\V1\UpdateAuthorRequest;
use App\Http\Resources\Api\V1\AuthorResource;
use App\Models\Author;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class AuthorController extends Controller
{
    /**
     * Listar autores con busqueda y paginacion.
     */
    public function index(Request $request)
    {
        Gate::authorize('viewAny', Author::class);

        $query = Author::withCount('books');

        if ($request->filled('search')) {
            $search = $request->input('search');

            $query->where(function ($q) use ($search) {
                $q->where('name', 'like', "%{$search}%")
                    ->orWhere('nationality', 'like', "%{$search}%");
            });
        }

        $perPage = min(max($request->integer('per_page', 15), 1), 100);

        return AuthorResource::collection(
            $query->orderBy('name')->paginate($perPage)->withQueryString()
        );
    }

    /**
     * Mostrar un autor.
     */
    public function show(Author $author)
    {
        Gate::authorize('view', $author);

        return new AuthorResource($author->loadCount('books'));
    }

    /**
     * Crear un autor. Solo administrador.
     */
    public function store(StoreAuthorRequest $request)
    {
        Gate::authorize('create', Author::class);

        $author = Author::create($request->validated());

        return (new AuthorResource($author->loadCount('books')))
            ->response()
            ->setStatusCode(201);
    }

    /**
     * Actualizar un autor. Solo administrador.
     */
    public function update(UpdateAuthorRequest $request, Author $author)
    {
        Gate::authorize('update', $author);

        $author->update($request->validated());

        return new AuthorResource($author->loadCount('books'));
    }

    /**
     * Eliminar un autor sin libros asociados. Solo administrador.
     */
    public function destroy(Author $author): JsonResponse
    {
        Gate::authorize('delete', $author);

        if ($author->books()->exists()) {
            return response()->json([
                'message' => 'This author cannot be deleted because it has associated books.',
            ], 409);
        }

        $author->delete();

        return response()->json([
            'message' => 'Author deleted successfully.',
        ]);
    }
}
