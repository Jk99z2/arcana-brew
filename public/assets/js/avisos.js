/*
 * Avisos al celular (Web Push), shared by the order page (/pedido/...) and the admin's bell.
 * Registers /sw.js (the service worker for the whole site) and asks the browser for permission
 * only when the person taps a button: browsers (iPhone above all) block asking any other way.
 */
window.ArcanaAvisos = (() => {
    const ua = navigator.userAgent || '';
    const isIos = /iPhone|iPad|iPod/.test(ua) || (navigator.platform === 'MacIntel' && navigator.maxTouchPoints > 1);
    const isAndroid = /Android/.test(ua);
    const isStandalone = window.matchMedia('(display-mode: standalone)').matches || navigator.standalone === true;
    const supported = 'serviceWorker' in navigator && 'PushManager' in window && 'Notification' in window;

    // iPhone only allows avisos from the app added to the home screen (iOS 16.4 or newer)
    const needsInstall = isIos && !isStandalone;

    let registration = null;
    async function register() {
        if (!('serviceWorker' in navigator)) return null;
        registration ??= await navigator.serviceWorker.register('/sw.js', { scope: '/' });
        return navigator.serviceWorker.ready;
    }

    function keyBytes(base64url) {
        const pad = '='.repeat((4 - base64url.length % 4) % 4);
        const raw = atob((base64url + pad).replace(/-/g, '+').replace(/_/g, '/'));
        return Uint8Array.from(raw, c => c.charCodeAt(0));
    }

    async function current() {
        if (!supported) return null;
        const reg = await register();
        return reg ? reg.pushManager.getSubscription() : null;
    }

    /** Asks for permission and returns the subscription (JSON), or throws with a message to show */
    async function subscribe(publicKey) {
        if (!supported) throw new Error(needsInstall
            ? 'En iPhone, primero agrega la página a tu pantalla de inicio y ábrela desde ahí.'
            : 'Este navegador no puede recibir avisos.');
        const permission = await Notification.requestPermission();
        if (permission !== 'granted') throw new Error(permission === 'denied'
            ? 'Bloqueaste los avisos. Puedes permitirlos en los ajustes del navegador para esta página.'
            : 'No diste permiso para los avisos.');
        const reg = await register();
        let sub = await reg.pushManager.getSubscription();
        if (!sub) sub = await reg.pushManager.subscribe({ userVisibleOnly: true, applicationServerKey: keyBytes(publicKey) });
        return sub.toJSON();
    }

    async function post(url, body, headers = {}) {
        const res = await fetch(url, {
            method: 'POST',
            headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', ...headers },
            body: JSON.stringify(body),
            credentials: 'same-origin',
        });
        let data = {};
        try { data = await res.json(); } catch (e) { /* empty */ }
        if (!res.ok) throw new Error(data.message || 'No se pudo. Intenta de nuevo.');
        return data;
    }

    // Keep the worker registered on every page that loads this file (install prompt, offline page)
    if ('serviceWorker' in navigator) register().catch(() => {});

    return { supported, isIos, isAndroid, isStandalone, needsInstall, register, current, subscribe, post };
})();
