<?php

use App\Http\Controllers\CardController;
use App\Http\Controllers\MenuController;
use App\Http\Controllers\OnlineOrderController;
use App\Http\Controllers\PageController;
use App\Http\Controllers\PwaController;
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

    // The site as an app: service worker (avisos) and the install guide
    Route::get('/sw.js', [PwaController::class, 'worker'])->name('pwa.worker');
    Route::get('/instalar', [PwaController::class, 'install'])->name('install');
    // «Mi tarjeta» on the home screen opens at /tarjeta (no cookie needed for the manifest)
    Route::get('/tarjeta/app.webmanifest', [CardController::class, 'manifest'])->name('card.manifest');
    // The admin on the home screen opens at /admin (icons: view filament/head-icons)
    Route::get('/admin/app.webmanifest', [SeoController::class, 'adminManifest'])->name('admin.manifest');

    // Pedidos en línea: no session either. Only customers switched on in Clientes order, from
    // their own link (/pedir/{key}); the public menu offers WhatsApp only. The secret address
    // of each order lets the customer follow it, cancel it while it's Nuevo and turn its avisos
    // on (OnlineOrderController).
    Route::middleware(NoIndex::class)->prefix('pedir/{key}')->where(['key' => '[A-Za-z0-9]{32,48}'])->group(function () {
        Route::get('/', [OnlineOrderController::class, 'partner'])->middleware(CountVisit::class)->name('order.partner');
        Route::get('/app.webmanifest', [OnlineOrderController::class, 'partnerManifest'])->name('order.partner.manifest');
    });
    Route::post('/pedido', [OnlineOrderController::class, 'store'])->middleware('throttle:pedido-nuevo')->name('order.store');
    Route::post('/pedido/cotizar', [OnlineOrderController::class, 'quote'])->middleware('throttle:pedido-cotizar')->name('order.quote');
    Route::middleware(NoIndex::class)->prefix('pedido/{token}')->where(['token' => '[A-Za-z0-9]{32,48}'])->group(function () {
        Route::get('/', [OnlineOrderController::class, 'show'])->name('order.show');
        Route::get('/estado', [OnlineOrderController::class, 'status'])->middleware('throttle:pedido-estado')->name('order.status');
        Route::post('/cancelar', [OnlineOrderController::class, 'cancel'])->middleware('throttle:pedido-avisos')->name('order.cancel');
        Route::post('/avisos', [OnlineOrderController::class, 'subscribe'])->middleware('throttle:pedido-avisos')->name('order.subscribe');
        Route::post('/avisos/quitar', [OnlineOrderController::class, 'unsubscribe'])->middleware('throttle:pedido-avisos')->name('order.unsubscribe');
    });
});

// Tarjeta de lealtad: the one public area with a session (sign-up and login forms, CSRF).
// Its cookie lives only under /tarjeta (App\Http\Middleware\CardSession).
// /tarjeta is the address on the counter QR: sign up or log in, then «Mi tarjeta» (the
// customer's account: sellos, compras, promociones, avisos, and ordering for socios).
Route::middleware(NoIndex::class)->prefix('tarjeta')->group(function () {
    Route::get('/', [CardController::class, 'show'])->name('card');
    Route::post('/registro', [CardController::class, 'register'])->middleware('throttle:tarjeta-registro')->name('card.register');
    Route::post('/entrar', [CardController::class, 'login'])->middleware('throttle:tarjeta-entrar')->name('card.login');
    Route::post('/salir', [CardController::class, 'logout'])->name('card.logout');
    Route::get('/qr.png', [CardController::class, 'qr'])->name('card.qr');
    // Avisos on this phone (JSON from «Mi tarjeta», with the CSRF token): purchases, free coffee, promotions
    Route::post('/avisos', [CardController::class, 'alertsOn'])->middleware('throttle:pedido-avisos')->name('card.alerts');
    Route::post('/avisos/tipos', [CardController::class, 'alertChoices'])->middleware('throttle:pedido-avisos')->name('card.alerts.choices');
    Route::post('/avisos/quitar', [CardController::class, 'alertsOff'])->middleware('throttle:pedido-avisos')->name('card.alerts.off');
});
