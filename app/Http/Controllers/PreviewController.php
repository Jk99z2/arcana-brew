<?php

namespace App\Http\Controllers;

use App\Filament\Concerns\HasLivePreview;
use App\Support\CafeSettings;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Cache;

/** Renders the public page with the admin's unsaved draft (Vista previa). */
class PreviewController extends Controller
{
    public function __invoke(CafeSettings $settings): View
    {
        $draft = Cache::get(HasLivePreview::cacheKey(), []);

        $state = array_replace_recursive($settings->formState(), $draft['settings'] ?? []);
        $menu = $settings->menu();

        if ($item = $draft['menu_item'] ?? null) {
            $index = array_search($item['id'], array_column($menu, 'id'));
            if ($index === false) {
                $menu[] = $item;          // new product: shown at the end
            } else {
                $menu[$index] = $item;
            }
        }

        return view('home', ['cafe' => $settings->resolve($state, $menu), 'preview' => true]);
    }
}
