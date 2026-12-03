<?php

namespace App\Services;

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Cache;
use RuntimeException;

class ApiColombiaService
{
    private const URL = 'https://api-colombia.com/api/v1/Department';

    public function getDepartments(): array
    {
        return Cache::remember(
            'api_colombia_departments_v1',
            now()->addHours(24),
            function (): array {

                $response = Http::acceptJson()
                    ->timeout(10)
                    ->retry(3, 300)
                    ->get(self::URL);

                $response->throw();

                $departments = $response->json();

                if (!is_array($departments) || !array_is_list($departments)) {
                    throw new RuntimeException(
                        'Invalid response from API Colombia.'
                    );
                }

                return collect($departments)->map(function ($department) {

                    return [
                        'id' => $department['id'] ?? null,
                        'name' => $department['name'] ?? null,
                        'description' => $department['description'] ?? null,
                        'capital' => data_get($department, 'cityCapital.name'),
                        'municipalities' => $department['municipalities'] ?? null,
                        'population' => $department['population'] ?? null,
                        'surface' => $department['surface'] ?? null,
                    ];

                })->values()->all();
            }
        );
    }
}
