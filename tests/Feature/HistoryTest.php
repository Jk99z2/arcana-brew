<?php

namespace Tests\Feature;

use App\Models\MenuItem;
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
        $item = MenuItem::create(['name' => 'Galleta', 'price' => 25, 'tone' => 'crema']);
        $item->update(['price' => 27.5]);
        $item->delete();

        $revs = Revision::orderBy('id')->get();
        $this->assertSame(['created', 'updated', 'deleted'], $revs->pluck('action')->all());
        $this->assertSame(['25.00', '27.50'], $revs[1]->changes['price']);
        $this->assertSame('Galleta', $revs[2]->label);
        $this->assertArrayHasKey('sort', $revs[2]->changes, 'delete keeps the position for undo');
    }

    public function test_sold_out_and_category_changes_are_recorded_and_undoable(): void
    {
        $item = MenuItem::where('name', 'Latte')->first();
        $item->update(['available' => false, 'category' => 'Calientes']);

        $rev = Revision::sole();
        $this->assertSame([true, false], $rev->changes['available']);
        $this->assertSame([null, 'Calientes'], $rev->changes['category']);
        $this->assertSame('Disponible', History::label('available'));

        History::undo($rev);
        $item->refresh();
        $this->assertTrue($item->available);
        $this->assertNull($item->category);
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
        $item = MenuItem::where('name', 'Espresso')->first();
        $item->update(['price' => 39.5, 'name' => 'Espresso doble']);

        History::undo(Revision::sole());

        $item->refresh();
        $this->assertSame('Espresso', $item->name);
        $this->assertSame('35.00', $item->price);
    }

    public function test_undo_delete_restores_the_product_in_its_old_position(): void
    {
        $item = MenuItem::where('name', 'Latte')->first();
        $sort = $item->sort;
        $item->delete();

        History::undo(Revision::sole());

        $back = MenuItem::where('name', 'Latte')->sole();
        $this->assertSame($sort, $back->sort);
        $this->assertSame('tan', $back->tone);
    }

    public function test_undo_chains_create_then_redo(): void
    {
        MenuItem::create(['name' => 'Temporal', 'price' => 10, 'tone' => 'sage']);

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
        $item = MenuItem::create(['name' => 'Temporal', 'price' => 10, 'tone' => 'sage']);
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
        $item->update(['image' => 'cafe/new.webp']);

        $disk->assertExists('cafe/old.webp');      // still in the history, undo can bring it back
        $disk->assertExists('cafe/new.webp');
        $disk->assertMissing('cafe/orphan.webp');  // referenced by nothing

        History::undo(Revision::latest('id')->first());
        $this->assertSame('cafe/old.webp', $item->refresh()->image);
    }

    public function test_history_is_pruned_to_the_newest_entries(): void
    {
        $disk = Storage::disk('public');
        $disk->put('cafe/very-old.webp', 'x');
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
}
