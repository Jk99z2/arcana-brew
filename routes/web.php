<?php

use App\Http\Controllers\CardController;
use App\Http\Controllers\MenuController;
use App\Http\Controllers\PageController;
use App\Http\Controllers\SeoController;
use App\Http\Middleware\CountVisit;
use App\Http\Middleware\NoIndex;
use Illuminate\Cookie\Middleware\AddQueuedCookiesToResponse;
use Illuminate\Cookie\Middleware\EncryptCookies;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\Support\Facades\Route;
use Illuminate\View\Middleware\ShareErrorsFromSession;

// Public pages have no forms or logins: no session, so no cookies (privacy, caching).
// The admin panel (/admin) is registered by App\Providers\Filament\AdminPanelProvider.
Route::withoutMiddleware([
    EncryptCookies::class,
    AddQueuedCookiesToResponse::class,
    StartSession::class,
    ShareErrorsFromSession::class,
    PreventRequestForgery::class,
])->group(function () {
    // Visitas for the Tablero: counted after the page is sent, nothing personal kept
    Route::get('/', [MenuController::class, 'index'])->middleware(CountVisit::class)->name('home');
    Route::get('/aviso-de-privacidad', [PageController::class, 'privacy'])->name('privacy');
    Route::get('/terminos', [PageController::class, 'terms'])->name('terms');

    Route::get('/robots.txt', [SeoController::class, 'robots']);
    Route::get('/sitemap_index.xml', [SeoController::class, 'sitemapIndex'])->name('sitemap.index');
    Route::get('/sitemap.xml', [SeoController::class, 'sitemap'])->name('sitemap');
    Route::get('/llms.txt', [SeoController::class, 'llms']);
    Route::get('/site.webmanifest', [SeoController::class, 'manifest']);
});

// Tarjeta de lealtad: the one public area with a session (sign-up and login forms, CSRF).
// Its cookie lives only under /tarjeta (App\Http\Middleware\CardSession).
// /tarjeta is the address on the counter QR: sign up or log in, then «Mi tarjeta».
Route::middleware(NoIndex::class)->prefix('tarjeta')->group(function () {
    Route::get('/', [CardController::class, 'show'])->name('card');
    Route::post('/registro', [CardController::class, 'register'])->middleware('throttle:tarjeta-registro')->name('card.register');
    Route::post('/entrar', [CardController::class, 'login'])->middleware('throttle:tarjeta-entrar')->name('card.login');
    Route::post('/salir', [CardController::class, 'logout'])->name('card.logout');
    Route::get('/qr.png', [CardController::class, 'qr'])->name('card.qr');
});
