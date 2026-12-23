<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * First in the «web» group: on /tarjeta pages the session (and the «remember me» cookie) get
 * their own name and are limited to the /tarjeta path. So the menu page never receives a
 * customer's cookie, and the admin's session stays separate.
 */
class CardSession
{
    public function handle(Request $request, Closure $next): Response
    {
        if ($request->is('tarjeta', 'tarjeta/*')) {
            config([
                'session.cookie' => config('session.cookie').'_tarjeta',
                'session.path' => '/tarjeta',
            ]);
            app('cookie')->setDefaultPathAndDomain('/tarjeta', config('session.domain'), config('session.secure'), config('session.same_site'));
        }

        return $next($request);
    }
}
