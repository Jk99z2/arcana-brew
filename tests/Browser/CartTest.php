<?php

namespace Tests\Browser;

use App\Models\MenuItem;
use App\Models\MenuItemVariant;
use App\Support\WhatsAppOrder;
use Facebook\WebDriver\WebDriverKeys;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Laravel\Dusk\Browser;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\DuskTestCase;

/**
 * Public cart flow in a real browser, at phone and desktop widths.
 * Menu = the seeded defaults: one presentación on per product (Americano vaso $30,
 * Cold brew latte natural botella $45, Latte caramelo vaso $45, ...).
 */
class CartTest extends DuskTestCase
{
    use DatabaseMigrations;

    public static function viewports(): array
    {
        return [
            'teléfono 375px' => [375, 812],
            'escritorio 1280px' => [1280, 900],
        ];
    }

    #[DataProvider('viewports')]
    public function test_plus_and_minus_update_the_cart_bar(int $width, int $height): void
    {
        $this->browse(function (Browser $browser) use ($width, $height) {
            $this->openHome($browser, $width, $height);

            $browser->assertMissing('#cart-bar');
            $this->assertCardQty($browser, 'Americano', 0, minusEnabled: false);

            $this->press($browser, 'Americano', 'plus');
            $browser->assertVisible('#cart-bar');
            $this->assertBar($browser, '1', 'artículo', '$30');
            $this->assertCardQty($browser, 'Americano', 1, minusEnabled: true);

            $this->press($browser, 'Americano', 'plus');
            $this->assertBar($browser, '2', 'artículos', '$60');

            $this->press($browser, 'Cold brew latte natural', 'plus');
            $this->assertBar($browser, '3', 'artículos', '$105');

            $this->press($browser, 'Americano', 'minus');
            $this->assertBar($browser, '2', 'artículos', '$75');

            $this->press($browser, 'Americano', 'minus');
            $this->assertBar($browser, '1', 'artículo', '$45');
            $this->assertCardQty($browser, 'Americano', 0, minusEnabled: false);

            $this->press($browser, 'Cold brew latte natural', 'minus');
            $browser->assertMissing('#cart-bar');

            $this->assertNoHorizontalOverflow($browser);
        });
    }

    #[DataProvider('viewports')]
    public function test_drawer_opens_with_the_button_and_closes_with_escape_and_the_close_button(int $width, int $height): void
    {
        $this->browse(function (Browser $browser) use ($width, $height) {
            $this->openHome($browser, $width, $height);
            $this->press($browser, 'Americano', 'plus');

            $browser->assertSeeIn('#open-cart', 'Ver pedido')->click('#open-cart')
                ->assertVisible('#cart-drawer')
                ->assertScript("document.getElementById('cart-title').textContent", 'Tu pedido')
                ->assertScript('document.body.style.overflow', 'hidden');
            $this->assertNoHorizontalOverflow($browser);

            // A real key press on whatever has focus; the page listens on document
            $browser->driver->getKeyboard()->sendKeys(WebDriverKeys::ESCAPE);
            $browser->assertMissing('#cart-drawer')
                ->assertScript('document.body.style.overflow', '');

            $browser->click('#open-cart')->assertVisible('#cart-drawer')
                ->click('#cart-drawer .drawer__head [data-close]')
                ->assertMissing('#cart-drawer')
                ->assertScript('document.body.style.overflow', '');

            // Closing doesn't empty the cart
            $this->assertBar($browser, '1', 'artículo', '$30');
        });
    }

    #[DataProvider('viewports')]
    public function test_drawer_lists_subtotals_and_total_and_can_change_quantities(int $width, int $height): void
    {
        $this->browse(function (Browser $browser) use ($width, $height) {
            $this->openHome($browser, $width, $height);
            $this->press($browser, 'Americano', 'plus');
            $this->press($browser, 'Americano', 'plus');
            $this->press($browser, 'Latte caramelo', 'plus');

            $browser->click('#open-cart')->assertVisible('#cart-drawer');

            $this->assertSame([
                ['Americano · Vaso frío', '2 × $30 = $60'],
                ['Latte caramelo · Vaso frío', '1 × $45 = $45'],
            ], $this->drawerLines($browser));
            $browser->assertScript("document.querySelector('.drawer__total [data-cart-total]').textContent", '$105')
                ->assertScript("document.querySelector('.drawer__total span').textContent", 'Total');

            // + and − inside the drawer
            $browser->click('#cart-list li:nth-child(2) .stepper button[aria-label="Agregar uno"]');
            $this->assertSame([
                ['Americano · Vaso frío', '2 × $30 = $60'],
                ['Latte caramelo · Vaso frío', '2 × $45 = $90'],
            ], $this->drawerLines($browser));
            $browser->assertScript("document.querySelector('.drawer__total [data-cart-total]').textContent", '$150');

            $browser->click('#cart-list li:nth-child(1) .stepper button[aria-label="Quitar uno"]');
            $this->assertSame([
                ['Americano · Vaso frío', '1 × $30 = $30'],
                ['Latte caramelo · Vaso frío', '2 × $45 = $90'],
            ], $this->drawerLines($browser));
            $this->assertBar($browser, '3', 'artículos', '$120');
            $this->assertNoHorizontalOverflow($browser);
        });
    }

    #[DataProvider('viewports')]
    public function test_send_opens_whatsapp_with_the_full_order(int $width, int $height): void
    {
        $this->browse(function (Browser $browser) use ($width, $height) {
            $this->openHome($browser, $width, $height);
            $this->press($browser, 'Americano', 'plus');
            $this->press($browser, 'Americano', 'plus');
            foreach (range(1, 5) as $i) {
                $this->press($browser, 'Cold brew latte natural', 'plus');
            }

            $browser->click('#open-cart')
                ->assertSeeIn('#send-order', 'Enviar pedido por WhatsApp')
                ->assertSeeIn('.drawer__hint', 'Se abrirá WhatsApp con tu pedido listo para enviar.')
                ->type('#customer-name', 'Ana López')
                ->type('#customer-notes', 'Sin azúcar & para llevar #2')
                ->click('#send-order');

            $opened = $browser->script('return window.__opened;')[0];
            $this->assertCount(1, $opened);
            $this->assertSame('_blank', $opened[0]['target']);
            $this->assertSame('noopener', $opened[0]['features']);

            $message = $this->sentMessage($opened[0]['url']);
            $code = $this->codeOf($message);
            $this->assertSame(
                "Hola Arcana Brew ☕, quisiera hacer un pedido:\n\n"
                ."• 2 x Americano · Vaso frío (\$60)\n"
                ."• 5 x Cold brew latte natural · Botella fría (\$225)\n\n"
                ."*Total: \$285*\n"
                ."Código de pedido: {$code}\n\n"
                ."Nombre: Ana López\n"
                .'Notas: Sin azúcar & para llevar #2',
                $message,
            );
        });
    }

    #[DataProvider('viewports')]
    public function test_the_order_code_repeats_on_a_second_send_and_the_admin_reads_the_message_back(int $width, int $height): void
    {
        $this->browse(function (Browser $browser) use ($width, $height) {
            $this->openHome($browser, $width, $height);
            $this->press($browser, 'Americano', 'plus');
            $this->press($browser, 'Cold brew latte natural', 'plus');
            $this->press($browser, 'Cold brew latte natural', 'plus');

            $browser->click('#open-cart')
                ->type('#customer-name', 'Luis')
                ->type('#customer-notes', "Sin hielo\nA las 11")
                ->click('#send-order')
                ->click('#send-order');

            $opened = $browser->script('return window.__opened;')[0];
            $this->assertCount(2, $opened);
            $first = $this->sentMessage($opened[0]['url']);
            $this->assertSame($first, $this->sentMessage($opened[1]['url']), 'same cart, same message and code');

            // Prefix, today's month and day in the café's time zone, three characters
            $code = $this->codeOf($first);
            $this->assertSame('A-'.now('America/Mexico_City')->format('md'), substr($code, 0, 6));

            // What «Pegar de WhatsApp» makes of it
            $draft = WhatsAppOrder::draft($first);
            $this->assertSame([], $draft['warnings']);
            $this->assertSame([$code, 'Luis', "Sin hielo\nA las 11"], [$draft['code'], $draft['customer_name'], $draft['notes']]);
            $this->assertSame(
                [['Americano', 'Vaso frío', 1, '30.00'], ['Cold brew latte natural', 'Botella fría', 2, '45.00']],
                array_map(fn ($l) => [$l['name'], $l['presentation'], $l['qty'], $l['unit_price']], $draft['lines']),
            );

            // A page opened again starts a new order code
            $this->openHome($browser, $width, $height);
            $this->press($browser, 'Americano', 'plus');
            $browser->click('#open-cart')->click('#send-order');
            $again = $browser->script('return window.__opened;')[0];
            $this->assertNotSame($code, $this->codeOf($this->sentMessage($again[0]['url'])));
        });
    }

    #[DataProvider('viewports')]
    public function test_each_presentation_of_a_product_is_its_own_cart_line(int $width, int $height): void
    {
        MenuItemVariant::where('container', 'vaso_papel')->whereHas('menuItem', fn ($q) => $q->where('name', 'Americano'))->update(['available' => true]);

        $this->browse(function (Browser $browser) use ($width, $height) {
            $this->openHome($browser, $width, $height);
            $this->press($browser, 'Americano', 'plus', 'Vaso frío');
            $this->press($browser, 'Americano', 'plus', 'Vaso de papel caliente');
            $this->press($browser, 'Americano', 'plus', 'Vaso de papel caliente');

            $this->assertBar($browser, '3', 'artículos', '$80');
            $browser->click('#open-cart');
            $this->assertSame([
                ['Americano · Vaso frío', '1 × $30 = $30'],
                ['Americano · Vaso de papel caliente', '2 × $25 = $50'],
            ], $this->drawerLines($browser));
            $this->assertNoHorizontalOverflow($browser);
        });
    }

    #[DataProvider('viewports')]
    public function test_send_button_is_disabled_when_the_cart_is_empty(int $width, int $height): void
    {
        $this->browse(function (Browser $browser) use ($width, $height) {
            $this->openHome($browser, $width, $height);
            $browser->assertScript("document.getElementById('send-order').disabled", true);

            $this->press($browser, 'Latte natural', 'plus');
            $browser->click('#open-cart')
                ->assertScript("document.getElementById('send-order').disabled", false);

            // Empty it from inside the drawer
            $browser->click('#cart-list li:nth-child(1) .stepper button[aria-label="Quitar uno"]')
                ->assertScript("document.getElementById('send-order').disabled", true)
                ->assertScript("document.querySelector('#cart-list .empty').textContent", 'Tu pedido está vacío.')
                ->assertScript("document.querySelector('.drawer__total [data-cart-total]').textContent", '$0')
                ->assertMissing('#cart-bar');

            $browser->click('#send-order');
            $this->assertSame([], $browser->script('return window.__opened;')[0], 'nothing is sent');
            $this->assertNoHorizontalOverflow($browser);
        });
    }

    #[DataProvider('viewports')]
    public function test_sold_out_products_cannot_be_added(int $width, int $height): void
    {
        MenuItem::where('name', 'Latte natural')->update(['available' => false]);

        $this->browse(function (Browser $browser) use ($width, $height) {
            $this->openHome($browser, $width, $height);
            $card = 'article[data-name="Latte natural"]';

            $browser->assertPresent("{$card}.is-soldout")
                ->assertSeeIn("{$card} .soldout", 'AGOTADO')   // CSS uppercases "Agotado"
                ->assertScript("document.querySelector('{$card} .soldout').textContent", 'Agotado')
                ->assertNotPresent("{$card} [data-plus]")
                ->assertNotPresent("{$card} [data-minus]");

            $browser->script("document.querySelector('{$card}').scrollIntoView({block: 'center', behavior: 'instant'});");
            $browser->click($card)->assertMissing('#cart-bar');

            // The rest of the menu still works
            $this->press($browser, 'Americano pintado', 'plus');
            $this->assertBar($browser, '1', 'artículo', '$30');
            $this->assertNoHorizontalOverflow($browser);
        });
    }

    // --- helpers ---------------------------------------------------------------------------

    /** Fresh page at the given viewport, with window.open captured instead of opening tabs. */
    private function openHome(Browser $browser, int $width, int $height): void
    {
        $browser->resize($width, $height)->visit('/')->waitFor('.menu-grid');

        $this->assertSame($width, $browser->script('return window.innerWidth;')[0], 'viewport width');

        $browser->script(
            'window.__opened = [];'
            .'window.open = (url, target, features) => { window.__opened.push({ url, target, features }); return null; };'
        );
        $this->assertNoHorizontalOverflow($browser);
    }

    /**
     * Click + or − on a presentación of a menu card (the first one, unless named), scrolled to the
     * middle so the fixed cart bar can't cover it. behavior: 'instant' because the page sets
     * scroll-behavior: smooth.
     */
    private function press(Browser $browser, string $product, string $button, ?string $presentation = null): void
    {
        $selector = $presentation
            ? sprintf('li.variant[data-name="%s · %s"] [data-%s]', $product, $presentation, $button)
            : sprintf('article[data-name="%s"] .variant [data-%s]', $product, $button);
        $browser->script(sprintf("document.querySelector('%s').scrollIntoView({block: 'center', behavior: 'instant'});", addslashes($selector)));
        $browser->click($selector);
    }

    /** The text of a wa.me link, after checking the number */
    private function sentMessage(string $url): string
    {
        $prefix = 'https://wa.me/523141234567?text=';
        $this->assertStringStartsWith($prefix, $url);

        return rawurldecode(substr($url, strlen($prefix)));
    }

    /** "A-1221-7KM" from the message's «Código de pedido» line */
    private function codeOf(string $message): string
    {
        $this->assertMatchesRegularExpression('/^Código de pedido: A-\d{4}-[2-9A-HJKMNP-Z]{3}$/mu', $message);
        preg_match('/^Código de pedido: (\S+)$/mu', $message, $m);

        return $m[1];
    }

    private function assertBar(Browser $browser, string $count, string $label, string $total): void
    {
        $browser->assertScript("document.getElementById('cart-count').textContent", $count)
            ->assertScript("document.getElementById('cart-count-label').textContent", $label)
            ->assertScript("document.querySelector('#cart-bar [data-cart-total]').textContent", $total);
    }

    private function assertCardQty(Browser $browser, string $product, int $qty, bool $minusEnabled): void
    {
        $card = sprintf('article[data-name="%s"]', $product);
        $browser->assertScript("document.querySelector('{$card} [data-qty]').textContent", (string) $qty)
            ->assertScript("document.querySelector('{$card} [data-minus]').disabled", ! $minusEnabled);
    }

    /** @return list<array{0: string, 1: string}> [name, "qty × price = subtotal"] per drawer line */
    private function drawerLines(Browser $browser): array
    {
        return $browser->script(
            "return [...document.querySelectorAll('#cart-list li')].map(li => [li.querySelector('.name').textContent, li.querySelector('.sub').textContent]);"
        )[0];
    }

    private function assertNoHorizontalOverflow(Browser $browser): void
    {
        [$scroll, $inner] = $browser->script('return [document.documentElement.scrollWidth, window.innerWidth];')[0];
        $this->assertLessThanOrEqual($inner, $scroll, "page is {$scroll}px wide in a {$inner}px viewport");
    }
}
