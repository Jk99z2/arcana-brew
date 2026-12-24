<?php

namespace App\Providers\Filament;

use App\Filament\Pages\Novedades;
use App\Filament\Pages\Tablero;
use App\Http\Controllers\AdminPushController;
use App\Http\Controllers\PreviewController;
use App\Http\Middleware\NoIndex;
use App\Support\CafeSettings;
use App\Support\WebPush;
use Filament\Http\Middleware\Authenticate;
use Filament\Http\Middleware\AuthenticateSession;
use Filament\Http\Middleware\DisableBladeIconComponents;
use Filament\Http\Middleware\DispatchServingFilamentEvent;
use Filament\Panel;
use Filament\PanelProvider;
use Filament\View\PanelsRenderHook;
use Illuminate\Cookie\Middleware\AddQueuedCookiesToResponse;
use Illuminate\Cookie\Middleware\EncryptCookies;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\Route;
use Illuminate\View\Middleware\ShareErrorsFromSession;

class AdminPanelProvider extends PanelProvider
{
    public function panel(Panel $panel): Panel
    {
        return $panel
            ->default()
            ->id('admin')
            ->path('admin')
            ->login()
            ->brandName(fn () => app(CafeSettings::class)->formState()['name'].' · Admin')
            // Fixed brand green so the admin stays readable whatever palette is chosen for the site
            ->colors([
                // Brand green #264429 at 700; Color::hex() alone renders buttons pale
                'primary' => [
                    50 => '#EEF5EF', 100 => '#D7E8DA', 200 => '#B2D1B8', 300 => '#84B18D', 400 => '#5A8F64',
                    500 => '#3E744A', 600 => '#2F5C38', 700 => '#264429', 800 => '#1F3922', 900 => '#1A301D', 950 => '#0D1A0F',
                ],
            ])
            // Tablero (sales, what's owed, cash per partner) is the admin's home
            ->homeUrl(fn () => Tablero::getUrl())
            ->discoverResources(in: app_path('Filament/Resources'), for: 'App\Filament\Resources')
            ->discoverPages(in: app_path('Filament/Pages'), for: 'App\Filament\Pages')
            ->discoverWidgets(in: app_path('Filament/Widgets'), for: 'App\Filament\Widgets')
            // Vista previa iframe (see App\Filament\Concerns\HasLivePreview)
            ->authenticatedRoutes(function () {
                Route::get('preview', PreviewController::class)->name('preview');
                // The bell: «Pedido nuevo» avisos on this phone (App\Http\Controllers\AdminPushController)
                Route::post('avisos', [AdminPushController::class, 'subscribe'])->name('push.subscribe');
                Route::post('avisos/quitar', [AdminPushController::class, 'unsubscribe'])->name('push.unsubscribe');
                Route::post('avisos/estado', [AdminPushController::class, 'status'])->name('push.status');
            })
            // Favicon, home-screen icon and manifest: without them iPhone draws the first letter
            // of the page title (T for Tablero) when the admin is added to the home screen
            ->renderHook(PanelsRenderHook::HEAD_END, fn () => view('filament.head-icons', [
                'cafe' => app(CafeSettings::class)->all(),
            ]))
            // The bell next to the user menu, and the service worker it needs
            ->renderHook(PanelsRenderHook::USER_MENU_BEFORE, fn () => view('filament.push-bell', [
                'publicKey' => WebPush::publicKey(),
            ]))
            // Current version under the navigation, linking to Novedades
            ->renderHook(PanelsRenderHook::SIDEBAR_NAV_END, fn () => Blade::render(
                '<a href="{{ $url }}" class="arcana-version">Versión {{ $version }}</a>'
                .'<style>.arcana-version{display:block;margin:1rem .75rem 0;font-size:.75rem;color:rgb(107 114 128);text-decoration:none}.arcana-version:hover{text-decoration:underline}</style>',
                ['url' => Novedades::getUrl(), 'version' => config('changelog.0.version')],
            ))
            ->middleware([
                EncryptCookies::class,
                AddQueuedCookiesToResponse::class,
                StartSession::class,
                AuthenticateSession::class,
                ShareErrorsFromSession::class,
                PreventRequestForgery::class,
                SubstituteBindings::class,
                DisableBladeIconComponents::class,
                DispatchServingFilamentEvent::class,
                NoIndex::class,
            ])
            ->authMiddleware([
                Authenticate::class,
            ]);
    }
}
