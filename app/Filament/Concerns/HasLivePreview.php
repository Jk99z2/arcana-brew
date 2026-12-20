<?php

namespace App\Filament\Concerns;

use Filament\Forms\Components\Field;
use Filament\Schemas\Components\Component;
use Filament\Schemas\Components\View;
use Filament\Support\Enums\Width;
use Illuminate\Support\Facades\Cache;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;

/**
 * Vista previa: as the form changes, the draft goes to the cache and the
 * preview iframe (route filament.admin.preview) reloads with it.
 *
 * Pages using this return their draft from previewDraft() and make their
 * fields live (see livePreviewFields()).
 */
trait HasLivePreview
{
    /** ['settings' => [...]] or ['menu_item' => [...]] */
    abstract protected function previewDraft(): array;

    public static function cacheKey(): string
    {
        return 'arcana-preview:'.auth()->id();
    }

    public function getMaxContentWidth(): Width|string|null
    {
        return Width::Full;
    }

    /** Livewire hook: any change in the form state */
    public function updatedData(): void
    {
        $this->refreshPreview();
    }

    protected function refreshPreview(): void
    {
        Cache::put(static::cacheKey(), $this->previewDraft(), now()->addHours(2));
        $this->dispatch('arcana-preview-refresh');
    }

    protected function previewPanel(): Component
    {
        return View::make('filament.live-preview');
    }

    /** Sync fields as the user types so the preview can follow. */
    protected static function livePreviewFields(array $components): array
    {
        foreach ($components as $component) {
            if ($component instanceof Field) {
                $component->live(debounce: 600);
            }
        }

        return $components;
    }

    /** Repeater state of the presentaciones -> rows as CafeSettings::resolve() reads them */
    protected static function previewVariants(mixed $state): array
    {
        $rows = [];
        foreach (is_array($state) ? $state : [] as $key => $variant) {
            $rows[] = [
                'id'          => 'borrador-'.$key,
                'temperature' => $variant['temperature'] ?? null,
                'container'   => $variant['container'] ?? null,
                'price'       => is_numeric($variant['price'] ?? null) ? $variant['price'] : 0,
                'image'       => static::previewFile($variant['image'] ?? null),
                'available'   => (bool) ($variant['available'] ?? true),
            ];
        }

        return $rows;
    }

    /** FileUpload state (['uuid' => path|TemporaryUploadedFile]) -> disk path or preview URL */
    protected static function previewFile(mixed $state): ?string
    {
        $file = is_array($state) ? (array_values($state)[0] ?? null) : $state;

        if ($file instanceof TemporaryUploadedFile) {
            return $file->isPreviewable() ? $file->temporaryUrl() : null;
        }

        return is_string($file) && $file !== '' ? $file : null;
    }
}
