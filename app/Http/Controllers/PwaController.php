<?php

namespace App\Http\Controllers;

use App\Support\CafeSettings;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Response;

/**
 * The site as an app: the service worker (avisos and the «sin conexión» page) and the guide to
 * add the site to the home screen on Android and iPhone.
 */
class PwaController extends Controller
{
    /**
     * /sw.js is served from the root so it covers the whole site (menu, /pedido and /admin).
     * Short cache: a new version reaches phones on their next visit.
     */
    public function worker(CafeSettings $settings): Response
    {
        $cafe = $settings->all();

        return response()
            ->view('pwa.sw', [
                'version' => config('changelog.0.version'),
                'icon' => asset($cafe['icons']['192']),
                'badge' => asset($cafe['icons']['96']),
                'name' => $cafe['name'],
            ])
            ->header('Content-Type', 'application/javascript; charset=utf-8')
            ->header('Cache-Control', 'no-cache')
            ->header('Service-Worker-Allowed', '/');
    }

    public function install(CafeSettings $settings): View
    {
        return view('pwa.install', ['cafe' => $settings->all()]);
    }
}
