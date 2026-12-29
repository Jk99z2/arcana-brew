<?php

namespace Tests\Feature;

use App\Filament\Pages\Lealtad;
use App\Models\Customer;
use App\Models\MenuItemVariant;
use App\Models\Order;
use App\Models\Promotion;
use App\Models\PushSubscription;
use App\Models\Reward;
use App\Models\Stamp;
use App\Models\User;
use App\Support\CardAlerts;
use App\Support\Loyalty;
use App\Support\OrderBook;
use App\Support\PromoAlerts;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;
use RuntimeException;
use Tests\TestCase;

/**
 * Avisos de Mi tarjeta (1.22.0): a recorded purchase and a free coffee ready reach the
 * customer's phone by themselves, once, and only while they want them.
 */
class CardAlertsTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private Customer $ana;

    private array $phone;

    protected function setUp(): void
    {
        parent::setUp();
        $this->admin = User::factory()->create(['name' => 'Enrique']);
        $this->withoutDefer();
        Http::preventStrayRequests();
        Http::fake(['fcm.googleapis.com/*' => Http::response('', 201)]);
        WebPushTest::configureKeys();
        $this->travelTo(Carbon::parse('2026-12-29 09:30', 'America/Mexico_City'));

        $this->ana = $this->customer('Ana López', '3141234567');
        $this->phone = $this->subscribe($this->ana, 'ana');
    }

    private function customer(string $name, string $phone, bool $card = true): Customer
    {
        $customer = Customer::create(['name' => $name, 'phone' => $phone]);
        if ($card) {
            $customer->forceFill(['pin' => '482913', 'registered_at' => now()])->save();
        }

        return $customer->fresh();
    }

    /** A phone of $customer with avisos on in Mi tarjeta; returns its keys to decrypt */
    private function subscribe(Customer $customer, string $name): array
    {
        $phone = WebPushTest::phone();
        $subscription = PushSubscription::fromBrowser(['endpoint' => 'https://fcm.googleapis.com/fcm/send/'.$name] + $phone['subscription']);
        $customer->pushSubscriptions()->attach($subscription->id, ['created_at' => now()]);

        return $phone;
    }

    private function variant(string $product = 'Americano'): MenuItemVariant
    {
        return MenuItemVariant::whereRelation('menuItem', 'name', $product)->where('container', 'vaso')->firstOrFail();
    }

    private function sale(?Customer $customer = null, bool $delivered = true, ?string $price = null): Order
    {
        $this->actingAs($this->admin);
        $variant = $this->variant();

        return OrderBook::save(
            ['customer_id' => ($customer ?? $this->ana)->id, 'source' => 'panel'],
            [['variant_id' => $variant->id, 'qty' => 1, 'unit_price' => $price ?? $variant->price]],
            null,
            $delivered,
        );
    }

    /** Every aviso the fake push service got for the phone named $name, decrypted */
    private function avisosTo(string $name, ?array $phone = null): array
    {
        return Http::recorded(fn (HttpRequest $request) => str_ends_with($request->url(), '/'.$name))
            ->map(fn ($pair) => json_decode(WebPushTest::decrypt($pair[0]->body(), $phone ?? $this->phone), true) + ['ttl' => $pair[0]->header('TTL')[0]])
            ->values()->all();
    }

    // --- A purchase ------------------------------------------------------------------------------

    public function test_a_delivered_purchase_sends_one_aviso_with_the_stamps_left(): void
    {
        $order = $this->sale();

        $avisos = $this->avisosTo('ana');
        $this->assertCount(1, $avisos);
        $this->assertSame('Registramos tu compra', $avisos[0]['title']);
        $this->assertStringContainsString('Pedido '.$order->code, $avisos[0]['body']);
        $this->assertStringContainsString('1 sello', $avisos[0]['body']);
        $this->assertStringContainsString('Te faltan 9 sellos para tu café gratis.', $avisos[0]['body']);
        $this->assertSame(route('card').'#compras', $avisos[0]['url']);
        $this->assertSame('compra-'.$order->code, $avisos[0]['tag']);
        $this->assertSame('43200', $avisos[0]['ttl']);

        // Saving the delivered order again (a payment, a note) sends nothing more
        $order->refresh()->forceFill(['notes' => 'Pagó en efectivo'])->save();
        Loyalty::stampOrder($order->fresh());
        $this->assertCount(1, $this->avisosTo('ana'));
    }

    public function test_an_open_order_waits_until_it_is_delivered(): void
    {
        $order = $this->sale(delivered: false);
        $this->assertCount(0, $this->avisosTo('ana'));

        $order->markReady();
        $this->assertCount(0, $this->avisosTo('ana'));

        $order->markDelivered();
        $this->assertCount(1, $this->avisosTo('ana'));
    }

    public function test_an_online_order_from_a_partner_sends_its_purchase_aviso_when_delivered(): void
    {
        $this->ana->update(['online_ordering' => true]);
        $this->ana->forceFill(['order_key' => Customer::newOrderKey()])->save();
        $this->postJson('/pedido', ['key' => $this->ana->order_key, 'lines' => [['id' => $this->variant()->id, 'qty' => 2]]])->assertCreated();
        $order = Order::latest('id')->firstOrFail();
        $this->assertSame('web', $order->source);

        $this->actingAs($this->admin);
        $order->markReady();
        $order->markDelivered();

        $avisos = $this->avisosTo('ana');
        $this->assertCount(1, $avisos, 'Listo and Entregado go to the order page; only the purchase aviso reaches Mi tarjeta');
        $this->assertSame('Registramos tu compra', $avisos[0]['title']);
    }

    public function test_a_hand_priced_thermos_sale_earns_a_stamp_and_sends_its_aviso(): void
    {
        $this->sale(price: '25.00');

        $this->assertSame(1, $this->ana->stamps()->count());
        $this->assertCount(1, $this->avisosTo('ana'));
    }

    public function test_the_tenth_purchase_sends_only_the_free_coffee_aviso(): void
    {
        for ($i = 0; $i < 9; $i++) {
            $this->sale();
        }
        $this->assertCount(9, $this->avisosTo('ana'));

        $tenth = $this->sale();
        $avisos = $this->avisosTo('ana');
        $this->assertCount(10, $avisos, 'one aviso for the tenth purchase, not two');
        $last = end($avisos);
        $this->assertSame('¡Tu café gratis está listo!', $last['title']);
        $this->assertStringContainsString('Completaste tu tarjeta con tu compra '.$tenth->code.'.', $last['body']);
        $this->assertStringContainsString('Vence el', $last['body']);
        $this->assertSame(route('card').'#cupones', $last['url']);
        $this->assertSame('259200', $last['ttl']);

        // Using the free coffee earns no sello and sends nothing
        Loyalty::redeem(Reward::sole(), $this->variant('Latte vainilla')->id, $this->admin->id);
        $this->assertCount(10, $this->avisosTo('ana'));
    }

    public function test_undoing_or_cancelling_sends_nothing(): void
    {
        $order = $this->sale();
        Loyalty::voidStamp(Stamp::sole(), $this->admin->id, 'Prueba');
        $order->refresh()->cancel('Se equivocó', $this->admin->id);

        $this->assertCount(1, $this->avisosTo('ana'));
    }

    public function test_nothing_goes_out_for_a_purchase_that_was_rolled_back(): void
    {
        try {
            DB::transaction(function () {
                $this->sale();
                throw new RuntimeException('falló al guardar');
            });
        } catch (RuntimeException) {
        }

        $this->assertSame(0, Order::count());
        $this->assertCount(0, $this->avisosTo('ana'));
    }

    // --- Who gets it ---------------------------------------------------------------------------

    public function test_only_customers_with_a_valid_card_who_want_them_get_purchase_avisos(): void
    {
        $beto = $this->customer('Beto Ruiz', '3147654321');
        $carla = $this->customer('Carla Gómez', '3140000001', card: false);
        $dani = $this->customer('Dani Pérez', '3140000002');
        $eva = $this->customer('Eva Soto', '3140000003');
        $beto->forceFill(['alert_purchases' => false])->save();
        $dani->forceFill(['active' => false])->save();
        $eva->forceFill(['pin' => null])->save(); // NIP erased by the staff
        $phones = [];
        foreach (['beto' => $beto, 'carla' => $carla, 'dani' => $dani, 'eva' => $eva] as $name => $customer) {
            $phones[$name] = $this->subscribe($customer, $name);
            $this->sale($customer);
        }

        Http::assertSentCount(0);

        // A walk-in sale with no customer sends nothing either
        $this->actingAs($this->admin);
        OrderBook::save(['source' => 'panel'], [['variant_id' => $this->variant()->id, 'qty' => 1, 'unit_price' => '40.00']], null, true);
        Http::assertSentCount(0);
    }

    public function test_every_phone_of_the_customer_gets_it_and_purchase_avisos_dont_change_promo_avisos(): void
    {
        $tablet = $this->subscribe($this->ana, 'ana-tablet');
        $this->sale();
        $this->assertCount(1, $this->avisosTo('ana'));
        $this->assertCount(1, $this->avisosTo('ana-tablet', $tablet));

        // Promociones off: no promo aviso, purchases still arrive
        $promo = Promotion::create(['name' => 'Para todos', 'type' => 'percent', 'value' => 10, 'all_items' => true, 'audience' => 'card']);
        $this->assertSame(1, PromoAlerts::customers($promo)->count());
        $this->ana->forceFill(['alert_promos' => false])->save();
        $this->assertSame(0, PromoAlerts::customers($promo)->count());
        $this->sale();
        $this->assertCount(2, $this->avisosTo('ana'));
    }

    // --- Past purchases from Lealtad --------------------------------------------------------------

    public function test_past_purchases_send_one_aviso_for_the_whole_batch(): void
    {
        // Three delivered orders from before the tarjeta (no sellos, no avisos then)
        $this->ana->forceFill(['alert_purchases' => false])->save();
        foreach (range(1, 3) as $i) {
            $this->sale();
        }
        Stamp::query()->delete();
        $this->ana->forceFill(['alert_purchases' => true])->save();

        Loyalty::stampPastOrders($this->ana, Loyalty::unstampedOrders($this->ana)->pluck('id')->all(), $this->admin->id);
        $avisos = $this->avisosTo('ana');
        $this->assertCount(1, $avisos);
        $this->assertSame('Sumamos 3 sellos a tu tarjeta', $avisos[0]['title']);
        $this->assertSame('Por compras anteriores. Te faltan 7 sellos para tu café gratis.', $avisos[0]['body']);

        Loyalty::addManualStamps($this->ana, 1, '2026-12-01', 'Antes de la app', $this->admin->id);
        $avisos = $this->avisosTo('ana');
        $this->assertCount(2, $avisos);
        $this->assertSame('Sumamos 1 sello a tu tarjeta', $avisos[1]['title']);
    }

    public function test_manual_stamps_that_fill_cards_say_how_many_free_coffees_are_ready(): void
    {
        Loyalty::addManualStamps($this->ana, 21, '2026-12-01', null, $this->admin->id);

        $avisos = $this->avisosTo('ana');
        $this->assertCount(1, $avisos);
        $this->assertSame('¡Tienes 2 cafés gratis listos!', $avisos[0]['title']);
        $this->assertStringContainsString('Sumamos 21 sellos por compras anteriores.', $avisos[0]['body']);
    }

    public function test_staff_actions_in_lealtad_send_the_batch_aviso(): void
    {
        $this->actingAs($this->admin);
        Livewire::test(Lealtad::class, ['customerId' => $this->ana->id])
            ->callAction('manualStamps', data: ['count' => 2, 'purchased_on' => '2026-12-01', 'note' => 'Antes de la app'])
            ->assertHasNoActionErrors();

        $avisos = $this->avisosTo('ana');
        $this->assertCount(1, $avisos);
        $this->assertSame('Sumamos 2 sellos a tu tarjeta', $avisos[0]['title']);
    }

    // --- Birthday coupon (1.23.0) ---------------------------------------------------------------

    public function test_the_birthday_coupon_aviso_waits_for_the_morning_and_goes_once(): void
    {
        $this->ana->forceFill(['birth_day' => 30, 'birth_month' => 12])->save();
        $this->sale(); // a purchase before, so the coupon is given (and its own aviso)
        $this->assertCount(1, $this->avisosTo('ana'));

        // Issued at 00:05 by the schedule: no aviso at night
        $this->travelTo(Carbon::parse('2026-12-30 00:05', 'America/Mexico_City'));
        $this->artisan('arcana:cupones-cumpleanos')->expectsOutput('1 cupón de cumpleaños.')->assertSuccessful();
        $this->assertCount(1, $this->avisosTo('ana'));

        // 9:00: «¡Feliz cumpleaños!»
        $this->travelTo(Carbon::parse('2026-12-30 09:00', 'America/Mexico_City'));
        $this->assertSame(1, CardAlerts::birthdays());
        $avisos = $this->avisosTo('ana');
        $this->assertCount(2, $avisos);
        $this->assertSame('¡Feliz cumpleaños, Ana!', $avisos[1]['title']);
        $this->assertStringContainsString('Tu café de cumpleaños te espera.', $avisos[1]['body']);
        $this->assertStringContainsString('Vence el 5 de enero.', $avisos[1]['body']);
        $this->assertSame(route('card').'#cupones', $avisos[1]['url']);
        $this->assertSame('43200', $avisos[1]['ttl']);
        $this->assertNotNull(Reward::where('type', 'birthday')->sole()->notified_at);

        // Never twice
        $this->assertSame(0, CardAlerts::birthdays());
        $this->travel(1)->days();
        $this->assertSame(0, CardAlerts::birthdays());
        $this->assertCount(2, $this->avisosTo('ana'));
    }

    public function test_a_birthday_coupon_issued_by_hand_during_the_day_sends_its_aviso_right_away(): void
    {
        $beto = $this->customer('Beto Ruiz', '3147654321');
        $beto->forceFill(['birth_day' => 28, 'birth_month' => 12, 'alert_purchases' => false])->save();
        $this->ana->forceFill(['birth_day' => 28, 'birth_month' => 12])->save();
        $betoPhone = $this->subscribe($beto, 'beto');
        $this->sale();
        $this->sale($beto);

        // 9:30 the day after: the staff run the missed day
        $this->artisan('arcana:cupones-cumpleanos', ['--fecha' => '2026-12-28'])->expectsOutput('2 cupones de cumpleaños.')->assertSuccessful();
        $this->assertSame('¡Feliz cumpleaños, Ana!', $this->avisosTo('ana')[1]['title']);
        $this->assertCount(0, $this->avisosTo('beto', $betoPhone), 'Beto switched «Mis compras» off');
        $this->assertSame(2, Reward::where('type', 'birthday')->whereNotNull('notified_at')->count(), 'Beto\'s is not sent later either');
    }

    public function test_used_or_old_birthday_coupons_get_no_aviso_and_the_morning_run_is_scheduled(): void
    {
        $this->ana->forceFill(['birth_day' => 29, 'birth_month' => 12])->save();
        $this->sale();
        $this->travelTo(Carbon::parse('2026-12-29 22:00', 'America/Mexico_City'));
        $this->artisan('arcana:cupones-cumpleanos')->assertSuccessful();
        $this->assertCount(1, $this->avisosTo('ana'), 'at 22:00 it waits for the morning');

        Loyalty::redeem(Reward::where('type', 'birthday')->sole(), $this->variant()->id, $this->admin->id);
        $this->travelTo(Carbon::parse('2026-12-30 09:00', 'America/Mexico_City'));
        $this->assertSame(0, CardAlerts::birthdays(), 'already used');
        $this->assertCount(1, $this->avisosTo('ana'));

        $event = collect(app(Schedule::class)->events())->first(fn ($e) => $e->description === 'arcana:avisos-cumpleanos');
        $this->assertNotNull($event);
        $this->assertSame('0 9 * * *', $event->expression);
        $this->assertSame('America/Mexico_City', $event->timezone);
    }

    // --- Mi tarjeta ----------------------------------------------------------------------------

    public function test_mi_tarjeta_turns_each_kind_of_aviso_on_and_off(): void
    {
        $this->postJson('/tarjeta/avisos/tipos', ['purchases' => false])->assertStatus(401);

        $this->actingAs($this->ana, 'customer');
        $this->get('/tarjeta')
            ->assertSee('Activar avisos')
            ->assertSee('Mis compras, mi café gratis y mi cumpleaños')
            ->assertSee('cuando registremos una compra en tu tarjeta');

        $this->postJson('/tarjeta/avisos/tipos', ['purchases' => false])->assertOk()->assertJson(['purchases' => false, 'promos' => true]);
        $this->assertFalse($this->ana->fresh()->alert_purchases);
        $this->assertTrue($this->ana->fresh()->alert_promos);
        $this->sale();
        Http::assertSentCount(0);

        $this->actingAs($this->ana, 'customer');
        $this->postJson('/tarjeta/avisos/tipos', ['purchases' => true, 'promos' => false])->assertOk()->assertJson(['purchases' => true, 'promos' => false]);
        $this->postJson('/tarjeta/avisos/tipos', ['promos' => 'quizá'])->assertStatus(422);
        $this->assertFalse($this->ana->fresh()->alert_promos);
    }
}
