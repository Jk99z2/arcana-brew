<?php

namespace App\Providers;

use App\Http\Middleware\CanonicalHost;
use App\Support\VisitCounter;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Contracts\Http\Kernel;
use Illuminate\Http\Middleware\TrustProxies;
use Illuminate\Http\Request;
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

        // Visitas: yesterday's visitor hashes are deleted after midnight even on a day without
        // visits (the first visit of a day also does it). Runs from the schedule:run cron.
        $this->callAfterResolving(Schedule::class, function (Schedule $schedule) {
            $schedule->call(fn () => VisitCounter::forgetBefore(now()->toDateString()))
                ->dailyAt('00:10')
                ->name('arcana:olvidar-visitantes');
        });
    }
}
