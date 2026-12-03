<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Services\ApiColombiaService;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Log;
use Throwable;

class DepartmentController extends Controller
{
    public function index(ApiColombiaService $service): JsonResponse
    {
        try {

            $departments = $service->getDepartments();

            return response()->json([
                'message' => 'Departments retrieved successfully.',
                'source' => 'API Colombia',
                'total' => count($departments),
                'data' => $departments,
            ], 200);

        } catch (Throwable $exception) {

            // Reportar el error a Sentry.
            report($exception);

            // Registrar el error en Laravel y Better Stack.
            Log::error('Error consuming API Colombia', [
                'message' => $exception->getMessage(),
            ]);

            return response()->json([
                'message' => 'The external department service is currently unavailable.',
            ], 503);
        }
    }
}