<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\StoreBookRequest;
use App\Http\Requests\Api\V1\UpdateBookRequest;
use App\Http\Resources\Api\V1\BookResource;
use App\Models\Book;
use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;

class BookController extends Controller
{
    /**
     * Listar libros con busqueda, filtros y paginacion.
     */
    public function index(Request $request)
    {
        Gate::authorize('viewAny', Book::class);

        $query = Book::with(['author', 'category']);

        // Los lectores solo pueden consultar libros activos.
        if ($request->user()->role !== 'admin') {
            $query->where('active', true);
        }

        // Buscar por titulo, ISBN o autor.
        if ($request->filled('search')) {
            $search = $request->input('search');

            $query->where(function ($q) use ($search) {
                $q->where('title', 'like', "%{$search}%")
                    ->orWhere('isbn', 'like', "%{$search}%")
                    ->orWhereHas('author', function ($authorQuery) use ($search) {
                        $authorQuery->where('name', 'like', "%{$search}%");
                    });
            });
        }

        if ($request->filled('category_id')) {
            $query->where('category_id', $request->integer('category_id'));
        }

        if ($request->filled('author_id')) {
            $query->where('author_id', $request->integer('author_id'));
        }

        if ($request->has('active') && $request->user()->role === 'admin') {
            $query->where('active', $request->boolean('active'));
        }

        if ($request->has('available') && $request->boolean('available')) {
            $query->where('copies_available', '>', 0);
        }

        $perPage = min(max($request->integer('per_page', 15), 1), 100);

        $sort = in_array($request->input('sort'), ['title', 'year', 'created_at', 'copies_available', 'isbn'], true)
            ? $request->input('sort')
            : 'created_at';
        $direction = $request->input('direction') === 'asc' ? 'asc' : 'desc';

        $books = $query->orderBy($sort, $direction)->orderBy('id', $direction)
            ->paginate($perPage)
            ->withQueryString();

        return BookResource::collection($books);
    }

    /**
     * Mostrar un libro.
     */
    public function show(Request $request, Book $book)
    {
        Gate::authorize('view', $book);

        $book->load(['author', 'category']);

        return new BookResource($book);
    }

    /**
     * Crear un libro. Solo administrador.
     */
    public function store(StoreBookRequest $request)
    {
        Gate::authorize('create', Book::class);

        $data = $request->validated();

        if ($request->hasFile('cover_image')) {
            $coverPath = $request->file('cover_image')->store('portadas', 's3');

            if (!$coverPath) {
                return response()->json([
                    'message' => 'The cover could not be uploaded.',
                ], 503);
            }

            $data['cover_image'] = $coverPath;
        }

        $book = Book::create($data);

        $book->load(['author', 'category']);

        return (new BookResource($book))
            ->response()
            ->setStatusCode(201);
    }

    /**
     * Actualizar un libro. Solo administrador.
     */
    public function update(UpdateBookRequest $request, Book $book)
    {
        Gate::authorize('update', $book);

        $data = $request->validated();

        $newTotal = $data['copies_total'] ?? $book->copies_total;
        $newAvailable = $data['copies_available'] ?? $book->copies_available;

        if ($newAvailable > $newTotal) {
            return response()->json([
                'message' => 'Available copies cannot exceed total copies.',
                'errors' => [
                    'copies_available' => [
                        'Available copies cannot exceed total copies.',
                    ],
                ],
            ], 422);
        }

        $oldCoverPath = $book->cover_image;

        if ($request->hasFile('cover_image')) {
            $newCoverPath = $request->file('cover_image')->store('portadas', 's3');

            if (!$newCoverPath) {
                return response()->json([
                    'message' => 'The new cover could not be uploaded.',
                ], 503);
            }

            $data['cover_image'] = $newCoverPath;
        }

        $book->update($data);

        if (
            $request->hasFile('cover_image') &&
            $oldCoverPath &&
            str_starts_with($oldCoverPath, 'portadas/')
        ) {
            Storage::disk('s3')->delete($oldCoverPath);
        }

        $book->load(['author', 'category']);

        return new BookResource($book);
    }

    /**
     * Eliminar un libro. Solo administrador.
     */
    public function destroy(Request $request, Book $book): JsonResponse
    {
        Gate::authorize('delete', $book);

        if ($book->loans()->exists()) {
            return response()->json([
                'message' => 'This book cannot be deleted because it has associated loans.',
            ], 409);
        }

        $coverPath = $book->cover_image;

        $book->delete();

        if ($coverPath && str_starts_with($coverPath, 'portadas/')) {
            Storage::disk('s3')->delete($coverPath);
        }

        return response()->json([
            'message' => 'Book deleted successfully.',
        ], 200);
    }
}
