{{-- Historial › Ver: old vs new value for each field of a revision --}}
@php
    use App\Support\History;

    $render = function ($field, $value) use ($revision) {
        if ($field !== 'available' && ($value === null || $value === '')) {
            return '<span class="arcana-diff__empty">(vacío)</span>';
        }
        if (in_array($field, History::FILE_FIELDS, true)) {
            $url = e(asset('storage/'.$value));
            return '<img src="'.$url.'" alt="" class="arcana-diff__img">';
        }
        if (str_starts_with($field, 'colors.') && is_string($value) && preg_match(\App\Support\CafeSettings::HEX, $value)) {
            return '<span class="arcana-diff__swatch" style="background:'.e($value).'"></span> '.e($value);
        }
        if ($field === 'available') {
            return $value ? 'Sí' : ($revision->subject === 'presentacion' ? 'No (apagada)' : 'No (agotado)');
        }
        if ($field === 'container') {
            return e(\App\Models\MenuItemVariant::CONTAINERS[$value] ?? $value);
        }
        if ($field === 'temperature') {
            return e(\App\Models\MenuItemVariant::TEMPERATURES[$value] ?? $value);
        }
        if ($field === 'variants' && is_array($value)) {
            return collect($value)->map(fn ($v) => e(\App\Models\MenuItemVariant::label($v['container'] ?? null, $v['temperature'] ?? null).' · '.app(\App\Support\CafeSettings::class)->all()['currency'].($v['price'] ?? '')))->implode('<br>');
        }
        if ($field === 'tone') {
            return e(\App\Models\MenuItem::TONES[$value] ?? $value);
        }
        return nl2br(e(is_scalar($value) ? (string) $value : json_encode($value, JSON_UNESCAPED_UNICODE)));
    };
@endphp

<div class="arcana-diff">
    <p class="arcana-diff__meta">
        {{ $revision->created_at->locale('es')->isoFormat('D [de] MMMM YYYY, H:mm') }}
        · {{ $revision->user?->name ?? 'Sistema' }}
    </p>

    <table>
        <thead>
            <tr><th>Campo</th><th>Antes</th><th>Después</th></tr>
        </thead>
        <tbody>
            @foreach ($revision->changes as $field => [$old, $new])
                @continue(in_array($field, ['sort', 'menu_item_id'], true))
                <tr>
                    <th scope="row">{{ History::label($field) }}</th>
                    <td>{!! $render($field, $old) !!}</td>
                    <td>{!! $render($field, $new) !!}</td>
                </tr>
            @endforeach
        </tbody>
    </table>

    <style>
        .arcana-diff__meta { font-size: .85rem; color: rgb(107 114 128); margin-bottom: .75rem; }
        .arcana-diff table { width: 100%; border-collapse: collapse; font-size: .875rem; table-layout: fixed; }
        .arcana-diff th, .arcana-diff td { text-align: left; vertical-align: top; padding: .5rem; border-bottom: 1px solid rgb(229 231 235); overflow-wrap: anywhere; }
        .arcana-diff thead th { font-weight: 600; color: rgb(107 114 128); }
        .arcana-diff tbody th { font-weight: 600; width: 30%; }
        .arcana-diff td:nth-child(2) { background: rgb(254 242 242 / .6); }
        .arcana-diff td:nth-child(3) { background: rgb(240 253 244 / .6); }
        .arcana-diff__empty { color: rgb(156 163 175); font-style: italic; }
        .arcana-diff__img { max-width: 120px; max-height: 120px; border-radius: .375rem; }
        .arcana-diff__swatch { display: inline-block; width: 1rem; height: 1rem; border-radius: .25rem; border: 1px solid rgb(209 213 219); vertical-align: middle; }
    </style>
</div>
