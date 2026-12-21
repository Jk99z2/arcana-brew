<?php

namespace Tests\Browser;

use App\Models\Customer;
use App\Models\MenuItemVariant;
use App\Models\User;
use App\Support\Ledger;
use App\Support\OrderBook;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Support\Facades\DB;
use Laravel\Dusk\Browser;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\DuskTestCase;

/**
 * Tablero (with visitas) and Reportes in a real browser, at phone and desktop widths: the lazy widgets load,
 * the tables fit (they scroll inside their box, the page doesn't), the period picker works.
 * Screenshots are kept in storage/dusk/screenshots (uploaded by CI).
 */
class AdminReportsTest extends DuskTestCase
{
    use DatabaseMigrations;

    public static function viewports(): array
    {
        return [
            'teléfono 375px' => [375, 812],
            'escritorio 1280px' => [1280, 900],
        ];
    }

    private function seedSales(): User
    {
        $admin = User::factory()->create(['name' => 'Enrique']);
        auth()->login($admin);
        $variant = fn (string $name, string $container) => MenuItemVariant::whereRelation('menuItem', 'name', $name)->where('container', $container)->where('temperature', 'frio')->firstOrFail();
        $americano = $variant('Americano', 'vaso');
        $caramelo = $variant('Cold brew latte caramelo', 'pet');

        Ledger::payRemaining(OrderBook::save(['source' => 'panel'], [['variant_id' => $americano->id, 'qty' => 2, 'unit_price' => '30']], null, true), 'efectivo');
        $ana = Customer::create(['name' => 'Ana']);
        OrderBook::save(['customer_id' => $ana->id], [['variant_id' => $caramelo->id, 'qty' => 2, 'unit_price' => '40']], null, true);
        auth()->logout();
        DB::table('visit_days')->insert(['day' => now()->toDateString(), 'visitors' => 5, 'views' => 8, 'salt' => null]);

        return $admin;
    }

    private function assertNoHorizontalOverflow(Browser $browser): void
    {
        [$scroll, $inner] = $browser->script('return [document.documentElement.scrollWidth, window.innerWidth];')[0];
        $this->assertLessThanOrEqual($inner, $scroll, "page is {$scroll}px wide in a {$inner}px viewport");
    }

    #[DataProvider('viewports')]
    public function test_tablero_and_reportes(int $width, int $height): void
    {
        $admin = $this->seedSales();

        $this->browse(function (Browser $browser) use ($admin, $width, $height) {
            $browser->resize($width, $height)
                ->loginAs($admin)
                ->visit('/admin')
                ->waitForText('Ventas de hoy')
                ->waitForText('Recibido hoy por socio')
                ->waitForText('Más vendidos de la semana')
                ->waitForText('Visitas de hoy')
                ->assertSee('8 vistas de la página')
                ->assertSee('$140')            // $60 + $80
                ->assertSee('Por cobrar')
                ->assertSee('Cold brew latte caramelo');
            $this->assertNoHorizontalOverflow($browser);
            $browser->screenshot("tablero-{$width}");

            $browser->visit('/admin/reportes')
                ->waitForText('Por presentación')
                ->assertSee('Vistas de la página')
                ->assertSee('Botella fría')
                ->assertSee('Descargar CSV');
            $this->assertNoHorizontalOverflow($browser);
            $browser->screenshot("reportes-{$width}");

            // «Elegir fechas» shows the two dates, filled with the week so far
            $browser->select('select[id="form.periodo"]', 'rango')
                ->waitForText('Desde')
                ->assertSee('Hasta');
            $this->assertNoHorizontalOverflow($browser);
            $browser->screenshot("reportes-fechas-{$width}");
        });
    }
}
