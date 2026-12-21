<?php

namespace App\Http\Middleware;

use App\Support\VisitCounter;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Visitas for the Tablero (App\Support\VisitCounter), on the menu page only. Counted in
 * terminate(), after the page has been sent, so it never slows the page or changes it.
 */
class CountVisit
{
    public function handle(Request $request, Closure $next): Response
    {
        return $next($request);
    }

    public function terminate(Request $request, Response $response): void
    {
        if ($response->getStatusCode() === 200) {
            VisitCounter::count($request);
        }
    }
}
