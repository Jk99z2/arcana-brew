{{-- Service worker for the whole site, served at /sw.js (App\Http\Controllers\PwaController). --}}
@php
    // Built here: @json splits its argument at commas
    $offline = '<!doctype html><html lang="es-MX"><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>'.e($name).'</title>'
        .'<body style="font-family:system-ui,sans-serif;background:#FBF6E5;color:#382605;display:grid;place-items:center;min-height:90vh;text-align:center;padding:1rem">'
        .'<div><h1 style="font-size:1.4rem">Sin conexión</h1><p>Revisa tu internet y vuelve a intentarlo.</p>'
        .'<button onclick="location.reload()" style="background:#264429;color:#FBF6E5;border:0;border-radius:999px;padding:.8rem 1.4rem;font-weight:700">Reintentar</button></div></body></html>';
@endphp
// {{ $name }} · versión {{ $version }}
// Avisos al celular (Web Push) and a small «sin conexión» page. Nothing else is cached: the
// menu, the orders and the admin always come fresh from the server.
const ICON = @json($icon);
const BADGE = @json($badge);
const OFFLINE = @json($offline);

self.addEventListener('install', () => self.skipWaiting());
self.addEventListener('activate', event => event.waitUntil(self.clients.claim()));

// Pages only: if the phone is offline, show the small page instead of the browser's error
self.addEventListener('fetch', event => {
    if (event.request.mode !== 'navigate') return;
    event.respondWith(fetch(event.request).catch(() =>
        new Response(OFFLINE, { headers: { 'Content-Type': 'text/html; charset=utf-8' } })));
});

self.addEventListener('push', event => {
    let data = {};
    try { data = event.data ? event.data.json() : {}; } catch (e) { data = { body: event.data ? event.data.text() : '' }; }

    event.waitUntil((async () => {
        await self.registration.showNotification(data.title || @json($name), {
            body: data.body || '',
            icon: ICON,
            badge: BADGE,
            tag: data.tag || undefined,
            renotify: !!data.tag,
            data: { url: data.url || '/' },
        });
        // An open order page or the admin refreshes right away instead of waiting for its next check
        const windows = await self.clients.matchAll({ type: 'window', includeUncontrolled: true });
        windows.forEach(client => client.postMessage({ type: 'arcana-push', url: data.url || null }));
    })());
});

self.addEventListener('notificationclick', event => {
    event.notification.close();
    const url = new URL(event.notification.data?.url || '/', self.location.origin);
    // Only this site's own pages
    const target = url.origin === self.location.origin ? url.href : self.location.origin + '/';

    event.waitUntil((async () => {
        const windows = await self.clients.matchAll({ type: 'window', includeUncontrolled: true });
        const same = windows.find(c => c.url === target);
        if (same) return same.focus();
        if (windows[0] && 'navigate' in windows[0]) {
            try { await windows[0].navigate(target); return windows[0].focus(); } catch (e) { /* not allowed: open a new one */ }
        }
        return self.clients.openWindow(target);
    })());
});
