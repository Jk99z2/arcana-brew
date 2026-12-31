# Arcana Brew

Single-page café menu with WhatsApp ordering.

## Stack
- Laravel 13 (pinned `^13.0` in the Dockerfile), PHP 8.4, Apache, MySQL 8.4, Docker Compose (see README.md)
- Admin: Filament 5 at `/admin` (installed in the Dockerfile; prebuilt assets, still no Node build)
- No Node/Vite build. CSS and JS are inline in the Blade views.
- Brand palette: green #264429, cream #F2E4C2, brown #382605. CSS variables are generated in layouts/app.blade.php from `CafeSettings::COLORS` and admin edits.
- UI copy is in Spanish. Keep it in Spanish.

## Key files
- `config/cafe.php`: default content. Its menu only seeds the `menu_items` table on first migrate.
- `app/Support/CafeSettings.php`: merges defaults with the `settings` table and loads the menu; default palette lives here
- `app/Filament/`: admin pages (`Pages/ManageSite.php` = Sitio, `Resources/MenuItems` = Menú, `Resources/Revisions` = Historial, `Pages/Novedades.php`); panel config in `app/Providers/Filament/AdminPanelProvider.php`
- `app/Filament/Concerns/HasLivePreview.php` + `app/Http/Controllers/PreviewController.php`: Vista previa (draft cached per user, iframe at `/admin/preview`)
- `app/Support/History.php`: Historial recording/undo and upload cleanup (files are kept while any revision references them)
- `app/Support/ImageOptimizer.php`: resizes uploads and converts them to WebP (GD + EXIF in the Dockerfile; menu 800 px, hero 1600 px, logo 600 px)
- `config/changelog.php`: Novedades; the first entry is the app version. Add an entry when a release changes something visible.
- `app/Models/MenuItem.php`: menu items; model events record history
- `app/Support/Loyalty.php`: Tarjeta de lealtad (stamps, rewards, loyalty_log); the only writer of those. Customer side `app/Http/Controllers/CardController.php` at `/tarjeta` (the one public area with a session; `CardSession` keeps its cookie under `/tarjeta`), staff side `app/Filament/Pages/Lealtad.php`. Rules in `config/cafe.php` › `loyalty`. QR images: `app/Support/QrImage.php` (chillerlan/php-qrcode, in the Dockerfile); camera scan fallback `public/assets/js/jsQR.js`.
- `app/Http/Controllers/OnlineOrderController.php`: Pedidos en línea (`POST /pedido` JSON from the cart, `/pedido/{public_token}` live page + `/estado` polling, cancel while Nuevo, avisos). Cookie-free like the menu page: the token in the address is the key. Only customers with `online_ordering` (Clientes) order, from their own link `/pedir/{order_key}` (`Customer::forOrderKey()`); `/` offers WhatsApp only. Limits in `config/cafe.php` › `online`; switch `online_orders` in Sitio › Ventas.
- `app/Filament/Pages/AvisosPedidos.php`: Avisos de pedidos, live list of online orders (polling), `orders.seen_at`/`seen_by` via `Order::markSeen()`.
- `app/Support/WebPush.php` (VAPID + aes128gcm with openssl, no package; keys `VAPID_PUBLIC_KEY`/`VAPID_PRIVATE_KEY`, `php artisan arcana:claves-avisos`), `app/Support/OrderAlerts.php` (who gets which aviso, sent with `defer()`), `app/Models/PushSubscription.php` (only known push-service hosts). Browser side `public/assets/js/avisos.js`, service worker `/sw.js` (`PwaController`, view `pwa/sw`), install guide `/instalar`, admin bell `filament/push-bell` (`AdminPushController`).
- `app/Support/Ledger.php`: Cobros y fiado (payments, allocations, `orders.paid`, customer balance); the only writer of those (cobros are never changed in place: `correct()` = «Editar cobro», annuls and re-records). `OrderTotals` does the centavos math. Payments and orders are not in the Historial.
- «Mi tarjeta» is the customer's account (`CardController::show`, view `tarjeta/show`): compras, balance, sellos left, promotions with `audience` (`Promotion::shownTo()`), promo avisos (`customer_push_subscription`, `App\Support\PromoAlerts`, «Avisar a clientes» in Promociones). Purchase and free-coffee avisos: `App\Support\CardAlerts`, called only from `Loyalty` (after commit, once per order or per batch), plus the birthday coupon aviso at 09:00 (`CardAlerts::birthdays()`, `rewards.notified_at`); customer switches `alert_purchases` / `alert_promos`. Socio = `Customer::isPartner()` (the «Puede pedir en línea» switch). The `/pedir/{key}` link never signs in.
- `app/Support/Promotions.php`: Promociones (discounts, 2x1, special prices, cupones); the pure calculation and `applyTo()` called by `OrderBook::save()`. Lines keep `discount`, `orders.total` is net, `order_promotions` lists what applied. Admin `app/Filament/Resources/Promotions`, model `app/Models/Promotion.php`. Online: `coupon` on `POST /pedido`, cart preview at `POST /pedido/cotizar`.
- `database/migrations/`: `settings`, `menu_items` and `revisions` tables (run on container start by `docker/entrypoint.sh`)
- `lang/es/validation.php`: Spanish validation messages
- `app/Http/Controllers/SeoController.php`, `app/Support/StructuredData.php`: robots.txt, sitemaps, llms.txt, manifest, JSON-LD. `PageController` + `resources/legal/*.md`: legal pages (text editable in Sitio → Legal)
- `resources/views/partials/site-header.blade.php`, `site-footer.blade.php`: shared by home, legal pages and `errors/404`
- `resources/views/layouts/app.blade.php`: layout and all CSS
- `resources/views/home.blade.php`: page markup and cart JS
- `resources/views/components/cup-icon.blade.php`: fallback cup icon
- `public/img/`: logo (`logo.png`), hero (`hero-dog.jpg`), product photos (`menu/`)
- `docker/Dockerfile`, `docker-compose.yml`: container setup. Avoid changing these unless needed.
- `docker/backup/`: `backup` service scripts (daily DB + uploads archive into `./backups/`, retention, `restore.sh --yes`)
- `deploy/`: production on the VPS (`compose.yml`, `arcana.env.example`, `bin/` install/update/auto-update/rollback/backup/restore/health/artisan). CI job `publish` pushes the image to `ghcr.io/jk99z2/arcana-brew` after every green merge to `main`. README › Deploy on the VPS.
- Production URLs: `TRUSTED_PROXIES` + `CAFE_FORCE_URL` (`config/cafe.php`, applied in `ArcanaServiceProvider`, `App\Http\Middleware\CanonicalHost`). Never hardcode a host: everything comes from `APP_URL`.

## Conventions
- Edit styles in the existing `<style>` block and reuse the CSS variables.
- Don't add dependencies or a build step (Filament is the one exception, added on request).
- Views, config, routes, and the controllers/classes listed in docker-compose.yml are bind-mounted: changes show on refresh.
- Views read content from `$cafe` (passed by the controller), not `config('cafe.*')`.
- Public routes run without session/CSRF middleware (no cookies). Don't add forms or session use to them; anything interactive belongs in the admin. The one exception is `/tarjeta` (loyalty sign-up/login), whose session cookie is limited to that path. Online orders (`/pedido`) stay cookie-free: JSON-only POSTs, rate limits, the order's secret token.
- Anything else needs `docker compose up -d --build`.
- Tests: `docker compose exec -u www-data -e HOME=/tmp app php artisan test`. They must only ever hit sqlite `:memory:`: keep the `<server force="true">` + `<env force="true">` pairs in `phpunit.xml` and the guard in `tests/TestCase.php::setUpTraits()`. With `<env>` alone, `RefreshDatabase` wiped the live MySQL once (2026-10-10).
- Browser tests: Dusk in `tests/Browser`, run only in the `app-dusk` container (`docker compose --profile dusk up -d`, then `... exec -u www-data -e HOME=/tmp app-dusk php artisan dusk`). `app-dusk` uses `storage/dusk.sqlite` and `tests/DuskTestCase.php` refuses anything else; never point Dusk at the `app` container (the browser would write to the real MySQL).
- MySQL run: `phpunit.mysql.xml` against the `mysql-test` service (`--profile test-mysql`); the guard only accepts host `mysql-test` + database `arcana_test` + `ARCANA_TEST_DB=mysql`. Never relax it toward the `db` service.
- CI: `.github/workflows/ci.yml`, jobs `test` (build image, feature tests, smoke test, backup/restore), `mysql` (feature tests on MySQL 8.4), `browser` (Dusk), `deploy-scripts` (shellcheck, compose config) and `publish` (main only, after all of them).
- README.md has a Spanish admin guide (Parte 1) and an English developer guide (Part 2); update both when admin features change.
