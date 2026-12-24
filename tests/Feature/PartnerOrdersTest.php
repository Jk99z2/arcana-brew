<?php

namespace Tests\Feature;

use App\Filament\Pages\AvisosPedidos;
use App\Filament\Resources\Customers\CustomerResource;
use App\Filament\Resources\Customers\Pages\EditCustomer;
use App\Filament\Resources\Customers\Pages\ListCustomers;
use App\Filament\Resources\Orders\Pages\ViewOrder;
use App\Models\Customer;
use App\Models\MenuItemVariant;
use App\Models\Order;
use App\Models\User;
use App\Support\OrderBook;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * 1.19.0: online ordering only for customers switched on in Clientes (their own link), and
 * Avisos de pedidos, the live list of new online orders in the admin.
 */
class PartnerOrdersTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->admin = User::factory()->create(['name' => 'Enrique']);
        $this->withoutDefer();
        Http::preventStrayRequests();
    }

    private function order(Customer $customer, array $data = []): \Illuminate\Testing\TestResponse
    {
        $americano = MenuItemVariant::whereRelation('menuItem', 'name', 'Americano')->where('container', 'vaso')->where('available', true)->firstOrFail();

        return $this->postJson('/pedido', $data + ['key' => $customer->order_key, 'lines' => [['id' => $americano->id, 'qty' => 2]]]);
    }

    private function placed(Customer $customer): Order
    {
        $this->order($customer)->assertCreated();

        return Order::latest('id')->firstOrFail();
    }

    public function test_only_customers_switched_on_get_a_link_that_works(): void
    {
        $ana = Customer::create(['name' => 'Ana López', 'phone' => '3141234567'])->refresh();
        $this->assertFalse($ana->online_ordering);
        $this->assertNull($ana->order_key, 'no link until ordering is switched on');
        $this->assertNull($ana->orderUrl());

        $ana->update(['online_ordering' => true]);
        $key = $ana->order_key;
        $this->assertSame(40, strlen($key));
        $this->get($ana->orderUrl())->assertOk()->assertSee('Hacer mi pedido');
        $this->order($ana)->assertCreated();

        // Switched off: the link stops working, the page and the order alike
        $ana->update(['online_ordering' => false]);
        $this->get('/pedir/'.$key)->assertNotFound();
        $this->order($ana)->assertForbidden()
            ->assertJson(['message' => 'Esta liga para pedir ya no funciona. Pídenos una nueva o manda tu pedido por WhatsApp.']);

        // Back on: the same link works again
        $ana->update(['online_ordering' => true]);
        $this->assertSame($key, $ana->fresh()->order_key);
        $this->get('/pedir/'.$key)->assertOk();

        // An inactive customer can't order either
        $ana->update(['active' => false]);
        $this->get('/pedir/'.$key)->assertNotFound();
        $this->order($ana)->assertForbidden();
        $ana->update(['active' => true]);

        // «Cambiar liga»: the old one stops working at once
        $ana->renewOrderKey();
        $this->assertNotSame($key, $ana->order_key);
        $this->get('/pedir/'.$key)->assertNotFound();
        $this->get($ana->orderUrl())->assertOk();

        $this->assertSame(1, Order::count());
    }

    public function test_without_a_good_key_nobody_orders(): void
    {
        $this->postJson('/pedido', ['lines' => [['id' => 1, 'qty' => 1]]])->assertForbidden();
        $this->postJson('/pedido', ['key' => str_repeat('a', 40), 'lines' => [['id' => 1, 'qty' => 1]]])->assertForbidden();
        $this->postJson('/pedido', ['key' => ['x'], 'lines' => [['id' => 1, 'qty' => 1]]])->assertForbidden();
        // A customer's name and phone are not enough
        Customer::create(['name' => 'Ana López', 'phone' => '3141234567', 'online_ordering' => true]);
        $this->postJson('/pedido', ['name' => 'Ana López', 'phone' => '3141234567', 'lines' => [['id' => 1, 'qty' => 1]]])->assertForbidden();
        $this->assertSame(0, Order::count());
    }

    public function test_clientes_switch_shows_the_link_to_copy_and_send(): void
    {
        $this->actingAs($this->admin);
        $ana = Customer::create(['name' => 'Ana López', 'phone' => '3141234567']);

        Livewire::test(EditCustomer::class, ['record' => $ana->id])
            ->assertSee('Puede pedir en línea')
            ->assertActionHidden('orderLink')
            ->set('data.online_ordering', true)
            ->call('save')
            ->assertHasNoErrors();
        $ana->refresh();
        $this->assertTrue($ana->canOrderOnline());

        Livewire::test(EditCustomer::class, ['record' => $ana->id])
            ->assertSee($ana->orderUrl())
            ->assertActionVisible('orderLink')
            ->mountAction('orderLink')
            ->assertMountedActionModalSee(['Liga para pedir de Ana López', $ana->orderUrl(), 'Mandar por WhatsApp']);

        $wa = CustomerResource::whatsAppLink($ana);
        $this->assertStringStartsWith('https://wa.me/523141234567?text=', $wa);
        $this->assertStringContainsString(rawurlencode($ana->orderUrl()), $wa);

        $old = $ana->order_key;
        Livewire::test(EditCustomer::class, ['record' => $ana->id])->callAction('renewOrderLink');
        $this->assertNotSame($old, $ana->fresh()->order_key);

        // The table: switch it on or off in one tap, and filter by it
        $luis = Customer::create(['name' => 'Luis', 'phone' => '3149876543']);
        Livewire::test(ListCustomers::class)
            ->call('updateTableColumnState', 'online_ordering', (string) $luis->id, true)
            ->filterTable('online_ordering', true)
            ->assertCanSeeTableRecords([$ana, $luis->fresh()]);
        $this->assertNotNull($luis->fresh()->orderUrl());
    }

    public function test_the_card_page_offers_the_link_to_a_customer_who_can_order(): void
    {
        $ana = Customer::create(['name' => 'Ana López', 'phone' => '3141234567']);
        $ana->forceFill(['pin' => '123456', 'registered_at' => now()])->save();

        $this->post('/tarjeta/entrar', ['phone' => '3141234567', 'pin' => '123456'])->assertRedirect();
        $this->get('/tarjeta')->assertOk()->assertDontSee('Hacer un pedido');

        $ana->update(['online_ordering' => true]);
        app('auth')->forgetGuards();
        $this->get('/tarjeta')->assertOk()->assertSee('Hacer un pedido')->assertSee($ana->fresh()->orderUrl());
    }

    public function test_avisos_lists_new_online_orders_until_someone_sees_them(): void
    {
        $ana = Customer::create(['name' => 'Ana López', 'phone' => '3141234567', 'online_ordering' => true]);
        $luis = Customer::create(['name' => 'Luis Pérez', 'phone' => '3149876543', 'online_ordering' => true]);
        $first = $this->placed($ana);
        $this->travel(1)->minutes();
        $second = $this->placed($luis);
        $before = $second->fresh()->updated_at;

        // An order taken in the admin is not an aviso
        $this->actingAs($this->admin);
        $americano = MenuItemVariant::whereRelation('menuItem', 'name', 'Americano')->where('container', 'vaso')->firstOrFail();
        $panel = OrderBook::save(['customer_name' => 'Mostrador', 'source' => 'panel'], [['variant_id' => $americano->id, 'qty' => 1, 'unit_price' => 30]]);

        $this->assertSame('2', AvisosPedidos::getNavigationBadge());
        $this->get(AvisosPedidos::getUrl())->assertOk()
            ->assertSee('Avisos de pedidos')
            ->assertSee('2 pedidos nuevos sin ver.')
            ->assertSee('data-arcana-unseen="2"', false)
            ->assertSee('wire:poll.5s', false);

        Livewire::test(AvisosPedidos::class)
            ->assertCanSeeTableRecords([$second, $first], inOrder: true)
            ->assertCanNotSeeTableRecords([$panel])
            ->assertSee('Ana López')
            ->assertSee('2 × Americano · Vaso frío')
            ->assertSee('arcana-unseen')
            ->assertTableActionVisible('see', $second)
            ->callTableAction('see', $second)
            ->assertTableActionHidden('see', $second)
            ->assertSee('1 pedido nuevo sin ver.');

        $second->refresh();
        $this->assertSame($this->admin->id, $second->seen_by);
        $this->assertEquals($before, $second->updated_at, 'seeing an order does not change it');
        $this->assertSame('1', AvisosPedidos::getNavigationBadge());

        // Listo from the list, like in Pedidos
        Livewire::test(AvisosPedidos::class)->callTableAction('ready', $first);
        $this->assertSame('listo', $first->fresh()->status);

        // «Marcar todo como visto»
        Livewire::test(AvisosPedidos::class)
            ->assertTableActionVisible('seeAll')
            ->callTableAction('seeAll')
            ->assertSee('Todo visto.');
        $this->assertSame(0, Order::unseen()->count());
        $this->assertNull(AvisosPedidos::getNavigationBadge());
    }

    public function test_opening_an_order_marks_it_seen(): void
    {
        $ana = Customer::create(['name' => 'Ana López', 'phone' => '3141234567', 'online_ordering' => true]);
        $a = $this->placed($ana);
        $b = $this->placed($ana);
        $this->actingAs($this->admin);

        // From the list (tapping the row does the same)
        Livewire::test(AvisosPedidos::class)
            ->callTableAction('open', $a)
            ->assertRedirect(url('/admin/pedidos/'.$a->id));
        $this->assertNotNull($a->fresh()->seen_at);

        // From the order's page, as when tapping the «Pedido nuevo» aviso
        Livewire::test(ViewOrder::class, ['record' => $b->getRouteKey()]);
        $this->assertSame($this->admin->id, $b->fresh()->seen_by);
    }

    public function test_avisos_shows_the_last_days_only(): void
    {
        $ana = Customer::create(['name' => 'Ana López', 'phone' => '3141234567', 'online_ordering' => true]);
        $old = $this->placed($ana);
        $old->markDelivered();
        $this->travel(AvisosPedidos::DAYS + 1)->days();
        $new = $this->placed($ana);

        $this->actingAs($this->admin);
        Livewire::test(AvisosPedidos::class)
            ->assertCanSeeTableRecords([$new])
            ->assertCanNotSeeTableRecords([$old]);
    }

    public function test_update_counts_earlier_online_orders_as_seen_and_switches_nobody_on(): void
    {
        // Only this migration (later ones don't touch these columns)
        $this->artisan('migrate:rollback', ['--path' => 'database/migrations/2026_12_24_100000_add_partner_ordering_and_order_seen.php'])->assertSuccessful();
        $customer = DB::table('customers')->insertGetId(['name' => 'Ana López', 'phone' => '3141234567', 'qr_token' => str_repeat('q', 64), 'created_at' => now(), 'updated_at' => now()]);
        foreach (['web' => 'A-1223-WEB', 'panel' => 'A-1223-PNL'] as $source => $code) {
            DB::table('orders')->insert(['code' => $code, 'customer_id' => $customer, 'source' => $source, 'status' => 'nuevo', 'total' => 30, 'paid' => 0, 'created_at' => '2026-12-23 10:00:00', 'updated_at' => '2026-12-23 10:00:00']);
        }

        $this->artisan('migrate')->assertSuccessful();

        $this->assertSame('2026-12-23 10:00:00', (string) Order::where('source', 'web')->value('seen_at'));
        $this->assertNull(Order::where('source', 'panel')->value('seen_at'));
        $this->assertFalse(Customer::sole()->online_ordering, 'nobody can order online until switched on');
        $this->assertNull(Customer::sole()->order_key);
    }
}
