<?php

namespace Tests\Feature;

use App\Filament\Resources\Customers\Pages\EditCustomer;
use App\Filament\Resources\Customers\Pages\ListCustomers;
use App\Filament\Resources\Customers\RelationManagers\PaymentsRelationManager;
use App\Filament\Resources\Orders\Pages\CreateOrder;
use App\Filament\Resources\Orders\Pages\EditOrder;
use App\Filament\Resources\Orders\Pages\ListOrders;
use App\Filament\Resources\Orders\Pages\ViewOrder;
use App\Filament\Resources\Payments\Pages\ListPayments;
use App\Models\Customer;
use App\Models\MenuItemVariant;
use App\Models\Order;
use App\Models\Payment;
use App\Models\PaymentAllocation;
use App\Models\Revision;
use App\Models\User;
use App\Support\Ledger;
use App\Support\OrderBook;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Tests\TestCase;

class PaymentsTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private User $partner;

    protected function setUp(): void
    {
        parent::setUp();
        $this->admin = User::factory()->create(['name' => 'Enrique']);
        $this->partner = User::factory()->create(['name' => 'Socio']);
        $this->actingAs($this->admin);
    }

    private function americano(): int
    {
        return MenuItemVariant::whereRelation('menuItem', 'name', 'Americano')->where('container', 'vaso')->firstOrFail()->id;
    }

    /** An order of $total pesos in Americanos ($30 each, price edited to reach odd totals) */
    private function order(int|float $total, ?Customer $customer = null, bool $delivered = true): Order
    {
        return OrderBook::save(
            ['customer_id' => $customer?->id, 'source' => 'panel'],
            [['variant_id' => $this->americano(), 'qty' => 1, 'unit_price' => $total]],
            null,
            $delivered,
        );
    }

    private function pay(array $data): Payment
    {
        return Ledger::record($data + ['method' => 'efectivo']);
    }

    private function assertRefused(callable $fn, string $field): void
    {
        try {
            $fn();
            $this->fail("Expected a validation error on {$field}");
        } catch (ValidationException $e) {
            $this->assertArrayHasKey($field, $e->errors());
        }
    }

    public function test_guests_are_sent_to_login(): void
    {
        auth()->logout();
        $this->get('/admin/cobros')->assertRedirect('/admin/login');
    }

    public function test_cobro_for_an_order_marks_it_paid_and_keeps_who_received_it(): void
    {
        $order = $this->order(45);
        $this->assertSame(['pendiente', 'danger'], [$order->paymentStatus(), $order->paymentColor()]);
        $revisions = Revision::count();

        $payment = $this->pay(['order_id' => $order->id, 'amount' => '45', 'method' => 'transferencia', 'reference' => 'SPEI 123']);

        $order->refresh();
        $this->assertSame(['pagado', '45.00', '0.00'], [$order->paymentStatus(), $order->paid, $order->remaining()]);
        $this->assertSame(['45.00', 'transferencia', 'SPEI 123', $this->admin->id, null], [
            $payment->amount, $payment->method, $payment->reference, $payment->received_by, $payment->customer_id,
        ]);
        $this->assertSame($revisions, Revision::count(), 'Cobros are not in the Historial');
    }

    public function test_partial_payments_then_the_rest(): void
    {
        $order = $this->order(50);

        $this->pay(['order_id' => $order->id, 'amount' => '20']);
        $order->refresh();
        $this->assertSame(['parcial', '30.00', 'Parcial · falta $30'], [$order->paymentStatus(), $order->remaining(), $order->paymentLabel()]);

        Ledger::payRemaining($order, 'efectivo', null, $this->partner->id);
        $this->assertSame('pagado', $order->fresh()->paymentStatus());
        $this->assertSame(['20.00', '30.00'], Payment::orderBy('id')->pluck('amount')->all());
        $this->assertSame($this->partner->id, Payment::latest('id')->first()->received_by);
    }

    public function test_abono_pays_the_oldest_orders_first_and_updates_the_balance(): void
    {
        $ana = Customer::create(['name' => 'Ana']);
        $this->travelTo(Carbon::parse('2026-12-01 10:00'));
        $first = $this->order(45, $ana);
        $this->travelTo(Carbon::parse('2026-12-05 10:00'));
        $second = $this->order(50, $ana);
        $this->travelTo(Carbon::parse('2026-12-10 10:00'));
        $third = $this->order(30, $ana);

        $ana->refresh();
        $this->assertSame(['125.00', true, 'Debe $125'], [$ana->balance, $ana->owes(), $ana->balanceLabel()]);
        $this->assertSame('2026-12-01', $ana->owing_since->toDateString());

        $this->pay(['customer_id' => $ana->id, 'amount' => '70']); // payday

        $this->assertSame(['pagado', 'parcial', 'pendiente'], [$first->fresh()->paymentStatus(), $second->fresh()->paymentStatus(), $third->fresh()->paymentStatus()]);
        $this->assertSame('25.00', $second->fresh()->paid);
        $ana->refresh();
        $this->assertSame('55.00', $ana->balance);
        $this->assertSame('2026-12-05', $ana->owing_since->toDateString(), 'Owing since the oldest unpaid order');
        $this->assertSame(2, PaymentAllocation::count());
    }

    public function test_paying_more_leaves_money_in_their_favor_for_the_next_order(): void
    {
        $ana = Customer::create(['name' => 'Ana']);
        $this->order(30, $ana);
        $this->pay(['customer_id' => $ana->id, 'amount' => '100']);

        $ana->refresh();
        $this->assertSame(['-70.00', false, '$70 a favor', null], [$ana->balance, $ana->owes(), $ana->balanceLabel(), $ana->owing_since]);

        $next = $this->order(50, $ana);
        $this->assertSame('pagado', $next->fresh()->paymentStatus());
        $this->assertSame('-20.00', $ana->fresh()->balance);
    }

    public function test_cobro_on_a_cancelled_order_goes_to_the_customers_other_orders(): void
    {
        $ana = Customer::create(['name' => 'Ana']);
        $this->travelTo(Carbon::parse('2026-12-01 10:00'));
        $old = $this->order(30, $ana);
        $this->travelTo(Carbon::parse('2026-12-02 10:00'));
        $open = $this->order(40, $ana, delivered: false);
        $this->pay(['order_id' => $open->id, 'amount' => '40']); // paid ahead

        $this->assertSame(['pendiente', 'pagado'], [$old->fresh()->paymentStatus(), $open->fresh()->paymentStatus()]);
        $this->assertSame('30.00', $ana->fresh()->balance, 'A prepaid open order is not owed');

        $open->refresh()->cancel('Ya no lo quiso', $this->admin->id);

        $this->assertSame(['pagado', null, '0.00'], [$old->fresh()->paymentStatus(), $open->fresh()->paymentStatus(), $open->fresh()->paid]);
        $this->assertSame('-10.00', $ana->fresh()->balance);
    }

    public function test_annulled_cobro_puts_the_orders_back_to_pending(): void
    {
        $ana = Customer::create(['name' => 'Ana']);
        $order = $this->order(45, $ana);
        $payment = $this->pay(['order_id' => $order->id, 'amount' => '45']);
        $this->assertSame('0.00', $ana->fresh()->balance);

        $this->assertRefused(fn () => Ledger::void($payment, '  ', $this->admin->id), 'reason');
        Ledger::void($payment, 'Se registró dos veces', $this->partner->id);

        $payment->refresh();
        $this->assertTrue($payment->isVoided());
        $this->assertSame([$this->partner->id, 'Se registró dos veces'], [$payment->voided_by, $payment->void_reason]);
        $this->assertSame('pendiente', $order->fresh()->paymentStatus());
        $this->assertSame('45.00', $ana->fresh()->balance);
        $this->assertSame(0, PaymentAllocation::count());
        $this->assertSame(1, Payment::count(), 'Never deleted');
        $this->assertRefused(fn () => Ledger::void($payment, 'Otra vez', null), 'reason');
    }

    public function test_deliver_and_pay(): void
    {
        $order = $this->order(50, delivered: false);
        $payment = Ledger::deliverAndPay($order, 'efectivo');

        $order->refresh();
        $this->assertSame(['entregado', 'pagado'], [$order->status, $order->paymentStatus()]);
        $this->assertSame(['50.00', $order->id], [$payment->amount, $payment->order_id]);

        // Already paid ahead: only delivered, no second cobro
        $ana = Customer::create(['name' => 'Ana']);
        $prepaid = $this->order(30, $ana, delivered: false);
        $this->pay(['customer_id' => $ana->id, 'amount' => '30']);
        $this->assertNull(Ledger::deliverAndPay($prepaid->fresh(), 'transferencia'));
        $this->assertSame(['entregado', 'pagado'], [$prepaid->fresh()->status, $prepaid->fresh()->paymentStatus()]);
        $this->assertSame(2, Payment::count());
    }

    public function test_bad_cobros_are_refused(): void
    {
        $ana = Customer::create(['name' => 'Ana']);
        $counter = $this->order(30);
        $paid = $this->order(30);
        $this->pay(['order_id' => $paid->id, 'amount' => '30']);
        $cancelled = $this->order(30, $ana, delivered: false);
        $cancelled->cancel('No vino', null);

        $this->assertRefused(fn () => $this->pay(['order_id' => $counter->id, 'amount' => '0']), 'amount');
        $this->assertRefused(fn () => $this->pay(['order_id' => $counter->id, 'amount' => '-5']), 'amount');
        $this->assertRefused(fn () => $this->pay(['order_id' => $counter->id, 'amount' => '10.555']), 'amount');
        $this->assertRefused(fn () => $this->pay(['order_id' => $counter->id, 'amount' => '31']), 'amount'); // no customer, no change kept
        $this->assertRefused(fn () => $this->pay(['order_id' => $paid->id, 'amount' => '5']), 'amount');
        $this->assertRefused(fn () => $this->pay(['order_id' => $cancelled->id, 'amount' => '5']), 'amount');
        $this->assertRefused(fn () => $this->pay(['amount' => '5']), 'customer_id');
        $this->assertRefused(fn () => Ledger::record(['customer_id' => $ana->id, 'amount' => '5', 'method' => 'tarjeta']), 'method');
        $this->assertRefused(fn () => $this->pay(['customer_id' => $ana->id, 'amount' => '5', 'paid_at' => now()->addDay()]), 'paid_at');
        $this->assertSame(1, Payment::count());

        // A reference only goes with a transfer
        $cash = $this->pay(['order_id' => $counter->id, 'amount' => '30', 'reference' => 'nada']);
        $this->assertNull($cash->reference);
    }

    public function test_editing_an_order_updates_its_payment_status(): void
    {
        $ana = Customer::create(['name' => 'Ana']);
        $order = $this->order(30, $ana, delivered: false);
        $this->pay(['order_id' => $order->id, 'amount' => '30']);

        $item = $order->items()->sole();
        OrderBook::save(['customer_id' => $ana->id], [['item_id' => $item->id, 'qty' => 2, 'unit_price' => 30]], $order->fresh());
        $this->assertSame(['parcial', '30.00'], [$order->fresh()->paymentStatus(), $order->fresh()->remaining()]);

        // Its cobros belong to Ana: the customer can't change
        $luis = Customer::create(['name' => 'Luis']);
        $this->assertRefused(fn () => OrderBook::save(['customer_id' => $luis->id], [['item_id' => $item->id, 'qty' => 2, 'unit_price' => 30]], $order->fresh()), 'customer_id');
    }

    public function test_credit_limit_warns_without_blocking(): void
    {
        $ana = Customer::create(['name' => 'Ana', 'credit_limit' => 100]);
        $this->assertSame('100.00', $ana->credit_limit);
        $this->assertNull(Customer::create(['name' => 'Sin límite', 'credit_limit' => 0])->credit_limit);

        $this->order(60, $ana);
        $this->assertNull(Ledger::limitWarning($ana->fresh()));
        $this->assertNotNull(Ledger::limitWarning($ana->fresh(), 50));

        $this->order(30, $ana, delivered: false); // open orders count too
        $this->assertSame('90.00', Ledger::exposure($ana->fresh()));

        Livewire::test(CreateOrder::class)
            ->fillForm(['customer_id' => $ana->id])
            ->assertSee('Debe $60.')
            ->call('addVariant', $this->americano())
            ->assertSee('pasa su límite de fiado')
            ->call('saveDelivered')
            ->assertHasNoErrors()
            ->assertNotified('Límite de fiado');

        $this->assertSame(3, Order::count(), 'Saved anyway');
    }

    public function test_caja_delivered_and_paid_by_transfer(): void
    {
        Livewire::test(CreateOrder::class)
            ->call('addVariant', $this->americano())
            ->call('addVariant', $this->americano())
            ->fillForm(['customer_name' => 'Rosa', 'payment_method' => 'transferencia', 'payment_reference' => 'SPEI 99'])
            ->call('savePaid')
            ->assertHasNoErrors()
            ->assertNotified('Entregado y pagado: '.Order::first()->code);

        $order = Order::sole();
        $payment = Payment::sole();
        $this->assertSame(['entregado', 'pagado'], [$order->status, $order->paymentStatus()]);
        $this->assertSame(['60.00', 'transferencia', 'SPEI 99', $this->admin->id], [$payment->amount, $payment->method, $payment->reference, $payment->received_by]);

        // The edit screen doesn't show the cobro fields (and delivered orders can't be edited anyway)
        $open = $this->order(30, delivered: false);
        Livewire::test(EditOrder::class, ['record' => $open->id])->assertDontSee('Si ya pagó');
    }

    public function test_orders_table_cobrar_actions_and_por_cobrar_tab(): void
    {
        $ana = Customer::create(['name' => 'Ana']);
        $unpaid = $this->order(45, $ana);
        $paid = $this->order(30);
        $this->pay(['order_id' => $paid->id, 'amount' => '30']);
        $open = $this->order(50, delivered: false);

        Livewire::test(ListOrders::class)
            ->set('activeTab', 'por_cobrar')
            ->assertCanSeeTableRecords([$unpaid])
            ->assertCanNotSeeTableRecords([$paid, $open])
            ->assertTableActionVisible('charge', $unpaid)
            ->callTableAction('charge', $unpaid, data: ['amount' => '20', 'method' => 'efectivo', 'paid_at' => now()])
            ->assertHasNoTableActionErrors()
            ->assertNotified('Cobro registrado: $20');
        $this->assertSame('parcial', $unpaid->fresh()->paymentStatus());

        Livewire::test(ListOrders::class)
            ->set('activeTab', 'todos')
            ->assertTableActionVisible('deliverPaid', $open)
            ->assertTableActionHidden('charge', $open)
            ->assertTableActionHidden('charge', $paid)
            ->assertSee('Parcial · falta $25')
            ->callTableAction('deliverPaid', $open, data: ['method' => 'efectivo'])
            ->assertNotified("{$open->code} entregado y pagado");
        $this->assertSame(['entregado', 'pagado'], [$open->fresh()->status, $open->fresh()->paymentStatus()]);

        // Bulk: charges what's left, skips paid ones
        Livewire::test(ListOrders::class)
            ->set('activeTab', 'todos')
            ->callTableBulkAction('chargeMany', [$unpaid, $paid], data: ['method' => 'transferencia'])
            ->assertNotified('1 pedido cobrado');
        $this->assertSame('pagado', $unpaid->fresh()->paymentStatus());
        $this->assertSame('0.00', $ana->fresh()->balance);

        $this->get("/admin/pedidos/{$unpaid->id}")->assertOk()
            ->assertSee('Cobros')->assertSee('$20 · Efectivo')->assertSee('recibió Enrique')->assertSee('Pagado');
        Livewire::test(ViewOrder::class, ['record' => $unpaid->id])->assertActionHidden('charge');
    }

    public function test_customers_por_cobrar_tab_and_abono(): void
    {
        $ana = Customer::create(['name' => 'Ana', 'area' => 'Contabilidad']);
        $luis = Customer::create(['name' => 'Luis']);
        $this->order(45, $ana);
        $this->order(30, $ana);

        Livewire::test(ListCustomers::class)
            ->set('activeTab', 'por_cobrar')
            ->assertCanSeeTableRecords([$ana])
            ->assertCanNotSeeTableRecords([$luis])
            ->assertSee('Debe $75')
            ->assertSee('Deben en total')
            ->callTableAction('abono', $ana, data: ['amount' => '50', 'method' => 'efectivo', 'paid_at' => now()])
            ->assertNotified('Abono registrado: $50');
        $this->assertSame('25.00', $ana->fresh()->balance);

        Livewire::test(EditCustomer::class, ['record' => $ana->id])
            ->assertSee('Debe $25')
            ->callAction('abono', data: ['amount' => '25', 'method' => 'transferencia', 'reference' => 'SPEI', 'paid_at' => now()])
            ->assertNotified('Abono registrado: $25');
        $this->assertSame('0.00', $ana->fresh()->balance);

        // A customer with cobros can't be deleted
        Livewire::test(ListCustomers::class)->assertTableActionHidden('delete', $ana);
        Livewire::test(PaymentsRelationManager::class, ['ownerRecord' => $ana, 'pageClass' => EditCustomer::class])
            ->assertCanSeeTableRecords($ana->payments)
            ->assertSee('Abono a la cuenta');
    }

    public function test_cobros_list_filters_and_annul(): void
    {
        $ana = Customer::create(['name' => 'Ana']);
        $this->travelTo(Carbon::parse('2026-12-10 12:00'));
        $cash = $this->pay(['customer_id' => $ana->id, 'amount' => '40', 'method' => 'efectivo']);
        $this->travelTo(Carbon::parse('2026-12-15 12:00'));
        $transfer = Ledger::record(['customer_id' => $ana->id, 'amount' => '60', 'method' => 'transferencia'], $this->partner->id);

        $this->get('/admin/cobros')->assertOk()->assertSee('Registrar abono')->assertSee('Abono a la cuenta')->assertSee('$100');

        Livewire::test(ListPayments::class)
            ->assertCanSeeTableRecords([$cash, $transfer])
            ->filterTable('method', 'transferencia')
            ->assertCanSeeTableRecords([$transfer])
            ->assertCanNotSeeTableRecords([$cash]);
        Livewire::test(ListPayments::class)
            ->filterTable('received_by', $this->partner->id)
            ->assertCanSeeTableRecords([$transfer])
            ->assertCanNotSeeTableRecords([$cash]);
        Livewire::test(ListPayments::class)
            ->filterTable('paid_at', ['from' => '2026-12-09', 'until' => '2026-12-11'])
            ->assertCanSeeTableRecords([$cash])
            ->assertCanNotSeeTableRecords([$transfer]);

        Livewire::test(ListPayments::class)
            ->callTableAction('void', $cash, data: ['reason' => 'No llegó'])
            ->assertNotified('Cobro anulado')
            ->assertCanNotSeeTableRecords([$cash]); // the list shows vigentes by default
        Livewire::test(ListPayments::class)
            ->filterTable('estado', 'anulados')
            ->assertCanSeeTableRecords([$cash])
            ->assertSee('No llegó');

        Livewire::test(ListPayments::class)
            ->callAction('abono', data: ['customer_id' => $ana->id, 'amount' => '15', 'method' => 'efectivo', 'paid_at' => now()])
            ->assertNotified('Abono registrado: $15');
        $this->assertSame('-75.00', $ana->fresh()->balance);
    }

    public function test_recalcular_saldos_rebuilds_the_same_numbers(): void
    {
        $ana = Customer::create(['name' => 'Ana']);
        $order = $this->order(45, $ana);
        $this->pay(['customer_id' => $ana->id, 'amount' => '20']);

        Order::whereKey($order->id)->update(['paid' => 0]);
        Customer::whereKey($ana->id)->update(['balance' => 0]);

        $this->artisan('arcana:recalcular-saldos')->assertSuccessful()->expectsOutputToContain('Clientes que deben: 1');
        $this->assertSame(['20.00', '25.00'], [$order->fresh()->paid, $ana->fresh()->balance]);
    }
}
