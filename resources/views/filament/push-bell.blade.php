{{-- Admin top bar: «Pedido nuevo» avisos on this phone (App\Http\Controllers\AdminPushController) --}}
@if ($publicKey)
<div class="arcana-bell" x-ignore>
    <button type="button" class="arcana-bell__btn" data-arcana-bell title="Avisos de pedidos nuevos en este teléfono" aria-pressed="false">
        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M6 8a6 6 0 1 1 12 0c0 7 3 9 3 9H3s3-2 3-9"/><path d="M10.3 21a1.94 1.94 0 0 0 3.4 0"/></svg>
        <span class="arcana-bell__label" data-arcana-bell-label>Avisos</span>
    </button>
</div>
<style>
    .arcana-bell { display: flex; align-items: center; margin-inline-end: .5rem; }
    .arcana-bell__btn { display: inline-flex; align-items: center; gap: .35rem; border: 1px solid rgb(209 213 219); border-radius: 999px; padding: .3rem .7rem; font-size: .8rem; font-weight: 600; color: rgb(75 85 99); background: transparent; cursor: pointer; }
    .arcana-bell__btn svg { width: 1.1rem; height: 1.1rem; }
    .arcana-bell__btn[aria-pressed="true"] { background: #264429; border-color: #264429; color: #fff; }
    .arcana-bell__btn:disabled { opacity: .6; cursor: wait; }
    @media (max-width: 640px) { .arcana-bell__label { display: none; } }
</style>
<script src="{{ asset('assets/js/avisos.js') }}"></script>
<script>
(() => {
    const A = window.ArcanaAvisos;
    const btn = document.querySelector('[data-arcana-bell]');
    const label = document.querySelector('[data-arcana-bell-label]');
    if (!btn || btn.dataset.ready) return;
    btn.dataset.ready = '1';

    const urls = {
        on: @json(route('filament.admin.push.subscribe')),
        off: @json(route('filament.admin.push.unsubscribe')),
        state: @json(route('filament.admin.push.status')),
        install: @json(route('install')),
    };
    const key = @json($publicKey);
    const csrf = { 'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.content || '' };
    const toast = (title, status = 'success') => window.FilamentNotification
        ? new FilamentNotification().title(title).status(status).send()
        : alert(title);

    const set = on => {
        btn.setAttribute('aria-pressed', String(on));
        label.textContent = on ? 'Avisos activos' : 'Avisos';
    };

    (async () => {
        const sub = await A.current().catch(() => null);
        if (!sub) return set(false);
        const res = await A.post(urls.state, { endpoint: sub.endpoint }, csrf).catch(() => ({ on: false }));
        set(!!res.on);
    })();

    btn.addEventListener('click', async () => {
        if (!A.supported) {
            if (A.needsInstall) { location.href = urls.install; return; }
            return toast('Este navegador no puede recibir avisos.', 'warning');
        }
        btn.disabled = true;
        try {
            if (btn.getAttribute('aria-pressed') === 'true') {
                const sub = await A.current();
                if (sub) await A.post(urls.off, { endpoint: sub.endpoint }, csrf);
                set(false);
                toast('Ya no te llegan avisos de pedidos en este teléfono.');
            } else {
                const subscription = await A.subscribe(key);
                const res = await A.post(urls.on, { subscription }, csrf);
                set(true);
                toast(res.test === 'sent'
                    ? 'Avisos activados. Te mandamos uno de prueba.'
                    : 'Avisos activados, pero el de prueba no salió. Revisa la guía si no te llegan.', res.test === 'sent' ? 'success' : 'warning');
            }
        } catch (e) {
            toast(e.message, 'danger');
        }
        btn.disabled = false;
    });
})();
</script>
@endif
