<?php

namespace Tests\Feature;

use App\Models\PushSubscription;
use App\Support\WebPush;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * Avisos al celular: the Web Push encryption (RFC 8291) and the VAPID signature (RFC 8292),
 * checked the way a phone and a push service check them.
 */
class WebPushTest extends TestCase
{
    use RefreshDatabase;

    /** A phone's side of a subscription: its key pair and auth secret */
    public static function phone(): array
    {
        $key = openssl_pkey_new(['curve_name' => 'prime256v1', 'private_key_type' => OPENSSL_KEYTYPE_EC]);
        $ec = openssl_pkey_get_details($key)['ec'];
        $public = "\x04".str_pad($ec['x'], 32, "\x00", STR_PAD_LEFT).str_pad($ec['y'], 32, "\x00", STR_PAD_LEFT);
        $auth = random_bytes(16);

        return [
            'key' => $key,
            'public' => $public,
            'auth' => $auth,
            'subscription' => ['keys' => ['p256dh' => WebPush::b64encode($public), 'auth' => WebPush::b64encode($auth)]],
        ];
    }

    /** What the phone's browser does with a push body: decrypt it with its own key */
    public static function decrypt(string $body, array $phone): string
    {
        $salt = substr($body, 0, 16);
        $keyLength = ord($body[20]);
        $serverPublic = substr($body, 21, $keyLength);
        $cipher = substr($body, 21 + $keyLength);

        $secret = openssl_pkey_derive(WebPush::publicPem($serverPublic), $phone['key'], 32);
        $ikm = hash_hkdf('sha256', $secret, 32, "WebPush: info\x00".$phone['public'].$serverPublic, $phone['auth']);
        $cek = hash_hkdf('sha256', $ikm, 16, "Content-Encoding: aes128gcm\x00", $salt);
        $nonce = hash_hkdf('sha256', $ikm, 12, "Content-Encoding: nonce\x00", $salt);
        $plain = openssl_decrypt(substr($cipher, 0, -16), 'aes-128-gcm', $cek, OPENSSL_RAW_DATA, $nonce, substr($cipher, -16));
        self::assertNotFalse($plain, 'the phone can decrypt it');
        self::assertSame("\x02", substr($plain, -1), 'last-record delimiter');

        return substr($plain, 0, -1);
    }

    public static function configureKeys(): array
    {
        $keys = WebPush::generateKeys();
        config(['cafe.push.public_key' => $keys['public'], 'cafe.push.private_key' => $keys['private']]);

        return $keys;
    }

    public function test_without_keys_there_are_no_avisos(): void
    {
        config(['cafe.push.public_key' => '', 'cafe.push.private_key' => '']);
        $this->assertFalse(WebPush::configured());
        $this->assertNull(WebPush::publicKey());

        config(['cafe.push.public_key' => 'no-es-una-clave', 'cafe.push.private_key' => 'tampoco']);
        $this->assertFalse(WebPush::configured());
    }

    public function test_generated_keys_are_a_p256_pair_in_base64url(): void
    {
        $keys = WebPush::generateKeys();
        $this->assertMatchesRegularExpression('/^[A-Za-z0-9_-]{87}$/', $keys['public']);
        $this->assertMatchesRegularExpression('/^[A-Za-z0-9_-]{43}$/', $keys['private']);
        $this->assertSame("\x04", WebPush::b64decode($keys['public'])[0]);

        config(['cafe.push.public_key' => $keys['public'], 'cafe.push.private_key' => $keys['private']]);
        $this->assertTrue(WebPush::configured());
    }

    public function test_the_payload_is_encrypted_for_that_phone_only(): void
    {
        $phone = self::phone();
        $body = WebPush::encrypt('{"title":"¡Tu pedido está listo!"}', $phone['subscription']['keys']['p256dh'], $phone['subscription']['keys']['auth']);

        $this->assertSame(4096, unpack('N', substr($body, 16, 4))[1], 'record size');
        $this->assertSame(65, ord($body[20]));
        $this->assertStringNotContainsString('listo', $body);
        $this->assertSame('{"title":"¡Tu pedido está listo!"}', self::decrypt($body, $phone));

        // Another phone's key can't read it
        $other = self::phone();
        $other['public'] = $phone['public'];
        $other['auth'] = $phone['auth'];
        $salt = substr($body, 0, 16);
        $secret = openssl_pkey_derive(WebPush::publicPem(substr($body, 21, 65)), $other['key'], 32);
        $ikm = hash_hkdf('sha256', $secret, 32, "WebPush: info\x00".$phone['public'].substr($body, 21, 65), $phone['auth']);
        $cek = hash_hkdf('sha256', $ikm, 16, "Content-Encoding: aes128gcm\x00", $salt);
        $nonce = hash_hkdf('sha256', $ikm, 12, "Content-Encoding: nonce\x00", $salt);
        $this->assertFalse(openssl_decrypt(substr($body, 86, -16), 'aes-128-gcm', $cek, OPENSSL_RAW_DATA, $nonce, substr($body, -16)));
    }

    public function test_the_vapid_token_is_signed_for_the_push_service(): void
    {
        $keys = self::configureKeys();
        config(['app.url' => 'https://arcana.ejemplo.mx']);

        $header = WebPush::authorization('https://web.push.apple.com/QGuQyavXutnMH6e8aBm0kUoxKs');
        $this->assertMatchesRegularExpression('/^vapid t=[A-Za-z0-9_-]+\.[A-Za-z0-9_-]+\.[A-Za-z0-9_-]+, k=[A-Za-z0-9_-]+$/', $header);
        preg_match('/t=([^,]+), k=(.+)$/', $header, $m);
        $this->assertSame($keys['public'], $m[2]);

        [$head, $claims, $signature] = explode('.', $m[1]);
        $this->assertSame(['typ' => 'JWT', 'alg' => 'ES256'], json_decode(WebPush::b64decode($head), true));
        $payload = json_decode(WebPush::b64decode($claims), true);
        $this->assertSame('https://web.push.apple.com', $payload['aud']);
        $this->assertSame('https://arcana.ejemplo.mx', $payload['sub'], 'contact defaults to the site address');
        $this->assertGreaterThan(time(), $payload['exp']);
        $this->assertLessThanOrEqual(time() + 24 * 3600, $payload['exp'], 'push services refuse tokens over 24 h');

        // r|s back to DER, verified with the public key alone
        $raw = WebPush::b64decode($signature);
        $this->assertSame(64, strlen($raw));
        $int = fn (string $b) => (ord(($b = ltrim($b, "\x00") ?: "\x00")[0]) & 0x80) ? "\x00".$b : $b;
        [$r, $s] = [$int(substr($raw, 0, 32)), $int(substr($raw, 32))];
        $der = "\x30".chr(4 + strlen($r) + strlen($s))."\x02".chr(strlen($r)).$r."\x02".chr(strlen($s)).$s;
        $this->assertSame(1, openssl_verify($head.'.'.$claims, $der, WebPush::publicPem(WebPush::b64decode($keys['public'])), OPENSSL_ALGO_SHA256));

        config(['cafe.push.subject' => 'mailto:hola@arcana.mx']);
        $this->assertSame('mailto:hola@arcana.mx', WebPush::subject());
    }

    public function test_only_real_push_services_are_accepted_as_subscriptions(): void
    {
        $phone = self::phone();
        foreach ([
            'https://fcm.googleapis.com/fcm/send/abc:APA91b',
            'https://web.push.apple.com/QGuQyavXutnMH6e8aBm0kUoxKs',
            'https://updates.push.services.mozilla.com/wpush/v2/gAAAAA',
            'https://wns2-par02p.notify.windows.com/w/?token=BQYAAA',
        ] as $endpoint) {
            $this->assertNotNull(PushSubscription::fromBrowser(['endpoint' => $endpoint] + $phone['subscription']), $endpoint);
        }
        foreach ([
            'http://fcm.googleapis.com/fcm/send/abc',
            'https://evil.example.com/fcm.googleapis.com',
            'https://fcm.googleapis.com.evil.example.com/x',
            'https://localhost/push',
            'https://10.0.0.5/push',
            'https://user@fcm.googleapis.com/x',
            'https://fcm.googleapis.com:8443/x',
        ] as $endpoint) {
            $this->assertNull(PushSubscription::fromBrowser(['endpoint' => $endpoint] + $phone['subscription']), $endpoint);
        }
        $this->assertNull(PushSubscription::fromBrowser(['endpoint' => 'https://fcm.googleapis.com/x', 'keys' => ['p256dh' => 'x', 'auth' => 'y']]));
        $this->assertSame(4, PushSubscription::count());
    }

    public function test_send_posts_the_encrypted_aviso_and_forgets_a_phone_that_is_gone(): void
    {
        self::configureKeys();
        $phone = self::phone();
        $sub = PushSubscription::fromBrowser(['endpoint' => 'https://fcm.googleapis.com/fcm/send/uno'] + $phone['subscription']);

        Http::fake(['fcm.googleapis.com/*' => Http::sequence()->push('', 201)->push('', 410)]);

        $this->assertSame('sent', WebPush::send($sub, ['title' => 'Hola', 'url' => '/pedido/x'], 600));
        Http::assertSent(function ($request) use ($phone) {
            $this->assertSame('https://fcm.googleapis.com/fcm/send/uno', $request->url());
            $this->assertSame('aes128gcm', $request->header('Content-Encoding')[0]);
            $this->assertSame('600', $request->header('TTL')[0]);
            $this->assertStringStartsWith('vapid t=', $request->header('Authorization')[0]);
            $this->assertSame(['title' => 'Hola', 'url' => '/pedido/x'], json_decode(self::decrypt($request->body(), $phone), true));

            return true;
        });
        $this->assertNotNull($sub->fresh()->last_sent_at);

        $this->assertSame('gone', WebPush::send($sub, ['title' => 'Hola']));
        $this->assertSame(0, PushSubscription::count());
    }

    public function test_the_keys_command_prints_the_env_lines_once(): void
    {
        config(['cafe.push.public_key' => '', 'cafe.push.private_key' => '']);
        $this->artisan('arcana:claves-avisos')
            ->expectsOutputToContain('VAPID_PUBLIC_KEY=')
            ->expectsOutputToContain('VAPID_PRIVATE_KEY=')
            ->assertSuccessful();

        self::configureKeys();
        $this->artisan('arcana:claves-avisos')->assertFailed();
        $this->artisan('arcana:claves-avisos', ['--force' => true])->assertSuccessful();
    }
}
