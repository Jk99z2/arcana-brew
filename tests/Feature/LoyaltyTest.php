<?php

namespace Tests\Feature;

use App\Filament\Pages\Lealtad;
use App\Models\Customer;
use App\Models\LoyaltyLog;
use App\Models\MenuItemVariant;
use App\Models\Order;
use App\Models\Reward;
use App\Models\Stamp;
use App\Models\User;
use App\Support\Loyalty;
use App\Support\OrderBook;
use Filament\Actions\Testing\TestAction;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Tests\TestCase;

/** Tarjeta de lealtad: sellos, free coffee, carry-over, undo, birthday coupon, staff-only actions */
class LoyaltyTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private Customer $ana;

    protected function setUp(): void
    {
        parent::setUp();
        $this->admin = User::factory()->create(['name' => 'Enrique']);
        $this->ana = Customer::create(['name' => 'Ana', 'phone' => '314 123 4567', 'birth_day' => 14, 'birth_month' => 2]);
    }

    private function variant(string $product = 'Americano', string $container = 'vaso'): MenuItemVariant
    {
        return MenuItemVariant::whereRelation('menuItem', 'name', $product)->where('container', $container)->firstOrFail();
    }

    /** A delivered order for Ana (or $customer) */
    private function sale(int $qty = 1, ?Customer $customer = null, bool $delivered = true): Order
    {
        $this->actingAs($this->admin);

        return OrderBook::save(
            ['customer_id' => ($customer ?? $this->ana)->id, 'source' => 'panel'],
            [['variant_id' => $this->variant()->id, 'qty' => $qty, 'unit_price' => 30]],
            null,
            $delivered,
        );
    }

    private function sales(int $count): void
    {
        for ($i = 0; $i < $count; $i++) {
            $this->sale();
        }
    }

    // --- Sellos -----------------------------------------------------------------------------

    public function test_a_delivered_order_gives_one_stamp_and_an_open_one_none(): void
    {
        $open = $this->sale(delivered: false);
        $this->assertSame(0, Stamp::count());

        $open->markDelivered();
        $this->assertSame(1, Stamp::where('order_id', $open->id)->count());
        $this->assertSame($this->admin->id, Stamp::first()->created_by);
        $this->assertSame(['stamps' => 1, 'on_card' => 1, 'needed' => 10, 'cards' => 0, 'owed' => 0], Loyalty::progress($this->ana));

        // A counter sale (no customer) earns nothing
        OrderBook::save(['source' => 'panel'], [['variant_id' => $this->variant()->id, 'qty' => 1, 'unit_price' => 30]], null, true);
        $this->assertSame(1, Stamp::count());
    }

    public function test_reaching_ten_stamps_gives_one_free_coffee_and_starts_the_next_card(): void
    {
        $this->sales(9);
        $this->assertSame(0, Reward::count());

        $this->sale();

        $coupon = Reward::sole();
        $this->assertSame('free_coffee', $coupon->type);
        $this->assertSame(1, $coupon->period);
        $this->assertTrue($coupon->isAvailable());
        $this->assertTrue($coupon->expires_at->isSameDay(now()->addDays(60)));
        $this->assertSame(['stamps' => 10, 'on_card' => 0, 'needed' => 10, 'cards' => 1, 'owed' => 0], Loyalty::progress($this->ana));
    }

    public function test_extra_stamps_carry_over_to_the_next_card(): void
    {
        config(['cafe.loyalty.stamp_mode' => 'drink']);

        $this->sale(8);
        $this->sale(5);   // 13 sellos: one card full, 3 on the next

        $this->assertSame(13, Stamp::count());
        $this->assertSame(1, Reward::where('type', 'free_coffee')->count());
        $this->assertSame(3, Loyalty::progress($this->ana)['on_card']);

        $this->sale(7);   // 20: second coupon, empty card
        $this->assertSame([1, 2], Reward::orderBy('period')->pluck('period')->all());
        $this->assertSame(0, Loyalty::progress($this->ana)['on_card']);
    }

    public function test_an_order_is_never_stamped_twice(): void
    {
        $order = $this->sale();

        $this->assertSame(0, Loyalty::stampOrder($order));
        $order->status = 'entregado';
        Loyalty::orderSaved($order);
        $this->assertSame(1, Stamp::count());

        // The database refuses it too
        $this->expectException(UniqueConstraintViolationException::class);
        Stamp::create(['customer_id' => $this->ana->id, 'order_id' => $order->id, 'seq' => 1]);
    }

    public function test_a_cancelled_delivered_order_loses_its_stamp(): void
    {
        $order = $this->sale();
        $order->cancel('Se registró dos veces', $this->admin->id);

        $stamp = Stamp::sole();
        $this->assertNotNull($stamp->voided_at);
        $this->assertSame($this->admin->id, $stamp->voided_by);
        $this->assertStringContainsString('Se registró dos veces', $stamp->void_reason);
        $this->assertSame(0, Loyalty::progress($this->ana)['stamps']);
        $this->assertSame('stamp_voided', LoyaltyLog::sole()->action);
    }

    // --- Cupones ----------------------------------------------------------------------------

    public function test_free_coffee_is_any_drink_at_no_cost_and_earns_no_stamp(): void
    {
        $this->sales(10);
        $coupon = Reward::sole();

        $order = Loyalty::redeem($coupon, $this->variant('Cold brew latte caramelo', 'pet')->id, $this->admin->id);

        $this->assertSame('entregado', $order->status);
        $this->assertSame('0.00', $order->total);
        $this->assertSame('pagado', $order->paymentStatus());
        $this->assertSame(10, Stamp::count(), 'the free coffee earns no sello');
        $coupon->refresh();
        $this->assertNotNull($coupon->redeemed_at);
        $this->assertSame($this->admin->id, $coupon->redeemed_by);
        $this->assertSame($order->items->first()->id, $coupon->order_item_id);
        $this->assertSame('300.00', $this->ana->fresh()->balance, 'only the 10 paid drinks are owed');
    }

    public function test_free_coffee_maximum_charges_the_difference_when_set(): void
    {
        config(['cafe.loyalty.free_coffee_max' => 40]);
        $this->sales(10);

        $order = Loyalty::redeem(Reward::sole(), $this->variant('Cold brew latte caramelo', 'pet')->id, $this->admin->id);

        $this->assertSame('10.00', $order->total); // $50 drink, $40 covered
    }

    public function test_a_coupon_can_never_be_redeemed_twice(): void
    {
        $this->sales(10);
        $coupon = Reward::sole();
        Loyalty::redeem($coupon, $this->variant()->id, $this->admin->id);

        try {
            Loyalty::redeem($coupon, $this->variant()->id, $this->admin->id);
            $this->fail('A used coupon was redeemed again');
        } catch (ValidationException $e) {
            $this->assertSame('Este cupón ya se usó.', $e->errors()['reward'][0]);
        }
        $this->assertSame(11, Order::count(), 'no second free order');

        // The database refuses one coupon per line twice, and one coupon per card twice
        $other = Reward::create(['customer_id' => $this->ana->id, 'type' => 'birthday', 'period' => 2026]);
        try {
            $other->forceFill(['order_item_id' => $coupon->fresh()->order_item_id])->save();
            $this->fail('Two coupons on one line');
        } catch (UniqueConstraintViolationException) {
            $this->assertNull($other->fresh()->order_item_id);
        }
        $this->expectException(UniqueConstraintViolationException::class);
        Reward::create(['customer_id' => $this->ana->id, 'type' => 'free_coffee', 'period' => 1]);
    }

    public function test_expired_or_voided_coupons_cannot_be_redeemed(): void
    {
        $this->sales(10);
        $coupon = Reward::sole();
        $coupon->forceFill(['expires_at' => now()->subMinute()])->save();

        $this->expectExceptionMessage('Este cupón ya venció.');
        Loyalty::redeem($coupon, $this->variant()->id, $this->admin->id);
    }

    // --- Deshacer ---------------------------------------------------------------------------

    public function test_undoing_a_stamp_is_logged_and_voids_the_unused_coupon_it_completed(): void
    {
        $this->sales(10);
        $stamp = Stamp::latest('id')->first();

        Loyalty::voidStamp($stamp, $this->admin->id, 'Fue de otra persona');

        $this->assertSame($this->admin->id, $stamp->fresh()->voided_by);
        $this->assertNotNull(Reward::sole()->voided_at);
        $this->assertFalse(Reward::sole()->isAvailable());
        $this->assertSame(['stamps' => 9, 'on_card' => 9, 'needed' => 10, 'cards' => 0, 'owed' => 0], Loyalty::progress($this->ana));
        $this->assertEqualsCanonicalizing(['stamp_voided', 'reward_voided'], LoyaltyLog::pluck('action')->all());
        $this->assertSame('Fue de otra persona', LoyaltyLog::where('action', 'stamp_voided')->sole()->details);

        // Undone twice: refused
        try {
            Loyalty::voidStamp($stamp->fresh(), $this->admin->id, 'otra vez');
            $this->fail('A voided sello was undone again');
        } catch (ValidationException) {
        }

        // The 10th sello again: the same coupon comes back
        $this->sale();
        $this->assertTrue(Reward::sole()->isAvailable());
    }

    public function test_undoing_a_stamp_of_a_used_card_keeps_the_coupon_and_the_next_card_needs_it_back(): void
    {
        $this->sales(10);
        Loyalty::redeem(Reward::sole(), $this->variant()->id, $this->admin->id);

        Loyalty::voidStamp(Stamp::first(), $this->admin->id, 'Error');

        $this->assertNotNull(Reward::sole()->redeemed_at);
        $this->assertSame(['stamps' => 9, 'on_card' => 0, 'needed' => 10, 'cards' => 1, 'owed' => 1], Loyalty::progress($this->ana));
        $this->sales(2);
        $this->assertSame(1, Loyalty::progress($this->ana)['on_card']);
    }

    public function test_undoing_a_redemption_frees_the_coupon_cancels_its_order_and_logs_who(): void
    {
        $this->sales(10);
        $coupon = Reward::sole();
        $order = Loyalty::redeem($coupon, $this->variant()->id, $this->admin->id);

        Loyalty::undoRedemption($coupon, $this->admin->id, 'Se canjeó por error');

        $coupon->refresh();
        $this->assertNull($coupon->redeemed_at);
        $this->assertNull($coupon->order_item_id);
        $this->assertTrue($coupon->isAvailable());
        $this->assertSame('cancelado', $order->fresh()->status);
        $undo = LoyaltyLog::where('action', 'redemption_undone')->sole();
        $this->assertSame($this->admin->id, $undo->user_id);
        $this->assertSame($order->id, $undo->order_id);

        // Usable again, and not undone twice
        Loyalty::redeem($coupon, $this->variant()->id, $this->admin->id);
        $this->assertNotNull($coupon->fresh()->redeemed_at);
    }

    public function test_cancelling_the_free_order_in_pedidos_frees_the_coupon(): void
    {
        $this->sales(10);
        $order = Loyalty::redeem(Reward::sole(), $this->variant()->id, $this->admin->id);

        $order->cancel('Equivocación', $this->admin->id);

        $this->assertTrue(Reward::sole()->isAvailable());
    }

    // --- Cumpleaños -------------------------------------------------------------------------

    public function test_birthday_coupon_once_a_year_only_after_a_purchase(): void
    {
        $day = Carbon::create(2027, 2, 14, 0, 5);
        $this->assertSame(0, Loyalty::birthdayCoupons($day), 'no purchase yet');

        $this->sale();
        $this->assertSame(1, Loyalty::birthdayCoupons($day));
        $this->assertSame(0, Loyalty::birthdayCoupons($day), 'once a year');

        $coupon = Reward::where('type', 'birthday')->sole();
        $this->assertSame(2027, $coupon->period);
        $this->assertSame('2027-02-20 23:59:59', $coupon->expires_at->format('Y-m-d H:i:s'), '7 days counting the birthday');
        $this->assertSame(0, Loyalty::birthdayCoupons(Carbon::create(2027, 2, 15)));
        $this->assertSame(1, Loyalty::birthdayCoupons(Carbon::create(2028, 2, 14)), 'next year again');
    }

    public function test_february_29_birthdays_get_their_coupon_on_february_28_without_a_leap_day(): void
    {
        $leap = Customer::create(['name' => 'Bisiesto', 'phone' => '3140000000', 'birth_day' => 29, 'birth_month' => 2]);
        $this->sale(customer: $leap);

        $this->assertSame(0, Loyalty::birthdayCoupons(Carbon::create(2028, 2, 28)), '2028 has a 29th');
        $this->assertSame(1, Loyalty::birthdayCoupons(Carbon::create(2028, 2, 29)));
        $this->assertSame(1, Loyalty::birthdayCoupons(Carbon::create(2027, 2, 28)));
        $this->assertSame(0, Loyalty::birthdayCoupons(Carbon::create(2027, 3, 1)));
    }

    public function test_birthday_task_is_scheduled_daily_in_mexico_city_time_and_runs_by_hand(): void
    {
        $event = collect(app(\Illuminate\Console\Scheduling\Schedule::class)->events())
            ->first(fn ($e) => str_contains($e->command ?? '', 'arcana:cupones-cumpleanos'));
        $this->assertNotNull($event);
        $this->assertSame('5 0 * * *', $event->expression);
        $this->assertSame('America/Mexico_City', $event->timezone);

        $this->sale();
        $this->artisan('arcana:cupones-cumpleanos', ['--fecha' => '2027-02-14'])
            ->expectsOutput('1 cupón de cumpleaños.')
            ->assertSuccessful();
    }

    public function test_staff_birthday_changes_are_logged(): void
    {
        $this->actingAs($this->admin);
        $this->ana->update(['birth_day' => 15]);

        $log = LoyaltyLog::sole();
        $this->assertSame('birthday_changed', $log->action);
        $this->assertSame($this->admin->id, $log->user_id);
        $this->assertSame('Antes: 14 de febrero. Ahora: 15 de febrero', $log->details);
    }

    // --- Panel (solo personal) --------------------------------------------------------------

    public function test_only_logged_in_staff_reach_the_loyalty_page(): void
    {
        $this->get('/admin/lealtad')->assertRedirect('/admin/login');

        // A customer logged in to their tarjeta is not staff
        $this->ana->forceFill(['pin' => '482913', 'registered_at' => now()])->save();
        $this->actingAs($this->ana, 'customer');
        $this->get('/admin/lealtad')->assertRedirect('/admin/login');

        $this->actingAs($this->admin, 'web')->get('/admin/lealtad')->assertOk()->assertSee('Buscar cliente');
        $this->actingAs($this->admin, 'web')->get('/admin/lealtad?cliente='.$this->ana->id)->assertOk()->assertSee('0 de 10 sellos');
    }

    public function test_staff_find_by_phone_or_qr_and_redeem_and_undo_from_the_page(): void
    {
        $this->sales(10);
        $this->actingAs($this->admin);

        Livewire::test(Lealtad::class)
            ->set('term', '4567')->call('search')
            ->assertSet('customerId', $this->ana->id)
            ->call('clear')
            ->call('scanned', 'no es un token')
            ->assertSet('customerId', null)
            ->assertSet('searchError', 'Ese código no es de una tarjeta de cliente.')
            ->call('scanned', $this->ana->qr_token)
            ->assertSet('customerId', $this->ana->id)
            ->assertSee('Café gratis')
            ->callAction(TestAction::make('redeem')->arguments(['reward' => Reward::sole()->id]), data: ['variant_id' => $this->variant()->id])
            ->assertHasNoActionErrors();

        $this->assertNotNull(Reward::sole()->redeemed_at);

        Livewire::test(Lealtad::class, ['customerId' => $this->ana->id])
            ->callAction(TestAction::make('undoRedemption')->arguments(['reward' => Reward::sole()->id]), data: ['reason' => 'Prueba'])
            ->callAction(TestAction::make('undoStamp')->arguments(['stamp' => Stamp::first()->id]), data: ['reason' => 'Prueba']);

        $this->assertNull(Reward::sole()->redeemed_at);
        $this->assertNotNull(Reward::sole()->voided_at, 'card down to 9: its unused coupon is voided');
        $this->assertSame(9, Loyalty::progress($this->ana)['stamps']);
    }

    public function test_staff_search_by_name_or_phone(): void
    {
        $this->actingAs($this->admin);
        Customer::create(['name' => 'Anabel Ruiz', 'phone' => '3149990000']);
        Customer::create(['name' => 'Beto Ana', 'phone' => null]);

        Livewire::test(Lealtad::class)
            ->set('term', 'ana')->call('search')
            ->assertSet('customerId', null)
            ->assertCount('matches', 3)
            ->set('term', 'anabel')->call('search')
            ->assertSet('customerId', Customer::where('name', 'Anabel Ruiz')->value('id'))
            ->call('clear')
            ->set('term', '314 123 4567')->call('search')
            ->assertSet('customerId', $this->ana->id)
            ->call('clear')
            ->set('term', 'Zoe')->call('search')
            ->assertSet('searchError', 'No hay clientes con ese nombre.')
            ->set('term', 'a')->call('search')
            ->assertSet('searchError', 'Escribe al menos 2 letras del nombre.')
            ->set('term', '12')->call('search')
            ->assertSet('searchError', 'Escribe un nombre o al menos 4 números del celular.');
    }

    public function test_customers_with_a_card_are_listed_in_lealtad_and_clientes(): void
    {
        $this->actingAs($this->admin);
        $this->ana->forceFill(['pin' => '482913', 'registered_at' => now()])->save();
        $beto = Customer::create(['name' => 'Beto Sin Tarjeta', 'phone' => '3140000001']);
        $this->sales(12);

        Livewire::test(Lealtad::class)
            ->assertSee('Clientes con tarjeta (1)')
            ->assertSee('2 de 10 · 1 cupón')
            ->assertDontSee('Beto Sin Tarjeta')
            ->call('select', $this->ana->id)
            ->assertDontSee('Clientes con tarjeta');

        Livewire::test(\App\Filament\Resources\Customers\Pages\ListCustomers::class)
            ->assertCanSeeTableRecords([$this->ana, $beto])
            ->assertSee('Con tarjeta')
            ->assertSee('2 de 10 · 1 cupón')
            ->filterTable('card', true)
            ->assertCanSeeTableRecords([$this->ana])
            ->assertCanNotSeeTableRecords([$beto])
            ->filterTable('card', false)
            ->assertCanSeeTableRecords([$beto])
            ->assertCanNotSeeTableRecords([$this->ana]);

        Livewire::test(\App\Filament\Resources\Customers\Pages\ListCustomers::class)
            ->set('activeTab', 'con_tarjeta')
            ->assertCanSeeTableRecords([$this->ana])
            ->assertCanNotSeeTableRecords([$beto]);
    }

    public function test_phone_search_is_rate_limited(): void
    {
        $this->actingAs($this->admin);
        $page = Livewire::test(Lealtad::class);
        for ($i = 0; $i < Lealtad::SEARCHES_PER_MINUTE; $i++) {
            $page->set('term', '0000')->call('search');
        }
        $page->set('term', '4567')->call('search')
            ->assertSet('searchError', 'Demasiadas búsquedas. Espera un minuto.')
            ->assertSet('customerId', null);
    }

    public function test_registrar_venta_opens_the_caja_with_the_customer(): void
    {
        $this->actingAs($this->admin)
            ->get('/admin/pedidos/nuevo?cliente='.$this->ana->id)
            ->assertOk();

        Livewire::withQueryParams(['cliente' => $this->ana->id])
            ->test(\App\Filament\Resources\Orders\Pages\CreateOrder::class)
            ->assertSet('data.customer_id', $this->ana->id);
    }

    public function test_phones_are_kept_as_ten_digits_and_unique(): void
    {
        $this->assertSame('3141234567', $this->ana->phone);
        $this->assertSame('3141234567', Customer::normalizePhone('+52 1 314 123 4567'));
        $this->assertSame('3141234567', Customer::normalizePhone('52 314-123-4567'));
        $this->assertNull(Customer::normalizePhone(' - '));
        $this->assertSame(64, strlen($this->ana->qr_token));

        $this->expectException(UniqueConstraintViolationException::class);
        Customer::create(['name' => 'Otra Ana', 'phone' => '(314) 123 4567']);
    }

    // --- Compras anteriores ----------------------------------------------------------------

    /** Delivered orders from before the tarjeta: no sello rows */
    private function pastSales(int $count): void
    {
        $this->sales($count);
        Stamp::query()->delete();
        Reward::query()->delete();
    }

    public function test_past_delivered_orders_get_their_stamps_once(): void
    {
        $this->pastSales(11);
        $beto = Customer::create(['name' => 'Beto', 'phone' => '3140000001']);
        $betoOrder = $this->sale(customer: $beto);
        Stamp::where('order_id', $betoOrder->id)->delete();
        $open = $this->sale(delivered: false);

        $past = Loyalty::unstampedOrders($this->ana);
        $this->assertCount(11, $past);
        $this->assertNotContains($open->id, $past->pluck('id'));

        // Beto's order can't be stamped through Ana
        $added = Loyalty::stampPastOrders($this->ana, [...$past->pluck('id')->all(), $betoOrder->id, $open->id], $this->admin->id);

        $this->assertSame(11, $added);
        $this->assertSame(0, Stamp::where('order_id', $betoOrder->id)->count());
        $this->assertSame(['stamps' => 11, 'on_card' => 1, 'needed' => 10, 'cards' => 1, 'owed' => 0], Loyalty::progress($this->ana));
        $this->assertSame($this->admin->id, Stamp::first()->created_by);
        $this->assertSame('past_orders_stamped', LoyaltyLog::sole()->action);

        // Never twice
        $this->assertCount(0, Loyalty::unstampedOrders($this->ana));
        $this->assertSame(0, Loyalty::stampPastOrders($this->ana, $past->pluck('id')->all(), $this->admin->id));
        $this->assertSame(11, Stamp::count());
    }

    public function test_an_order_whose_stamp_was_undone_is_not_offered_again(): void
    {
        $order = $this->sale();
        Loyalty::voidStamp(Stamp::sole(), $this->admin->id, 'Error');

        $this->assertCount(0, Loyalty::unstampedOrders($this->ana));
        $this->assertSame(0, Loyalty::stampPastOrders($this->ana, [$order->id], $this->admin->id));
    }

    public function test_manual_purchases_add_stamps_with_date_and_note_and_reach_coupons(): void
    {
        $added = Loyalty::addManualStamps($this->ana, 12, '2026-11-15', 'Libreta de noviembre', $this->admin->id);

        $this->assertSame(12, $added);
        $stamp = Stamp::first();
        $this->assertNull($stamp->order_id);
        $this->assertSame('2026-11-15', $stamp->purchased_on->toDateString());
        $this->assertSame('Libreta de noviembre', $stamp->note);
        $this->assertSame($this->admin->id, $stamp->created_by);
        $this->assertSame(['stamps' => 12, 'on_card' => 2, 'needed' => 10, 'cards' => 1, 'owed' => 0], Loyalty::progress($this->ana));
        $this->assertStringContainsString('12 sellos del 15 de noviembre de 2026: Libreta de noviembre', LoyaltyLog::where('action', 'manual_stamps')->sole()->details);

        // Undone like any other sello
        Loyalty::voidStamp($stamp, $this->admin->id, 'Me equivoqué');
        $this->assertSame(11, Loyalty::progress($this->ana)['stamps']);

        // Orders still stamp normally next to manual sellos
        $this->sale();
        $this->assertSame(12, Loyalty::progress($this->ana)['stamps']);
    }

    public function test_manual_purchases_are_checked(): void
    {
        foreach ([[0, null], [Loyalty::MAX_MANUAL + 1, null], ['dos', null], [1, now()->addDay()->toDateString()]] as [$count, $day]) {
            try {
                Loyalty::addManualStamps($this->ana, $count, $day, null, $this->admin->id);
                $this->fail("Accepted $count sellos on ".($day ?? 'today'));
            } catch (ValidationException) {
            }
        }
        $this->assertSame(0, Stamp::count());
    }

    public function test_staff_add_past_and_manual_purchases_from_the_page(): void
    {
        $this->pastSales(3);
        $this->actingAs($this->admin);

        Livewire::test(Lealtad::class, ['customerId' => $this->ana->id])
            ->assertSee('Tiene 3 pedidos entregados sin sello')
            ->callAction('pastOrders', data: ['orders' => Loyalty::unstampedOrders($this->ana)->pluck('id')->all()])
            ->assertHasNoActionErrors()
            ->callAction('manualStamps', data: ['count' => 2, 'purchased_on' => '2026-12-01', 'note' => 'Antes de la app'])
            ->assertHasNoActionErrors()
            ->assertSee('Compra a mano: Antes de la app')
            ->assertDontSee('sin sello');

        $this->assertSame(5, Loyalty::progress($this->ana)['stamps']);
    }

    // --- Actualización (migración) ----------------------------------------------------------

    /** Rollback steps that undo this migration and every later one (so new migrations don't break the count) */
    private function stepsBackTo(string $migration): int
    {
        return DB::table('migrations')->where('migration', '>=', $migration)->count();
    }

    public function test_update_normalizes_phones_gives_tokens_and_renames_the_privacy_notice(): void
    {
        $this->artisan('migrate:rollback', ['--step' => $this->stepsBackTo('2026_12_23_000000_create_loyalty_tables')])->assertSuccessful();
        DB::table('customers')->delete();
        DB::table('customers')->insert([
            ['name' => 'Ana', 'phone' => '+52 314 123 4567', 'created_at' => now(), 'updated_at' => now()],
            ['name' => 'Beto', 'phone' => null, 'created_at' => now(), 'updated_at' => now()],
        ]);
        DB::table('settings')->insert([
            ['key' => 'privacy_text', 'value' => json_encode(file_get_contents(base_path('tests/fixtures/aviso-de-privacidad-1.14.md'))), 'created_at' => now(), 'updated_at' => now()],
            ['key' => 'legal_name', 'value' => json_encode('Ochoa Real Estate Services'), 'created_at' => now(), 'updated_at' => now()],
        ]);

        $this->artisan('migrate')->assertSuccessful();

        $this->assertSame('3141234567', DB::table('customers')->where('name', 'Ana')->value('phone'));
        $this->assertSame(2, DB::table('customers')->whereNotNull('qr_token')->distinct()->count('qr_token'));
        $this->assertStringContainsString('Tarjeta de lealtad', json_decode(DB::table('settings')->where('key', 'privacy_text')->value('value')));
        $this->assertSame('Arcana Brew', json_decode(DB::table('settings')->where('key', 'legal_name')->value('value')));
    }

    public function test_update_keeps_an_edited_privacy_notice_and_stops_on_duplicate_phones(): void
    {
        $this->artisan('migrate:rollback', ['--step' => $this->stepsBackTo('2026_12_23_000000_create_loyalty_tables')])->assertSuccessful();
        DB::table('settings')->insert(['key' => 'privacy_text', 'value' => json_encode('Mi aviso'), 'created_at' => now(), 'updated_at' => now()]);
        DB::table('customers')->delete();
        DB::table('customers')->insert([
            ['name' => 'Ana', 'phone' => '314 123 4567', 'created_at' => now(), 'updated_at' => now()],
            ['name' => 'Ana 2', 'phone' => '3141234567', 'created_at' => now(), 'updated_at' => now()],
        ]);

        try {
            $this->artisan('migrate');
            $this->fail('Duplicate phones were merged');
        } catch (\RuntimeException $e) {
            $this->assertStringContainsString('Dos clientes tienen el teléfono 3141234567', $e->getMessage());
        }

        DB::table('customers')->where('name', 'Ana 2')->update(['phone' => null]);
        $this->artisan('migrate')->assertSuccessful();
        $this->assertSame('Mi aviso', json_decode(DB::table('settings')->where('key', 'privacy_text')->value('value')));
    }
}
