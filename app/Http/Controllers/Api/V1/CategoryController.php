<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\StoreCategoryRequest;
use App\Http\Requests\Api\V1\UpdateCategoryRequest;
use App\Http\Resources\Api\V1\CategoryResource;
use App\Models\Category;
use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Gate;

class CategoryController extends Controller
{
    /**
     * Listar categorias con busqueda y paginacion.
     */
    public function index(Request $request)
    {
        Gate::authorize('viewAny', Category::class);

        $query = Category::withCount('books');

        if ($request->filled('search')) {
            $search = $request->input('search');

            $query->where(function ($q) use ($search) {
                $q->where('name', 'like', "%{$search}%")
                    ->orWhere('slug', 'like', "%{$search}%");
            });
        }

        $perPage = min(max($request->integer('per_page', 15), 1), 100);

        $categories = $query->orderBy('name')
            ->paginate($perPage)
            ->withQueryString();

        return CategoryResource::collection($categories);
    }

    /**
     * Mostrar una categoria.
     */
    public function show(Category $category)
    {
        Gate::authorize('view', $category);

        $category->loadCount('books');

        return new CategoryResource($category);
    }

    /**
     * Crear una categoria. Solo administrador.
     */
    public function store(StoreCategoryRequest $request)
    {
        Gate::authorize('create', Category::class);

        $category = Category::create($request->validated());

        $category->loadCount('books');

        return (new CategoryResource($category))
            ->response()
            ->setStatusCode(201);
    }

    /**
     * Actualizar una categoria. Solo administrador.
     */
    public function update(
        UpdateCategoryRequest $request,
        Category $category
    ) {
        Gate::authorize('update', $category);

        $category->update($request->validated());

        $category->loadCount('books');

        return new CategoryResource($category);
    }

    /**
     * Eliminar una categoria. Solo administrador.
     */
    public function destroy(
        Request $request,
        Category $category
    ): JsonResponse {
        Gate::authorize('delete', $category);

        if ($category->books()->exists()) {
            return response()->json([
                'message' => 'This category cannot be deleted because it has associated books.',
            ], 409);
        }

        $category->delete();

        return response()->json([
            'message' => 'Category deleted successfully.',
        ], 200);
    }
}
