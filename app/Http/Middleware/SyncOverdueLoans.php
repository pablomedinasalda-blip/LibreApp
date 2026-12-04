<?php

namespace App\Http\Middleware;

use App\Services\OverdueLoanService;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Mantiene al día los préstamos vencidos sin depender de un cron externo.
 */
class SyncOverdueLoans
{
    public function __construct(private OverdueLoanService $service)
    {
    }

    public function handle(Request $request, Closure $next): Response
    {
        $this->service->syncIfDue();

        return $next($request);
    }
}
