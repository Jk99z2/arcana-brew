<?php

namespace Tests\Feature;

use App\Filament\Resources\Orders\OrderResource;
use App\Filament\Resources\Orders\Pages\EditOrder;
use App\Filament\Resources\Orders\Pages\ListOrders;
use App\Filament\Resources\Orders\Pages\ViewOrder;
use App\Filament\Resources\Payments\Pages\ListPayments;
use App\Models\Customer;
use App\Models\MenuItemVariant;
use App\Models\Order;
use App\Models\Payment;
use App\Models\Reward;
use App\Models\Stamp;
use App\Models\User;
use App\Support\Ledger;
use App\Support\Loyalty;
use App\Support\OrderBook;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Tests\TestCase;

/** 1.24.0: editing delivered pedidos and «Editar cobro» */
class EditOrdersTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private User $partner;

    private Customer $ana;

    protected function setUp(): void
    {
        parent::setUp();
        $this->admin = User::factory()->create(['name' => 'Enrique']);
        $this->partner = User::factory()->create(['name' => 'Socio']);
        $this->ana = Customer::create(['name' => 'Ana', 'phone' => '314 123 4567']);
        $this->actingAs($this->admin);
    }

    private function americano(): int
    {
        return MenuItemVariant::whereRelation('menuItem', 'name', 'Americano')->where('container', 'vaso')->firstOrFail()->id;
    }

    /** $qty Americanos at $30, delivered unless told otherwise */
    private function order(int $qty = 1, ?Customer $customer = null, bool $delivered = true, int|float $price = 30): Order
    {
        return OrderBook::save(
            ['customer_id' => $customer?->id, 'source' => 'panel'],
            [['variant_id' => $this->americano(), 'qty' => $qty, 'unit_price' => $price]],
            null,
            $delivered,
        );
    }

    private function editQty(Order $order, int $qty, ?Customer $customer = null): Order
    {
        $item = $order->items()->first();

        return OrderBook::save(
            ['customer_id' => $customer?->id ?? $order->customer_id, 'source' => $order->source],
            [['item_id' => $item->id, 'qty' => $qty, 'unit_price' => $item->unit_price]],
            $order,
        );
    }

    private function pay(Order $order, int|float $amount, ?int $receivedBy = null): Payment
    {
        return Ledger::record(['order_id' => $order->id, 'amount' => $amount, 'method' => 'efectivo'], $receivedBy);
    }

    // --- Editing delivered orders -----------------------------------------------------------

    public function test_a_delivered_order_can_be_edited_and_keeps_its_delivery_day(): void
    {
        Carbon::setTestNow('2026-12-30 10:00');
        $order = $this->order(1, $this->ana);
        $deliveredAt = $order->delivered_at->toDateTimeString();
        $this->assertSame('30.00', $this->ana->fresh()->balance);

        Carbon::setTestNow('2026-12-31 09:00');
        $page = Livewire::test(EditOrder::class, ['record' => $order->id])
            ->assertSee('Ya está entregado (30 dic')
            ->call('increment', 'i'.$order->items[0]->id)
            ->call('save')
            ->assertHasNoErrors()
            ->assertRedirect("/admin/pedidos/{$order->id}");

        $order->refresh();
        $this->assertSame(['entregado', '60.00', $deliveredAt], [$order->status, $order->total, $order->delivered_at->toDateTimeString()]);
        $this->assertSame('60.00', $this->ana->fresh()->balance, 'what she owes follows the new total');
        $this->assertSame(1, Stamp::where('order_id', $order->id)->count(), 'one sello per purchase, as before');
        Carbon::setTestNow();
    }

    public function test_editar_sits_between_cobrar_and_cancelar(): void
    {
        $delivered = $this->order(1, $this->ana);
        $cancelled = $this->order(1, $this->ana, false);
        $cancelled->cancel('No vino', $this->admin->id);

        Livewire::test(ListOrders::class)
            ->set('activeTab', 'todos')
            ->assertTableActionVisible('edit', $delivered)
            ->assertTableActionVisible('charge', $delivered)
            ->assertTableActionHidden('edit', $cancelled);

        $page = Livewire::test(ListOrders::class);
        $names = collect($page->instance()->getTable()->getRecordActions())->map->getName()->values()->all();
        $this->assertSame(['charge', 'editPayment', 'edit', 'cancel'], array_values(array_intersect($names, ['charge', 'editPayment', 'edit', 'cancel'])));

        Livewire::test(ViewOrder::class, ['record' => $delivered->id])
            ->assertActionVisible('edit')
            ->assertActionHasUrl('edit', OrderResource::getUrl('edit', ['record' => $delivered]));
    }

    public function test_cancelled_orders_and_free_coffee_canjes_stay_locked(): void
    {
        $cancelled = $this->order(1, $this->ana, false);
        $cancelled->cancel('Se registró dos veces', $this->admin->id);

        Livewire::test(EditOrder::class, ['record' => $cancelled->id])->assertRedirect("/admin/pedidos/{$cancelled->id}");
        Livewire::test(ViewOrder::class, ['record' => $cancelled->id])->assertActionHidden('edit');
        try {
            $this->editQty($cancelled, 2);
            $this->fail('A cancelled order was edited');
        } catch (ValidationException $e) {
            $this->assertStringContainsString('cancelado', $e->errors()['lines'][0]);
        }

        for ($i = 0; $i < 10; $i++) {
            $this->order(1, $this->ana);
        }
        $canje = Loyalty::redeem(Reward::sole(), $this->americano(), $this->admin->id);
        $this->assertFalse(OrderResource::canEdit($canje));
        Livewire::test(EditOrder::class, ['record' => $canje->id])->assertRedirect("/admin/pedidos/{$canje->id}");
    }

    public function test_drink_mode_sellos_follow_the_edited_quantity(): void
    {
        config(['cafe.loyalty.stamp_mode' => 'drink']);
        $order = $this->order(3, $this->ana);
        $this->assertSame(3, Stamp::where('order_id', $order->id)->whereNull('voided_at')->count());

        $this->editQty($order, 5);
        $this->assertSame(5, Stamp::where('order_id', $order->id)->whereNull('voided_at')->count());

        $this->editQty($order->fresh(), 2);
        $live = Stamp::where('order_id', $order->id)->whereNull('voided_at')->orderBy('seq')->pluck('seq')->all();
        $this->assertSame([1, 2], $live);
        $this->assertStringContainsString('editado', Stamp::where('order_id', $order->id)->whereNotNull('voided_at')->first()->void_reason);

        // A sello undone by hand stays undone: only the difference is applied
        Loyalty::voidStamp(Stamp::where('order_id', $order->id)->whereNull('voided_at')->first(), $this->admin->id, 'Prueba');
        $this->editQty($order->fresh(), 3);
        $this->assertSame(2, Stamp::where('order_id', $order->id)->whereNull('voided_at')->count());
    }

    public function test_a_customer_added_to_a_delivered_counter_sale_gets_the_sello(): void
    {
        $order = $this->order(1);
        $this->assertSame(0, Stamp::count());

        $this->editQty($order, 1, $this->ana);
        $this->assertSame([$this->ana->id], Stamp::pluck('customer_id')->all());
        $this->assertSame('30.00', $this->ana->fresh()->balance);

        // Once it gave Ana her sello it can't move to someone else
        $luis = Customer::create(['name' => 'Luis']);
        try {
            $this->editQty($order->fresh(), 1, $luis);
            $this->fail('The customer of a stamped order changed');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('customer_id', $e->errors());
        }
    }

    public function test_a_lower_total_than_what_was_charged_warns(): void
    {
        $order = $this->order(2);
        $this->pay($order, 60);

        Livewire::test(EditOrder::class, ['record' => $order->id])
            ->assertSee('Ya se cobraron $60')
            ->call('decrement', 'i'.$order->items[0]->id)
            ->call('save')
            ->assertNotified('Se cobró más que el nuevo total');

        $order->refresh();
        $this->assertSame(['30.00', '30.00', 'pagado'], [$order->total, $order->paid, $order->paymentStatus()]);
    }

    // --- Editar cobro -----------------------------------------------------------------------

    public function test_a_partial_cobro_is_corrected_and_both_stay_in_cobros(): void
    {
        $order = $this->order(2, $this->ana, price: 37.5); // $75
        $old = $this->pay($order, 40, $this->partner->id);

        Livewire::test(ListOrders::class)
            ->assertTableActionVisible('editPayment', $order)
            ->callTableAction('editPayment', $order, data: ['amount' => 50, 'note' => 'Pagó $50'])
            ->assertHasNoTableActionErrors()
            ->assertNotified('Cobro corregido: $40 → $50');

        $old->refresh();
        $this->assertNotNull($old->voided_at);
        $this->assertSame($this->admin->id, $old->voided_by);
        $this->assertSame('Corregido: $40 → $50. Pagó $50', $old->void_reason);

        $new = Payment::valid()->sole();
        $this->assertSame(['50.00', $order->id, $this->ana->id, $this->partner->id, 'efectivo'], [$new->amount, $new->order_id, $new->customer_id, $new->received_by, $new->method]);
        $this->assertSame($old->paid_at->toDateTimeString(), $new->paid_at->toDateTimeString());

        $order->refresh();
        $this->assertSame(['50.00', 'parcial'], [$order->paid, $order->paymentStatus()]);
        $this->assertSame('25.00', $this->ana->fresh()->balance);
    }

    public function test_paying_more_than_left_goes_in_favor_of_a_customer_but_not_on_a_counter_sale(): void
    {
        $order = $this->order(1, $this->ana);
        $payment = $this->pay($order, 30);
        Ledger::correct($payment, ['amount' => 50], $this->admin->id);
        $this->assertSame(['30.00', '-20.00'], [$order->fresh()->paid, $this->ana->fresh()->balance]);

        $counter = $this->order(1);
        $cash = $this->pay($counter, 20);
        Livewire::test(ViewOrder::class, ['record' => $counter->id])
            ->callAction('editPayment', data: ['amount' => 40]);
        $this->assertNull($cash->fresh()->voided_at, 'nothing changes when the new amount is refused');
        $this->assertSame('20.00', $counter->fresh()->paid);

        Livewire::test(ViewOrder::class, ['record' => $counter->id])
            ->callAction('editPayment', data: ['amount' => 30, 'method' => 'transferencia', 'reference' => 'SPEI 123'])
            ->assertHasNoActionErrors();
        $new = Payment::valid()->where('order_id', $counter->id)->sole();
        $this->assertSame(['30.00', 'transferencia', 'SPEI 123'], [$new->amount, $new->method, $new->reference]);
        $this->assertSame('Corregido: $20 → $30, Efectivo → Transferencia', $cash->fresh()->void_reason);
    }

    public function test_with_several_cobros_the_one_chosen_is_corrected(): void
    {
        Carbon::setTestNow('2026-12-31 09:00');
        $order = $this->order(3, $this->ana); // $90
        $first = $this->pay($order, 20);
        Carbon::setTestNow('2026-12-31 10:00');
        $second = $this->pay($order, 30);

        Livewire::test(ViewOrder::class, ['record' => $order->id])
            ->mountAction('editPayment')
            ->assertActionDataSet(['payment_id' => $second->id, 'amount' => '30.00'])
            ->setActionData(['payment_id' => $first->id])
            ->assertActionDataSet(['amount' => '20.00'])
            ->setActionData(['amount' => 25])
            ->callMountedAction()
            ->assertHasNoActionErrors();

        $this->assertNotNull($first->fresh()->voided_at);
        $this->assertNull($second->fresh()->voided_at);
        $this->assertSame('55.00', $order->fresh()->paid);
        Carbon::setTestNow();
    }

    public function test_no_change_keeps_the_cobro(): void
    {
        $order = $this->order(1);
        $payment = $this->pay($order, 30);

        $same = Ledger::correct($payment, ['amount' => '30', 'method' => 'efectivo', 'paid_at' => $payment->paid_at], $this->admin->id);
        $this->assertTrue($same->is($payment));
        $this->assertNull($payment->fresh()->voided_at);
        $this->assertSame(1, Payment::count());
    }

    public function test_abonos_are_edited_from_cobros_and_annulled_ones_cannot_be(): void
    {
        $order = $this->order(2, $this->ana); // $60
        $abono = Ledger::record(['customer_id' => $this->ana->id, 'amount' => 40, 'method' => 'efectivo']);

        Livewire::test(ListPayments::class)
            ->callTableAction('editPayment', $abono, data: ['amount' => 60])
            ->assertHasNoTableActionErrors();

        $new = Payment::valid()->sole();
        $this->assertSame([null, $this->ana->id, '60.00'], [$new->order_id, $new->customer_id, $new->amount]);
        $this->assertSame('pagado', $order->fresh()->paymentStatus());

        Livewire::test(ListPayments::class)
            ->set('tableFilters.estado.value', 'anulados')
            ->assertTableActionHidden('editPayment', $abono);
        $this->expectException(ValidationException::class);
        Ledger::correct($abono->fresh(), ['amount' => 10], $this->admin->id);
    }

    public function test_cobros_of_a_cancelled_counter_sale_are_only_annulled(): void
    {
        $counter = $this->order(1);
        $this->pay($counter, 30);
        $counter->cancel('Error', $this->admin->id);

        Livewire::test(ViewOrder::class, ['record' => $counter->id])->assertActionHidden('editPayment');

        // With a customer the money stays on their account and can still be corrected
        $order = $this->order(1, $this->ana);
        $payment = $this->pay($order, 30);
        $order->cancel('Error', $this->admin->id);
        $this->assertSame('-30.00', $this->ana->fresh()->balance);

        $new = Ledger::correct($payment, ['amount' => 20], $this->admin->id);
        $this->assertSame([$order->id, '20.00'], [$new->order_id, $new->amount]);
        $this->assertSame('-20.00', $this->ana->fresh()->balance);
    }
}
