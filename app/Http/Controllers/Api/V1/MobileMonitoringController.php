<?php

namespace App\Http\Controllers\Api\V1;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\Rule;

class MobileMonitoringController
{
    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'event_type' => [
                'required',
                'string',
                Rule::in([
                    'http_error',
                    'network_error',
                    'timeout',
                    'unexpected_error',
                ]),
            ],
            'method' => [
                'nullable',
                'string',
                Rule::in(['GET', 'POST', 'PUT', 'PATCH', 'DELETE']),
            ],
            'status' => ['nullable', 'integer', 'min:500', 'max:599'],
            'app_version' => ['nullable', 'string', 'max:32'],
            'platform' => [
                'nullable',
                'string',
                Rule::in(['android', 'windows', 'linux', 'macos', 'ios', 'web']),
            ],
        ]);

        Log::channel('stack')->error(
            'Mobile application reported an error',
            [
                'event_type' => $validated['event_type'],
                'method' => $validated['method'] ?? null,
                'status' => $validated['status'] ?? null,
                'app_version' => $validated['app_version'] ?? null,
                'platform' => $validated['platform'] ?? null,
            ]
        );

        return response()->json([
            'message' => 'Event received.',
        ], 202);
    }
}