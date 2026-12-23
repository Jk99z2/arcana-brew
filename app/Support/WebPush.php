<?php

namespace App\Support;

use App\Models\PushSubscription;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use RuntimeException;
use Throwable;

/**
 * Avisos al celular (Web Push), with PHP's own openssl: no extra package.
 *
 * - VAPID (RFC 8292): the server signs a short ES256 token with its key pair, so the push
 *   services (Google, Apple, Mozilla) know the messages come from this site. The pair lives in
 *   .env (VAPID_PUBLIC_KEY / VAPID_PRIVATE_KEY, made by `php artisan arcana:claves-avisos`).
 * - Payload encryption (RFC 8291, aes128gcm): only the phone that subscribed can read the
 *   message; the push service only carries it.
 *
 * Keys are base64url: the public key is the 65-byte uncompressed P-256 point, the private key
 * the 32-byte secret.
 */
class WebPush
{
    /** DER prefix of an EC P-256 SubjectPublicKeyInfo, followed by the 65-byte point */
    private const SPKI_PREFIX = '3059301306072a8648ce3d020106082a8648ce3d030107034200';

    public static function configured(): bool
    {
        return self::publicKey() !== null && self::privateKey() !== null;
    }

    /** base64url public key the browser subscribes with (applicationServerKey), or null */
    public static function publicKey(): ?string
    {
        $key = trim((string) config('cafe.push.public_key'));

        return strlen(self::b64decode($key)) === 65 ? $key : null;
    }

    private static function privateKey(): ?string
    {
        $key = trim((string) config('cafe.push.private_key'));

        return strlen(self::b64decode($key)) === 32 ? $key : null;
    }

    /** A new VAPID pair: ['public' => ..., 'private' => ...], base64url */
    public static function generateKeys(): array
    {
        $key = openssl_pkey_new(['curve_name' => 'prime256v1', 'private_key_type' => OPENSSL_KEYTYPE_EC]);
        if ($key === false) {
            throw new RuntimeException('openssl could not create a P-256 key.');
        }
        $ec = openssl_pkey_get_details($key)['ec'];

        return [
            'public' => self::b64encode("\x04".self::pad32($ec['x']).self::pad32($ec['y'])),
            'private' => self::b64encode(self::pad32($ec['d'])),
        ];
    }

    /**
     * Sends one notification. $message: title, body, url (opened on tap), tag (a newer
     * notification with the same tag replaces the older one).
     * Returns 'sent', 'gone' (the phone unsubscribed: the row is deleted) or 'failed'.
     */
    public static function send(PushSubscription $subscription, array $message, int $ttl = 3600): string
    {
        if (! self::configured() || ! PushSubscription::allowedEndpoint($subscription->endpoint)) {
            return 'failed';
        }

        try {
            $payload = json_encode($message, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
            $body = self::encrypt($payload, $subscription->public_key, $subscription->auth_token);

            $response = Http::timeout(8)->connectTimeout(4)
                ->withHeaders([
                    'Authorization' => self::authorization($subscription->endpoint),
                    'Content-Encoding' => 'aes128gcm',
                    'TTL' => (string) $ttl,
                    'Urgency' => 'high',
                ])
                ->withBody($body, 'application/octet-stream')
                ->post($subscription->endpoint);
        } catch (Throwable $e) {
            Log::warning('Web push failed: '.$e->getMessage());

            return 'failed';
        }

        if ($response->successful()) {
            $subscription->forceFill(['last_sent_at' => now()])->save();

            return 'sent';
        }
        // 404/410: the subscription expired or the phone turned the notifications off
        if (in_array($response->status(), [404, 410], true)) {
            $subscription->delete();

            return 'gone';
        }
        Log::warning('Web push rejected: HTTP '.$response->status().' '.mb_substr($response->body(), 0, 200));

        return 'failed';
    }

    /** "vapid t=<jwt>, k=<public key>" for the push service of $endpoint */
    public static function authorization(string $endpoint): string
    {
        $parts = parse_url($endpoint);
        $audience = ($parts['scheme'] ?? 'https').'://'.($parts['host'] ?? '').(isset($parts['port']) ? ':'.$parts['port'] : '');

        $header = self::b64encode(json_encode(['typ' => 'JWT', 'alg' => 'ES256']));
        $claims = self::b64encode(json_encode([
            'aud' => $audience,
            'exp' => time() + 12 * 3600,
            'sub' => self::subject(),
        ], JSON_UNESCAPED_SLASHES));
        $input = $header.'.'.$claims;

        if (! openssl_sign($input, $der, self::privatePem(), OPENSSL_ALGO_SHA256)) {
            throw new RuntimeException('Could not sign the VAPID token.');
        }

        return 'vapid t='.$input.'.'.self::b64encode(self::derToRaw($der)).', k='.self::publicKey();
    }

    /** Contact for the push services: VAPID_SUBJECT (mailto: or https:), else the site's address */
    public static function subject(): string
    {
        $subject = trim((string) config('cafe.push.subject'));
        if (preg_match('#^(mailto:|https://)#', $subject)) {
            return $subject;
        }
        $url = rtrim((string) config('app.url'), '/');

        return str_starts_with($url, 'https://') ? $url : 'mailto:avisos@example.com';
    }

    /**
     * RFC 8291 / RFC 8188 aes128gcm body for one subscription (one record):
     * salt(16) | record size(4) | key id length(1) | our ephemeral public key(65) | ciphertext.
     */
    public static function encrypt(string $payload, string $userPublicKey, string $userAuth): string
    {
        $uaPublic = self::b64decode($userPublicKey);
        $auth = self::b64decode($userAuth);
        if (strlen($uaPublic) !== 65 || $uaPublic[0] !== "\x04" || strlen($auth) !== 16) {
            throw new RuntimeException('Invalid subscription keys.');
        }

        // Ephemeral key pair for this message, and the shared secret with the phone
        $local = openssl_pkey_new(['curve_name' => 'prime256v1', 'private_key_type' => OPENSSL_KEYTYPE_EC]);
        $ec = openssl_pkey_get_details($local)['ec'];
        $asPublic = "\x04".self::pad32($ec['x']).self::pad32($ec['y']);
        $secret = openssl_pkey_derive(self::publicPem($uaPublic), $local, 32);
        if ($secret === false) {
            throw new RuntimeException('Invalid subscription key.');
        }

        $ikm = hash_hkdf('sha256', $secret, 32, "WebPush: info\x00".$uaPublic.$asPublic, $auth);
        $salt = random_bytes(16);
        $cek = hash_hkdf('sha256', $ikm, 16, "Content-Encoding: aes128gcm\x00", $salt);
        $nonce = hash_hkdf('sha256', $ikm, 12, "Content-Encoding: nonce\x00", $salt);

        // \x02 = last (and only) record
        $cipher = openssl_encrypt($payload."\x02", 'aes-128-gcm', $cek, OPENSSL_RAW_DATA, $nonce, $tag);
        if ($cipher === false) {
            throw new RuntimeException('Encryption failed.');
        }

        return $salt.pack('N', 4096).chr(65).$asPublic.$cipher.$tag;
    }

    public static function b64encode(string $bytes): string
    {
        return rtrim(strtr(base64_encode($bytes), '+/', '-_'), '=');
    }

    public static function b64decode(string $text): string
    {
        $decoded = base64_decode(strtr($text, '-_', '+/'), true);

        return $decoded === false ? '' : $decoded;
    }

    /** PEM of a raw 65-byte P-256 public key */
    public static function publicPem(string $point): string
    {
        return self::pem('PUBLIC KEY', hex2bin(self::SPKI_PREFIX).$point);
    }

    /** SEC1 PEM of the VAPID private key (with its public key) */
    private static function privatePem(): string
    {
        $der = hex2bin('30770201010420').self::b64decode((string) self::privateKey())
            .hex2bin('a00a06082a8648ce3d030107a144034200').self::b64decode((string) self::publicKey());

        return self::pem('EC PRIVATE KEY', $der);
    }

    private static function pem(string $label, string $der): string
    {
        return "-----BEGIN {$label}-----\n".chunk_split(base64_encode($der), 64, "\n")."-----END {$label}-----\n";
    }

    /** openssl's DER ECDSA signature -> the 64-byte r|s that JWT's ES256 expects */
    private static function derToRaw(string $der): string
    {
        $offset = 2 + (ord($der[1]) & 0x80 ? ord($der[1]) & 0x7f : 0);
        $out = '';
        for ($i = 0; $i < 2; $i++) {
            $length = ord($der[$offset + 1]);
            $int = substr($der, $offset + 2, $length);
            $out .= str_pad(ltrim($int, "\x00"), 32, "\x00", STR_PAD_LEFT);
            $offset += 2 + $length;
        }

        return $out;
    }

    private static function pad32(string $bytes): string
    {
        return str_pad($bytes, 32, "\x00", STR_PAD_LEFT);
    }
}
