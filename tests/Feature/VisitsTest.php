<?php

namespace Tests\Feature;

use App\Filament\Pages\Reportes;
use App\Filament\Widgets\VisitsStatsWidget;
use App\Models\Order;
use App\Models\User;
use App\Support\Reports;
use App\Support\VisitCounter;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Facades\Schema;
use Livewire\Livewire;
use Tests\TestCase;

class VisitsTest extends TestCase
{
    use RefreshDatabase;

    private const CHROME = 'Mozilla/5.0 (Linux; Android 14; Pixel 8) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/131.0.0.0 Mobile Safari/537.36';

    private const IPHONE = 'Mozilla/5.0 (iPhone; CPU iPhone OS 18_2 like Mac OS X) AppleWebKit/605.1.15 (KHTML, like Gecko) Version/18.2 Mobile/15E148 Safari/604.1';

    private const HTML = 'text/html,application/xhtml+xml,application/xml;q=0.9,*/*;q=0.8';

    protected function setUp(): void
    {
        parent::setUp();
        // Monday 21 Dec 2026, mid morning in Manzanillo
        $this->at('2026-12-21 10:00');
    }

    private function at(string $time): void
    {
        $this->travelTo(Carbon::parse($time, 'America/Mexico_City'));
    }

    private function visit(string $agent = self::CHROME, array $headers = [], string $ip = '127.0.0.1'): void
    {
        $this->flushHeaders()
            ->withServerVariables(['REMOTE_ADDR' => $ip])
            ->withHeaders($headers + ['User-Agent' => $agent, 'Accept' => self::HTML])
            ->get('/')
            ->assertOk();
    }

    private function day(string $day = '2026-12-21'): ?object
    {
        return DB::table('visit_days')->where('day', $day)->first();
    }

    public function test_a_visit_counts_once_per_browser_and_day_and_every_load_as_a_view(): void
    {
        $this->visit();
        $this->visit();
        $this->visit(self::IPHONE);

        $day = $this->day();
        $this->assertSame(2, (int) $day->visitors);
        $this->assertSame(3, (int) $day->views);
        $this->assertSame(2, DB::table('visit_seen')->count());
    }

    public function test_nothing_personal_is_stored(): void
    {
        $this->visit(headers: ['CF-Connecting-IP' => '201.150.10.20']);

        $this->assertSame(['day', 'hash'], array_keys((array) DB::table('visit_seen')->first()));
        $this->assertSame(['day', 'visitors', 'views', 'salt'], array_keys((array) $this->day()));
        $hash = DB::table('visit_seen')->value('hash');
        $this->assertMatchesRegularExpression('/^[0-9a-f]{64}$/', $hash);
        $this->assertNotSame(hash('sha256', "201.150.10.20\n".self::CHROME), $hash);
        $this->assertSame([], DB::table('visit_days')->where('salt', 'like', '%201.150%')->pluck('day')->all());
        $this->assertStringNotContainsString('201.150.10.20', json_encode(DB::table('visit_seen')->get()));
    }

    public function test_bots_previews_scripts_and_prefetches_are_not_counted(): void
    {
        $this->visit('Mozilla/5.0 (compatible; Googlebot/2.1; +http://www.google.com/bot.html)');
        $this->visit('facebookexternalhit/1.1 (+http://www.facebook.com/externalhit_uatext.php)');
        $this->visit('WhatsApp/2.23.20.0 A');
        $this->visit('TelegramBot (like TwitterBot)');
        $this->visit('curl/8.5.0');
        $this->visit('Mozilla/5.0 (X11; Linux x86_64) AppleWebKit/537.36 (KHTML, like Gecko) HeadlessChrome/131.0.0.0 Safari/537.36');
        $this->visit('Mozilla/5.0+(compatible; UptimeRobot/2.0; http://www.uptimerobot.com/)');
        $this->visit('');
        $this->visit(self::CHROME, ['Accept' => '*/*']);
        $this->visit(self::CHROME, ['Sec-Purpose' => 'prefetch']);
        $this->flushHeaders()->withHeaders(['User-Agent' => self::CHROME, 'Accept' => self::HTML])->head('/')->assertOk();

        $this->assertNull($this->day());

        // In-app browsers of Instagram and Facebook are people
        $this->visit('Mozilla/5.0 (iPhone; CPU iPhone OS 18_2 like Mac OS X) AppleWebKit/605.1.15 (KHTML, like Gecko) Mobile/15E148 Instagram 360.0.0.0');
        $this->assertSame(1, (int) $this->day()->visitors);
    }

    public function test_a_browser_that_opened_the_admin_is_not_counted(): void
    {
        $this->withUnencryptedCookie(config('session.cookie'), 'anything');
        $this->visit();

        $this->assertNull($this->day());
    }

    public function test_only_the_menu_page_counts(): void
    {
        $this->flushHeaders()->withHeaders(['User-Agent' => self::CHROME, 'Accept' => self::HTML])->get('/aviso-de-privacidad')->assertOk();
        $this->withHeaders(['User-Agent' => self::CHROME, 'Accept' => self::HTML])->get('/terminos')->assertOk();

        $this->assertNull($this->day());
    }

    public function test_behind_the_tunnel_the_visitor_comes_from_cf_connecting_ip_only_from_the_private_network(): void
    {
        // From cloudflared (private Docker network): two people with the same phone are two visitors
        $this->visit(headers: ['CF-Connecting-IP' => '201.150.10.20'], ip: '172.21.0.5');
        $this->visit(headers: ['CF-Connecting-IP' => '187.190.4.8'], ip: '172.21.0.5');
        $this->assertSame(2, (int) $this->day()->visitors);

        // From a public address the header could be made up: the connection's address counts
        $this->visit(headers: ['CF-Connecting-IP' => '1.1.1.1'], ip: '203.0.113.9');
        $this->visit(headers: ['CF-Connecting-IP' => '8.8.8.8'], ip: '203.0.113.9');
        $this->assertSame(3, (int) $this->day()->visitors);
    }

    public function test_the_next_day_forgets_yesterdays_visitors_but_keeps_the_counts(): void
    {
        $this->visit();
        $salt = $this->day()->salt;
        $this->assertNotNull($salt);

        $this->at('2026-12-22 08:00');
        $this->visit();

        $yesterday = $this->day('2026-12-21');
        $this->assertNull($yesterday->salt);
        $this->assertSame(1, (int) $yesterday->visitors);
        $this->assertSame(0, DB::table('visit_seen')->where('day', '<', '2026-12-22')->count());

        // Same browser, new day: a new visita with a new salt
        $today = $this->day('2026-12-22');
        $this->assertSame(1, (int) $today->visitors);
        $this->assertNotSame($salt, $today->salt);
    }

    public function test_the_nightly_schedule_forgets_visitors_even_without_visits(): void
    {
        $this->visit();
        $this->at('2026-12-22 00:10');

        $event = collect(app(Schedule::class)->events())->first(fn ($e) => $e->description === 'arcana:olvidar-visitantes');
        $this->assertNotNull($event);
        $this->assertSame('10 0 * * *', $event->expression);
        $event->run(app());

        $this->assertSame(0, DB::table('visit_seen')->count());
        $this->assertNull($this->day()->salt);
        $this->assertSame(1, (int) $this->day()->visitors);
    }

    public function test_a_failing_count_never_breaks_the_page(): void
    {
        Exceptions::fake();
        Schema::drop('visit_seen');

        $this->visit();
        Exceptions::assertReported(fn (QueryException $e) => str_contains($e->getMessage(), 'visit_seen'));

        // And the counter itself never throws
        Schema::drop('visit_days');
        VisitCounter::record('201.150.10.20', self::CHROME);
        $this->assertTrue(true);
    }

    public function test_reports_compare_visits_with_whatsapp_orders(): void
    {
        DB::table('visit_days')->insert([
            ['day' => '2026-12-20', 'visitors' => 50, 'views' => 80, 'salt' => null],   // Sunday, last week
            ['day' => '2026-12-21', 'visitors' => 20, 'views' => 31, 'salt' => null],
            ['day' => '2026-12-22', 'visitors' => 5, 'views' => 6, 'salt' => null],
        ]);
        $this->at('2026-12-21 09:00');
        Order::create(['source' => 'whatsapp', 'total' => 50]);
        Order::create(['source' => 'whatsapp', 'total' => 50]);
        Order::create(['source' => 'panel', 'total' => 50]);                       // in person: not a WhatsApp order
        Order::create(['source' => 'whatsapp', 'total' => 50])->cancel('Ya no lo quiso', null);
        $this->at('2026-12-22 12:00');
        Order::create(['source' => 'whatsapp', 'total' => 50]);

        $table = Reports::forPreset('semana')->byVisits();
        $this->assertSame('Visitas a la página', $table['title']);
        $this->assertSame(['2026-12-21', '2026-12-22'], array_column($table['rows'], 'date'));
        $this->assertSame([20, 5], array_column($table['rows'], 'visitors'));
        $this->assertSame([2, 1], array_column($table['rows'], 'whatsapp'));
        $this->assertSame(0.1, $table['rows'][0]['rate']);
        $this->assertSame(['visitors' => 25, 'views' => 37, 'whatsapp' => 3, 'rate' => 0.12], array_intersect_key($table['total'], array_flip(['visitors', 'views', 'whatsapp', 'rate'])));

        $this->assertSame(['visitors' => 25, 'views' => 37, 'whatsapp' => 3, 'rate' => 0.12], Reports::forPreset('semana')->visitSummary());
        $this->assertSame(20, Reports::forPreset('ayer')->visitSummary()['visitors']);  // Monday is «ayer» on Tuesday
        $this->assertNull(Reports::forPreset('rango', '2026-12-01', '2026-12-02')->visitSummary()['rate']);

        $csv = Reports::csv($table);
        $this->assertStringStartsWith("\u{FEFF}Fecha,Visitas,\"Vistas de la página\",\"Pedidos por WhatsApp\",\"Pedidos / visitas\"\n", $csv);
        $this->assertStringContainsString("\n2026-12-21,20,31,2,10.0\n", $csv);
        $this->assertStringContainsString("\nTotal,25,37,3,12.0\n", $csv);
    }

    public function test_tablero_and_reportes_show_the_visits(): void
    {
        $this->actingAs(User::factory()->create());
        DB::table('visit_days')->insert([
            ['day' => '2026-12-01', 'visitors' => 7, 'views' => 9, 'salt' => null],
            ['day' => '2026-12-21', 'visitors' => 12, 'views' => 15, 'salt' => null],
        ]);
        Order::create(['source' => 'whatsapp', 'total' => 50]);
        Order::create(['source' => 'whatsapp', 'total' => 50]);
        Order::create(['source' => 'whatsapp', 'total' => 50]);

        Livewire::test(VisitsStatsWidget::class)
            ->assertSee('Visitas a la página')
            ->assertSee('Visitas de hoy')->assertSee('15 vistas de la página')
            ->assertSee('Visitas de la semana')
            ->assertSee('Pedidos por WhatsApp de la semana')->assertSee('25 % de las visitas')
            ->assertSee('Visitas del mes')->assertSee('19')->assertSee('24 vistas de la página');

        $this->get('/admin')->assertOk()->assertSee('Tablero');
        $this->get('/admin/reportes')->assertOk()
            ->assertSee('Visitas a la página')->assertSee('Vistas de la página')->assertSee('3 pedidos por WhatsApp · 25 %');

        Livewire::test(Reportes::class)->call('downloadCsv', 'visitas')
            ->assertFileDownloaded('arcana-visitas-a-la-pagina-2026-12-21.csv');
    }

    public function test_tablero_without_visits(): void
    {
        $this->actingAs(User::factory()->create());

        Livewire::test(VisitsStatsWidget::class)->assertSee('Sin visitas todavía esta semana');
    }
}
