<?php

namespace Tests\Feature;

use App\Filament\Concerns\HasLivePreview;
use App\Filament\Pages\ManageSite;
use App\Filament\Resources\MenuItems\Pages\CreateMenuItem;
use App\Filament\Resources\MenuItems\Pages\EditMenuItem;
use App\Filament\Resources\MenuItems\Pages\ListMenuItems;
use App\Filament\Resources\Recipes\Pages\CreateRecipe;
use App\Filament\Resources\Recipes\Pages\ListRecipes;
use App\Filament\Resources\Revisions\Pages\ListRevisions;
use App\Models\MenuItem;
use App\Models\MenuItemVariant;
use App\Models\Recipe;
use App\Models\Revision;
use App\Models\User;
use App\Support\CafeSettings;
use Filament\Forms\Components\Repeater;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\TestCase;

class AdminPanelTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('public');
        Storage::fake('local'); // Livewire temporary uploads
        $this->admin = User::factory()->create(['name' => 'Admin']);
    }

    public function test_guests_are_sent_to_login(): void
    {
        foreach (['/admin', '/admin/sitio', '/admin/menu', '/admin/recetas', '/admin/historial', '/admin/novedades', '/admin/preview'] as $url) {
            $this->get($url)->assertRedirect('/admin/login');
        }
        $this->get('/admin/login')->assertOk();
    }

    public function test_dusk_login_routes_do_not_exist_outside_the_dusk_container(): void
    {
        // Laravel Dusk's /_dusk/login/{id} logs anyone in; it must only exist when APP_ENV=dusk
        $this->get('/_dusk/login/'.$this->admin->id)->assertNotFound();
        $this->get('/_dusk/user')->assertNotFound();
        $this->assertGuest();
    }

    public function test_admin_pages_load(): void
    {
        $this->actingAs($this->admin);

        $this->get('/admin/sitio')->assertOk()->assertSee('Vista previa');
        $this->get('/admin/menu')->assertOk()->assertSee('Cold brew latte natural')
            ->assertSee('Botella fría · $45 · 55 %')
            ->assertSee('Vaso de papel caliente · $40 · 51 % · apagada');
        $this->get('/admin/menu/create')->assertOk();
        $this->get('/admin/menu/1/edit')->assertOk()->assertSee('Presentaciones');
        $this->get('/admin/recetas')->assertOk()->assertSee('Aún no hay recetas');
        $this->get('/admin/recetas/create')->assertOk();
        $this->get('/admin/historial')->assertOk();
        $this->get('/admin/novedades')->assertOk()->assertSee('Versión '.config('changelog.0.version'));
    }

    public function test_sitio_saves_and_records_history(): void
    {
        $this->actingAs($this->admin);

        Livewire::test(ManageSite::class)
            ->fillForm(['name' => 'Luna Café', 'hero_title' => "Uno\r\nDos", 'colors.verde' => '#AA0000'])
            ->call('save')
            ->assertHasNoFormErrors()
            ->assertNotified('Cambios guardados');

        $s = (new CafeSettings)->formState();
        $this->assertSame('Luna Café', $s['name']);
        $this->assertSame("Uno\nDos", $s['hero_title'], 'Windows line breaks are normalized');
        $this->assertSame('#AA0000', $s['colors']['verde']);
        $this->assertSame($this->admin->id, Revision::sole()->user_id);
    }

    public function test_textos_tab_saves_section_texts(): void
    {
        $this->actingAs($this->admin);

        Livewire::test(ManageSite::class)
            ->fillForm(['menu_title' => "Nuevo\r\ntítulo", 'perk_2' => 'Pan casero', 'sticker' => "Hola\r\nvecino"])
            ->call('save')
            ->assertHasNoFormErrors();

        $s = (new CafeSettings)->formState();
        $this->assertSame("Nuevo\ntítulo", $s['menu_title']);
        $this->assertSame('Pan casero', $s['perk_2']);
        $this->assertSame("Hola\nvecino", $s['sticker']);
        $this->assertSame('Franja: texto 2', \App\Support\History::label('perk_2'));

        $this->get('/')->assertSee('Nuevo<br>', false)->assertSee('Pan casero')->assertSee('Hola<br>', false);
    }

    public function test_sitio_validation(): void
    {
        $this->actingAs($this->admin);

        Livewire::test(ManageSite::class)
            ->fillForm([
                'whatsapp' => '+52 314',
                'socials.instagram' => 'javascript:alert(1)',
                'colors.verde' => 'red',
                'name' => '',
            ])
            ->call('save')
            ->assertHasFormErrors(['whatsapp', 'socials.instagram', 'colors.verde', 'name' => 'required']);

        $this->assertSame(0, Revision::count());
    }

    public function test_hero_upload_is_optimized(): void
    {
        $this->actingAs($this->admin);

        Livewire::test(ManageSite::class)
            ->fillForm(['hero_image' => UploadedFile::fake()->image('hero.jpg', 3000, 2000)])
            ->call('save')
            ->assertHasNoFormErrors();

        $path = (new CafeSettings)->formState()['hero_image'];
        $this->assertStringEndsWith('.webp', $path);
        $this->assertSame(1600, getimagesize(Storage::disk('public')->path($path))[0]);
    }

    public function test_create_product_with_presentations_and_photos(): void
    {
        $this->actingAs($this->admin);
        $undoRepeaterFake = Repeater::fake();

        Livewire::test(CreateMenuItem::class)
            ->fillForm([
                'name' => 'Frappé moka',
                'description' => 'Hecho en casa.',
                'tone' => 'bronze',
                'image' => UploadedFile::fake()->image('frappe.jpg', 1200, 1200),
                'variants' => [
                    ['container' => 'vaso', 'temperature' => 'frio', 'price' => '45.5', 'cost' => '20', 'available' => true, 'image' => null],
                    ['container' => 'pet', 'temperature' => 'frio', 'price' => '50', 'cost' => '', 'available' => true,
                        'image' => [UploadedFile::fake()->image('botella.jpg', 1600, 1600)]],
                ],
            ])
            ->call('create')
            ->assertHasNoFormErrors();

        $undoRepeaterFake();

        $item = MenuItem::where('name', 'Frappé moka')->sole();
        $this->assertSame(11, $item->sort, 'new products go to the end');
        $this->assertSame(800, getimagesize(Storage::disk('public')->path($item->image))[0]);

        [$vaso, $botella] = $item->variants->all();
        $this->assertSame(['vaso', 'frio', '45.50', '20.00', 1], [$vaso->container, $vaso->temperature, $vaso->price, $vaso->cost, $vaso->sort]);
        $this->assertSame(['pet', null, 2], [$botella->container, $botella->cost, $botella->sort]);
        $this->assertSame(800, getimagesize(Storage::disk('public')->path($botella->image))[0], 'presentación photos are optimized too');

        $this->get('/')->assertSee('Frappé moka')->assertSee('$45.50')->assertSee('Botella fría');
    }

    public function test_product_availability_and_category_from_the_form(): void
    {
        $this->actingAs($this->admin);
        $undoRepeaterFake = Repeater::fake();

        Livewire::test(CreateMenuItem::class)
            ->fillForm(['name' => 'Concha', 'tone' => 'tan', 'category' => '  Panadería ', 'available' => false,
                'variants' => [['container' => 'vaso', 'temperature' => null, 'price' => '18', 'cost' => null, 'available' => true]]])
            ->call('create')
            ->assertHasNoFormErrors();

        $undoRepeaterFake();

        $item = MenuItem::where('name', 'Concha')->sole();
        $this->assertFalse($item->available);
        $this->assertSame('Panadería', $item->category, 'trimmed');
    }

    public function test_edit_a_presentation_price_and_turn_one_off(): void
    {
        $this->actingAs($this->admin);
        $item = MenuItem::where('name', 'Latte vainilla')->sole();
        [$vaso, $papel] = $item->variants->all();

        Livewire::test(EditMenuItem::class, ['record' => $item->id])
            ->set("data.variants.record-{$vaso->id}.price", '42')
            ->set("data.variants.record-{$vaso->id}.available", false)
            ->call('save')
            ->assertHasNoFormErrors();

        $vaso->refresh();
        $this->assertSame('42.00', $vaso->price);
        $this->assertFalse($vaso->available);
        $this->assertSame('45.00', $papel->fresh()->price);
        $this->assertSame('Latte vainilla · Vaso frío', Revision::latest('id')->first()->label);

        // Both presentaciones off: the drink leaves the page
        $this->get('/')->assertDontSee('Latte vainilla');
    }

    public function test_margin_helper_text(): void
    {
        $this->assertSame('Margen: 52 % ($20.93 por pieza)', \App\Filament\Resources\MenuItems\Schemas\MenuItemForm::marginText('40', '19.07'));
        $this->assertSame('Sin costo, no se calcula el margen.', \App\Filament\Resources\MenuItems\Schemas\MenuItemForm::marginText('40', null));
        $this->assertNull(MenuItemVariant::marginOf(0, 5));
    }

    public function test_menu_table_colors_margins_by_the_ventas_levels(): void
    {
        $item = MenuItem::with('variants')->where('name', 'Americano')->sole();
        $vaso = $item->variants->firstWhere('container', 'vaso');   // $30, cost $12.91: 57 %
        $label = \App\Filament\Resources\MenuItems\Tables\MenuItemsTable::presentation($vaso);
        $color = fn () => \App\Filament\Resources\MenuItems\Tables\MenuItemsTable::marginColor($item, $label);

        $this->assertSame('Vaso frío · $30 · 57 %', $label);
        $this->assertSame('success', $color());

        (new CafeSettings)->save(['margin_low' => 40, 'margin_mid' => 60]);
        app()->forgetInstance(CafeSettings::class);
        $this->assertSame('warning', $color());

        (new CafeSettings)->save(['margin_low' => 70, 'margin_mid' => 80]);
        app()->forgetInstance(CafeSettings::class);
        $this->assertSame('danger', $color());
    }

    public function test_ventas_tab_saves_margin_levels(): void
    {
        $this->actingAs($this->admin);

        Livewire::test(ManageSite::class)
            ->fillForm(['margin_low' => 35, 'margin_mid' => 55])
            ->call('save')
            ->assertHasNoFormErrors();

        $s = (new CafeSettings)->formState();
        $this->assertEquals(35, $s['margin_low']);
        $this->assertEquals(55, $s['margin_mid']);

        Livewire::test(ManageSite::class)
            ->fillForm(['margin_low' => 60, 'margin_mid' => 50])
            ->call('save')
            ->assertHasFormErrors(['margin_mid']);
    }

    public function test_menu_table_bulk_actions(): void
    {
        $this->actingAs($this->admin);
        $records = MenuItem::whereIn('name', ['Americano', 'Americano pintado'])->get();

        Livewire::test(ListMenuItems::class)
            ->callTableBulkAction('setCategory', $records, data: ['category' => 'Fríos'])
            ->callTableBulkAction('markSoldOut', $records)
            ->assertHasNoTableBulkActionErrors();

        foreach ($records->fresh() as $item) {
            $this->assertSame('Fríos', $item->category);
            $this->assertFalse($item->available);
        }

        Livewire::test(ListMenuItems::class)->callTableBulkAction('markAvailable', $records);
        $this->assertTrue($records->fresh()->every->available);
    }

    public function test_sitio_hours_map_and_share_image(): void
    {
        $this->actingAs($this->admin);

        Livewire::test(ManageSite::class)
            ->fillForm([
                'hours' => "Lun–Vie 7–20\r\nSáb 8–14",
                'maps_url' => 'https://maps.app.goo.gl/abc',
                'share_image' => UploadedFile::fake()->image('compartir.png', 2400, 1260),
            ])
            ->call('save')
            ->assertHasNoFormErrors();

        $s = (new CafeSettings)->formState();
        $this->assertSame("Lun–Vie 7–20\nSáb 8–14", $s['hours']);
        $this->assertStringEndsWith('.jpg', $s['share_image']);
        $this->assertSame([1200, 630], array_slice(getimagesize(Storage::disk('public')->path($s['share_image'])), 0, 2));

        Livewire::test(ManageSite::class)
            ->fillForm(['maps_url' => 'javascript:alert(1)'])
            ->call('save')
            ->assertHasFormErrors(['maps_url']);
    }

    public function test_product_validation(): void
    {
        $this->actingAs($this->admin);

        $undoRepeaterFake = Repeater::fake();

        Livewire::test(CreateMenuItem::class)
            ->fillForm(['name' => '', 'tone' => 'pink', 'variants' => [
                ['container' => 'vaso', 'temperature' => 'frio', 'price' => '-1', 'cost' => '', 'available' => true],
                ['container' => 'vaso', 'temperature' => 'frio', 'price' => '30', 'cost' => 'abc', 'available' => true],
            ]])
            ->call('create')
            ->assertHasFormErrors(['name' => 'required', 'tone', 'variants.0.price', 'variants.1.cost', 'variants.0.container', 'variants.1.container']);

        $undoRepeaterFake();
        $this->assertSame(0, MenuItem::where('name', '')->count());
    }

    public function test_live_preview_shows_unsaved_changes_only_to_the_editor(): void
    {
        $this->actingAs($this->admin);

        // set() goes through Livewire's update cycle like the browser's live fields do
        $variant = MenuItem::find(1)->variants->first();

        Livewire::test(EditMenuItem::class, ['record' => 1])
            ->set('data.name', 'Cold brew borrador')
            ->set("data.variants.record-{$variant->id}.price", '99')
            ->assertDispatched('arcana-preview-refresh');

        $this->assertSame('Cold brew borrador', Cache::get(HasLivePreview::cacheKey())['menu_item']['name']);

        $this->get('/admin/preview')
            ->assertOk()
            ->assertSee('Vista previa · sin guardar')
            ->assertSee('Cold brew borrador')
            ->assertSee('$99');

        // Not saved: the public page and the database are unchanged
        $this->get('/')->assertDontSee('Cold brew borrador');
        $this->assertSame('Cold brew latte natural', MenuItem::find(1)->name);
        $this->assertSame('45.00', $variant->fresh()->price);
    }

    public function test_historial_undo_action(): void
    {
        $this->actingAs($this->admin);
        $variant = MenuItem::find(1)->variants->first();
        $variant->update(['price' => 39.5]);
        $rev = Revision::sole();

        Livewire::test(ListRevisions::class)
            ->assertCanSeeTableRecords([$rev])
            ->callTableAction('undo', $rev)
            ->assertNotified('Cambio deshecho');

        $this->assertSame('45.00', $variant->fresh()->price);
    }

    public function test_recetas_start_empty_and_keep_files_private(): void
    {
        $this->actingAs($this->admin);
        $this->assertSame(0, Recipe::count());
        $variant = MenuItemVariant::where('container', 'pet')->first();

        Livewire::test(CreateRecipe::class)
            ->fillForm([
                'title' => 'Cold brew de la casa',
                'menu_item_variant_id' => $variant->id,
                'ingredients' => "80 g de café\n1 L de agua",
                'attachment' => UploadedFile::fake()->create('receta.pdf', 120, 'application/pdf'),
            ])
            ->call('create')
            ->assertHasNoFormErrors();

        $recipe = Recipe::sole();
        $this->assertSame('receta.pdf', $recipe->attachment_name);
        $this->assertStringStartsWith('recetas/', $recipe->attachment);
        Storage::disk('local')->assertExists($recipe->attachment);
        Storage::disk('public')->assertMissing($recipe->attachment);

        Livewire::test(ListRecipes::class)
            ->assertCanSeeTableRecords([$recipe])
            ->assertTableActionVisible('download', $recipe);

        $path = $recipe->attachment;
        $recipe->delete();
        Storage::disk('local')->assertMissing($path);
    }
}
