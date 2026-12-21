<?php

namespace Tests\Feature;

use App\Filament\Pages\Reportes;
use App\Filament\Pages\Tablero;
use App\Filament\Widgets\CashTodayWidget;
use App\Filament\Widgets\SalesStatsWidget;
use App\Filament\Widgets\TopProductsWidget;
use App\Models\Customer;
use App\Models\MenuItemVariant;
use App\Models\Order;
use App\Models\User;
use App\Support\Ledger;
use App\Support\OrderBook;
use App\Support\Reports;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Livewire\Livewire;
use Tests\TestCase;

class ReportsTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private User $partner;

    protected function setUp(): void
    {
        parent::setUp();
        $this->admin = User::factory()->create(['name' => 'Enrique']);
        $this->partner = User::factory()->create(['name' => 'Socio']);
        $this->actingAs($this->admin);
        // Monday 21 Dec 2026, mid morning in Manzanillo
        $this->travelTo(Carbon::parse('2026-12-21 10:00', 'America/Mexico_City'));
    }

    /** Seeded menu: Americano · Vaso frío $30 (cost $12.91), Cold brew latte caramelo · Botella fría $50 (cost $22.63) */
    private function variant(string $name, string $container): MenuItemVariant
    {
        return MenuItemVariant::whereRelation('menuItem', 'name', $name)->where('container', $container)->where('temperature', 'frio')->firstOrFail();
    }

    private function sell(array $lines, ?Customer $customer = null, bool $delivered = true, ?User $by = null): Order
    {
        if ($by) {
            $this->actingAs($by);
        }
        $order = OrderBook::save(
            ['customer_id' => $customer?->id, 'source' => 'panel'],
            array_map(fn ($l) => ['variant_id' => $l[0]->id, 'qty' => $l[1], 'unit_price' => $l[2] ?? $l[0]->price], $lines),
            null,
            $delivered,
        );
        $this->actingAs($this->admin);

        return $order;
    }

    private function at(string $time): void
    {
        $this->travelTo(Carbon::parse($time, 'America/Mexico_City'));
    }

    private function week(): void
    {
        $americano = $this->variant('Americano', 'vaso');
        $caramelo = $this->variant('Cold brew latte caramelo', 'pet');
        $ana = Customer::create(['name' => 'Ana']);

        // Sunday before the week: not this week
        $this->at('2026-12-20 18:00');
        $this->sell([[$americano, 5]]);

        // Monday: two counter sales paid in cash, one by each partner
        $this->at('2026-12-21 08:30');
        Ledger::payRemaining($this->sell([[$americano, 2]]), 'efectivo');                     // $60
        Ledger::payRemaining($this->sell([[$caramelo, 1]], by: $this->partner), 'efectivo', receivedBy: $this->partner->id); // $50

        // Monday 23:59: still Monday in Mexico City (05:59 UTC on Tuesday)
        $this->at('2026-12-21 23:59');
        $this->sell([[$caramelo, 2, 40]], $ana); // thermo at $40 each, on credit: $80

        // Tuesday: one delivered and paid by transfer, one cancelled, one still open
        $this->at('2026-12-22 09:00');
        Ledger::payRemaining($this->sell([[$americano, 1], [$caramelo, 1]]), 'transferencia', 'REF1'); // $80
        $this->sell([[$caramelo, 3]])->cancel('Se equivocó', $this->admin->id);
        $this->sell([[$americano, 4]], delivered: false);

        // Ana pays part of her tab on Tuesday
        Ledger::record(['customer_id' => $ana->id, 'amount' => 30, 'method' => 'efectivo']);
    }

    public function test_figures_count_delivered_orders_by_delivery_day_in_mexico_city(): void
    {
        $this->week();
        $this->at('2026-12-22 12:00');

        $report = Reports::forPreset('semana');
        $this->assertSame('2026-12-21', $report->from->toDateString());
        $this->assertSame('2026-12-22', $report->until->toDateString());

        $s = $report->summary();
        $this->assertSame(4, $s['orders'], 'cancelled, open and last week\'s orders are left out');
        $this->assertSame(6000 + 5000 + 8000 + 8000, $s['sales']);
        $this->assertSame(intdiv(27000 + 2, 4), $s['ticket']);
        // cost: 2 americanos + 1 caramelo + 2 caramelos + 1 americano + 1 caramelo
        $cost = 3 * 1291 + 4 * 2263;
        $this->assertSame($cost, $s['cost']);
        $this->assertSame(27000 - $cost, $s['margin']);
        $this->assertSame(11000 + 8000 + 3000, $s['received']);
        $this->assertSame(0, $s['missing_cost']);

        $days = collect($report->byDay()['rows'])->keyBy('date');
        $this->assertSame(['2026-12-21', '2026-12-22'], $days->keys()->all());
        $this->assertSame(3, $days['2026-12-21']['orders'], 'the 23:59 order is Monday\'s');
        $this->assertSame(19000, $days['2026-12-21']['sales']);
        $this->assertSame(8000, $days['2026-12-22']['sales']);
        $this->assertSame(27000, $report->byDay()['total']['sales']);
    }

    public function test_products_presentations_partners_and_methods(): void
    {
        $this->week();
        $this->at('2026-12-22 12:00');
        $report = Reports::forPreset('semana');

        $products = $report->byProduct()['rows'];
        $this->assertSame('Cold brew latte caramelo', $products[0]['product'], 'biggest sales first');
        $this->assertSame(4, $products[0]['units']);
        $this->assertSame(5000 + 8000 + 5000, $products[0]['sales'], 'the edited thermo price counts');
        $this->assertSame(4 * 2263, $products[0]['cost']);
        $this->assertEqualsWithDelta(18000 / 27000, $products[0]['share'], 1e-9);
        $this->assertSame(['Americano', 3, 9000], [$products[1]['product'], $products[1]['units'], $products[1]['sales']]);

        $presentations = collect($report->byPresentation()['rows'])->keyBy('presentation');
        $this->assertSame(4, $presentations['Botella fría']['units']);
        $this->assertSame(3, $presentations['Vaso frío']['units']);
        $this->assertSame(7, $report->byPresentation()['total']['units']);

        $partners = collect($report->byPartner()['rows'])->keyBy('partner');
        $this->assertSame([3, 22000, 9000, 8000, 17000], array_values(array_intersect_key($partners['Enrique'], array_flip(['orders', 'sales', 'cash', 'transfer', 'received']))));
        $this->assertSame([1, 5000, 5000, 0, 5000], array_values(array_intersect_key($partners['Socio'], array_flip(['orders', 'sales', 'cash', 'transfer', 'received']))));
        $this->assertSame(22000, $report->byPartner()['total']['received']);

        $methods = collect($report->byMethod()['rows'])->keyBy('method');
        $this->assertSame([3, 14000], [$methods['Efectivo']['count'], $methods['Efectivo']['amount']]);
        $this->assertSame([1, 8000], [$methods['Transferencia']['count'], $methods['Transferencia']['amount']]);
    }

    public function test_annulled_cobros_and_cobros_outside_the_range_do_not_count(): void
    {
        $americano = $this->variant('Americano', 'vaso');
        $payment = Ledger::payRemaining($this->sell([[$americano, 1]]), 'efectivo');
        Ledger::void($payment, 'Error', $this->admin->id);

        $this->at('2026-12-23 10:00');
        Ledger::payRemaining(Order::sole(), 'transferencia');

        $monday = Reports::forPreset('rango', '2026-12-21', '2026-12-21');
        $this->assertSame(0, $monday->summary()['received']);
        $this->assertSame(3000, $monday->summary()['sales']);
        $this->assertSame(3000, Reports::forPreset('rango', '2026-12-23', '2026-12-23')->summary()['received']);
    }

    public function test_owed_is_what_delivered_orders_still_lack(): void
    {
        $americano = $this->variant('Americano', 'vaso');
        $ana = Customer::create(['name' => 'Ana']);
        $this->sell([[$americano, 2]], $ana);                     // $60 owed
        $this->sell([[$americano, 1]]);                           // counter sale, unpaid: $30
        $this->sell([[$americano, 5]], $ana, delivered: false);   // not delivered: not owed
        Ledger::record(['customer_id' => $ana->id, 'amount' => 20, 'method' => 'efectivo']);

        $this->assertSame(['amount' => 4000 + 3000, 'orders' => 2, 'customers' => 1], Reports::owed());
    }

    public function test_presets_and_ranges(): void
    {
        $this->at('2026-12-21 10:00'); // Monday
        $range = fn (Reports $r) => $r->from->toDateString().' '.$r->until->toDateString();

        $this->assertSame('2026-12-21 2026-12-21', $range(Reports::forPreset('hoy')));
        $this->assertSame('2026-12-20 2026-12-20', $range(Reports::forPreset('ayer')));
        $this->assertSame('2026-12-21 2026-12-21', $range(Reports::forPreset('semana')), 'weeks start on Monday');
        $this->assertSame('2026-12-14 2026-12-20', $range(Reports::forPreset('semana_pasada')));
        $this->assertSame('2026-12-01 2026-12-21', $range(Reports::forPreset('mes')));
        $this->assertSame('2026-11-01 2026-11-30', $range(Reports::forPreset('mes_pasado')));
        $this->assertSame('2026-12-01 2026-12-10', $range(Reports::forPreset('rango', '2026-12-10', '2026-12-01')), 'dates the wrong way round are swapped');
        $this->assertSame('2026-12-05 2026-12-05', $range(Reports::forPreset('rango', '2026-12-05', null)));
        $this->assertSame('2026-12-21 2026-12-21', $range(Reports::forPreset('desconocido')));
        $this->assertCount(Reports::MAX_DAYS, Reports::forPreset('rango', '2020-01-01', '2026-12-21')->byDay()['rows'], 'a very long range is cut');

        $this->assertSame('1 al 21 dic. 2026', Reports::forPreset('mes')->label());
        $this->assertSame('2026-12-01-a-2026-12-21', Reports::forPreset('mes')->slug());
    }

    public function test_by_day_lists_every_day_up_to_today_and_missing_costs_are_flagged(): void
    {
        $americano = $this->variant('Americano', 'vaso');
        $americano->update(['cost' => null]);
        $this->sell([[$americano, 2]]);

        $rows = Reports::forPreset('mes')->byDay()['rows'];
        $this->assertCount(21, $rows);
        $this->assertSame(0, $rows[0]['sales']);
        $this->assertNull($rows[0]['margin_pct']);
        $this->assertSame(2, Reports::forPreset('hoy')->summary()['missing_cost']);
    }

    public function test_csv(): void
    {
        $this->week();
        $this->at('2026-12-22 12:00');
        $csv = Reports::csv(Reports::forPreset('semana')->byDay());

        $this->assertStringStartsWith("\u{FEFF}Fecha,Pedidos,Ventas,Costo,Margen,\"Margen %\"\n", $csv);
        $this->assertStringContainsString("\n2026-12-21,3,190.00,", $csv);
        $this->assertStringContainsString("\nTotal,4,270.00,", $csv);

        // Text that a spreadsheet would run as a formula is made plain
        $table = ['columns' => ['name' => ['label' => 'Producto', 'type' => 'text']], 'rows' => [['name' => '=HYPERLINK("x")']], 'total' => null];
        $this->assertStringContainsString("\"'=HYPERLINK(\"\"x\"\")\"", Reports::csv($table));
    }

    public function test_reportes_page_shows_and_downloads_each_table(): void
    {
        $this->week();
        $this->at('2026-12-22 12:00');

        $this->get('/admin/reportes')->assertOk()
            ->assertSee('Por día')->assertSee('Por producto')->assertSee('Por presentación')->assertSee('Por socio')->assertSee('Por forma de pago')
            ->assertSee('$270')->assertSee('Cold brew latte caramelo')->assertSee('Botella fría')->assertSee('Descargar CSV');

        $page = Livewire::test(Reportes::class)->assertSet('periodo', 'semana');
        foreach (Reports::TABLES as $key => $title) {
            $page->call('downloadCsv', $key)->assertFileDownloaded('arcana-'.str($title)->slug().'-2026-12-21-a-2026-12-22.csv');
        }

        Livewire::test(Reportes::class)
            ->fillForm(['periodo' => 'rango', 'desde' => '2026-12-20', 'hasta' => '2026-12-20'])
            ->assertSet('desde', '2026-12-20')
            ->assertSee('$150')
            ->call('downloadCsv', 'dia')->assertFileDownloaded('arcana-por-dia-2026-12-20.csv');

        $this->get('/admin/reportes?periodo=hoy')->assertOk()->assertSee('22 dic. 2026');
    }

    public function test_tablero_is_the_home_with_its_widgets(): void
    {
        $this->week();
        $this->at('2026-12-22 12:00');

        $this->get('/admin')->assertOk()->assertSee('Tablero')->assertSee('Ver reportes');
        $this->assertSame(Tablero::getUrl(), filament()->getHomeUrl());

        Livewire::test(SalesStatsWidget::class)
            ->assertSee('Ventas de hoy')->assertSee('$80')            // Tuesday
            ->assertSee('Ventas de la semana')->assertSee('$270')
            ->assertSee('Por cobrar')->assertSee('$200');             // Sunday's counter sale $150 + Ana $80 − $30
        Livewire::test(CashTodayWidget::class)
            ->assertSee('Recibido hoy por socio')->assertSee('Enrique')->assertSee('$30')->assertSee('$80');
        Livewire::test(TopProductsWidget::class)
            ->assertSee('Cold brew latte caramelo')->assertSee('Americano');
    }

    public function test_tablero_without_sales(): void
    {
        $this->get('/admin')->assertOk();
        Livewire::test(CashTodayWidget::class)->assertSee('Aún no hay cobros hoy.');
        Livewire::test(TopProductsWidget::class)->assertSee('Aún no hay ventas esta semana.');
        Livewire::test(SalesStatsWidget::class)->assertSee('Nadie debe');
        $this->get('/admin/reportes')->assertOk()->assertSee('Sin datos en estas fechas.');
    }

    public function test_guests_are_sent_to_login(): void
    {
        auth()->logout();
        $this->get('/admin/reportes')->assertRedirect('/admin/login');
        $this->get('/admin')->assertRedirect('/admin/login');
    }
}
