<?php

namespace Tests\Feature;

use App\Filament\Resources\Customers\Pages\EditCustomer;
use App\Models\Customer;
use App\Models\LoyaltyLog;
use App\Models\Reward;
use App\Models\User;
use chillerlan\QRCode\QRCode;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Livewire\Livewire;
use Tests\TestCase;

/** /tarjeta: sign-up, login, «Mi tarjeta» and the QR, for customers */
class CardPagesTest extends TestCase
{
    use RefreshDatabase;

    private function signUp(array $data = []): \Illuminate\Testing\TestResponse
    {
        return $this->post('/tarjeta/registro', $data + [
            'form' => 'registro',
            'name' => 'Ana López',
            'phone' => '314 123 4567',
            'birth_day' => '14',
            'birth_month' => '2',
            'pin' => '482913',
            'pin_confirmation' => '482913',
            'privacy' => '1',
        ]);
    }

    public function test_the_counter_qr_page_offers_sign_up_and_login_and_is_not_indexed(): void
    {
        $this->get('/tarjeta')->assertOk()
            ->assertHeader('X-Robots-Tag', 'noindex, nofollow')
            ->assertSee('Crear mi tarjeta')
            ->assertSee('Ya tengo tarjeta')
            ->assertSee('action="'.route('card.register').'"', false)
            ->assertSee('action="'.route('card.login').'"', false)
            ->assertSee('href="'.route('privacy').'"', false);

        // Built from APP_URL, like every other link (the site will move to its own domain)
        $this->assertSame(url('/tarjeta'), route('card'));
    }

    public function test_sign_up_creates_the_card_and_shows_it(): void
    {
        $this->signUp()->assertRedirect('/tarjeta')->assertSessionHasNoErrors();

        $ana = Customer::sole();
        $this->assertSame('3141234567', $ana->phone);
        $this->assertSame([14, 2], [$ana->birth_day, $ana->birth_month]);
        $this->assertTrue($ana->hasCard());
        $this->assertNotSame('482913', $ana->pin, 'NIP stored hashed');
        $this->assertSame(64, strlen($ana->qr_token));
        $this->assertTrue(Auth::guard('customer')->check());
        $this->assertFalse(Auth::guard('web')->check(), 'a customer is never staff');

        $this->get('/tarjeta')->assertOk()
            ->assertSee('Mi tarjeta')
            ->assertSee('Hola, Ana López.')
            ->assertSee('0 de 10 sellos')
            ->assertSee('Te faltan 10 sellos para tu café gratis.')
            ->assertSee('Todavía no tienes cupones.')
            ->assertSee('<svg', false)
            ->assertSee('14 de febrero')
            ->assertDontSee($ana->qr_token)
            ->assertSee('Google Wallet')
            ->assertSee('Apple Wallet');
    }

    public function test_remember_cookie_stays_under_tarjeta_and_the_menu_page_sets_no_cookie(): void
    {
        $response = $this->signUp();
        $cookies = collect($response->headers->getCookies());
        $remember = $cookies->first(fn ($c) => str_starts_with($c->getName(), 'remember_customer'));
        $this->assertNotNull($remember);
        $this->assertSame('/tarjeta', $remember->getPath());

        $this->assertSame([], $this->get('/')->headers->getCookies());
    }

    public function test_sign_up_checks_the_data(): void
    {
        $this->signUp(['phone' => '12345'])->assertSessionHasErrors(['phone' => 'Escribe tu celular a 10 dígitos.'], null, 'registro');
        $this->signUp(['birth_day' => '31', 'birth_month' => '2'])->assertSessionHasErrors(['birth_day'], null, 'registro');
        $this->signUp(['pin' => '111111', 'pin_confirmation' => '111111'])->assertSessionHasErrors(['pin' => 'Ese NIP es muy fácil de adivinar. Elige otro.'], null, 'registro');
        $this->signUp(['pin_confirmation' => '000000'])->assertSessionHasErrors(['pin'], null, 'registro');
        $this->signUp(['privacy' => null])->assertSessionHasErrors(['privacy'], null, 'registro');
        $this->assertSame(0, Customer::count());

        $this->signUp();
        Auth::guard('customer')->logout();
        $this->signUp(['name' => 'Otra persona'])->assertSessionHasErrors(['phone' => 'Ese celular ya tiene tarjeta. Entra con tu NIP.'], null, 'registro');
        $this->assertSame(1, Customer::count());
    }

    public function test_a_phone_already_in_clientes_gets_its_card_on_that_customer(): void
    {
        $ana = Customer::create(['name' => 'Ana (Contabilidad)', 'phone' => '3141234567', 'birth_day' => 3, 'birth_month' => 5]);

        $this->signUp(['birth_day' => '20', 'birth_month' => '9'])->assertRedirect('/tarjeta');

        $ana->refresh();
        $this->assertSame(1, Customer::count());
        $this->assertTrue($ana->hasCard());
        $this->assertSame('Ana (Contabilidad)', $ana->name);
        $this->assertSame([3, 5], [$ana->birth_day, $ana->birth_month], 'the birthday the staff set stays');
        $this->assertSame('card_linked', LoyaltyLog::sole()->action);
    }

    public function test_login_with_phone_and_nip_and_logout(): void
    {
        $this->signUp();
        $this->post('/tarjeta/salir')->assertRedirect('/tarjeta?entrar=1');
        $this->assertFalse(Auth::guard('customer')->check());

        $this->post('/tarjeta/entrar', ['form' => 'entrar', 'phone' => '3141234567', 'pin' => '000000'])
            ->assertSessionHasErrors(['pin' => 'Celular o NIP incorrectos.'], null, 'entrar');
        $this->assertFalse(Auth::guard('customer')->check());

        $this->post('/tarjeta/entrar', ['form' => 'entrar', 'phone' => '+52 314 123 4567', 'pin' => '482913'])->assertRedirect('/tarjeta');
        $this->assertTrue(Auth::guard('customer')->check());
    }

    public function test_login_is_rate_limited(): void
    {
        $this->signUp();
        Auth::guard('customer')->logout();

        for ($i = 0; $i < 5; $i++) {
            $this->post('/tarjeta/entrar', ['phone' => '3141234567', 'pin' => '000000'])->assertRedirect();
        }
        $this->post('/tarjeta/entrar', ['phone' => '3141234567', 'pin' => '482913'])
            ->assertStatus(429)
            ->assertSee('Demasiados intentos');
        $this->assertFalse(Auth::guard('customer')->check());
    }

    public function test_sign_up_is_rate_limited(): void
    {
        for ($i = 0; $i < 30; $i++) {
            $this->signUp(['phone' => '12']);
        }
        $this->signUp()->assertStatus(429);
        $this->assertSame(0, Customer::count());
    }

    public function test_qr_download_holds_only_the_random_token(): void
    {
        $this->get('/tarjeta/qr.png')->assertRedirect('/tarjeta');

        $this->signUp();
        $ana = Customer::sole();
        $response = $this->get('/tarjeta/qr.png')->assertOk()
            ->assertHeader('Content-Type', 'image/png')
            ->assertHeader('Content-Disposition', 'attachment; filename="tarjeta-arcana.png"');

        $data = (string) (new QRCode)->readFromBlob($response->getContent());
        $this->assertSame($ana->qr_token, $data);
        $this->assertStringNotContainsString('3141234567', $data);
    }

    public function test_card_shows_available_coupons_with_their_expiry(): void
    {
        $this->signUp();
        $ana = Customer::sole();
        Reward::create(['customer_id' => $ana->id, 'type' => 'birthday', 'period' => 2027, 'expires_at' => now()->addDays(6)->endOfDay()]);
        Reward::create(['customer_id' => $ana->id, 'type' => 'free_coffee', 'period' => 1, 'expires_at' => now()->subDay()]);

        $this->get('/tarjeta')->assertOk()
            ->assertSee('Café de cumpleaños')
            ->assertSee('Vence el '.now()->addDays(6)->locale('es')->isoFormat('D [de] MMMM'))
            ->assertDontSee('Café gratis</strong>', false);
    }

    public function test_staff_can_erase_a_forgotten_nip_and_the_customer_signs_up_again(): void
    {
        $this->signUp();
        $ana = Customer::sole();
        $token = $ana->qr_token;

        $admin = User::factory()->create();
        $this->actingAs($admin, 'web');
        Livewire::test(EditCustomer::class, ['record' => $ana->id])->callAction('resetPin');

        $ana->refresh();
        $this->assertNull($ana->pin);
        $this->assertSame('pin_reset', LoyaltyLog::sole()->action);
        Auth::forgetGuards(); // next request: the guard reads the customer again
        $this->get('/tarjeta')->assertSee('Crear mi tarjeta');

        $this->signUp(['pin' => '730215', 'pin_confirmation' => '730215'])->assertRedirect('/tarjeta');
        $this->assertSame($token, $ana->fresh()->qr_token, 'the QR never changes');
    }
}
