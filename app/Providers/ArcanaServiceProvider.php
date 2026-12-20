<?php

namespace App\Providers;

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
}
