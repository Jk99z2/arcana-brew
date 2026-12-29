<?php

namespace Tests\Feature;

use App\Filament\Resources\Promotions\Pages\CreatePromotion;
use App\Filament\Resources\Promotions\Pages\ListPromotions;
use App\Models\Customer;
use App\Models\MenuItemVariant;
use App\Models\Order;
use App\Models\Promotion;
use App\Models\PushSubscription;
use App\Models\User;
use App\Support\CafeSettings;
use App\Support\OrderAlerts;
use App\Support\OrderBook;
use App\Support\PromoAlerts;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;
use LogicException;
use Tests\TestCase;

/**
 * «Mi tarjeta» as the customer's account (1.21.0): compras, sellos que faltan, ordering for
 * socios, the promotions marked for them, promo avisos, and «Avisar a clientes» in Promociones.
 */
class CustomerAccountTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->admin = User::factory()->create(['name' => 'Enrique']);
        $this->withoutDefer();
        Http::preventStrayRequests();
        // A Monday morning (America/Mexico_City)
        $this->travelTo(Carbon::parse('2026-12-21 09:30', 'America/Mexico_City'));
    }

    private function customer(string $name, string $phone, bool $partner = false, bool $card = true): Customer
    {
        $customer = Customer::create(['name' => $name, 'phone' => $phone, 'online_ordering' => $partner]);
        if ($card) {
            $customer->forceFill(['pin' => '482913', 'registered_at' => now()])->save();
        }

        return $customer->fresh();
    }

    private function order(Customer $customer, bool $delivered = false): Order
    {
        $this->actingAs($this->admin);
        $variant = MenuItemVariant::whereRelation('menuItem', 'name', 'Latte vainilla')->where('container', 'vaso')->firstOrFail();

        return OrderBook::save(['source' => 'panel', 'customer_id' => $customer->id, 'customer_name' => $customer->name], [
            ['variant_id' => $variant->id, 'qty' => 1, 'unit_price' => $variant->price],
        ], null, $delivered);
    }

    private function promo(array $attributes): Promotion
    {
        return Promotion::create($attributes + ['type' => 'percent', 'value' => 10, 'all_items' => true]);
    }

    private function subscribe(Customer $customer, string $name): PushSubscription
    {
        $subscription = PushSubscription::fromBrowser(['endpoint' => 'https://fcm.googleapis.com/fcm/send/'.$name] + WebPushTest::phone()['subscription']);
        $customer->pushSubscriptions()->attach($subscription->id, ['created_at' => now()]);

        return $subscription;
    }

    // --- Mi tarjeta ----------------------------------------------------------------------------

    public function test_mi_tarjeta_shows_their_own_purchases_stamps_left_and_what_they_owe(): void
    {
        $ana = $this->customer('Ana López', '3141234567');
        $beto = $this->customer('Beto Ruiz', '3147654321');
        $delivered = $this->order($ana, delivered: true);
        $open = $this->order($ana);
        $other = $this->order($beto, delivered: true);

        $this->actingAs($ana->fresh(), 'customer'); // with the balance the delivery left
        $this->get('/tarjeta')->assertOk()
            ->assertSee('Mis compras')
            ->assertSee($delivered->code)
            ->assertSee($open->code)
            ->assertDontSee($other->code)
            ->assertSee('Entregado · Pendiente · +1 sello')
            ->assertSee('Te faltan 9 sellos para tu café gratis.')
            ->assertSee('compras para tu café gratis')
            ->assertSee('Tienes $40 por pagar.')
            ->assertSee('Por ahora no hay promociones para ti.')
            // Not a socio: no ordering, no badge
            ->assertDontSee('Hacer un pedido')
            ->assertDontSee('class="card-badge"', false);
    }

    public function test_purchases_come_ten_at_a_time(): void
    {
        $ana = $this->customer('Ana López', '3141234567');
        $first = $this->order($ana);
        foreach (range(1, 10) as $i) {
            $this->travel(1)->minutes();
            $this->order($ana);
        }

        $this->actingAs($ana, 'customer');
        $this->get('/tarjeta')->assertOk()->assertDontSee($first->code)->assertSee('Anteriores');
        $this->get('/tarjeta?page=2')->assertOk()->assertSee($first->code)->assertSee('Más recientes');
    }

    public function test_a_socio_orders_from_mi_tarjeta_and_sees_the_socio_promotions(): void
    {
        $ana = $this->customer('Ana López', '3141234567', partner: true);
        $socios = $this->promo(['name' => 'Socios 10%', 'code' => 'socios10', 'audience' => 'partners']);
        $everyone = $this->promo(['name' => '2x1 de lunes', 'type' => 'bogo', 'value' => null, 'buy_qty' => 2, 'pay_qty' => 1, 'days' => ['1'], 'audience' => 'card']);
        $this->promo(['name' => 'Secreta del equipo', 'audience' => null]);
        $this->promo(['name' => 'Apagada para socios', 'audience' => 'partners', 'active' => false]);
        $this->promo(['name' => 'Ya terminó', 'audience' => 'card', 'ends_on' => '2026-12-01']);
        $this->promo(['name' => 'Solo mostrador', 'audience' => 'partners', 'channel' => 'panel', 'code' => 'MOSTRADOR']);
        $open = $this->order($ana);
        $open->forceFill(['public_token' => str_repeat('t', 40), 'source' => 'web'])->save();

        $this->actingAs($ana, 'customer');
        $page = $this->get('/tarjeta')->assertOk()
            ->assertSee('<span class="card-badge">Socio</span>', false)
            ->assertSee('Hacer un pedido')
            ->assertSee('href="'.$ana->orderUrl().'"', false)
            ->assertSee('Tu pedido en curso')
            ->assertSee(route('order.show', $open->public_token))
            ->assertSee('Socios 10%')
            ->assertSee('SOCIOS10')
            ->assertSee($ana->orderUrl().'?cupon=SOCIOS10', false)
            ->assertSee('2x1 de lunes')
            ->assertSee('Aplica ahora')
            ->assertSee('Se aplica sola en tu pedido.')
            ->assertSee('Solo mostrador')
            ->assertDontSee('?cupon=MOSTRADOR', false)
            ->assertDontSee('Secreta del equipo')
            ->assertDontSee('Apagada para socios')
            ->assertDontSee('Ya terminó');
        $this->assertSame([$socios->id, $everyone->id], Promotion::shownTo($ana)->pluck('id')->intersect([$socios->id, $everyone->id])->values()->all());

        // Ordering paused in Sitio → Ventas: the button goes, the promotions stay
        // Saved by staff (the Historial records who): on MySQL the revision needs a real user
        $this->actingAs($this->admin);
        app(CafeSettings::class)->save(['online_orders' => false]);
        $this->actingAs($ana, 'customer');
        $this->get('/tarjeta')->assertOk()->assertDontSee('Hacer un pedido')->assertSee('Por ahora no estamos recibiendo pedidos en línea');
    }

    public function test_a_customer_who_is_not_a_socio_only_sees_promotions_for_everyone(): void
    {
        $this->promo(['name' => 'Socios 10%', 'code' => 'SOCIOS10', 'audience' => 'partners']);
        $this->promo(['name' => 'Para todos', 'code' => 'TODOS5', 'audience' => 'card', 'channel' => 'panel']);
        $beto = $this->customer('Beto Ruiz', '3147654321');

        $this->actingAs($beto, 'customer');
        $this->get('/tarjeta')->assertOk()
            ->assertSee('Para todos')
            ->assertSee('TODOS5')
            ->assertSee('Solo en el mostrador')
            ->assertDontSee('Usar en mi pedido')
            ->assertDontSee('SOCIOS10')
            ->assertDontSee('Socios 10%');
    }

    public function test_the_ordering_link_points_to_mi_tarjeta_fills_a_coupon_and_never_signs_in(): void
    {
        $ana = $this->customer('Ana López', '3141234567', partner: true);

        $response = $this->get($ana->orderUrl().'?cupon=SOCIOS10')->assertOk()
            ->assertSee('Mis compras y promociones')
            ->assertSee('href="'.route('card').'"', false)
            ->assertSee("get('cupon')", false);
        $this->assertSame([], $response->headers->getCookies(), 'the link sets no cookie and no session');
        $this->assertFalse(auth('customer')->check());
        $this->get('/tarjeta')->assertOk()->assertSee('Ya tengo tarjeta');
    }

    public function test_mi_tarjeta_installs_as_its_own_app(): void
    {
        $response = $this->get('/tarjeta/app.webmanifest')->assertOk()
            ->assertHeader('Content-Type', 'application/manifest+json')
            ->assertJsonPath('start_url', '/tarjeta');
        $this->assertSame([], $response->headers->getCookies());

        $ana = $this->customer('Ana López', '3141234567');
        $this->actingAs($ana, 'customer');
        $this->get('/tarjeta')->assertSee('href="'.route('card.manifest').'"', false);
    }

    // --- Avisos (promociones; purchases and free coffee are in CardAlertsTest) ----------------

    public function test_promo_avisos_are_turned_on_and_off_per_phone(): void
    {
        $this->postJson('/tarjeta/avisos', [])->assertStatus(401);

        $ana = $this->customer('Ana López', '3141234567');
        $this->actingAs($ana, 'customer');
        // Without server keys there are no avisos, and the box isn't shown
        $this->get('/tarjeta')->assertDontSee('Activar avisos');
        $this->postJson('/tarjeta/avisos', ['subscription' => []])->assertStatus(422);

        WebPushTest::configureKeys();
        $phone = ['endpoint' => 'https://fcm.googleapis.com/fcm/send/ana'] + WebPushTest::phone()['subscription'];
        $this->get('/tarjeta')->assertSee('id="avisos-titulo">Avisos</h2>', false)->assertSee('Activar avisos')->assertSee('Promociones');

        $this->postJson('/tarjeta/avisos', ['subscription' => $phone])->assertOk();
        $this->postJson('/tarjeta/avisos', ['subscription' => $phone])->assertOk();
        $this->assertSame(1, $ana->pushSubscriptions()->count());
        $this->get('/tarjeta')->assertSee(PushSubscription::hashOf($phone['endpoint']));

        // Not a real push service
        $this->postJson('/tarjeta/avisos', ['subscription' => ['endpoint' => 'https://evil.example/x'] + $phone])->assertStatus(422);

        // Up to 5 phones
        foreach (range(2, 5) as $i) {
            $this->postJson('/tarjeta/avisos', ['subscription' => ['endpoint' => 'https://fcm.googleapis.com/fcm/send/ana'.$i] + WebPushTest::phone()['subscription']])->assertOk();
        }
        $this->postJson('/tarjeta/avisos', ['subscription' => ['endpoint' => 'https://fcm.googleapis.com/fcm/send/ana6'] + WebPushTest::phone()['subscription']])
            ->assertStatus(422)->assertJsonPath('message', 'Ya tienes avisos en 5 teléfonos. Quítalos en alguno para activarlos aquí.');

        $this->postJson('/tarjeta/avisos/quitar', ['endpoint' => $phone['endpoint']])->assertOk();
        $this->assertSame(4, $ana->pushSubscriptions()->count());
        $this->assertFalse($ana->pushSubscriptions()->where('endpoint_hash', PushSubscription::hashOf($phone['endpoint']))->exists());
    }

    public function test_avisar_a_clientes_reaches_only_the_customers_who_see_the_promotion(): void
    {
        WebPushTest::configureKeys();
        $ana = $this->customer('Ana López', '3141234567', partner: true);
        $beto = $this->customer('Beto Ruiz', '3147654321');
        $carla = $this->customer('Carla Gómez', '3140000001', card: false);
        $dani = $this->customer('Dani Pérez', '3140000002', partner: true);
        $dani->forceFill(['active' => false])->save();
        $this->subscribe($ana, 'ana');
        $this->subscribe($beto, 'beto');
        $this->subscribe($carla, 'carla');
        $this->subscribe($dani, 'dani');

        $socios = $this->promo(['name' => 'Socios 10%', 'code' => 'SOCIOS10', 'audience' => 'partners']);
        $everyone = $this->promo(['name' => '2x1 de lunes', 'audience' => 'card']);
        $hidden = $this->promo(['name' => 'Secreta', 'audience' => null]);

        Http::fake(['fcm.googleapis.com/*' => Http::response('', 201)]);

        $this->assertSame(['customers' => 1, 'phones' => 1], PromoAlerts::announce($socios));
        Http::assertSentCount(1);
        Http::assertSent(fn ($request) => $request->url() === 'https://fcm.googleapis.com/fcm/send/ana' && $request->header('TTL')[0] === '86400');
        $this->assertNotNull($socios->fresh()->announced_at);
        $message = PromoAlerts::message($socios);
        $this->assertSame('Socios 10%', $message['title']);
        $this->assertStringContainsString('Código SOCIOS10', $message['body']);
        $this->assertSame(route('card').'#promos', $message['url']);

        $this->assertSame(['customers' => 2, 'phones' => 2], PromoAlerts::announce($everyone));
        Http::assertSentCount(3);

        try {
            PromoAlerts::announce($hidden);
            $this->fail('a promotion nobody sees has no aviso');
        } catch (LogicException $e) {
            $this->assertStringContainsString('Quién la ve', $e->getMessage());
        }
        $socios->update(['active' => false]);
        $this->assertNotNull(PromoAlerts::blocker($socios->fresh()));
        Http::assertSentCount(3);
    }

    public function test_promociones_sets_who_sees_it_and_sends_the_aviso_from_the_list(): void
    {
        WebPushTest::configureKeys();
        $ana = $this->customer('Ana López', '3141234567', partner: true);
        $this->subscribe($ana, 'ana');
        Http::fake(['fcm.googleapis.com/*' => Http::response('', 201)]);
        $this->actingAs($this->admin);

        // New promotions are for socios unless he picks otherwise; older ones stay hidden
        $old = $this->promo(['name' => 'De antes']);
        $this->assertNull($old->audience);
        Livewire::test(CreatePromotion::class)
            ->assertFormSet(['audience' => 'partners'])
            ->fillForm(['name' => 'Socios 10%', 'type' => 'percent', 'value' => 10, 'all_items' => true, 'code' => 'socios10', 'channel' => 'all', 'active' => true])
            ->call('create')
            ->assertHasNoFormErrors();
        $promo = Promotion::where('name', 'Socios 10%')->sole();
        $this->assertSame('partners', $promo->audience);

        $this->get('/admin/promociones')->assertOk()->assertSee('Socios')->assertSee('Avisar a clientes');

        Livewire::test(ListPromotions::class)
            ->assertTableActionHidden('announce', $old)
            ->assertTableActionVisible('announce', $promo)
            ->mountTableAction('announce', $promo)
            ->assertMountedActionModalSee('Le llega a 1 socio (1 teléfono) que activaron los avisos.')
            ->callMountedTableAction()
            ->assertNotified('Aviso enviado');
        Http::assertSentCount(1);
        $this->assertNotNull($promo->fresh()->announced_at);
    }

    public function test_the_daily_clean_up_keeps_phones_with_promo_avisos(): void
    {
        $ana = $this->customer('Ana López', '3141234567');
        $kept = $this->subscribe($ana, 'ana');
        $gone = PushSubscription::fromBrowser(['endpoint' => 'https://fcm.googleapis.com/fcm/send/nadie'] + WebPushTest::phone()['subscription']);
        $this->travel(2)->days();

        $this->assertSame(1, OrderAlerts::prune());
        $this->assertTrue($kept->exists && PushSubscription::whereKey($kept->id)->exists());
        $this->assertFalse(PushSubscription::whereKey($gone->id)->exists());
    }
}
