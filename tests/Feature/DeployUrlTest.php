<?php

namespace Tests\Feature;

use App\Models\User;
use App\Providers\ArcanaServiceProvider;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Middleware\TrustProxies;
use Tests\TestCase;

/**
 * Production behind the Cloudflare tunnel (deploy/compose.yml): TRUSTED_PROXIES=* and
 * CAFE_FORCE_URL=true. Locally both are off and links follow the request, as before.
 */
class DeployUrlTest extends TestCase
{
    use RefreshDatabase;

    protected function tearDown(): void
    {
        TrustProxies::flushState();   // static: would leak into the next test

        parent::tearDown();
    }

    /** What the VPS .env sets, applied the way the provider does on boot. */
    private function behindTunnel(string $appUrl = 'https://arcana.ejp-dev.com'): void
    {
        config([
            'app.url'         => $appUrl,
            'cafe.proxies'    => '*',
            'cafe.force_url'  => true,
        ]);
        (new ArcanaServiceProvider($this->app))->boot();
    }

    /** How cloudflared forwards a visitor's request: plain http to the container, original Host. */
    private function viaTunnel(string $uri, string $host = 'arcana.ejp-dev.com'): \Illuminate\Testing\TestResponse
    {
        return $this->withServerVariables(['HTTP_HOST' => $host, 'REMOTE_ADDR' => '172.18.0.5'])
            ->withHeaders(['X-Forwarded-Proto' => 'https', 'X-Forwarded-For' => '203.0.113.7'])
            ->get("http://{$host}{$uri}");
    }

    public function test_local_development_is_unchanged_links_follow_the_request(): void
    {
        $this->assertSame('', config('cafe.proxies'));
        $this->assertFalse(config('cafe.force_url'));

        $this->get('http://localhost:8080/')
            ->assertOk()
            ->assertSee('<link rel="canonical" href="http://localhost:8080">', false);

        // Without trusted proxies a forwarded https is ignored
        $this->withHeaders(['X-Forwarded-Proto' => 'https'])->get('http://localhost:8080/')
            ->assertSee('<link rel="canonical" href="http://localhost:8080">', false);
    }

    public function test_behind_the_tunnel_every_link_is_https_on_app_url(): void
    {
        $this->behindTunnel();

        $html = $this->viaTunnel('/')->assertOk()->getContent();

        $this->assertStringContainsString('<link rel="canonical" href="https://arcana.ejp-dev.com">', $html);
        $this->assertStringContainsString('<meta property="og:url" content="https://arcana.ejp-dev.com">', $html);
        $this->assertStringContainsString('https://arcana.ejp-dev.com/img/hero-dog.jpg', $html);
        $this->assertStringNotContainsString('http://arcana.ejp-dev.com', $html);

        $sitemap = $this->viaTunnel('/sitemap.xml')->assertOk()->getContent();
        $this->assertStringContainsString('<loc>https://arcana.ejp-dev.com/aviso-de-privacidad</loc>', $sitemap);
        $this->assertStringNotContainsString('http://', str_replace(['http://www.sitemaps.org', 'http://www.google.com'], '', $sitemap));

        $this->viaTunnel('/robots.txt')->assertSee('Sitemap: https://arcana.ejp-dev.com/sitemap_index.xml');
    }

    public function test_the_visitor_ip_and_https_come_from_the_proxy_headers_but_not_the_host(): void
    {
        $this->behindTunnel();

        $request = null;
        \Illuminate\Support\Facades\Route::get('/_probe', function (\Illuminate\Http\Request $r) use (&$request) {
            $request = $r;

            return 'ok';
        });

        $this->withServerVariables(['HTTP_HOST' => 'arcana.ejp-dev.com', 'REMOTE_ADDR' => '172.18.0.5'])
            ->withHeaders(['X-Forwarded-Proto' => 'https', 'X-Forwarded-For' => '203.0.113.7', 'X-Forwarded-Host' => 'evil.example'])
            ->get('http://arcana.ejp-dev.com/_probe')
            ->assertOk();

        $this->assertTrue($request->isSecure());
        $this->assertSame('203.0.113.7', $request->ip());
        $this->assertSame('arcana.ejp-dev.com', $request->getHost());
    }

    public function test_another_host_redirects_to_app_url_keeping_path_and_query(): void
    {
        $this->behindTunnel('https://arcanabrew.mx');

        $this->viaTunnel('/terminos?x=1', 'arcana.ejp-dev.com')
            ->assertStatus(301)
            ->assertRedirect('https://arcanabrew.mx/terminos?x=1');

        $this->viaTunnel('/admin/login', 'arcana.ejp-dev.com')
            ->assertStatus(301)
            ->assertRedirect('https://arcanabrew.mx/admin/login');

        // The new address itself is served, with links on it
        $this->viaTunnel('/', 'arcanabrew.mx')
            ->assertOk()
            ->assertSee('<link rel="canonical" href="https://arcanabrew.mx">', false);

        // The public page sets no cookies, also on the redirect
        $this->assertEmpty($this->viaTunnel('/', 'arcana.ejp-dev.com')->headers->getCookies());
    }

    public function test_health_check_and_posts_are_not_redirected(): void
    {
        $this->behindTunnel();

        // docker exec arcana-app curl http://localhost/up (compose healthcheck)
        $this->get('http://localhost/up')->assertOk();

        // A form post on the old host is not turned into a GET on the new one
        $this->assertNotSame(301, $this->post('http://localhost/admin/login')->status());
    }

    public function test_the_admin_works_behind_the_tunnel_with_https_links(): void
    {
        $this->behindTunnel();
        $this->actingAs(User::factory()->create());

        $html = $this->viaTunnel('/admin/pedidos')->assertOk()->getContent();
        $this->assertStringContainsString('https://arcana.ejp-dev.com/admin', $html);
        $this->assertStringNotContainsString('http://arcana.ejp-dev.com', $html);
    }
}
