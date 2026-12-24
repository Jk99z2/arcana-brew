<?php

namespace Tests\Browser;

use App\Filament\Pages\AvisosPedidos;
use App\Models\Customer;
use App\Models\MenuItemVariant;
use App\Models\Order;
use App\Models\User;
use App\Support\OrderBook;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Laravel\Dusk\Browser;
use Tests\DuskTestCase;

/**
 * Pedidos en línea in a real phone-sized browser: a customer switched on in Clientes orders from
 * their own link, follows it live while the staff mark it Listo, cancels one; the install guide;
 * Avisos de pedidos picking up a new order on its own. Screenshots in storage/dusk/screenshots.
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

    private function partner(string $name, string $phone): Customer
    {
        return Customer::create(['name' => $name, 'phone' => $phone, 'online_ordering' => true]);
    }

    private function order(Browser $browser, Customer $customer): void
    {
        $browser->resize(375, 812)->visit(parse_url($customer->orderUrl(), PHP_URL_PATH))->waitFor('.menu-grid');
        $browser->script("document.documentElement.style.scrollBehavior = 'auto'; localStorage.clear();");
        $this->tap($browser, 'article[data-name="Americano"] .variant [data-plus]');
        $this->tap($browser, 'article[data-name="Americano"] .variant [data-plus]');
        $this->tap($browser, 'article[data-name="Cold brew latte natural"] .variant [data-plus]');
        $browser->click('#open-cart')->waitFor('#place-order')
            ->assertSee('Hacer mi pedido')
            ->assertSee('Pides como '.$customer->name)
            ->assertSee('Enviar pedido por WhatsApp')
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
            // The public menu only offers WhatsApp
            $browser->resize(375, 812)->visit('/')->waitFor('.menu-grid');
            $browser->script("document.documentElement.style.scrollBehavior = 'auto'; localStorage.clear();");
            $this->tap($browser, 'article[data-name="Americano"] .variant [data-plus]');
            $browser->click('#open-cart')->waitForText('Enviar pedido por WhatsApp')
                ->assertMissing('#place-order');

            $this->order($browser, $this->partner('Ana López', '3141234567'));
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

            // Back on her link, this phone sees its order in progress
            $browser->visit(parse_url(Customer::sole()->orderUrl(), PHP_URL_PATH))->waitFor('#order-banner')
                ->assertSeeIn('#order-banner', $order->code)
                ->assertSee('Hola, Ana.');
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
            $this->order($browser, $this->partner('Luis', '3149876543'));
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

    public function test_avisos_de_pedidos_shows_a_new_order_without_reloading(): void
    {
        $admin = User::factory()->create(['name' => 'Enrique']);
        $ana = $this->partner('Ana López', '3141234567');

        $this->browse(function (Browser $browser) use ($admin, $ana) {
            $browser->resize(375, 812)->loginAs($admin)
                ->visit(parse_url(AvisosPedidos::getUrl(), PHP_URL_PATH))
                ->waitForText('Sin pedidos en línea por ahora')
                ->assertSee('Todo visto.')
                ->assertSee('Sonido apagado');

            // Ana orders from her phone while the page is open
            $variant = MenuItemVariant::whereRelation('menuItem', 'name', 'Americano')->where('container', 'vaso')->where('available', true)->firstOrFail();
            $order = OrderBook::save(['customer_id' => $ana->id, 'customer_name' => $ana->name, 'source' => 'web'], [['variant_id' => $variant->id, 'qty' => 2, 'unit_price' => $variant->price]]);
            $order->forceFill(['public_token' => str_repeat('a', 40), 'customer_phone' => $ana->phone])->save();

            $browser->waitForText('Ana López', 15)
                ->assertSee('1 pedido nuevo sin ver.')
                ->assertPresent('.arcana-unseen');
            $this->assertStringStartsWith('(1) ', $browser->driver->getTitle());
            $browser->screenshot('admin-avisos-nuevo-375');

            $browser->press('Visto')
                ->waitForText('Todo visto.')
                ->assertMissing('.arcana-unseen');
            $browser->screenshot('admin-avisos-visto-375');
        });

        $this->assertNotNull(Order::sole()->seen_at);
    }
}
