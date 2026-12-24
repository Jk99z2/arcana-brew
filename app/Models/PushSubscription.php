<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

/**
 * A phone or browser that allowed avisos (Web Push, App\Support\WebPush). The same browser
 * has one endpoint for the whole site: a staff member's phone (user_id) gets «Pedido nuevo»,
 * a customer's phone gets the changes of the orders it follows, and promo avisos when the
 * customer turned them on in «Mi tarjeta». Deleted when the push
 * service says it's gone (the phone turned the avisos off), or when nothing uses it any more.
 */
class PushSubscription extends Model
{
    protected $fillable = ['endpoint', 'endpoint_hash', 'public_key', 'auth_token', 'user_id', 'device'];

    protected $hidden = ['endpoint', 'public_key', 'auth_token'];

    protected function casts(): array
    {
        return ['last_sent_at' => 'datetime'];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function orders(): BelongsToMany
    {
        return $this->belongsToMany(Order::class);
    }

    /** Customers who turned on promo avisos on this phone («Mi tarjeta») */
    public function customers(): BelongsToMany
    {
        return $this->belongsToMany(Customer::class);
    }

    /**
     * Push services of the browsers people use (Chrome/Android, Safari/iPhone, Firefox, Edge).
     * The server only ever sends to these hosts, so a made-up «subscription» can't make it call
     * any other address.
     */
    public const PUSH_HOSTS = [
        'fcm.googleapis.com', 'android.googleapis.com',
        '.push.apple.com',
        '.push.services.mozilla.com', 'push.services.mozilla.com',
        '.notify.windows.com',
    ];

    public static function allowedEndpoint(string $endpoint): bool
    {
        $parts = parse_url($endpoint);
        if (($parts['scheme'] ?? '') !== 'https' || isset($parts['user']) || isset($parts['port'])) {
            return false;
        }
        $host = strtolower((string) ($parts['host'] ?? ''));
        foreach (self::PUSH_HOSTS as $allowed) {
            if ($allowed[0] === '.' ? str_ends_with($host, $allowed) : $host === $allowed) {
                return true;
            }
        }

        return false;
    }

    public static function hashOf(string $endpoint): string
    {
        return hash('sha256', $endpoint);
    }

    /**
     * Saves (or refreshes) what the browser's PushManager gave: endpoint + keys.p256dh + keys.auth.
     * Returns null when it doesn't look like a real subscription.
     */
    public static function fromBrowser(array $data, ?string $device = null): ?self
    {
        $endpoint = (string) ($data['endpoint'] ?? '');
        $p256dh = (string) ($data['keys']['p256dh'] ?? '');
        $auth = (string) ($data['keys']['auth'] ?? '');

        if (strlen($endpoint) > 1000 || filter_var($endpoint, FILTER_VALIDATE_URL) === false || ! self::allowedEndpoint($endpoint)
            || ! preg_match('/^[A-Za-z0-9_-]{80,100}={0,2}$/', $p256dh) || ! preg_match('/^[A-Za-z0-9_-]{16,32}={0,2}$/', $auth)) {
            return null;
        }

        $subscription = self::firstOrNew(['endpoint_hash' => self::hashOf($endpoint)]);
        $subscription->fill([
            'endpoint' => $endpoint,
            'public_key' => rtrim($p256dh, '='),
            'auth_token' => rtrim($auth, '='),
            'device' => $device !== null ? mb_substr($device, 0, 120) : $subscription->device,
        ])->save();

        return $subscription;
    }
}
