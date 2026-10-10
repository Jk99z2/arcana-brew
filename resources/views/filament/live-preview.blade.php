{{-- Vista previa: public page rendered with the unsaved form (see App\Filament\Concerns\HasLivePreview) --}}
<div
    class="arcana-preview"
    x-data="{
        device: 'desktop',
        scale: 1,
        fit() {
            const width = this.device === 'phone' ? 375 : 1280;
            this.scale = Math.min(1, this.$refs.stage.clientWidth / width);
        },
        reload() { this.$refs.frame.contentWindow?.location.reload(); },
    }"
    x-init="fit(); new ResizeObserver(() => fit()).observe($refs.stage)"
    x-on:arcana-preview-refresh.window="reload()"
>
    <div class="arcana-preview__bar">
        <strong>Vista previa</strong>
        <span class="arcana-preview__hint">Se actualiza mientras escribes. Nada se publica hasta que guardes.</span>
        <div class="arcana-preview__devices" role="group" aria-label="Tamaño de la vista previa">
            <button type="button" x-on:click="device = 'desktop'; $nextTick(() => fit())" x-bind:aria-pressed="device === 'desktop'">Escritorio</button>
            <button type="button" x-on:click="device = 'phone'; $nextTick(() => fit())" x-bind:aria-pressed="device === 'phone'">Teléfono</button>
        </div>
    </div>

    <div class="arcana-preview__stage" x-ref="stage">
        <div
            class="arcana-preview__viewport"
            x-bind:style="`width: ${device === 'phone' ? 375 : 1280}px; height: ${device === 'phone' ? 760 : 820}px; transform: scale(${scale}); margin-bottom: ${(scale - 1) * (device === 'phone' ? 760 : 820)}px`"
        >
            <iframe x-ref="frame" src="{{ route('filament.admin.preview') }}" title="Vista previa del sitio"></iframe>
        </div>
    </div>

    <style>
        .arcana-preview { position: sticky; top: 5rem; }
        .arcana-preview__bar { display: flex; flex-wrap: wrap; align-items: center; gap: .5rem 1rem; margin-bottom: .75rem; font-size: .875rem; }
        .arcana-preview__hint { color: rgb(107 114 128); flex: 1; min-width: 12rem; }
        .arcana-preview__devices { display: inline-flex; border: 1px solid rgb(209 213 219); border-radius: .5rem; overflow: hidden; }
        .arcana-preview__devices button { padding: .3rem .75rem; font-size: .8rem; background: transparent; }
        .arcana-preview__devices button[aria-pressed="true"] { background: #264429; color: #fff; }
        .arcana-preview__stage { width: 100%; overflow: hidden; border-radius: .75rem; border: 1px solid rgb(229 231 235); background: rgb(243 244 246); display: flex; justify-content: center; }
        .arcana-preview__viewport { transform-origin: top center; flex: none; }
        .arcana-preview__viewport iframe { width: 100%; height: 100%; border: 0; background: #fff; display: block; }
    </style>
</div>
