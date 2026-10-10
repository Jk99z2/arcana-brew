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
- `database/migrations/`: `settings`, `menu_items` and `revisions` tables (run on container start by `docker/entrypoint.sh`)
- `lang/es/validation.php`: Spanish validation messages
- `resources/views/layouts/app.blade.php`: layout and all CSS
- `resources/views/home.blade.php`: page markup and cart JS
- `resources/views/components/cup-icon.blade.php`: fallback cup icon
- `public/img/`: logo (`logo.png`), hero (`hero-dog.jpg`), product photos (`menu/`)
- `docker/Dockerfile`, `docker-compose.yml`: container setup. Avoid changing these unless needed.
- `docker/backup/`: `backup` service scripts (daily DB + uploads archive into `./backups/`, retention, `restore.sh --yes`)

## Conventions
- Edit styles in the existing `<style>` block and reuse the CSS variables.
- Don't add dependencies or a build step (Filament is the one exception, added on request).
- Views, config, routes, and the controllers/classes listed in docker-compose.yml are bind-mounted: changes show on refresh.
- Views read content from `$cafe` (passed by the controller), not `config('cafe.*')`.
- Anything else needs `docker compose up -d --build`.
- Tests: `docker compose exec -u www-data -e HOME=/tmp app php artisan test`. They must only ever hit sqlite `:memory:`: keep the `<server force="true">` + `<env force="true">` pairs in `phpunit.xml` and the guard in `tests/TestCase.php::setUpTraits()`. With `<env>` alone, `RefreshDatabase` wiped the live MySQL once (2026-10-10).
- CI: `.github/workflows/ci.yml` (build image, tests, smoke test, backup/restore).
- README.md has a Spanish admin guide (Parte 1) and an English developer guide (Part 2); update both when admin features change.
