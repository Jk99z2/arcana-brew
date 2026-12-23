<?php

namespace Tests\Browser;

use App\Models\Order;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Laravel\Dusk\Browser;
use Tests\DuskTestCase;

/**
 * Pedidos en línea in a real phone-sized browser: order from the menu, follow it live while the
 * staff mark it Listo, cancel one, and the install guide. Screenshots in storage/dusk/screenshots.
 * (app-dusk has no VAPID keys, so the avisos box stays hidden: push itself needs a real phone.)
 */
class OnlineOrderTest extends DuskTestCase
{
    use DatabaseMigrations;

    private function assertNoHorizontalOverflow(Browser $browser): void
    {
        [$scroll, $inner] = $browser->script('return [document.documentElement.scrollWidth, window.innerWidth];')[0];
        $this->assertLessThanOrEqual($inner, $scroll, "page is {$scroll}px wide in a {$inner}px viewport");
    }

    /** Scrolled to the middle first: the page scrolls smoothly and the cart bar is fixed */
    private function tap(Browser $browser, string $selector): void
    {
        $browser->script(sprintf("document.querySelector('%s').scrollIntoView({block: 'center', behavior: 'instant'});", addslashes($selector)));
        $browser->click($selector);
    }

    private function order(Browser $browser, string $name, string $phone): void
    {
        $browser->resize(375, 812)->visit('/')->waitFor('.menu-grid');
        $browser->script("document.documentElement.style.scrollBehavior = 'auto'; localStorage.clear();");
        $this->tap($browser, 'article[data-name="Americano"] .variant [data-plus]');
        $this->tap($browser, 'article[data-name="Americano"] .variant [data-plus]');
        $this->tap($browser, 'article[data-name="Cold brew latte natural"] .variant [data-plus]');
        $browser->click('#open-cart')->waitFor('#place-order')
            ->assertSee('Hacer mi pedido')
            ->assertSee('Enviar pedido por WhatsApp')
            ->type('#customer-name', $name)
            ->type('#customer-phone', $phone)
            ->type('#customer-notes', 'Sin azúcar');
        $this->assertNoHorizontalOverflow($browser);
        $browser->screenshot('pedido-carrito-375');
        $this->tap($browser, '#place-order');
        $browser->waitUntil("location.pathname.startsWith('/pedido/')", 10)
            ->waitForText('Recibido');
    }

    public function test_customer_orders_and_sees_it_turn_ready_without_reloading(): void
    {
        $this->browse(function (Browser $browser) {
            // A wrong phone is caught before sending
            $browser->resize(375, 812)->visit('/')->waitFor('.menu-grid');
            $browser->script("document.documentElement.style.scrollBehavior = 'auto'; localStorage.clear();");
            $this->tap($browser, 'article[data-name="Americano"] .variant [data-plus]');
            $browser->click('#open-cart')->waitFor('#place-order')
                ->type('#customer-name', 'Ana')
                ->type('#customer-phone', '314');
            $this->tap($browser, '#place-order');
            $browser->waitForText('Escribe tu celular a 10 dígitos.');
            $this->assertSame(0, Order::count());

            $this->order($browser, 'Ana López', '314 123 4567');
            $order = Order::with('items')->sole();
            $this->assertSame('web', $order->source);
            $this->assertSame('105.00', $order->total);

            $browser->assertSee($order->code)
                ->assertSee('2 × Americano · Vaso frío')
                ->assertSee('$105')
                ->assertSee('Esta página se actualiza sola.')
                ->assertVisible('[data-cancel]')
                ->assertMissing('[data-push]');
            $this->assertNoHorizontalOverflow($browser);
            $browser->screenshot('pedido-recibido-375');

            // The staff mark it Listo in the admin: the page changes on its own
            $order->markReady();
            $browser->waitForText('Listo para recoger', 15)
                ->assertSee('¡Ya está listo!')
                ->assertMissing('[data-cancel]');
            $browser->screenshot('pedido-listo-375');

            // Back on the menu, this phone sees its order in progress, and the cart remembers the name
            $browser->visit('/')->waitFor('#order-banner')
                ->assertSeeIn('#order-banner', $order->code);
            $this->tap($browser, 'article[data-name="Americano"] .variant [data-plus]');
            $browser->click('#open-cart')->waitFor('#place-order')
                ->assertInputValue('#customer-name', 'Ana López')
                ->assertInputValue('#customer-phone', '3141234567');
            $browser->screenshot('menu-pedido-en-curso-375');
        });

        $admin = User::factory()->create(['name' => 'Enrique']);
        $code = Order::sole()->code;
        $this->browse(function (Browser $browser) use ($admin, $code) {
            $browser->resize(375, 812)->loginAs($admin)
                ->visit('/admin/pedidos')
                ->waitForText($code)
                ->assertSee('En línea · 314 123 4567');
            $browser->screenshot('admin-pedidos-en-linea-375');
        });
    }

    public function test_customer_cancels_while_it_is_new(): void
    {
        $this->browse(function (Browser $browser) {
            $this->order($browser, 'Luis', '3149876543');
            $this->tap($browser, '[data-cancel]');
            $browser->acceptDialog()
                ->waitForText('Este pedido se canceló.')
                ->assertSee('Cancelado')
                ->assertMissing('[data-cancel]');
            $browser->screenshot('pedido-cancelado-375');
        });

        $this->assertSame('cancelado', Order::sole()->status);
    }

    public function test_install_guide_fits_a_phone(): void
    {
        $this->browse(function (Browser $browser) {
            $browser->resize(375, 812)->visit('/instalar')
                ->assertSee('Instala la app')
                ->assertVisible('[data-panel="android"]')
                ->click('[data-tab="iphone"]')
                ->assertVisible('[data-panel="iphone"]')
                ->assertSee('Agregar a inicio');
            $this->assertNoHorizontalOverflow($browser);
            $browser->screenshot('instalar-375');
        });
    }
}
