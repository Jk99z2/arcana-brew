<?php

namespace Tests\Feature;

use App\Filament\Pages\ManageSite;
use App\Filament\Resources\Orders\Pages\ListOrders;
use App\Filament\Resources\Orders\Pages\ViewOrder;
use App\Models\Customer;
use App\Models\MenuItemVariant;
use App\Models\Order;
use App\Models\PushSubscription;
use App\Models\User;
use App\Support\CafeSettings;
use App\Support\OrderAlerts;
use App\Support\OrderBook;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Pedidos en línea: ordering from a customer's own link (/pedir/...), the live order page and
 * its avisos. Who may order and Avisos de pedidos: PartnerOrdersTest.
 */
class OnlineOrdersTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    /** Switched on in Clientes: orders from her own link */
    private Customer $ana;

    protected function setUp(): void
    {
        parent::setUp();
        $this->admin = User::factory()->create(['name' => 'Enrique']);
        $this->ana = Customer::create(['name' => 'Ana López', 'phone' => '314 123 4567', 'online_ordering' => true]);
        // Avisos go out after the response; in tests, right away
        $this->withoutDefer();
        Http::preventStrayRequests();
    }

    private function variant(string $product, string $container = 'vaso'): MenuItemVariant
    {
        return MenuItemVariant::whereRelation('menuItem', 'name', $product)->where('container', $container)->where('available', true)->firstOrFail();
    }

    private function place(array $data = [], ?array $lines = null): \Illuminate\Testing\TestResponse
    {
        $lines ??= [
            ['id' => $this->variant('Americano')->id, 'qty' => 2],
            ['id' => $this->variant('Cold brew latte natural', 'pet')->id, 'qty' => 1],
        ];

        return $this->postJson('/pedido', $data + ['key' => $this->ana->order_key, 'notes' => 'Sin azúcar', 'lines' => $lines]);
    }

    private function placed(array $data = []): Order
    {
        $this->place($data)->assertCreated();

        return Order::latest('id')->firstOrFail();
    }

    private function subscribe(Order $order, string $endpoint, array $phone): void
    {
        $this->postJson("/pedido/{$order->public_token}/avisos", ['subscription' => ['endpoint' => $endpoint] + $phone['subscription']])->assertOk();
    }

    public function test_the_public_menu_offers_whatsapp_only(): void
    {
        $response = $this->get('/')->assertOk()
            ->assertDontSee('id="place-order"', false)
            ->assertSee('id="customer-name"', false)
            ->assertSee('Enviar pedido por WhatsApp');
        $this->assertSame([], $response->headers->getCookies(), 'the menu page stays cookie-free');
        $this->assertStringNotContainsString($this->ana->order_key, $response->getContent());
    }

    public function test_a_customers_link_offers_ordering_and_whatsapp_and_sets_no_cookie(): void
    {
        $url = $this->ana->orderUrl();
        $this->assertSame(url('/pedir/'.$this->ana->order_key), $url);

        $response = $this->get($url)->assertOk()
            ->assertHeader('X-Robots-Tag', 'noindex, nofollow')
            ->assertSee('id="place-order"', false)
            ->assertSee('Hacer mi pedido')
            ->assertSee('Pides como <strong>Ana López</strong>', false)
            ->assertSee('Hola, Ana.')
            ->assertDontSee('id="customer-phone"', false)
            ->assertSee('Enviar pedido por WhatsApp')
            ->assertSee('Pagas al recogerlo.')
            ->assertSee('<meta name="referrer" content="no-referrer">', false)
            ->assertSee('<meta name="robots" content="noindex, nofollow">', false)
            ->assertSee('href="'.route('order.partner.manifest', $this->ana->order_key).'"', false)
            ->assertDontSee('rel="canonical"', false);
        $this->assertSame([], $response->headers->getCookies(), 'the link stays cookie-free');
        $this->assertStringContainsString(json_encode(route('order.store')), $response->getContent());

        $this->get('/pedir/'.str_repeat('x', 40))->assertNotFound();
        $this->get('/pedir/corto')->assertNotFound();
    }

    public function test_an_order_from_the_page_takes_the_menu_prices_and_gets_its_own_page(): void
    {
        $response = $this->place(lines: [
            // A price sent by the browser is ignored: the menu's price is used
            ['id' => $this->variant('Americano')->id, 'qty' => 2, 'price' => 1],
            ['id' => $this->variant('Cold brew latte natural', 'pet')->id, 'qty' => 1],
            ['id' => $this->variant('Americano')->id, 'qty' => 1],
        ])->assertCreated();

        $order = Order::with('items')->sole();
        $this->assertSame('web', $order->source);
        $this->assertSame('nuevo', $order->status);
        $this->assertSame('Ana López', $order->customer_name);
        $this->assertSame('3141234567', $order->customer_phone);
        $this->assertSame($this->ana->id, $order->customer_id);
        $this->assertNull($order->seen_at, 'new for Avisos de pedidos');
        $this->assertNull($order->created_by);
        $this->assertSame('Sin azúcar', $order->notes);
        $this->assertSame('135.00', $order->total, '3 × $30 + $45');
        $this->assertSame(['3 × Americano · Vaso frío', '1 × Cold brew latte natural · Botella fría'], $order->items->map->summary()->all());
        $this->assertSame(40, strlen($order->public_token));
        $response->assertJson(['code' => $order->code, 'url' => url('/pedido/'.$order->public_token)]);

        $page = $this->get($response->json('url'))->assertOk()
            ->assertHeader('X-Robots-Tag', 'noindex, nofollow')
            ->assertSee($order->code)
            ->assertSee('Recibido')
            ->assertSee('3 × Americano · Vaso frío')
            ->assertSee('$135')
            ->assertSee('Cancelar mi pedido');
        $this->assertSame([], $page->headers->getCookies());

        $this->get('/pedido/'.str_repeat('x', 40))->assertNotFound();
        $this->get('/pedido/corto')->assertNotFound();
    }

    public function test_bad_orders_are_refused_with_a_message(): void
    {
        $this->post('/pedido', ['key' => $this->ana->order_key])->assertStatus(415);
        $this->place(lines: [])->assertStatus(422)->assertJsonValidationErrors(['lines' => 'Tu pedido está vacío.']);
        $this->place(lines: [['id' => $this->variant('Americano')->id, 'qty' => 21]])->assertStatus(422);
        $this->place(lines: [['id' => $this->variant('Americano')->id, 'qty' => 15], ['id' => $this->variant('Americano')->id, 'qty' => 15]])->assertStatus(422);
        $this->place(['website' => 'http://spam.example'])->assertStatus(422);

        // A presentación turned off (hot paper cups start off) can't be ordered
        $off = MenuItemVariant::where('available', false)->firstOrFail();
        $this->place(lines: [['id' => $off->id, 'qty' => 1]])->assertStatus(422)->assertJsonValidationErrors('lines');
        $this->place(lines: [['id' => 99999, 'qty' => 1]])->assertStatus(422);

        $this->assertSame(0, Order::count());
    }

    public function test_one_customer_can_have_three_open_orders(): void
    {
        foreach (range(1, 3) as $i) {
            $this->place()->assertCreated();
        }
        $this->place()->assertStatus(422)->assertJsonValidationErrors(['lines' => 'Ya tienes 3 pedidos en curso. Espera a recogerlos o escríbenos por WhatsApp.']);

        Order::first()->markDelivered();
        $this->place()->assertCreated();
    }

    public function test_turned_off_in_sitio_the_cart_only_offers_whatsapp(): void
    {
        app(CafeSettings::class)->save(['online_orders' => false]);

        $this->get($this->ana->orderUrl())->assertOk()
            ->assertDontSee('id="place-order"', false)
            ->assertSee('Por ahora no estamos recibiendo pedidos en línea.')
            ->assertSee('Enviar pedido por WhatsApp');
        $this->place()->assertStatus(403)->assertJson(['message' => 'Por ahora no estamos recibiendo pedidos en línea. Puedes mandarlo por WhatsApp.']);
    }

    public function test_the_switch_is_in_sitio(): void
    {
        $this->actingAs($this->admin);
        Livewire::test(ManageSite::class)
            ->assertSee('Recibir pedidos desde la página')
            ->set('data.online_orders', false)
            ->call('save')
            ->assertHasNoErrors();
        $this->assertFalse(app(CafeSettings::class)->formState()['online_orders']);
    }

    public function test_the_order_goes_on_the_customer_with_their_name_from_clientes(): void
    {
        // Renamed in Clientes: new orders take the new name
        $this->ana->update(['name' => 'Ana María López']);

        $order = $this->placed(['name' => 'Otra persona', 'phone' => '3149999999']);
        $this->assertSame($this->ana->id, $order->customer_id);
        $this->assertSame('Ana María López', $order->customer_name);
        $this->assertSame('3141234567', $order->customer_phone, 'a name or phone sent by the browser is ignored');
        $this->assertSame('Sin azúcar', $order->notes);

        // Delivered: the tarjeta de lealtad gets its sello as for any order with a customer
        $order->markDelivered();
        $this->assertSame(1, $this->ana->stamps()->count());
    }

    public function test_the_page_follows_the_staff_changes(): void
    {
        $order = $this->placed();
        $status = "/pedido/{$order->public_token}/estado";

        $this->getJson($status)->assertOk()
            ->assertHeader('Cache-Control', 'no-store, private')
            ->assertJson(['code' => $order->code, 'status' => 'nuevo', 'status_label' => 'Recibido', 'open' => true, 'can_cancel' => true, 'total' => '$105']);

        $this->travel(2)->minutes();
        $order->markReady();
        $this->getJson($status)->assertJson(['status' => 'listo', 'status_label' => 'Listo para recoger', 'can_cancel' => false])
            ->assertJsonPath('times.listo', $order->fresh()->ready_at->locale('es')->isoFormat('h:mm a'));

        // The staff changed the products: the page shows the new lines and total
        $this->actingAs($this->admin);
        $item = $order->items()->first();
        OrderBook::save(['customer_name' => 'Ana López', 'source' => 'web'], [['item_id' => $item->id, 'qty' => 1, 'unit_price' => '30']], $order->fresh());
        $this->getJson($status)->assertJson(['total' => '$30', 'items' => [['qty' => 1, 'name' => 'Americano', 'label' => 'Vaso frío', 'total' => '$30']]]);
        $this->assertSame('3141234567', $order->fresh()->customer_phone, 'editing keeps the phone');

        $order->fresh()->markDelivered();
        $this->getJson($status)->assertJson(['status' => 'entregado', 'open' => false]);
    }

    public function test_the_customer_can_cancel_only_while_it_is_new(): void
    {
        $order = $this->placed();
        $this->post("/pedido/{$order->public_token}/cancelar")->assertStatus(415);

        $this->postJson("/pedido/{$order->public_token}/cancelar")->assertOk()->assertJson(['status' => 'cancelado', 'open' => false]);
        $order->refresh();
        $this->assertSame('El cliente lo canceló desde la página', $order->cancel_reason);
        $this->assertNull($order->cancelled_by);

        $other = $this->placed();
        $other->markReady();
        $this->postJson("/pedido/{$other->public_token}/cancelar")->assertStatus(409);
        $this->assertSame('listo', $other->fresh()->status);
    }

    public function test_avisos_reach_the_staff_on_a_new_order_and_the_customer_when_it_is_ready(): void
    {
        WebPushTest::configureKeys();
        $staffPhone = WebPushTest::phone();
        $customerPhone = WebPushTest::phone();

        // Enrique turns on the bell in the admin: a test aviso goes out right away
        Http::fake(['*' => Http::response('', 201)]);
        $this->actingAs($this->admin)
            ->postJson('/admin/avisos', ['subscription' => ['endpoint' => 'https://fcm.googleapis.com/fcm/send/enrique'] + $staffPhone['subscription']])
            ->assertOk()->assertJson(['ok' => true, 'test' => 'sent']);
        $staff = PushSubscription::sole();
        $this->assertSame($this->admin->id, $staff->user_id);
        $this->assertSame('Avisos activados', $this->payloadTo('enrique', $staffPhone)['title']);
        auth()->logout();

        // A customer orders: «Pedido nuevo» to the staff, with a link to the order in the admin
        Http::fake(['*' => Http::response('', 201)]);
        $order = $this->placed();
        $aviso = $this->payloadTo('enrique', $staffPhone);
        $this->assertSame('Pedido nuevo '.$order->code, $aviso['title']);
        $this->assertStringContainsString('Ana López · $105 · 2 × Americano', $aviso['body']);
        $this->assertSame(url('/admin/pedidos/'.$order->id), $aviso['url']);

        // The customer allows avisos on the order's page
        $this->subscribe($order, 'https://web.push.apple.com/ana', $customerPhone);
        $this->assertSame(1, $order->pushSubscriptions()->count());

        // Listo → the customer gets it, the staff doesn't
        Http::fake(['*' => Http::response('', 201)]);
        $order->markReady();
        $aviso = $this->payloadTo('ana', $customerPhone);
        $this->assertSame('¡Tu pedido está listo!', $aviso['title']);
        $this->assertSame($order->trackingUrl(), $aviso['url']);
        Http::assertSentCount(1);

        // Entregado: no aviso (they are at the counter)
        Http::fake(['*' => Http::response('', 201)]);
        $order->markDelivered();
        Http::assertNothingSent();
    }

    public function test_the_customer_is_told_when_the_staff_changes_or_cancels_the_order(): void
    {
        WebPushTest::configureKeys();
        $phone = WebPushTest::phone();
        Http::fake(['*' => Http::response('', 201)]);
        $order = $this->placed();
        $this->subscribe($order, 'https://fcm.googleapis.com/fcm/send/ana', $phone);

        $this->actingAs($this->admin);
        Http::fake(['*' => Http::response('', 201)]);
        $item = $order->items()->first();
        OrderBook::save(['customer_name' => 'Ana López', 'source' => 'web'], [['item_id' => $item->id, 'qty' => 1, 'unit_price' => '30']], $order->fresh());
        $this->assertSame(['title' => 'Cambiamos tu pedido', 'body' => 'Ahora es de $30. Toca para ver cómo quedó.'], array_intersect_key($this->payloadTo('ana', $phone), ['title' => 1, 'body' => 1]));

        // Saved with no change: no aviso
        Http::fake(['*' => Http::response('', 201)]);
        $item = $order->items()->first();
        OrderBook::save(['customer_name' => 'Ana López', 'source' => 'web'], [['item_id' => $item->id, 'qty' => 1, 'unit_price' => '30']], $order->fresh());
        Http::assertNothingSent();

        Http::fake(['*' => Http::response('', 201)]);
        $order->fresh()->cancel('Se nos acabó la leche', $this->admin->id);
        $this->assertSame(['title' => 'Tu pedido se canceló', 'body' => 'Motivo: Se nos acabó la leche'], array_intersect_key($this->payloadTo('ana', $phone), ['title' => 1, 'body' => 1]));
    }

    public function test_the_staff_hears_when_a_customer_cancels(): void
    {
        WebPushTest::configureKeys();
        $phone = WebPushTest::phone();
        PushSubscription::fromBrowser(['endpoint' => 'https://fcm.googleapis.com/fcm/send/enrique'] + $phone['subscription'])
            ->forceFill(['user_id' => $this->admin->id])->save();
        Http::fake(['*' => Http::response('', 201)]);
        $order = $this->placed();

        Http::fake(['*' => Http::response('', 201)]);
        $this->postJson("/pedido/{$order->public_token}/cancelar")->assertOk();
        $this->assertSame('Cancelaron el pedido '.$order->code, $this->payloadTo('enrique', $phone)['title']);
    }

    public function test_orders_taken_in_the_admin_send_no_avisos(): void
    {
        WebPushTest::configureKeys();
        $phone = WebPushTest::phone();
        PushSubscription::fromBrowser(['endpoint' => 'https://fcm.googleapis.com/fcm/send/enrique'] + $phone['subscription'])
            ->forceFill(['user_id' => $this->admin->id])->save();
        Http::fake();

        $this->actingAs($this->admin);
        $order = OrderBook::save(['source' => 'panel'], [['variant_id' => $this->variant('Americano')->id, 'qty' => 1, 'unit_price' => 30]]);
        $order->markReady();
        $order->markDelivered();
        Http::assertNothingSent();
        $this->assertNull($order->public_token);
        $this->assertNull($order->trackingUrl());
    }

    public function test_without_keys_ordering_works_and_avisos_are_not_offered(): void
    {
        config(['cafe.push.public_key' => '', 'cafe.push.private_key' => '']);
        $order = $this->placed();
        $order->markReady();
        Http::assertNothingSent();

        $this->get($order->trackingUrl())->assertOk()->assertSee('"pushKey":null', false);
        $this->postJson("/pedido/{$order->public_token}/avisos", ['subscription' => []])->assertStatus(422);

        $this->actingAs($this->admin)->get('/admin/pedidos')->assertOk()->assertDontSee('data-arcana-bell', false);
    }

    public function test_avisos_only_for_real_push_services_and_a_few_phones(): void
    {
        WebPushTest::configureKeys();
        $order = $this->placed();
        $phone = WebPushTest::phone();

        $this->postJson("/pedido/{$order->public_token}/avisos", ['subscription' => ['endpoint' => 'https://intranet.local/x'] + $phone['subscription']])->assertStatus(422);
        foreach (range(1, 5) as $i) {
            $this->subscribe($order, "https://fcm.googleapis.com/fcm/send/{$i}", $phone);
        }
        $this->postJson("/pedido/{$order->public_token}/avisos", ['subscription' => ['endpoint' => 'https://fcm.googleapis.com/fcm/send/6'] + $phone['subscription']])->assertStatus(422);

        $this->postJson("/pedido/{$order->public_token}/avisos/quitar", ['endpoint' => 'https://fcm.googleapis.com/fcm/send/1'])->assertOk();
        $this->assertSame(4, $order->pushSubscriptions()->count());
    }

    public function test_the_bell_turns_off_and_keeps_a_phone_that_follows_its_own_order(): void
    {
        WebPushTest::configureKeys();
        $phone = WebPushTest::phone();
        $endpoint = 'https://fcm.googleapis.com/fcm/send/enrique';
        Http::fake(['*' => Http::response('', 201)]);

        $this->actingAs($this->admin)->postJson('/admin/avisos', ['subscription' => ['endpoint' => $endpoint] + $phone['subscription']])->assertOk();
        $this->postJson('/admin/avisos/estado', ['endpoint' => $endpoint])->assertJson(['on' => true]);
        $this->get('/admin/pedidos')->assertOk()->assertSee('data-arcana-bell', false);

        // Enrique also ordered from his phone
        $order = $this->placed();
        $this->subscribe($order, $endpoint, $phone);

        $this->postJson('/admin/avisos/quitar', ['endpoint' => $endpoint])->assertOk();
        $this->postJson('/admin/avisos/estado', ['endpoint' => $endpoint])->assertJson(['on' => false]);
        $this->assertNull(PushSubscription::sole()->user_id, 'still follows his own order');

        auth()->logout();
        $this->postJson('/admin/avisos', ['subscription' => []])->assertUnauthorized();
    }

    public function test_old_follows_and_unused_phones_are_cleaned_up(): void
    {
        WebPushTest::configureKeys();
        $phone = WebPushTest::phone();
        $order = $this->placed();
        $this->subscribe($order, 'https://fcm.googleapis.com/fcm/send/ana', $phone);
        PushSubscription::fromBrowser(['endpoint' => 'https://fcm.googleapis.com/fcm/send/enrique'] + $phone['subscription'])
            ->forceFill(['user_id' => $this->admin->id])->save();

        $this->travel(3)->days();
        $this->assertSame(0, OrderAlerts::prune(), 'an open order is still followed');

        $order->markDelivered();
        $this->travel(3)->days();
        $this->assertSame(1, OrderAlerts::prune());
        $this->assertSame(['enrique'], PushSubscription::pluck('endpoint')->map(fn ($e) => basename($e))->all(), 'staff phones stay');
    }

    public function test_the_admin_shows_where_an_order_came_from(): void
    {
        $order = $this->placed();
        $this->actingAs($this->admin);

        Livewire::test(ListOrders::class)->assertSee('En línea · 314 123 4567')->assertSee($order->code);
        Livewire::test(ViewOrder::class, ['record' => $order->getRouteKey()])
            ->assertSee('En línea')
            ->assertSee('314 123 4567')
            ->assertSee('Sin avisos');
    }

    public function test_service_worker_install_guide_and_manifest(): void
    {
        $sw = $this->get('/sw.js')->assertOk()
            ->assertHeader('Service-Worker-Allowed', '/')
            ->assertSee("addEventListener('push'", false)
            ->assertSee("addEventListener('notificationclick'", false);
        $this->assertStringStartsWith('application/javascript', $sw->headers->get('Content-Type'));
        $this->assertSame([], $sw->headers->getCookies());

        $this->get('/instalar')->assertOk()
            ->assertSee('Instala la app')
            ->assertSee('Agregar a inicio')
            ->assertSee('Instalar app')
            ->assertSee('iOS 16.4');
        $this->get('/')->assertSee('href="'.route('install').'"', false);

        $this->get('/site.webmanifest')->assertJson(['scope' => '/', 'start_url' => '/', 'id' => '/', 'display' => 'standalone']);

        // Installed from a customer's link, the app opens on that link
        $path = '/pedir/'.$this->ana->order_key;
        $this->get($path.'/app.webmanifest')->assertOk()
            ->assertHeader('Content-Type', 'application/manifest+json')
            ->assertJson(['scope' => '/', 'start_url' => $path, 'id' => $path, 'display' => 'standalone']);
        $this->get('/pedir/'.str_repeat('x', 40).'/app.webmanifest')->assertNotFound();
    }

    /** The aviso the fake push service got for an endpoint ending in $name, decrypted as the phone would */
    private function payloadTo(string $name, array $phone): array
    {
        $sent = Http::recorded(fn (HttpRequest $request) => str_ends_with($request->url(), '/'.$name));
        $this->assertCount(1, $sent, "one aviso to {$name}");

        return json_decode(WebPushTest::decrypt($sent->first()[0]->body(), $phone), true);
    }
}
