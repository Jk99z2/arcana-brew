<?php

namespace App\Support;

use Illuminate\Support\Facades\DB;

/**
 * Inserts a menu in the config/cafe.php shape (drinks with their presentaciones) straight
 * into the database, without model events (so nothing goes to the Historial).
 */
class MenuSeeder
{
    public static function insert(array $menu): void
    {
        $now = now();

        DB::transaction(function () use ($menu, $now) {
            $sort = (int) DB::table('menu_items')->max('sort');

            foreach (array_values($menu) as $item) {
                $id = DB::table('menu_items')->insertGetId([
                    'name'        => $item['name'],
                    'description' => $item['description'] ?? '',
                    'tone'        => $item['tone'] ?? 'crema',
                    'image'       => null,
                    'available'   => $item['available'] ?? true,
                    'category'    => $item['category'] ?? null,
                    'sort'        => ++$sort,
                    'created_at'  => $now,
                    'updated_at'  => $now,
                ]);

                foreach (array_values($item['variants'] ?? []) as $i => $variant) {
                    DB::table('menu_item_variants')->insert([
                        'menu_item_id' => $id,
                        'temperature'  => $variant['temperature'] ?? null,
                        'container'    => $variant['container'],
                        'price'        => $variant['price'],
                        'cost'         => $variant['cost'] ?? null,
                        'image'        => null,
                        'available'    => $variant['available'] ?? true,
                        'sort'         => $i + 1,
                        'created_at'   => $now,
                        'updated_at'   => $now,
                    ]);
                }
            }
        });
    }
}
