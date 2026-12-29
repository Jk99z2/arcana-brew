<?php

namespace App\Providers;

use App\Http\Middleware\CanonicalHost;
use App\Http\Middleware\CardSession;
use App\Models\Customer;
use App\Support\CardAlerts;
use App\Support\OrderAlerts;
use App\Support\VisitCounter;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Contracts\Http\Kernel;
use Illuminate\Http\Middleware\TrustProxies;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\ServiceProvider;

/**
 * App-wide settings the Laravel skeleton (created fresh in the Docker image) doesn't take from
 * the environment. Kept in our own provider so the skeleton's files stay untouched.
 */
class ArcanaServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        // The skeleton's config/app.php fixes 'UTC'; orders and "today" need local time
        $timezone = (string) config('cafe.timezone');
        if ($timezone !== '' && in_array($timezone, timezone_identifiers_list(), true)) {
            config(['app.timezone' => $timezone]);
            date_default_timezone_set($timezone);
        }

        // Tarjeta de lealtad: customers log in with phone + NIP on their own guard, apart from
        // the admin's users (the skeleton's config/auth.php only has «web»)
        config([
            'auth.guards.customer' => ['driver' => 'session', 'provider' => 'customers'],
            'auth.providers.customers' => ['driver' => 'eloquent', 'model' => Customer::class],
        ]);
    }

    public function boot(): void
    {
        // Behind the Cloudflare tunnel the app only sees http from the cloudflared container.
        // Trusting the proxy's X-Forwarded-Proto makes the request (and session cookies) https.
        // X-Forwarded-Host is not trusted: the host comes from the Host header only.
        $proxies = trim((string) config('cafe.proxies'));
        if ($proxies !== '') {
            TrustProxies::at($proxies === '*' ? '*' : array_values(array_filter(array_map('trim', explode(',', $proxies)))));
            TrustProxies::withHeaders(Request::HEADER_X_FORWARDED_FOR | Request::HEADER_X_FORWARDED_PORT | Request::HEADER_X_FORWARDED_PROTO);
        }

        // One public address, from APP_URL: links, canonical tags, sitemaps, JSON-LD
        if (config('cafe.force_url')) {
            $root = rtrim((string) config('app.url'), '/');
            URL::forceRootUrl($root);
            URL::forceScheme(parse_url($root, PHP_URL_SCHEME) === 'http' ? 'http' : 'https');
            $this->app->make(Kernel::class)->pushMiddleware(CanonicalHost::class);
        }

        // /tarjeta gets its own session cookie, sent only to /tarjeta: the menu page stays
        // cookie-free and the visit counter keeps counting customers who have a tarjeta
        $this->app['router']->prependMiddlewareToGroup('web', CardSession::class);

        // Sign-up and login: per network (an office shares one IP) and per phone
        RateLimiter::for('tarjeta-registro', fn (Request $request) => Limit::perHour(30)->by('registro|'.$request->ip()));
        RateLimiter::for('tarjeta-entrar', fn (Request $request) => [
            Limit::perMinute(5)->by('entrar|'.Customer::normalizePhone((string) $request->input('phone')).'|'.$request->ip()),
            Limit::perHour(60)->by('entrar|'.$request->ip()),
        ]);

        // Pedidos en línea: an office shares one IP, so per network is generous and per phone tight.
        // The order's page asks for news every few seconds while it's open.
        RateLimiter::for('pedido-nuevo', fn (Request $request) => [
            Limit::perHour(40)->by('pedido|'.$request->ip()),
            Limit::perHour(10)->by('pedido|'.(is_string($request->input('key')) ? mb_substr($request->input('key'), 0, 48) : '')),
        ]);
        RateLimiter::for('pedido-cotizar', fn (Request $request) => Limit::perMinute(60)->by('cotizar|'.$request->ip()));
        RateLimiter::for('pedido-estado', fn (Request $request) => Limit::perMinute(300)->by('estado|'.$request->ip()));
        RateLimiter::for('pedido-avisos', fn (Request $request) => Limit::perMinute(30)->by('avisos|'.$request->ip()));

        // Visitas: yesterday's visitor hashes are deleted after midnight even on a day without
        // visits (the first visit of a day also does it). Runs from the schedule:run cron.
        $this->callAfterResolving(Schedule::class, function (Schedule $schedule) {
            $schedule->call(fn () => VisitCounter::forgetBefore(now()->toDateString()))
                ->dailyAt('00:10')
                ->name('arcana:olvidar-visitantes');

            // Avisos: closed orders stop being followed, unused customer phones are forgotten
            $schedule->call(fn () => OrderAlerts::prune())
                ->dailyAt('03:30')
                ->name('arcana:limpiar-avisos');

            // Cupón de cumpleaños, once a day in the café's time zone
            $schedule->command('arcana:cupones-cumpleanos')
                ->dailyAt('00:05')
                ->timezone((string) config('app.timezone'));

            // Its aviso in the morning, so no phone rings at midnight (App\Support\CardAlerts)
            $schedule->call(fn () => CardAlerts::birthdays())
                ->dailyAt(sprintf('%02d:00', CardAlerts::BIRTHDAY_HOUR))
                ->timezone((string) config('app.timezone'))
                ->name('arcana:avisos-cumpleanos');
        });
    }
}
