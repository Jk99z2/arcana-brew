<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * With CAFE_FORCE_URL on, sends a GET/HEAD on any host other than APP_URL's to the same path
 * there (301). That keeps one address for search engines, and an old address (the ejp-dev.com
 * subdomain after a move to Arcana's own domain) keeps working as a redirect.
 * Registered as global middleware by App\Providers\ArcanaServiceProvider.
 */
class CanonicalHost
{
    public function handle(Request $request, Closure $next): Response
    {
        $root = rtrim((string) config('app.url'), '/');
        $host = parse_url($root, PHP_URL_HOST);

        if (! is_string($host) || $host === ''
            || strcasecmp($request->getHost(), $host) === 0
            || ! in_array($request->getMethod(), ['GET', 'HEAD'], true)
            // Container health check (docker exec ... curl http://localhost/up)
            || $request->is('up')) {
            return $next($request);
        }

        return new RedirectResponse($root.$request->getRequestUri(), 301);
    }
}
