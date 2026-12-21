<?php

namespace App\Support;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Visitas to the public menu page, for the Tablero and Reportes.
 *
 * - Counted only on GET / from a browser (middleware CountVisit), after the page has been sent,
 *   so counting never slows the page; if the database write fails the error is logged and the
 *   visitor sees nothing.
 * - Not counted: bots, link previews and uptime checks (by User-Agent), requests that don't ask
 *   for HTML, prefetches, and browsers that have opened the admin (they carry its session cookie).
 * - A visitor is one browser in one day: an HMAC of IP + User-Agent with a random salt for the
 *   day. No IP, User-Agent or cookie is stored. With the next day's first visit (or the nightly
 *   schedule) the salt and the day's hashes are deleted, so only the counts remain.
 */
class VisitCounter
{
    /** Crawlers, link-preview fetchers, monitors and scripts */
    public const BOTS = '~bot|crawl|spider|slurp|scrap|fetch|preview|facebookexternalhit|facebookcatalog|meta-external|'
        .'^whatsapp/|telegram|discord|slack|skype|embedly|quora|pinterest|bingpreview|yandex|baidu|duckduck|'
        .'lighthouse|pagespeed|gtmetrix|pingdom|uptime|monitor|statuscake|headless|phantom|selenium|playwright|puppeteer|'
        .'curl|wget|httpie|python|java/|okhttp|go-http|guzzle|axios|node-fetch|libwww|perl|ruby|php|postman|insomnia|'
        .'^mozilla/[45]\.0$~i';

    /** Whether this request to the menu page is a person's visit */
    public static function counts(Request $request): bool
    {
        if (! $request->isMethod('GET')) {
            return false;
        }
        $agent = trim((string) $request->userAgent());
        if ($agent === '' || preg_match(self::BOTS, $agent)) {
            return false;
        }
        if (! str_contains(strtolower((string) $request->header('Accept')), 'text/html')) {
            return false;
        }
        $purpose = strtolower($request->header('Sec-Purpose', '').$request->header('Purpose', '').$request->header('X-Moz', ''));
        if (str_contains($purpose, 'prefetch')) {
            return false;
        }

        // The admin's session cookie is sent to every page of the site: a partner checking the menu
        return ! $request->cookies->has((string) config('session.cookie'));
    }

    /**
     * The visitor's address. Behind the Cloudflare tunnel the app only talks to cloudflared, on the
     * private Docker network; there CF-Connecting-IP is the real visitor. From anywhere else that
     * header could be made up, so the usual client IP is used.
     */
    public static function clientIp(Request $request): string
    {
        $peer = (string) $request->server('REMOTE_ADDR', '');
        $cf = trim((string) $request->header('CF-Connecting-IP', ''));
        $private = $peer !== '' && filter_var($peer, FILTER_VALIDATE_IP) !== false
            && filter_var($peer, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) === false;

        if ($private && $cf !== '' && filter_var($cf, FILTER_VALIDATE_IP) !== false) {
            return $cf;
        }

        return (string) $request->ip();
    }

    /** Records the request when it is a visit (from App\Http\Middleware\CountVisit::terminate) */
    public static function count(Request $request): void
    {
        if (self::counts($request)) {
            self::record(self::clientIp($request), (string) $request->userAgent());
        }
    }

    /** One page view; a new visitor when this IP + browser hasn't been seen today. Never throws. */
    public static function record(string $ip, string $agent): void
    {
        try {
            $day = now()->toDateString();

            $newDay = DB::table('visit_days')->insertOrIgnore([
                'day' => $day, 'visitors' => 0, 'views' => 0, 'salt' => bin2hex(random_bytes(32)),
            ]) > 0;
            if ($newDay) {
                self::forgetBefore($day);
            }

            $salt = (string) DB::table('visit_days')->where('day', $day)->value('salt');
            $hash = hash_hmac('sha256', $ip."\n".$agent, $salt);
            $first = DB::table('visit_seen')->insertOrIgnore(['day' => $day, 'hash' => $hash]) > 0;

            DB::table('visit_days')->where('day', $day)->update(
                ['views' => DB::raw('views + 1')] + ($first ? ['visitors' => DB::raw('visitors + 1')] : []),
            );
        } catch (\Throwable $e) {
            report($e);
        }
    }

    /** Deletes the salt and visitor hashes of the days before $day (Y-m-d); the counts stay */
    public static function forgetBefore(string $day): void
    {
        DB::table('visit_seen')->where('day', '<', $day)->delete();
        DB::table('visit_days')->where('day', '<', $day)->whereNotNull('salt')->update(['salt' => null]);
    }
}
