<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Resources\Api\V1\UserResource;
use App\Models\User;
use Illuminate\Http\Request;

class UserController extends Controller
{
    /**
     * Listar usuarios (para filtrar prestamos). Solo administrador.
     */
    public function index(Request $request)
    {
        abort_unless($request->user()->role === 'admin', 403, 'This action is unauthorized.');

        $query = User::query()->withCount('loans');

        if ($request->filled('search')) {
            $search = $request->input('search');

            $query->where(function ($q) use ($search) {
                $q->where('name', 'like', "%{$search}%")
                    ->orWhere('email', 'like', "%{$search}%");
            });
        }

        if ($request->filled('role') && in_array($request->input('role'), ['admin', 'reader'], true)) {
            $query->where('role', $request->input('role'));
        }

        $perPage = min(max($request->integer('per_page', 15), 1), 100);

        return UserResource::collection($query->orderBy('name')->paginate($perPage)->withQueryString());
    }
}
