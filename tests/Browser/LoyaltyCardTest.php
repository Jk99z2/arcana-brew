<?php

namespace Tests\Browser;

use App\Models\Customer;
use App\Models\MenuItemVariant;
use App\Models\User;
use App\Support\OrderBook;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Laravel\Dusk\Browser;
use Tests\DuskTestCase;

/**
 * Tarjeta de lealtad in a real phone-sized browser: a customer signs up at /tarjeta and sees
 * «Mi tarjeta», then the staff open the customer in Lealtad. Screenshots in storage/dusk/screenshots.
 */
class LoyaltyCardTest extends DuskTestCase
{
    use DatabaseMigrations;

    private function assertNoHorizontalOverflow(Browser $browser): void
    {
        [$scroll, $inner] = $browser->script('return [document.documentElement.scrollWidth, window.innerWidth];')[0];
        $this->assertLessThanOrEqual($inner, $scroll, "page is {$scroll}px wide in a {$inner}px viewport");
    }

    public function test_customer_signs_up_and_staff_see_the_card(): void
    {
        $this->browse(function (Browser $browser) {
            $browser->resize(375, 812)
                ->visit('/tarjeta')
                ->assertSee('Ya tengo tarjeta');
            $this->assertNoHorizontalOverflow($browser);
            $browser->screenshot('tarjeta-registro-375');

            // The site scrolls smoothly (html { scroll-behavior: smooth }): WebDriver would click
            // before the scroll ends, at the old position. Instant scrolling for the test.
            $browser->script("document.documentElement.style.scrollBehavior = 'auto'");
            $browser->type('name', 'Ana López')
                ->type('phone', '314 123 4567')
                ->select('birth_day', '14')
                ->select('birth_month', '2')
                ->type('pin', '482913')
                ->type('pin_confirmation', '482913')
                ->script("document.querySelector('input[name=privacy]').scrollIntoView({block: 'center', behavior: 'instant'})");
            $browser->check('privacy')
                ->script("document.querySelector('form[data-panel=registro] button[type=submit]').scrollIntoView({block: 'center', behavior: 'instant'})");
            $browser->click('form[data-panel="registro"] button[type="submit"]')
                ->waitForText('Mi tarjeta')
                ->assertSee('0 de 10 sellos')
                ->assertPresent('.card-qr__img svg')
                ->assertSee('Descargar mi código');
            $this->assertNoHorizontalOverflow($browser);
            $browser->screenshot('tarjeta-mi-tarjeta-375');

            // «Ya tengo tarjeta» tab
            $browser->script("document.documentElement.style.scrollBehavior = 'auto'; document.querySelector('.card-foot').scrollIntoView({block: 'center', behavior: 'instant'})");
            $browser->press('Salir')
                ->waitForText('Ya tengo tarjeta')
                ->assertVisible('form[data-panel="entrar"]')
                ->assertMissing('form[data-panel="registro"]');
        });

        $ana = Customer::sole();
        $admin = User::factory()->create(['name' => 'Enrique']);
        auth()->login($admin);
        $americano = MenuItemVariant::whereRelation('menuItem', 'name', 'Americano')->where('container', 'vaso')->firstOrFail();
        for ($i = 0; $i < 11; $i++) {
            OrderBook::save(['customer_id' => $ana->id], [['variant_id' => $americano->id, 'qty' => 1, 'unit_price' => '30']], null, true);
        }
        auth()->logout();

        $this->browse(function (Browser $browser) use ($admin, $ana) {
            $browser->resize(375, 812)
                ->loginAs($admin)
                ->visit('/admin/lealtad?cliente='.$ana->id)
                ->waitForText('Cupones disponibles')
                ->assertSee('1 de 10 sellos')
                ->assertSee('Café gratis')
                ->assertSee('Escanear QR');
            $this->assertNoHorizontalOverflow($browser);
            $browser->screenshot('lealtad-375');
        });
    }
}
