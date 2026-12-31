<?php

namespace Tests\Feature;

use App\Filament\Pages\ManageSite;
use App\Filament\Resources\Customers\Pages\EditCustomer;
use App\Filament\Resources\Customers\Pages\ListCustomers;
use App\Filament\Resources\Customers\RelationManagers\OrdersRelationManager;
use App\Filament\Resources\Orders\Pages\CreateOrder;
use App\Filament\Resources\Orders\Pages\EditOrder;
use App\Filament\Resources\Orders\Pages\ListOrders;
use App\Filament\Resources\Orders\Pages\ViewOrder;
use App\Models\Customer;
use App\Models\MenuItem;
use App\Models\MenuItemVariant;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Revision;
use App\Models\User;
use App\Support\OrderBook;
use App\Support\OrderTotals;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Tests\TestCase;

class OrdersTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->admin = User::factory()->create(['name' => 'Enrique']);
    }

    /** A presentación of the seeded Arcana menu */
    private function variant(string $product, string $container, ?string $temperature = 'frio'): MenuItemVariant
    {
        return MenuItemVariant::whereRelation('menuItem', 'name', $product)
            ->where('container', $container)
            ->where('temperature', $temperature)
            ->firstOrFail();
    }

    private function order(array $lines, array $data = [], bool $delivered = false): Order
    {
        $this->actingAs($this->admin);

        return OrderBook::save($data + ['source' => 'panel'], $lines, null, $delivered);
    }

    private function lineKey($component, int $variantId): string
    {
        foreach ($component->get('lines') as $key => $line) {
            if (($line['variant_id'] ?? null) === $variantId) {
                return $key;
            }
        }
        $this->fail("No line for presentación {$variantId}");
    }

    public function test_the_app_runs_on_mexico_city_time(): void
    {
        $this->assertSame('America/Mexico_City', config('app.timezone'));
        $this->assertSame('America/Mexico_City', date_default_timezone_get());
    }

    public function test_guests_are_sent_to_login(): void
    {
        foreach (['/admin/pedidos', '/admin/pedidos/nuevo', '/admin/clientes', '/admin/clientes/create'] as $url) {
            $this->get($url)->assertRedirect('/admin/login');
        }
    }

    public function test_pages_load(): void
    {
        $order = $this->order([['variant_id' => $this->variant('Americano', 'vaso')->id, 'qty' => 2, 'unit_price' => 30]], ['customer_name' => 'Rosa']);

        $this->get('/admin/pedidos')->assertOk()->assertSee('Nuevo pedido')->assertSee($order->code)->assertSee('2 × Americano · Vaso frío');
        $this->get('/admin/pedidos/nuevo')->assertOk()
            ->assertSee('Cold brew latte caramelo')->assertSee('Botella fría')->assertSee('$50')
            ->assertSee('Entregado y pagado')
            ->assertDontSee('Vaso de papel caliente'); // switched off until "Mostrar apagados"
        $this->get("/admin/pedidos/{$order->id}")->assertOk()->assertSee('Pedido '.$order->code)->assertSee('Rosa')->assertSee('$60');
        $this->get("/admin/pedidos/{$order->id}/editar")->assertOk()->assertSee('Editar pedido '.$order->code);
        $this->get('/admin/clientes')->assertOk()->assertSee('Aún no hay clientes');
        $this->get('/admin/clientes/create')->assertOk();
    }

    public function test_caja_adds_presentaciones_and_saves_the_order_with_price_and_cost_copies(): void
    {
        $this->actingAs($this->admin);
        $bottle = $this->variant('Cold brew latte caramelo', 'pet');
        $cup = $this->variant('Latte vainilla', 'vaso');
        $revisions = Revision::count();

        $page = Livewire::test(CreateOrder::class)
            ->call('addVariant', $bottle->id)
            ->call('addVariant', $bottle->id)
            ->call('addVariant', $cup->id);

        $lines = $page->get('lines');
        $this->assertCount(2, $lines);
        $this->assertSame(2, $lines[$this->lineKey($page, $bottle->id)]['qty']);
        $page->assertSee('$140'); // 2 × 50 + 40

        // Thermo sold as the cup item at a hand-edited price
        $cupKey = $this->lineKey($page, $cup->id);
        $page->set("lines.{$cupKey}.unit_price", '50')
            ->assertSee('Precio cambiado a mano')
            ->fillForm(['customer_name' => 'Luis', 'source' => 'whatsapp', 'notes' => 'En termo'])
            ->call('save')
            ->assertHasNoErrors()
            ->assertNotified('Pedido registrado: '.Order::first()->code)
            ->assertRedirect('/admin/pedidos/nuevo');

        $order = Order::with('items')->sole();
        $this->assertMatchesRegularExpression('/^A-\d{4}-[2-9A-HJKMNP-Z]{2}$/', $order->code);
        $this->assertSame(now()->format('md'), substr($order->code, 2, 4));
        $this->assertSame('nuevo', $order->status);
        $this->assertSame('whatsapp', $order->source);
        $this->assertSame('Luis', $order->customer_name);
        $this->assertSame('En termo', $order->notes);
        $this->assertSame($this->admin->id, $order->created_by);
        $this->assertSame('150.00', $order->total);
        $this->assertNull($order->delivered_at);

        [$first, $second] = $order->items->all();
        $this->assertSame(['Cold brew latte caramelo', 'pet', 'frio', 2, '50.00', '50.00', '22.63', '100.00'],
            [$first->name, $first->container, $first->temperature, $first->qty, $first->list_price, $first->unit_price, $first->unit_cost, $first->line_total]);
        $this->assertSame(['Latte vainilla', '40.00', '50.00', '19.93', '50.00'],
            [$second->name, $second->list_price, $second->unit_price, $second->unit_cost, $second->line_total]);
        $this->assertFalse($first->priceEdited());
        $this->assertTrue($second->priceEdited());

        // Orders aren't in the Historial
        $this->assertSame($revisions, Revision::count());

        // A later menu change doesn't touch the order
        $bottle->update(['price' => 55, 'cost' => 25]);
        $this->assertSame(['50.00', '22.63'], [$first->fresh()->unit_price, $first->fresh()->unit_cost]);
        $this->assertSame('150.00', $order->fresh()->total);
    }

    public function test_counter_sale_is_saved_as_delivered_in_one_step(): void
    {
        $this->actingAs($this->admin);
        $this->travelTo(Carbon::parse('2026-12-21 10:15', 'America/Mexico_City'));

        Livewire::test(CreateOrder::class)
            ->call('addVariant', $this->variant('Americano', 'vaso')->id)
            ->call('saveDelivered')
            ->assertHasNoErrors()
            ->assertNotified('Entregado, paga después: '.Order::first()->code);

        $order = Order::sole();
        $this->assertSame('entregado', $order->status);
        $this->assertSame('2026-12-21 10:15', $order->delivered_at->format('Y-m-d H:i'));
        $this->assertNull($order->customer_name);
        $this->assertSame('Sin nombre', $order->customerLabel());
        $this->assertSame(1, Order::sold()->count());
    }

    public function test_caja_quantity_buttons_and_remove(): void
    {
        $this->actingAs($this->admin);
        $id = $this->variant('Americano', 'vaso')->id;

        $page = Livewire::test(CreateOrder::class)->call('addVariant', $id);
        $key = $this->lineKey($page, $id);
        $page->call('increment', $key)->call('increment', $key)->assertSet("lines.{$key}.qty", 3)
            ->call('decrement', $key)->assertSet("lines.{$key}.qty", 2)
            ->call('decrement', $key)->call('decrement', $key)->assertSet('lines', []);

        // Edited price + same presentación again = its own line at the menu price
        $page->call('addVariant', $id);
        $key = $this->lineKey($page, $id);
        $page->set("lines.{$key}.unit_price", '25')->call('addVariant', $id);
        $this->assertCount(2, $page->get('lines'));
        $page->call('resetPrice', $key)->assertSet("lines.{$key}.unit_price", '30.00')
            ->call('removeLine', $key);
        $this->assertCount(1, $page->get('lines'));
    }

    public function test_caja_refuses_an_empty_order_and_bad_prices(): void
    {
        $this->actingAs($this->admin);

        Livewire::test(CreateOrder::class)->call('save')->assertHasErrors(['lines']);

        $id = $this->variant('Americano', 'vaso')->id;
        $page = Livewire::test(CreateOrder::class)->call('addVariant', $id);
        $page->set('lines.'.$this->lineKey($page, $id).'.unit_price', '-5')->call('save')->assertHasErrors(['lines.0.unit_price']);
        $page->set('lines.'.$this->lineKey($page, $id).'.unit_price', '12.345')->call('save')->assertHasErrors(['lines.0.unit_price']);
        $page->set('lines.'.$this->lineKey($page, $id).'.unit_price', 'abc')->call('save')->assertHasErrors(['lines.0.unit_price']);

        $this->assertSame(0, Order::count());
        $this->expectException(ValidationException::class);
        OrderBook::save([], [['variant_id' => $id, 'qty' => 100, 'unit_price' => 30]]);
    }

    public function test_caja_shows_switched_off_presentaciones_on_request(): void
    {
        $this->actingAs($this->admin);

        Livewire::test(CreateOrder::class)
            ->assertDontSee('Vaso de papel caliente')
            ->set('showAll', true)
            ->assertSee('Vaso de papel caliente');
    }

    public function test_customer_is_copied_onto_the_order(): void
    {
        $this->actingAs($this->admin);
        $ana = Customer::create(['name' => 'Ana López', 'area' => 'Contabilidad']);
        Customer::create(['name' => 'Beto', 'active' => false]);

        $page = Livewire::test(CreateOrder::class)->assertFormFieldExists('customer_id');
        $page->call('addVariant', $this->variant('Americano', 'vaso')->id)
            ->fillForm(['customer_id' => $ana->id])
            ->call('save')
            ->assertHasNoErrors();

        $order = Order::sole();
        $this->assertSame($ana->id, $order->customer_id);
        $this->assertSame('Ana López', $order->customer_name);

        // Renaming the customer doesn't rewrite past orders
        $ana->update(['name' => 'Ana María López']);
        $this->assertSame('Ana López', $order->fresh()->customer_name);

        // Inactive customers aren't offered; a missing one is refused
        $this->expectException(ValidationException::class);
        OrderBook::save(['customer_id' => 999], [['variant_id' => $this->variant('Americano', 'vaso')->id, 'qty' => 1, 'unit_price' => 30]]);
    }

    public function test_editing_an_open_order_keeps_the_copies_of_its_lines(): void
    {
        $bottle = $this->variant('Cold brew latte natural', 'pet');
        $americano = $this->variant('Americano', 'vaso');
        $order = $this->order([
            ['variant_id' => $bottle->id, 'qty' => 1, 'unit_price' => 45],
            ['variant_id' => $americano->id, 'qty' => 1, 'unit_price' => 30],
        ]);
        $code = $order->code;
        $bottle->update(['price' => 48, 'cost' => 30]);

        $page = Livewire::test(EditOrder::class, ['record' => $order->id]);
        $lines = $page->get('lines');
        $this->assertCount(2, $lines);
        $bottleKey = 'i'.$order->items[0]->id;
        $americanoKey = 'i'.$order->items[1]->id;

        $page->call('increment', $bottleKey)
            ->call('removeLine', $americanoKey)
            ->call('addVariant', $this->variant('Latte natural', 'vaso')->id)
            ->call('save')
            ->assertHasNoErrors()
            ->assertRedirect("/admin/pedidos/{$order->id}");

        $order->refresh()->load('items');
        $this->assertSame($code, $order->code);
        $this->assertCount(2, $order->items);
        $this->assertSame([2, '45.00', '20.32', '90.00'], [$order->items[0]->qty, $order->items[0]->unit_price, $order->items[0]->unit_cost, $order->items[0]->line_total]);
        $this->assertSame(['Latte natural', '40.00'], [$order->items[1]->name, $order->items[1]->unit_price]);
        $this->assertSame('130.00', $order->total);
        $this->assertSame(0, OrderItem::where('name', 'Americano')->count());
    }

    public function test_cancelled_orders_cannot_be_edited_but_delivered_ones_can(): void
    {
        $order = $this->order([['variant_id' => $this->variant('Americano', 'vaso')->id, 'qty' => 1, 'unit_price' => 30]], delivered: true);
        Livewire::test(ViewOrder::class, ['record' => $order->id])->assertActionVisible('edit')->assertActionHidden('deliver');

        $order->cancel('Se registró dos veces', $this->admin->id);
        Livewire::test(EditOrder::class, ['record' => $order->id])->assertRedirect("/admin/pedidos/{$order->id}");
        Livewire::test(ViewOrder::class, ['record' => $order->id])->assertActionHidden('edit');

        $this->expectException(ValidationException::class);
        OrderBook::save([], [['variant_id' => $this->variant('Americano', 'vaso')->id, 'qty' => 2, 'unit_price' => 30]], $order->fresh());
    }

    public function test_status_moves_from_the_table_and_cancel_needs_a_reason(): void
    {
        $id = $this->variant('Americano', 'vaso')->id;
        $a = $this->order([['variant_id' => $id, 'qty' => 1, 'unit_price' => 30]]);
        $b = $this->order([['variant_id' => $id, 'qty' => 2, 'unit_price' => 30]]);

        Livewire::test(ListOrders::class)
            ->callTableAction('ready', $a)
            ->assertNotified("{$a->code} está listo");
        $this->assertSame('listo', $a->fresh()->status);

        Livewire::test(ListOrders::class)->callTableAction('deliver', $a);
        $a->refresh();
        $this->assertSame('entregado', $a->status);
        $this->assertNotNull($a->delivered_at);

        Livewire::test(ListOrders::class)
            ->callTableAction('cancel', $b, data: ['reason' => ''])
            ->assertHasTableActionErrors(['reason' => 'required']);
        $this->assertSame('nuevo', $b->fresh()->status);

        Livewire::test(ListOrders::class)->callTableAction('cancel', $b, data: ['reason' => 'Se registró dos veces']);
        $b->refresh();
        $this->assertSame(['cancelado', 'Se registró dos veces', $this->admin->id], [$b->status, $b->cancel_reason, $b->cancelled_by]);
        $this->assertNotNull($b->cancelled_at);

        // Cancelled orders don't count as sales and can't be delivered
        $this->assertSame([$a->id], Order::sold()->pluck('id')->all());
        Livewire::test(ListOrders::class)->assertTableActionHidden('deliver', $b)->assertTableActionHidden('cancel', $b);
        $this->get("/admin/pedidos/{$b->id}")->assertOk()->assertSee('Se registró dos veces');
    }

    public function test_orders_are_never_deleted(): void
    {
        $order = $this->order([['variant_id' => $this->variant('Americano', 'vaso')->id, 'qty' => 1, 'unit_price' => 30]]);

        Livewire::test(ListOrders::class)->assertTableActionDoesNotExist('delete');
        Livewire::test(ViewOrder::class, ['record' => $order->id])->assertActionDoesNotExist('delete');
        $this->assertFalse(\App\Filament\Resources\Orders\OrderResource::canDelete($order));
    }

    public function test_bulk_delivery_skips_cancelled_orders(): void
    {
        $id = $this->variant('Americano', 'vaso')->id;
        $a = $this->order([['variant_id' => $id, 'qty' => 1, 'unit_price' => 30]]);
        $b = $this->order([['variant_id' => $id, 'qty' => 1, 'unit_price' => 30]]);
        $b->cancel('No vino', $this->admin->id);

        Livewire::test(ListOrders::class)
            ->set('activeTab', 'todos')
            ->callTableBulkAction('deliverMany', [$a, $b])
            ->assertNotified('1 pedido entregado');

        $this->assertSame(['entregado', 'cancelado'], [$a->fresh()->status, $b->fresh()->status]);
    }

    public function test_today_tab_uses_local_time(): void
    {
        $id = $this->variant('Americano', 'vaso')->id;

        // 11:30 p.m. in Manzanillo is already the next day in UTC
        $this->travelTo(Carbon::parse('2026-12-20 23:30', 'America/Mexico_City'));
        $late = $this->order([['variant_id' => $id, 'qty' => 1, 'unit_price' => 30]]);
        $this->travelTo(Carbon::parse('2026-12-19 12:00', 'America/Mexico_City'));
        $yesterday = $this->order([['variant_id' => $id, 'qty' => 1, 'unit_price' => 30]]);
        $this->travelTo(Carbon::parse('2026-12-20 23:45', 'America/Mexico_City'));

        $this->assertSame('1220', substr($late->code, 2, 4));
        Livewire::test(ListOrders::class)
            ->assertCanSeeTableRecords([$late])
            ->assertCanNotSeeTableRecords([$yesterday])
            ->set('activeTab', 'todos')
            ->assertCanSeeTableRecords([$late, $yesterday]);
    }

    public function test_order_code_prefix_comes_from_sitio(): void
    {
        $this->actingAs($this->admin);

        Livewire::test(ManageSite::class)->fillForm(['order_code_prefix' => 'a b'])->call('save')->assertHasFormErrors(['order_code_prefix']);
        Livewire::test(ManageSite::class)->fillForm(['order_code_prefix' => 'ar'])->call('save')->assertHasNoFormErrors();

        $order = $this->order([['variant_id' => $this->variant('Americano', 'vaso')->id, 'qty' => 1, 'unit_price' => 30]]);
        $this->assertStringStartsWith('AR-', $order->code);
        $this->assertSame(1, Order::where('code', $order->code)->count());
    }

    public function test_money_is_added_in_centavos(): void
    {
        $this->assertSame('99.99', OrderTotals::line(3, '33.33'));
        $this->assertSame('0.30', OrderTotals::total([['qty' => 1, 'unit_price' => 0.1], ['qty' => 1, 'unit_price' => 0.2]]));
        $this->assertSame('45.26', OrderTotals::cost([['qty' => 2, 'unit_cost' => '22.63'], ['qty' => 1, 'unit_cost' => null]]));
        $this->assertSame('$1,234.50', OrderTotals::format('1234.5'));
        $this->assertSame('$45', OrderTotals::format('45.00'));
    }

    public function test_customers_with_orders_are_switched_off_not_deleted(): void
    {
        $this->actingAs($this->admin);
        $ana = Customer::create(['name' => 'Ana']);
        $nuevo = Customer::create(['name' => 'Sin pedidos']);
        $this->order([['variant_id' => $this->variant('Americano', 'vaso')->id, 'qty' => 1, 'unit_price' => 30]], ['customer_id' => $ana->id], delivered: true);

        Livewire::test(ListCustomers::class)
            ->assertCanSeeTableRecords([$ana, $nuevo])
            ->assertTableActionHidden('delete', $ana)
            ->assertTableActionVisible('delete', $nuevo)
            ->assertSee('$30');
        Livewire::test(EditCustomer::class, ['record' => $ana->id])->assertActionHidden('delete');

        $this->get("/admin/clientes/{$ana->id}/edit")->assertOk();
        Livewire::test(OrdersRelationManager::class, ['ownerRecord' => $ana, 'pageClass' => EditCustomer::class])
            ->assertCanSeeTableRecords($ana->orders)
            ->assertSee('1 × Americano · Vaso frío');
    }

    public function test_deleting_a_product_keeps_past_order_lines(): void
    {
        $variant = $this->variant('Americano', 'vaso');
        $order = $this->order([['variant_id' => $variant->id, 'qty' => 2, 'unit_price' => 30]], delivered: true);

        MenuItem::where('name', 'Americano')->sole()->delete();

        $item = $order->items()->sole();
        $this->assertNull($item->menu_item_variant_id);
        $this->assertSame(['Americano', 'vaso', '60.00'], [$item->name, $item->container, $item->line_total]);
        $this->get("/admin/pedidos/{$order->id}")->assertOk()->assertSee('2 × Americano · Vaso frío');
    }
}
