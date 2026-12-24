<?php

namespace Tests\Feature;

use App\Models\MenuItem;
use App\Models\MenuItemVariant;
use App\Models\Revision;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/** Starting menu (config/cafe.php), arcana:cargar-menu and the move of old prices into presentaciones. */
class MenuSeedTest extends TestCase
{
    // Real migrations (no wrapping transaction): one test rolls some back and runs them again
    use DatabaseMigrations;

    public function test_a_fresh_install_starts_with_the_arcana_menu_prices_and_costs(): void
    {
        $this->assertSame(
            ['Cold brew latte natural', 'Cold brew latte vainilla', 'Cold brew latte caramelo', 'Latte natural', 'Latte vainilla',
                'Latte caramelo', 'Americano', 'Americano pintado', 'Café con leche', 'Capuchino'],
            MenuItem::orderBy('sort')->pluck('name')->all(),
        );

        $bottle = MenuItemVariant::where('container', 'pet')->whereHas('menuItem', fn ($q) => $q->where('name', 'Cold brew latte caramelo'))->sole();
        $this->assertSame(['frio', '50.00', '22.63', true], [$bottle->temperature, $bottle->price, $bottle->cost, $bottle->available]);

        $this->assertSame(0, MenuItemVariant::where('container', 'vaso_papel')->where('available', true)->count(), 'hot paper cups start off');
        $this->assertSame(8, MenuItemVariant::where('available', true)->count());
        $this->assertSame(0, Revision::count(), 'seeding is not an admin change');

        // Every margin of the starting menu is between 50 % and 57 %
        foreach (MenuItemVariant::where('available', true)->get() as $variant) {
            $this->assertGreaterThanOrEqual(0.495, $variant->margin());
            $this->assertLessThan(0.58, $variant->margin());
        }
    }

    public function test_cargar_menu_replaces_the_menu_and_keeps_the_old_one_in_the_historial(): void
    {
        MenuItem::create(['name' => 'Espresso', 'tone' => 'crema'])->variants()->create(['container' => 'vaso', 'price' => 35]);
        $this->assertSame(11, MenuItem::count());

        $this->artisan('arcana:cargar-menu')
            ->expectsConfirmation('¿Reemplazar el menú actual?', 'no')
            ->assertFailed();
        $this->assertSame(11, MenuItem::count(), 'nothing changes without a yes');

        $this->artisan('arcana:cargar-menu', ['--force' => true])->assertSuccessful();

        $this->assertSame(10, MenuItem::count());
        $this->assertSame(0, MenuItem::where('name', 'Espresso')->count());
        $this->assertSame(11, Revision::where('subject', 'producto')->where('action', 'deleted')->count(), 'each old product can be undone');
    }

    public function test_older_installs_get_one_vaso_presentation_with_the_old_price(): void
    {
        // Back to the schema before presentaciones (menu_items.price), with an old product in it.
        // Every migration from presentaciones on (later ones included, so new migrations don't break the count)
        $steps = DB::table('migrations')->where('migration', '>=', '2026_12_20_000000_create_menu_item_variants_table')->count();
        $this->artisan('migrate:rollback', ['--step' => $steps])->assertSuccessful();
        $this->assertTrue(Schema::hasColumn('menu_items', 'price'));
        $this->assertFalse(Schema::hasTable('menu_item_variants'));
        DB::table('menu_items')->insert(['name' => 'Café en grano', 'description' => '', 'price' => 220, 'tone' => 'bronze', 'sort' => 99, 'created_at' => now(), 'updated_at' => now()]);

        $this->artisan('migrate')->assertSuccessful();

        $this->assertFalse(Schema::hasColumn('menu_items', 'price'));
        $grano = MenuItem::where('name', 'Café en grano')->sole();
        $this->assertSame([['vaso', null, '220.00', null]], $grano->variants->map(fn ($v) => [$v->container, $v->temperature, $v->price, $v->cost])->all());
        $this->assertSame(11, MenuItem::count(), 'an existing menu is not reseeded');
    }
}
