<?php

namespace App\Http\Controllers\Api\V2;

use App\Http\Controllers\Controller;
use App\Http\Resources\Api\V2\BookV2Resource;
use App\Models\Book;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class BookController extends Controller
{
    /**
     * Listar libros con el contrato de respuesta v2.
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

        if ($request->has('available') && $request->boolean('available')) {
            $query->where('copies_available', '>', 0);
        }

        $perPage = min(max($request->integer('per_page', 15), 1), 100);

        $sort = in_array(
            $request->input('sort'),
            ['title', 'year', 'created_at', 'copies_available', 'isbn'],
            true
        ) ? $request->input('sort') : 'created_at';

        $direction = $request->input('direction') === 'asc' ? 'asc' : 'desc';

        $books = $query
            ->orderBy($sort, $direction)
            ->orderBy('id', $direction)
            ->paginate($perPage)
            ->withQueryString();

        return BookV2Resource::collection($books)->additional([
            'meta' => [
                'version' => '2.0.0',
            ],
        ]);
    }
}