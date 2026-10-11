<?php

namespace Tests\Feature;

use App\Filament\Concerns\HasLivePreview;
use App\Filament\Pages\ManageSite;
use App\Filament\Resources\MenuItems\Pages\CreateMenuItem;
use App\Filament\Resources\MenuItems\Pages\EditMenuItem;
use App\Filament\Resources\MenuItems\Pages\ListMenuItems;
use App\Filament\Resources\Revisions\Pages\ListRevisions;
use App\Models\MenuItem;
use App\Models\Revision;
use App\Models\User;
use App\Support\CafeSettings;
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
        foreach (['/admin', '/admin/sitio', '/admin/menu', '/admin/historial', '/admin/novedades', '/admin/preview'] as $url) {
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
        $this->get('/admin/menu')->assertOk()->assertSee('Espresso');
        $this->get('/admin/menu/create')->assertOk();
        $this->get('/admin/menu/1/edit')->assertOk();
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

    public function test_create_product_with_photo(): void
    {
        $this->actingAs($this->admin);

        Livewire::test(CreateMenuItem::class)
            ->fillForm([
                'name' => 'Galleta de avena',
                'price' => '25.5',
                'description' => 'Hecha en casa.',
                'tone' => 'bronze',
                'image' => UploadedFile::fake()->image('galleta.jpg', 1200, 1200),
            ])
            ->call('create')
            ->assertHasNoFormErrors();

        $item = MenuItem::where('name', 'Galleta de avena')->sole();
        $this->assertSame('25.50', $item->price);
        $this->assertSame(9, $item->sort, 'new products go to the end');
        $this->assertSame(800, getimagesize(Storage::disk('public')->path($item->image))[0]);

        $this->get('/')->assertSee('Galleta de avena')->assertSee('$25.50');
    }

    public function test_product_availability_and_category_from_the_form(): void
    {
        $this->actingAs($this->admin);

        Livewire::test(CreateMenuItem::class)
            ->fillForm(['name' => 'Concha', 'price' => '18', 'tone' => 'tan', 'category' => '  Panadería ', 'available' => false])
            ->call('create')
            ->assertHasNoFormErrors();

        $item = MenuItem::where('name', 'Concha')->sole();
        $this->assertFalse($item->available);
        $this->assertSame('Panadería', $item->category, 'trimmed');
    }

    public function test_menu_table_bulk_actions(): void
    {
        $this->actingAs($this->admin);
        $records = MenuItem::whereIn('name', ['Cold Brew', 'Matcha Latte'])->get();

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

        Livewire::test(CreateMenuItem::class)
            ->fillForm(['name' => '', 'price' => '-1', 'tone' => 'pink'])
            ->call('create')
            ->assertHasFormErrors(['name' => 'required', 'price', 'tone']);
    }

    public function test_live_preview_shows_unsaved_changes_only_to_the_editor(): void
    {
        $this->actingAs($this->admin);

        // set() goes through Livewire's update cycle like the browser's live fields do
        Livewire::test(EditMenuItem::class, ['record' => 1])
            ->set('data.name', 'Espresso borrador')
            ->set('data.price', '99')
            ->assertDispatched('arcana-preview-refresh');

        $this->assertSame('Espresso borrador', Cache::get(HasLivePreview::cacheKey())['menu_item']['name']);

        $this->get('/admin/preview')
            ->assertOk()
            ->assertSee('Vista previa · sin guardar')
            ->assertSee('Espresso borrador')
            ->assertSee('$99');

        // Not saved: the public page and the database are unchanged
        $this->get('/')->assertDontSee('Espresso borrador');
        $this->assertSame('Espresso', MenuItem::find(1)->name);
    }

    public function test_historial_undo_action(): void
    {
        $this->actingAs($this->admin);
        MenuItem::find(1)->update(['price' => 39.5]);
        $rev = Revision::sole();

        Livewire::test(ListRevisions::class)
            ->assertCanSeeTableRecords([$rev])
            ->callTableAction('undo', $rev)
            ->assertNotified('Cambio deshecho');

        $this->assertSame('35.00', MenuItem::find(1)->price);
    }
}
