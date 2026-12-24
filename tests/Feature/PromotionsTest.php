<?php

namespace Tests\Feature;

use App\Filament\Resources\Orders\Pages\CreateOrder;
use App\Filament\Resources\Orders\Pages\EditOrder;
use App\Filament\Resources\Promotions\Pages\CreatePromotion;
use App\Filament\Resources\Promotions\Pages\EditPromotion;
use App\Models\Customer;
use App\Models\MenuItem;
use App\Models\MenuItemVariant;
use App\Models\Order;
use App\Models\Promotion;
use App\Models\Reward;
use App\Models\User;
use App\Support\Loyalty;
use App\Support\OrderBook;
use App\Support\OrderTotals;
use App\Support\Reports;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Tests\TestCase;

/** Promociones: discounts, 2x1, special prices and cupones, in Pedidos and in pedidos en línea */
class PromotionsTest extends TestCase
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

    /** Seeded prices: Latte vainilla $40, Latte caramelo $45, Americano $30 (vaso); CB latte caramelo $50 (botella) */
    private function variant(string $product, string $container = 'vaso'): MenuItemVariant
    {
        return MenuItemVariant::whereRelation('menuItem', 'name', $product)->where('container', $container)->where('available', true)->firstOrFail();
    }

    private function item(string $name): MenuItem
    {
        return MenuItem::where('name', $name)->firstOrFail();
    }

    private function promo(array $attributes, array $products = []): Promotion
    {
        $promotion = Promotion::create($attributes + ['name' => 'Promo', 'type' => 'percent', 'value' => 10, 'all_items' => $products === []]);
        if ($products !== []) {
            $promotion->menuItems()->sync(array_map(fn ($name) => $this->item($name)->id, $products));
        }

        return $promotion;
    }

    private function order(array $lines, array $data = [], ?Order $order = null, bool $delivered = false): Order
    {
        $this->actingAs($this->admin);

        return OrderBook::save($data + ['source' => 'panel'], array_map(
            fn ($line) => isset($line['variant']) ? ['variant_id' => $line['variant']->id, 'qty' => $line['qty'], 'unit_price' => $line['price'] ?? $line['variant']->price] : $line,
            $lines,
        ), $order, $delivered);
    }

    private function lattes(int $qty = 2): array
    {
        return [['variant' => $this->variant('Latte vainilla'), 'qty' => $qty]];
    }

    // --- Rules ---------------------------------------------------------------------------------

    public function test_two_for_one_makes_the_cheapest_drink_of_each_pair_free(): void
    {
        $this->promo(['name' => '2x1 en lattes', 'type' => 'bogo', 'value' => null, 'buy_qty' => 2, 'pay_qty' => 1], ['Latte vainilla', 'Latte caramelo']);

        $order = $this->order([
            ['variant' => $this->variant('Latte caramelo'), 'qty' => 2],  // $45
            ['variant' => $this->variant('Latte vainilla'), 'qty' => 1],  // $40
            ['variant' => $this->variant('Americano'), 'qty' => 1],       // $30, not in the promo
        ]);

        // Pair 1: caramelo + caramelo → one free ($45); the vainilla is left without a pair
        $this->assertSame('115.00', $order->total);
        $this->assertSame('45.00', $order->discount);
        $this->assertSame('160.00', $order->subtotal());
        $caramelo = $order->items->firstWhere('name', 'Latte caramelo');
        $this->assertSame('45.00', $caramelo->discount);
        $this->assertSame('45.00', $caramelo->line_total);
        $this->assertSame('90.00', $caramelo->gross());
        $this->assertSame(['2x1 en lattes'], $order->promotions->pluck('name')->all());
        $this->assertSame('45.00', $order->promotions->first()->amount);

        // A fourth latte completes the second pair: the vainilla ($40) is free as the cheaper one
        $order = $this->order([['variant' => $this->variant('Latte caramelo'), 'qty' => 2], ['variant' => $this->variant('Latte vainilla'), 'qty' => 2]]);
        $this->assertSame('85.00', $order->discount);
        $this->assertSame('85.00', $order->total);
    }

    public function test_percent_fixed_and_special_price(): void
    {
        $percent = $this->promo(['name' => '10% todo', 'type' => 'percent', 'value' => 10]);
        $order = $this->order([['variant' => $this->variant('Latte caramelo'), 'qty' => 1], ['variant' => $this->variant('Americano'), 'qty' => 1]]);
        $this->assertSame('7.50', $order->discount);
        $this->assertSame('67.50', $order->total);
        $this->assertSame(['4.50', '3.00'], $order->items->pluck('discount')->all(), 'split by price');
        $percent->update(['active' => false]);

        $fixed = $this->promo(['name' => '$50 menos', 'type' => 'fixed', 'value' => 50], ['Americano']);
        $order = $this->order([['variant' => $this->variant('Americano'), 'qty' => 1], ['variant' => $this->variant('Latte vainilla'), 'qty' => 1]]);
        $this->assertSame('30.00', $order->discount, 'never more than its products cost');
        $this->assertSame('40.00', $order->total);
        $fixed->update(['active' => false]);

        $this->promo(['name' => 'Americano a $25', 'type' => 'price', 'value' => 25], ['Americano']);
        $order = $this->order([['variant' => $this->variant('Americano'), 'qty' => 3]]);
        $this->assertSame('15.00', $order->discount);
        $this->assertSame('75.00', $order->total);
    }

    public function test_days_dates_hours_and_minimum(): void
    {
        $promo = $this->promo(['name' => 'Lunes', 'type' => 'percent', 'value' => 50, 'days' => ['1']]);
        $this->assertSame('40.00', $this->order($this->lattes())->total, 'Monday');

        $this->travelTo(Carbon::parse('2026-12-22 09:30', 'America/Mexico_City'));
        $this->assertSame('80.00', $this->order($this->lattes())->total, 'Tuesday: no promo');

        $promo->update(['days' => null, 'starts_on' => '2026-12-23', 'ends_on' => '2026-12-31']);
        $this->assertSame('80.00', $this->order($this->lattes())->total, 'before its dates');
        $this->travelTo(Carbon::parse('2026-12-31 23:00', 'America/Mexico_City'));
        $this->assertSame('40.00', $this->order($this->lattes())->total, 'last day, late at night (Mexico City time)');

        $promo->update(['starts_on' => null, 'ends_on' => null, 'time_from' => '08:00', 'time_until' => '10:00']);
        $this->assertSame('80.00', $this->order($this->lattes())->total, 'after its hours');
        $this->travelTo(Carbon::parse('2027-01-04 08:00', 'America/Mexico_City'));
        $this->assertSame('40.00', $this->order($this->lattes())->total, 'in its hours');

        $promo->update(['min_total' => 100]);
        $this->assertSame('80.00', $this->order($this->lattes())->total, 'below the minimum');
        $this->assertSame('60.00', $this->order($this->lattes(3))->total, '$120 reaches it');

        $this->assertSame('Todos los días · 08:00 a 10:00', $promo->fresh()->whenLabel());
        $promo->update(['days' => ['1', '3'], 'time_from' => null, 'time_until' => null]);
        $this->assertSame('Lunes y miércoles', $promo->fresh()->whenLabel());
    }

    public function test_each_drink_gets_one_promotion_the_one_that_saves_most(): void
    {
        $this->promo(['name' => '2x1 lattes', 'type' => 'bogo', 'value' => null, 'buy_qty' => 2, 'pay_qty' => 1], ['Latte vainilla']);
        $this->promo(['name' => '10% todo', 'type' => 'percent', 'value' => 10]);

        $order = $this->order([['variant' => $this->variant('Latte vainilla'), 'qty' => 2], ['variant' => $this->variant('Americano'), 'qty' => 1]]);

        // 2x1 takes $40 off the lattes; the 10% is left with the Americano only ($3)
        $this->assertSame(['2x1 lattes', '10% todo'], $order->promotions->pluck('name')->all());
        $this->assertSame('43.00', $order->discount);
        $this->assertSame('67.00', $order->total);
    }

    public function test_hand_edited_prices_free_coffees_and_sin_promociones_get_nothing(): void
    {
        $this->promo(['name' => '50%', 'type' => 'percent', 'value' => 50]);

        // A thermo recorded as the bottle at a price changed by hand
        $thermo = $this->order([['variant' => $this->variant('Cold brew latte caramelo', 'pet'), 'qty' => 1, 'price' => 55]]);
        $this->assertSame('55.00', $thermo->total);

        $off = $this->order($this->lattes(), ['promos_off' => true]);
        $this->assertSame('80.00', $off->total);
        $this->assertTrue($off->promos_off);

        // A free coffee from the tarjeta
        $ana = Customer::create(['name' => 'Ana', 'phone' => '3141234567']);
        $reward = Reward::create(['customer_id' => $ana->id, 'type' => 'free_coffee', 'period' => 1]);
        $free = Loyalty::redeem($reward, $this->variant('Latte caramelo')->id, $this->admin->id);
        $this->assertSame('0.00', $free->total);
        $this->assertSame(0, $free->promotions()->count());
    }

    public function test_an_edited_order_keeps_its_day_and_its_coupon(): void
    {
        $this->promo(['name' => 'Lunes 50%', 'type' => 'percent', 'value' => 50, 'days' => ['1']]);
        $order = $this->order($this->lattes(), ['coupon_code' => null]);
        $this->assertSame('40.00', $order->total);

        // Edited on Tuesday: still a Monday order
        $this->travelTo(Carbon::parse('2026-12-22 12:00', 'America/Mexico_City'));
        $item = $order->items->first();
        $order = $this->order([['item_id' => $item->id, 'qty' => 3, 'unit_price' => '40.00']], [], $order);
        $this->assertSame('60.00', $order->total);
    }

    // --- Cupones -------------------------------------------------------------------------------

    public function test_coupons_apply_only_with_their_code_and_stop_the_save_when_they_cant(): void
    {
        $coupon = $this->promo(['name' => 'Cupón amigo', 'type' => 'fixed', 'value' => 20, 'code' => ' amigo 20 ', 'max_uses' => 1]);
        $this->assertSame('AMIGO20', $coupon->code);

        $this->assertSame('80.00', $this->order($this->lattes())->total, 'without the code');

        $first = $this->order($this->lattes(), ['coupon_code' => 'amigo20']);
        $this->assertSame('60.00', $first->total);
        $this->assertSame('AMIGO20', $first->coupon_code);
        $this->assertSame('Cupón amigo (cupón AMIGO20)', $first->promotions->first()->label());

        try {
            $this->order($this->lattes(), ['coupon_code' => 'AMIGO20']);
            $this->fail('A used-up coupon must stop the save');
        } catch (ValidationException $e) {
            $this->assertSame('El cupón AMIGO20 ya se usó todas las veces que permite.', $e->errors()['coupon'][0]);
        }
        $this->assertSame(2, Order::count(), 'nothing saved');

        // Cancelling the order that used it gives the use back
        $first->cancel('Error', $this->admin->id);
        $this->assertSame('60.00', $this->order($this->lattes(), ['coupon_code' => 'AMIGO20'])->total);

        foreach ([
            'NOEXISTE' => 'No existe el cupón NOEXISTE.',
        ] as $code => $message) {
            try {
                $this->order($this->lattes(), ['coupon_code' => $code]);
                $this->fail('Unknown coupon');
            } catch (ValidationException $e) {
                $this->assertSame($message, $e->errors()['coupon'][0]);
            }
        }

        $this->promo(['name' => 'Solo en línea', 'type' => 'percent', 'value' => 10, 'code' => 'WEB10', 'channel' => 'online']);
        $this->expectException(ValidationException::class);
        $this->order($this->lattes(), ['coupon_code' => 'WEB10']);
    }

    public function test_a_coupon_for_other_products_says_so(): void
    {
        $this->promo(['name' => '2x1 americanos', 'type' => 'bogo', 'value' => null, 'buy_qty' => 2, 'pay_qty' => 1, 'code' => 'DOBLE'], ['Americano']);

        try {
            $this->order($this->lattes(), ['coupon_code' => 'DOBLE']);
            $this->fail('A coupon that takes nothing off must say so');
        } catch (ValidationException $e) {
            $this->assertSame('El cupón DOBLE no aplica a estos productos (es para Americano).', $e->errors()['coupon'][0]);
        }
    }

    // --- Admin ---------------------------------------------------------------------------------

    public function test_promociones_pages_and_form(): void
    {
        $this->actingAs($this->admin);
        $this->get('/admin/promociones')->assertOk()->assertSee('Aún no hay promociones')->assertSee('Una bebida recibe una sola promoción');
        $this->get('/admin/promociones/nueva')->assertOk();

        Livewire::test(CreatePromotion::class)
            ->fillForm([
                'name' => '2x1 lattes los lunes',
                'type' => 'bogo',
                'buy_qty' => 2,
                'pay_qty' => 1,
                'all_items' => false,
                'menuItems' => [$this->item('Latte vainilla')->id, $this->item('Latte caramelo')->id],
                'days' => ['1'],
                'code' => 'lunes2x1',
                'channel' => 'all',
                'active' => true,
            ])
            ->call('create')
            ->assertHasNoFormErrors();

        $promo = Promotion::firstOrFail();
        $this->assertSame('LUNES2X1', $promo->code);
        $this->assertSame('2x1', $promo->summary());
        $this->assertSame('Latte vainilla, Latte caramelo', $promo->itemsLabel());
        $this->assertSame('now', $promo->status());

        // Same code in other letters: taken
        Livewire::test(CreatePromotion::class)
            ->fillForm(['name' => 'Otra', 'type' => 'percent', 'value' => 10, 'all_items' => true, 'code' => 'Lunes2x1', 'channel' => 'all'])
            ->call('create')
            ->assertHasFormErrors(['code']);

        // 2x1 needs Paga below Lleva; products when not the whole menu
        Livewire::test(CreatePromotion::class)
            ->fillForm(['name' => 'Mal', 'type' => 'bogo', 'buy_qty' => 2, 'pay_qty' => 2, 'all_items' => false, 'menuItems' => [], 'channel' => 'all'])
            ->call('create')
            ->assertHasFormErrors(['pay_qty', 'menuItems']);

        Livewire::test(EditPromotion::class, ['record' => $promo->id])
            ->fillForm(['active' => false])
            ->call('save')
            ->assertHasNoFormErrors();
        $this->assertSame('off', $promo->fresh()->status());

        $this->order($this->lattes());
        $this->get('/admin/promociones')->assertOk()->assertSee('2x1 lattes los lunes')->assertSee('LUNES2X1')->assertSee('Apagada');
    }

    public function test_the_caja_shows_the_discount_takes_a_coupon_and_charges_the_net_total(): void
    {
        $this->actingAs($this->admin);
        $this->promo(['name' => '2x1 lattes', 'type' => 'bogo', 'value' => null, 'buy_qty' => 2, 'pay_qty' => 1], ['Latte vainilla']);
        $this->promo(['name' => 'Cupón', 'type' => 'fixed', 'value' => 10, 'code' => 'DIEZ']);
        $latte = $this->variant('Latte vainilla');
        $americano = $this->variant('Americano');

        $page = Livewire::test(CreateOrder::class)
            ->call('addVariant', $latte->id)
            ->call('addVariant', $latte->id)
            ->call('addVariant', $americano->id)
            ->assertSee('Hoy aplica: 2x1 lattes.')
            ->assertSee('2x1 lattes')
            ->assertSee('−$40')
            ->assertSee('Subtotal')
            ->assertSee('$110');
        $this->assertSame('70.00', $page->instance()->cartTotal());

        $page->set('coupon', 'nada')->assertSee('No existe el cupón NADA.');
        $page->set('coupon', 'diez')->assertSee('Cupón')->assertSee('$60');

        $page->call('savePaid')->assertHasNoErrors();
        $order = Order::latest('id')->firstOrFail();
        $this->assertSame('60.00', $order->total);
        $this->assertSame('50.00', $order->discount);
        $this->assertSame('DIEZ', $order->coupon_code);
        $this->assertSame('pagado', $order->paymentStatus());
        $this->assertSame('60.00', $order->payments()->firstOrFail()->amount);

        $this->get("/admin/pedidos/{$order->id}")->assertOk()
            ->assertSee('2x1 lattes — −$40')
            ->assertSee('Cupón (cupón DIEZ) — −$10')
            ->assertSee('Subtotal $110');

        // «Sin promociones» on an open order
        $open = $this->order($this->lattes());
        Livewire::test(EditOrder::class, ['record' => $open->id])
            ->set('promosOff', true)
            ->assertDontSee('Hoy aplica')
            ->call('save')
            ->assertHasNoErrors();
        $this->assertSame('80.00', $open->fresh()->total);
    }

    public function test_reports_list_what_each_promotion_took_off(): void
    {
        $this->promo(['name' => '2x1 lattes', 'type' => 'bogo', 'value' => null, 'buy_qty' => 2, 'pay_qty' => 1], ['Latte vainilla']);
        $this->order($this->lattes(), [], null, true);
        $this->order($this->lattes(4), [], null, true);
        $this->order($this->lattes(), []); // not delivered: not a sale

        $table = (new Reports(CarbonImmutable::now(), CarbonImmutable::now()))->table('promocion');
        $this->assertSame([['promotion' => '2x1 lattes', 'orders' => 2, 'discount' => 12000]], $table['rows']);
        $this->assertSame(12000, (new Reports(CarbonImmutable::now(), CarbonImmutable::now()))->summary()['sales'], 'sales are net of promos');
    }

    // --- Pedidos en línea ----------------------------------------------------------------------

    private function placeOnline(Customer $partner, array $data = []): \Illuminate\Testing\TestResponse
    {
        return $this->postJson('/pedido', $data + [
            'key' => $partner->order_key,
            'lines' => [['id' => $this->variant('Latte vainilla')->id, 'qty' => 2], ['id' => $this->variant('Americano')->id, 'qty' => 1]],
        ]);
    }

    public function test_online_orders_get_the_promotions_and_a_coupon(): void
    {
        $this->promo(['name' => '2x1 lattes', 'type' => 'bogo', 'value' => null, 'buy_qty' => 2, 'pay_qty' => 1], ['Latte vainilla']);
        $this->promo(['name' => 'Solo en el panel', 'type' => 'percent', 'value' => 50, 'channel' => 'panel']);
        $this->promo(['name' => 'Bienvenida', 'type' => 'fixed', 'value' => 5, 'code' => 'HOLA', 'channel' => 'online']);

        $ana = Customer::create(['name' => 'Ana López', 'phone' => '3141234567', 'online_ordering' => true])->refresh();
        $this->get('/')->assertOk()->assertDontSee('id="customer-coupon"', false);
        $this->get('/pedir/'.$ana->order_key)->assertOk()->assertSee('id="customer-coupon"', false)->assertSee(json_encode(route('order.quote')), false);

        // The preview needs a partner's link too
        $this->postJson('/pedido/cotizar', ['lines' => [['id' => $this->variant('Americano')->id, 'qty' => 1]]])->assertForbidden();

        $this->postJson('/pedido/cotizar', ['key' => $ana->order_key, 'coupon' => 'hola', 'lines' => [['id' => $this->variant('Latte vainilla')->id, 'qty' => 2], ['id' => $this->variant('Americano')->id, 'qty' => 1]]])
            ->assertOk()
            ->assertJson([
                'subtotal' => '$110',
                'discount' => 4500,
                'discounts' => [['name' => '2x1 lattes', 'amount' => '−$40'], ['name' => 'Bienvenida', 'amount' => '−$5']],
                'total' => '$65',
                'coupon_error' => null,
            ]);
        $this->postJson('/pedido/cotizar', ['key' => $ana->order_key, 'coupon' => 'XX', 'lines' => [['id' => $this->variant('Americano')->id, 'qty' => 1]]])
            ->assertOk()->assertJson(['discount' => 0, 'total' => '$30', 'coupon_error' => 'No existe el cupón XX.']);

        $this->placeOnline($ana, ['coupon' => 'NOPE'])->assertStatus(422)->assertJsonValidationErrors(['coupon' => 'No existe el cupón NOPE.']);
        $this->assertSame(0, Order::count());

        $this->placeOnline($ana, ['coupon' => 'hola'])->assertCreated();
        $order = Order::latest('id')->firstOrFail();
        $this->assertSame('65.00', $order->total);
        $this->assertSame('HOLA', $order->coupon_code);

        $this->get("/pedido/{$order->public_token}")->assertOk()->assertSee('2x1 lattes')->assertSee('−$40')->assertSee('$65');
        $this->getJson("/pedido/{$order->public_token}/estado")->assertOk()
            ->assertJsonPath('discounts.1', ['name' => 'Bienvenida', 'amount' => '−$5'])
            ->assertJsonPath('items.0.total', '$80')
            ->assertJsonPath('total', '$65');
    }

    public function test_line_totals_add_up_to_the_order_total(): void
    {
        $this->promo(['name' => '15%', 'type' => 'percent', 'value' => 15]);
        $order = $this->order([['variant' => $this->variant('Latte caramelo'), 'qty' => 3], ['variant' => $this->variant('Americano'), 'qty' => 1]]);
        $sum = $order->items->sum(fn ($i) => OrderTotals::cents($i->line_total));
        $this->assertSame(OrderTotals::cents($order->total), $sum);
        $this->assertSame('140.25', $order->total); // 165 − 24.75
    }
}
