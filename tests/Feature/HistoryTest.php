<?php

namespace Tests\Feature;

use App\Models\MenuItem;
use App\Models\MenuItemVariant;
use App\Models\Revision;
use App\Models\User;
use App\Support\CafeSettings;
use App\Support\History;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class HistoryTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('public');
    }

    private function settings(): CafeSettings
    {
        return new CafeSettings;
    }

    public function test_settings_save_records_only_changed_fields_and_the_user(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user);

        $this->settings()->save(['name' => 'Luna', 'tagline' => 'Tu café, a otro nivel.', 'colors' => ['verde' => '#AA0000']]);

        $rev = Revision::sole();
        $this->assertSame('sitio', $rev->subject);
        $this->assertSame('updated', $rev->action);
        $this->assertSame($user->id, $rev->user_id);
        $this->assertSame([
            'name' => ['Arcana Brew', 'Luna'],
            'colors.verde' => ['#264429', '#AA0000'],
        ], $rev->changes, 'unchanged tagline is not recorded');
    }

    public function test_saving_identical_values_records_nothing(): void
    {
        $this->settings()->save(['name' => 'Arcana Brew']);

        $this->assertSame(0, Revision::count());
    }

    public function test_product_create_update_delete_are_recorded(): void
    {
        $item = MenuItem::create(['name' => 'Galleta', 'tone' => 'crema']);
        $item->update(['description' => 'De avena']);
        $item->delete();

        $revs = Revision::orderBy('id')->get();
        $this->assertSame(['created', 'updated', 'deleted'], $revs->pluck('action')->all());
        $this->assertSame([null, 'De avena'], $revs[1]->changes['description']);
        $this->assertSame('Galleta', $revs[2]->label);
        $this->assertArrayHasKey('sort', $revs[2]->changes, 'delete keeps the position for undo');
    }

    public function test_sold_out_and_category_changes_are_recorded_and_undoable(): void
    {
        $item = MenuItem::where('name', 'Latte natural')->first();
        $item->update(['available' => false, 'category' => 'Calientes']);

        $rev = Revision::sole();
        $this->assertSame([true, false], $rev->changes['available']);
        $this->assertSame(['Latte', 'Calientes'], $rev->changes['category']);
        $this->assertSame('Disponible', History::label('available'));

        History::undo($rev);
        $item->refresh();
        $this->assertTrue($item->available);
        $this->assertSame('Latte', $item->category);
    }

    public function test_reordering_is_not_recorded(): void
    {
        MenuItem::first()->update(['sort' => 99]);

        $this->assertSame(0, Revision::count());
    }

    public function test_undo_settings_change(): void
    {
        $this->settings()->save(['name' => 'Luna', 'colors' => ['verde' => '#AA0000']]);

        History::undo(Revision::sole());

        $s = $this->settings()->formState();
        $this->assertSame('Arcana Brew', $s['name']);
        $this->assertSame('#264429', $s['colors']['verde']);
        $this->assertSame('restored', Revision::latest('id')->first()->action);
    }

    public function test_undo_product_edit(): void
    {
        $item = MenuItem::where('name', 'Americano')->first();
        $item->update(['description' => 'Otro', 'name' => 'Americano doble']);

        History::undo(Revision::sole());

        $item->refresh();
        $this->assertSame('Americano', $item->name);
        $this->assertSame('Espresso y agua.', $item->description);
    }

    public function test_presentation_changes_are_recorded_with_the_product_name_and_undoable(): void
    {
        $variant = MenuItemVariant::where('container', 'vaso')->whereHas('menuItem', fn ($q) => $q->where('name', 'Latte vainilla'))->sole();
        $variant->update(['price' => 42, 'cost' => 20.5, 'available' => false]);

        $rev = Revision::sole();
        $this->assertSame('presentacion', $rev->subject);
        $this->assertSame('Latte vainilla · Vaso frío', $rev->label);
        $this->assertSame(['40.00', '42.00'], $rev->changes['price']);
        $this->assertSame(['19.93', '20.50'], $rev->changes['cost']);
        $this->assertSame([true, false], $rev->changes['available']);

        History::undo($rev);
        $variant->refresh();
        $this->assertSame('40.00', $variant->price);
        $this->assertSame('19.93', $variant->cost);
        $this->assertTrue($variant->available);
        $this->assertSame('restored', Revision::latest('id')->first()->action);
    }

    public function test_undo_presentation_create_and_delete(): void
    {
        $item = MenuItem::where('name', 'Americano')->first();
        $new = $item->variants()->create(['container' => 'pet', 'temperature' => 'frio', 'price' => 35, 'cost' => 15]);
        $this->assertSame('created', Revision::latest('id')->first()->action);

        History::undo(Revision::latest('id')->first());     // undo the create: gone
        $this->assertNull(MenuItemVariant::find($new->id));

        $vaso = $item->variants()->where('container', 'vaso')->sole();
        $vaso->delete();
        $deleted = Revision::latest('id')->first();
        $this->assertSame('deleted', $deleted->action);
        $this->assertTrue(History::canUndo($deleted));

        History::undo($deleted);                             // undo the delete: back, same product and place
        $back = $item->variants()->where('container', 'vaso')->sole();
        $this->assertSame('30.00', $back->price);
        $this->assertSame('12.91', $back->cost);
        $this->assertSame($vaso->sort, $back->sort);
    }

    public function test_reordering_presentations_is_not_recorded(): void
    {
        MenuItemVariant::first()->update(['sort' => 9]);

        $this->assertSame(0, Revision::count());
    }

    public function test_undo_delete_restores_the_product_in_its_old_position(): void
    {
        $item = MenuItem::where('name', 'Latte caramelo')->first();
        $sort = $item->sort;
        $item->delete();

        $this->assertSame(0, MenuItemVariant::where('menu_item_id', $item->id)->count(), 'presentaciones go with the product');
        $rev = Revision::sole();   // one entry, not one per presentación

        History::undo($rev);

        $back = MenuItem::where('name', 'Latte caramelo')->sole();
        $this->assertSame($sort, $back->sort);
        $this->assertSame('sage', $back->tone);
        $this->assertSame(
            [['vaso', 'frio', '45.00', '21.38', true], ['vaso_papel', 'caliente', '45.00', '22.06', false]],
            $back->variants->map(fn ($v) => [$v->container, $v->temperature, $v->price, $v->cost, $v->available])->all(),
            'and comes back with its presentaciones',
        );
    }

    public function test_undo_chains_create_then_redo(): void
    {
        MenuItem::create(['name' => 'Temporal', 'tone' => 'sage']);

        History::undo(Revision::latest('id')->first());   // undo create -> deleted
        $this->assertSame(0, MenuItem::where('name', 'Temporal')->count());

        $undo = Revision::latest('id')->first();
        $this->assertSame('restored', $undo->action);
        $this->assertTrue(History::canUndo($undo));

        History::undo($undo);                                // undo the undo -> back
        $this->assertSame(1, MenuItem::where('name', 'Temporal')->count());
    }

    public function test_can_undo_is_false_when_it_no_longer_applies(): void
    {
        $item = MenuItem::create(['name' => 'Temporal', 'tone' => 'sage']);
        $created = Revision::sole();
        $item->delete();

        $this->assertFalse(History::canUndo($created), 'cannot undo a creation once the product is gone');
    }

    public function test_replaced_photos_are_kept_while_history_references_them(): void
    {
        $disk = Storage::disk('public');
        $disk->put('cafe/old.webp', 'old');
        $item = MenuItem::first();
        $item->update(['image' => 'cafe/old.webp']);

        // Each upload is written just before the save that references it, as in the admin
        $disk->put('cafe/new.webp', 'new');
        $disk->put('cafe/orphan.webp', 'nobody uses this');
        $disk->put('cafe/just-uploaded.webp', 'a save may still be using this');
        $this->age($disk, 'cafe/old.webp', 'cafe/new.webp', 'cafe/orphan.webp');
        $item->update(['image' => 'cafe/new.webp']);

        $disk->assertExists('cafe/old.webp');      // still in the history, undo can bring it back
        $disk->assertExists('cafe/new.webp');
        $disk->assertMissing('cafe/orphan.webp');  // referenced by nothing
        $disk->assertExists('cafe/just-uploaded.webp'); // too recent to tell

        History::undo(Revision::latest('id')->first());
        $this->assertSame('cafe/old.webp', $item->refresh()->image);
    }

    public function test_presentation_photos_are_kept_while_in_use_or_referenced(): void
    {
        $disk = Storage::disk('public');
        $variant = MenuItemVariant::first();

        $disk->put('cafe/botella.webp', 'x');
        $variant->update(['image' => 'cafe/botella.webp']);
        $disk->put('cafe/orphan.webp', 'nobody');
        $this->age($disk, 'cafe/botella.webp', 'cafe/orphan.webp');
        $this->settings()->save(['name' => 'Trigger prune']);

        $disk->assertExists('cafe/botella.webp');
        $disk->assertMissing('cafe/orphan.webp');

        // Deleting the product keeps the photo: the delete revision stores its presentaciones
        $variant->menuItem->delete();
        $this->settings()->save(['name' => 'Prune again']);
        $disk->assertExists('cafe/botella.webp');
    }

    public function test_old_revisions_with_a_product_price_still_undo_the_other_fields(): void
    {
        $item = MenuItem::where('name', 'Americano')->first();
        $rev = Revision::create([
            'subject' => 'producto', 'subject_id' => $item->id, 'label' => 'Americano', 'action' => 'updated',
            'changes' => ['price' => ['40.00', '45.00'], 'name' => ['Americano viejo', 'Americano']],
        ]);

        History::undo($rev);

        $this->assertSame('Americano viejo', $item->refresh()->name);
    }

    public function test_history_is_pruned_to_the_newest_entries(): void
    {
        $disk = Storage::disk('public');
        $disk->put('cafe/very-old.webp', 'x');
        $this->age($disk, 'cafe/very-old.webp');
        $this->settings()->save(['logo' => 'cafe/very-old.webp']);
        $this->settings()->save(['logo' => null]);

        // Fill up past KEEP with cheap revisions
        $rows = [];
        for ($i = 0; $i < History::KEEP; $i++) {
            $rows[] = ['subject' => 'sitio', 'label' => 'Sitio', 'action' => 'updated', 'changes' => '{"name":["a","b"]}', 'created_at' => now()];
        }
        Revision::insert($rows);
        $this->settings()->save(['name' => 'Trigger prune']);

        $this->assertSame(History::KEEP, Revision::count());
        $disk->assertMissing('cafe/very-old.webp');  // only the pruned revisions referenced it
    }

    /** Files uploaded more than an hour ago (younger ones are never pruned) */
    private function age($disk, string ...$files): void
    {
        foreach ($files as $file) {
            touch($disk->path($file), now()->subHours(2)->getTimestamp());
        }
    }
}
