<?php

namespace Tests\Feature;

use App\Filament\Resources\Orders\Pages\CreateOrder;
use App\Filament\Resources\Orders\Pages\EditOrder;
use App\Models\Customer;
use App\Models\MenuItem;
use App\Models\MenuItemVariant;
use App\Models\Order;
use App\Models\User;
use App\Support\CafeSettings;
use App\Support\OrderBook;
use App\Support\WhatsAppOrder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * «Pegar de WhatsApp» (1.12.0): the page puts an order code in its WhatsApp message, and the
 * admin reads a pasted message into the caja as a draft. Menu = the seeded Arcana menu.
 */
class WhatsAppPasteTest extends TestCase
{
    use RefreshDatabase;

    /** A message as the page sends it today */
    private const MESSAGE = "Hola Arcana Brew ☕, quisiera hacer un pedido:\n\n"
        ."• 2 x Americano · Vaso frío (\$60)\n"
        ."• 5 x Cold brew latte natural · Botella fría (\$225)\n\n"
        ."*Total: \$285*\n"
        ."Código de pedido: A-1221-7KM\n\n"
        ."Nombre: Ana López\n"
        ."Notas: Sin azúcar & para llevar\nentregar a las 11";

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->admin = User::factory()->create(['name' => 'Enrique']);
        $this->travelTo(Carbon::parse('2026-12-21 10:00', 'America/Mexico_City'));
    }

    private function variant(string $product, string $container, ?string $temperature = 'frio'): MenuItemVariant
    {
        return MenuItemVariant::whereRelation('menuItem', 'name', $product)
            ->where('container', $container)
            ->where('temperature', $temperature)
            ->firstOrFail();
    }

    // --- Reading the message ------------------------------------------------------------------

    public function test_reads_the_message_the_page_sends(): void
    {
        $this->assertSame([
            'lines' => [
                ['qty' => 2, 'name' => 'Americano', 'presentation' => 'Vaso frío', 'price' => 6000],
                ['qty' => 5, 'name' => 'Cold brew latte natural', 'presentation' => 'Botella fría', 'price' => 22500],
            ],
            'customer' => 'Ana López',
            'notes' => "Sin azúcar & para llevar\nentregar a las 11",
            'code' => 'A-1221-7KM',
            'total' => 28500,
        ], WhatsAppOrder::parse(self::MESSAGE));
    }

    public function test_reads_older_messages_and_whatsapp_copies(): void
    {
        // Before 1.9.0: no presentación, no code. Copied from WhatsApp with the time and sender,
        // direction marks, no-break spaces, "×" and a thousands comma.
        $text = "[10:32 a. m., 21/12/2026] Ana: \u{200E}Hola Arcana Brew ☕, quisiera hacer un pedido:\r\n"
            ."• 2 × Latte\u{00A0}natural (\$80)\r\n"
            ."• 30 x Americano (\$1,050.50)\r\n"
            ."*Total: \$1,130.50*\r\n"
            ."Nombre: *Luis*";

        $parsed = WhatsAppOrder::parse($text);
        $this->assertSame([
            ['qty' => 2, 'name' => 'Latte natural', 'presentation' => null, 'price' => 8000],
            ['qty' => 30, 'name' => 'Americano', 'presentation' => null, 'price' => 105050],
        ], $parsed['lines']);
        $this->assertSame('Luis', $parsed['customer']);
        $this->assertSame(113050, $parsed['total']);
        $this->assertNull($parsed['code']);
        $this->assertNull($parsed['notes']);
    }

    public function test_finds_a_code_written_anywhere_and_ignores_text_that_is_not_one(): void
    {
        $this->assertSame('AR-1221-7KM', WhatsAppOrder::parse("• 1 x Americano\nmi pedido es ar-1221-7km")['code']);
        $this->assertNull(WhatsAppOrder::parse("• 1 x Americano\nCódigo de pedido: hola")['code']);
        // 0, O, 1, I and L aren't in codes
        $this->assertNull(WhatsAppOrder::code('A-1221-0O'));
        $this->assertSame('A-1221-7K', WhatsAppOrder::code(' a-1221-7k. '));
    }

    // --- The draft ----------------------------------------------------------------------------

    public function test_draft_uses_todays_prices_and_the_named_presentaciones(): void
    {
        $draft = WhatsAppOrder::draft(self::MESSAGE);

        $this->assertSame([], $draft['warnings']);
        $this->assertSame([
            ['variant_id' => $this->variant('Americano', 'vaso')->id, 'name' => 'Americano', 'presentation' => 'Vaso frío', 'list_price' => '30.00', 'qty' => 2, 'unit_price' => '30.00'],
            ['variant_id' => $this->variant('Cold brew latte natural', 'pet')->id, 'name' => 'Cold brew latte natural', 'presentation' => 'Botella fría', 'list_price' => '45.00', 'qty' => 5, 'unit_price' => '45.00'],
        ], $draft['lines']);
        $this->assertSame(['Ana López', null, 'A-1221-7KM'], [$draft['customer_name'], $draft['customer_id'], $draft['code']]);
    }

    public function test_draft_warns_about_prices_missing_products_and_products_that_are_off(): void
    {
        $this->variant('Americano', 'vaso')->update(['price' => 32]);
        MenuItem::where('name', 'Latte natural')->update(['available' => false]);

        $draft = WhatsAppOrder::draft("• 2 x Americano · Vaso frío (\$60)\n"
            ."• 1 x Latte natural · Vaso frío (\$40)\n"
            ."• 1 x Frappé de mazapán · Vaso frío (\$55)\n"
            .'*Total: $155*');

        $this->assertCount(2, $draft['lines']);
        $this->assertSame('32.00', $draft['lines'][0]['unit_price']);
        $this->assertSame([
            'El mensaje dice $60 por 2 × Americano · Vaso frío; con el precio de hoy son $64. Puse el precio de hoy; cámbialo a mano si van a cobrar el del mensaje.',
            'Latte natural · Vaso frío está apagado en el menú (agotado). Revisa si lo tienen antes de guardar.',
            '«Frappé de mazapán · Vaso frío» no está en el menú, así que no lo agregué. Agrégalo a mano si es otro producto.',
            'El mensaje dice Total $155; el pedido queda en $104.',
        ], $draft['warnings']);
    }

    public function test_draft_picks_a_presentacion_when_the_message_has_none_or_another_one(): void
    {
        // One presentación on: no question
        $draft = WhatsAppOrder::draft('• 1 x Latte natural ($40)');
        $this->assertSame([], $draft['warnings']);
        $this->assertSame($this->variant('Latte natural', 'vaso')->id, $draft['lines'][0]['variant_id']);

        // Two on: the first one, with a warning
        $this->variant('Latte natural', 'vaso_papel', 'caliente')->update(['available' => true]);
        $draft = WhatsAppOrder::draft('• 1 x latte NATURAL');
        $this->assertSame($this->variant('Latte natural', 'vaso')->id, $draft['lines'][0]['variant_id']);
        $this->assertSame(['El mensaje no dice la presentación de Latte natural; puse Vaso frío. Revísala.'], $draft['warnings']);

        // The plan's spelling "frío · vaso de papel" and the temperature alone also work
        $this->assertSame($this->variant('Latte natural', 'vaso_papel', 'caliente')->id,
            WhatsAppOrder::draft('• 1 x Latte natural · caliente · vaso de papel')['lines'][0]['variant_id']);
        $this->assertSame($this->variant('Latte natural', 'vaso_papel', 'caliente')->id,
            WhatsAppOrder::draft('• 1 x Latte natural · Caliente')['lines'][0]['variant_id']);

        // A presentación the product doesn't have
        $draft = WhatsAppOrder::draft('• 1 x Americano · Botella fría ($30)');
        $this->assertSame($this->variant('Americano', 'vaso')->id, $draft['lines'][0]['variant_id']);
        $this->assertSame(['Americano no tiene «Botella fría» en el menú; puse Vaso frío. Revísalo.'], $draft['warnings']);
    }

    public function test_draft_finds_the_customer_by_name(): void
    {
        $ana = Customer::create(['name' => 'Ana Lopez', 'active' => true]);
        Customer::create(['name' => 'Ana López', 'active' => false]); // inactive: not offered

        $draft = WhatsAppOrder::draft(self::MESSAGE);
        $this->assertSame([$ana->id, null], [$draft['customer_id'], $draft['customer_name']]);

        Customer::create(['name' => 'ANA LÓPEZ', 'active' => true]);
        $draft = WhatsAppOrder::draft(self::MESSAGE);
        $this->assertSame([null, 'Ana López'], [$draft['customer_id'], $draft['customer_name']]);
        $this->assertSame(['Hay 2 clientes que se llaman «Ana López». Elige el correcto en Cliente.'], $draft['warnings']);
    }

    public function test_draft_warns_when_the_code_was_already_used(): void
    {
        $this->actingAs($this->admin);
        OrderBook::save(['customer_name' => 'Ana López', 'source' => 'whatsapp', 'code' => 'A-1221-7KM'],
            [['variant_id' => $this->variant('Americano', 'vaso')->id, 'qty' => 2, 'unit_price' => 30]]);

        $this->assertSame(
            ['El código A-1221-7KM ya es del pedido de Ana López del 21/12 10:00 ($60, nuevo). Puede ser el mismo pedido: revísalo antes de guardar. Si es otro, este se guarda con un código nuevo.'],
            WhatsAppOrder::draft(self::MESSAGE)['warnings'],
        );
    }

    public function test_order_book_keeps_a_valid_unused_code_on_new_orders_only(): void
    {
        $this->actingAs($this->admin);
        $line = [['variant_id' => $this->variant('Americano', 'vaso')->id, 'qty' => 1, 'unit_price' => 30]];

        $first = OrderBook::save(['source' => 'whatsapp', 'code' => 'a-1221-7km'], $line);
        $this->assertSame('A-1221-7KM', $first->code);

        // Taken or not a code: a new one
        $taken = OrderBook::save(['source' => 'whatsapp', 'code' => 'A-1221-7KM'], $line);
        $junk = OrderBook::save(['source' => 'whatsapp', 'code' => 'DROP TABLE'], $line);
        foreach ([$taken, $junk] as $order) {
            $this->assertNotSame('A-1221-7KM', $order->code);
            $this->assertMatchesRegularExpression('/^A-1221-[2-9A-HJKMNP-Z]{2,3}$/', $order->code);
        }

        // Editing never changes the code
        $edited = OrderBook::save(['source' => 'whatsapp', 'code' => 'A-1221-ZZZ'], $line, $junk);
        $this->assertSame($junk->code, $edited->code);
    }

    // --- In the admin -------------------------------------------------------------------------

    public function test_paste_fills_the_caja_and_saving_keeps_the_messages_code(): void
    {
        $this->actingAs($this->admin);

        $page = Livewire::test(CreateOrder::class)
            ->call('addVariant', $this->variant('Latte vainilla', 'vaso')->id) // replaced by the paste
            ->callAction('pasteWhatsApp', data: ['message' => self::MESSAGE])
            ->assertHasNoActionErrors()
            ->assertNotified('Pedido armado desde WhatsApp')
            ->assertSet('pastedCode', 'A-1221-7KM')
            ->assertSet('pasteWarnings', [])
            ->assertFormSet(['source' => 'whatsapp', 'customer_name' => 'Ana López', 'notes' => "Sin azúcar & para llevar\nentregar a las 11"])
            ->assertSee('Desde WhatsApp · A-1221-7KM')
            ->assertSee('$285');
        $this->assertCount(2, $page->get('lines'));

        $page->call('save')->assertHasNoErrors()->assertNotified('Pedido registrado: A-1221-7KM');

        $order = Order::with('items')->sole();
        $this->assertSame(['A-1221-7KM', 'whatsapp', 'Ana López', '285.00', 'nuevo'],
            [$order->code, $order->source, $order->customer_name, $order->total, $order->status]);
        $this->assertSame('2 × Americano · Vaso frío, 5 × Cold brew latte natural · Botella fría', $order->summary());
    }

    public function test_pasting_the_same_message_again_warns_and_saves_with_a_new_code(): void
    {
        $this->actingAs($this->admin);
        Livewire::test(CreateOrder::class)->callAction('pasteWhatsApp', data: ['message' => self::MESSAGE])->call('save');

        Livewire::test(CreateOrder::class)
            ->callAction('pasteWhatsApp', data: ['message' => self::MESSAGE])
            ->assertNotified('Pedido armado desde WhatsApp')
            ->assertSee('El código A-1221-7KM ya es del pedido de Ana López')
            ->call('saveDelivered')
            ->assertHasNoErrors();

        $this->assertSame(2, Order::count());
        $second = Order::latest('id')->first();
        $this->assertNotSame('A-1221-7KM', $second->code);
        $this->assertSame('entregado', $second->status);
    }

    public function test_a_message_without_menu_products_changes_nothing(): void
    {
        $this->actingAs($this->admin);
        $americano = $this->variant('Americano', 'vaso')->id;

        $page = Livewire::test(CreateOrder::class)
            ->call('addVariant', $americano)
            ->callAction('pasteWhatsApp', data: ['message' => 'hola, ¿tienen pan?'])
            ->assertNotified('No encontré productos del menú en el mensaje');
        $this->assertSame([$americano], array_column($page->get('lines'), 'variant_id'));
        $page->assertSet('pastedCode', null)->assertFormSet(['source' => 'panel']);

        Livewire::test(CreateOrder::class)
            ->callAction('pasteWhatsApp', data: ['message' => ''])
            ->assertHasActionErrors(['message' => 'required']);
    }

    public function test_paste_is_offered_from_the_list_and_opens_on_nuevo_pedido(): void
    {
        $this->actingAs($this->admin);

        $this->get('/admin/pedidos')->assertOk()->assertSee('Pegar de WhatsApp')->assertSee('/admin/pedidos/nuevo?action=pasteWhatsApp', false);
        $this->get('/admin/pedidos/nuevo?action=pasteWhatsApp')->assertOk()->assertSee('Pegar de WhatsApp');

        $this->assertSame([], Livewire::test(CreateOrder::class)->call('mountDefaultActions')->get('mountedActions'));
        $opened = Livewire::withQueryParams(['action' => 'pasteWhatsApp'])->test(CreateOrder::class)->call('mountDefaultActions');
        $this->assertSame(['pasteWhatsApp'], array_column($opened->get('mountedActions'), 'name'));
    }

    public function test_editing_an_order_has_no_paste(): void
    {
        $this->actingAs($this->admin);
        $order = OrderBook::save(['source' => 'panel'], [['variant_id' => $this->variant('Americano', 'vaso')->id, 'qty' => 1, 'unit_price' => 30]]);

        Livewire::test(EditOrder::class, ['record' => $order->getRouteKey()])->assertActionDoesNotExist('pasteWhatsApp');
    }

    // --- The public page ----------------------------------------------------------------------

    public function test_page_gives_the_cart_script_what_it_needs_for_the_code(): void
    {
        $this->get('/')->assertOk()
            ->assertSee('"prefix":"A"', false)
            ->assertSee('"timezone":"America\/Mexico_City"', false)
            ->assertSee('"alphabet":"23456789ABCDEFGHJKMNPQRSTUVWXYZ"', false)
            ->assertSee('Código de pedido: ${orderCode}', false);

        app(CafeSettings::class)->save(['order_code_prefix' => 'AR']);
        $this->get('/')->assertSee('"prefix":"AR"', false);

        // Something else in the database never reaches the script
        app(CafeSettings::class)->save(['order_code_prefix' => '"><b']);
        $this->get('/')->assertSee('"prefix":"A"', false)->assertDontSee('"><b', false);
    }
}
