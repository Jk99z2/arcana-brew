# Arcana Brew

Página de menú de Arcana Brew con pedidos por WhatsApp y panel de administración.
Menu page for Arcana Brew with WhatsApp ordering and an admin panel.

- **Parte 1 – Guía del panel** (español): para quien administra el café.
- **Part 2 – Developer guide** (English): setup, architecture, operations.

Versión actual: ver `config/changelog.php` o **Novedades** en el panel.

---

# Parte 1 – Guía del panel

El panel está en **/admin** (en este equipo: http://localhost:8080/admin). Entra con tu correo y contraseña.
Si no tienes usuario, pídeselo a quien instaló el sitio.

En el menú lateral hay cuatro secciones:

| Sección | Para qué sirve |
| --- | --- |
| **Sitio** | Datos del negocio, portada y colores |
| **Menú** | Productos, precios y fotos |
| **Historial** | Ver y deshacer cambios |
| **Novedades** | Qué hay de nuevo en cada versión del sitio |

## Vista previa

En **Sitio** y al crear o editar un producto, a la derecha aparece la **Vista previa**: la página tal como se verá, actualizada mientras escribes.

- **Escritorio / Teléfono** cambia el tamaño de la vista previa.
- Arriba dice «Vista previa · sin guardar»: **nada se publica hasta que presiones Guardar**. Si sales sin guardar, el sitio no cambia.
- En pantallas angostas la vista previa aparece debajo del formulario.

## Sitio

Tiene tres pestañas. Al terminar, presiona **Guardar cambios** (o Ctrl+S). **Ver sitio** abre la página pública en otra pestaña.

**Negocio**
- **Nombre del negocio**: aparece en el logo de texto y en el mensaje de WhatsApp.
- **Título de la página**: el texto de la pestaña del navegador y el que muestra Google.
- **WhatsApp para pedidos**: código de país y número, solo dígitos (ej. `523141234567`). Aquí llegan los pedidos.
- **Nosotros**, **Dirección**, **Lema**, **Símbolo de moneda**.
- **Instagram, Facebook, TikTok**: enlaces completos (`https://…`). Si dejas uno vacío, su ícono no aparece.
- **Logo**: PNG con fondo transparente. Sin logo se muestra el nombre en letras.
- **Ícono de la pestaña (favicon)**: PNG cuadrado (ej. 64×64) o ICO.

**Portada**
- **Título**: cada salto de línea (Enter) es un salto de línea en la página.
- **Imagen de portada**: si la quitas, vuelve el perrito original. La imagen sale por el borde derecho de la pantalla, así que funciona mejor recortada (sin bordes vacíos) y con el sujeto mirando a la izquierda.

**Colores**
- 14 colores que usa toda la página. Haz clic en el círculo para elegir o escribe el código (ej. `#264429`).
- **Original** junto a cada color lo regresa al color de fábrica.

## Menú

- **Crear producto**: nombre, precio (acepta centavos, ej. `42.50`), descripción, color de tarjeta y foto.
- **Editar / Borrar** en cada fila.
- **Cambiar el orden**: presiona el botón de flechas ↑↓ arriba de la tabla y arrastra los productos. El orden es el mismo en la página.
- Fotos: JPG, PNG o WebP, máximo 8 MB. Sin foto se muestra un ícono de taza.
- Puedes subir las fotos tal cual salen del teléfono: al guardar se reducen automáticamente (productos a 800 px, portada a 1600 px, logo a 600 px), se giran si el teléfono las guardó de lado y se convierten a WebP, que pesa mucho menos. Una foto de 4 MB queda en unos 30–100 KB.

## Historial

Cada vez que alguien guarda algo en Sitio o en el Menú queda un registro: **cuándo**, **quién**, **qué** y **qué campos** cambiaron. La lista se actualiza sola.

- **Ver** muestra el valor de antes y el de después (las fotos y colores se ven como imagen).
- **Deshacer** regresa los valores de antes de ese cambio. Deshacer también queda registrado, así que se puede deshacer a su vez.
  - Si deshaces la creación de un producto, se borra. Si deshaces un borrado, el producto vuelve en su lugar.
- El historial guarda los **300 cambios más recientes**.
- Cambiar el orden del menú no aparece en el historial.

## Respaldos

Cada noche (3:00 a.m.) se guarda automáticamente una copia de todo: menú, configuración del sitio, historial, usuarios y fotos. Se conservan las de los últimos 14 días. Si algo sale mal y hay que regresar a un día anterior, pídeselo a quien administra el servidor (ver «Restore» en la Part 2).

## Novedades

La lista de versiones del sitio y lo que trajo cada una. El número de la versión actual está debajo del menú lateral.

---

# Part 2 – Developer guide

Laravel 13 + PHP 8.4 on Apache, MySQL 8.4, Filament 5 admin, all in Docker Compose. No Node/Vite build: the public page's CSS and JS are inline in the Blade views, and Filament ships prebuilt assets.

## First run

```bash
cp .env.example .env
# Set DB_PASSWORD and DB_ROOT_PASSWORD in .env (any long random strings), then:
docker compose build
docker compose run --rm --no-deps app php artisan key:generate --show
# Copy the printed "base64:..." value into APP_KEY in .env, then:
docker compose up -d
docker compose exec app php artisan make:filament-user   # needs a real terminal (it prompts)
```

Open http://localhost:8080 and http://localhost:8080/admin.

`make:filament-user` prompts interactively, so it fails without a TTY (CI, scripts, Claude Code's `!`). There, pass `--name`, `--email` and `--password`, and change the password afterwards from the profile menu.

## Everyday commands

```bash
docker compose up -d                    # start
docker compose down                     # stop and remove containers (data volumes stay)
docker compose logs -f app              # follow logs
docker compose restart app              # needed if a mounted file stops refreshing
docker compose exec app sh              # shell inside the container
docker compose exec app php artisan route:list
docker compose exec app php artisan view:clear
```

`exec` runs as root. Prefer `docker compose exec -u www-data -e HOME=/tmp app php artisan …` for commands that write files; the container also re-owns `storage/` to `www-data` on every start, so `docker compose restart app` fixes any permission errors.

## How it fits together

```
Public page  GET /  → MenuController → CafeSettings::all() → home.blade.php
Admin        /admin → Filament panel (AdminPanelProvider)
               Sitio      Pages/ManageSite      → CafeSettings::save()  ─┐
               Menú       Resources/MenuItems   → MenuItem model events ─┼→ History (revisions table)
               Historial  Resources/Revisions   → History::undo()       ─┘
               Novedades  Pages/Novedades       ← config/changelog.php
Preview      GET /admin/preview → PreviewController: home.blade.php with the unsaved draft
```

- **`App\Support\CafeSettings`**: defaults from `config/cafe.php` merged with the `settings` table (key/value JSON). `all()` returns what the views need; `resolve()` does the same for any state, which is how the preview renders unsaved values. Colors are re-validated as hex before reaching the `<style>` block.
- **`menu_items`** table, `App\Models\MenuItem`. The menu in `config/cafe.php` only seeds it on the first migration.
- **History** (`App\Support\History`, `revisions` table): records `{field: [old, new]}` for every settings save and product create/update/delete (sort-only updates are skipped). `undo()` applies the old side and records itself as `restored`. Keeps the newest 300 revisions.
- **Uploads** go to the `public` disk under `cafe/`. A file is deleted only when neither the live site nor any kept revision references it, so undoing a photo change brings the photo back.
- **Live preview** (`App\Filament\Concerns\HasLivePreview`): fields are `live(debounce: 600)`; on each change the page caches its draft per user (`arcana-preview:{id}`, 2 h) and dispatches `arcana-preview-refresh`, which reloads the iframe (`resources/views/filament/live-preview.blade.php`). Fresh uploads are previewed through Livewire's signed temporary URL.
- **Photo optimization** (`App\Support\ImageOptimizer`, PHP's GD + EXIF extensions): admin uploads are saved through `saveUploadedFileUsing()`, which applies the EXIF rotation, scales the longest side down (menu 800 px, hero 1600 px, logo 600 px) and re-encodes as WebP (quality 82, keeps transparency). Files GD can't handle, or above 50 MP (memory guard; `memory_limit=512M`), are stored unchanged. The favicon is never converted.
- **Spanish UI**: `APP_LOCALE=es` (Filament ships Spanish), plus `lang/es/validation.php` for Laravel's validation messages.

## Changing code

Bind-mounted, so edits show on refresh: `tests/`, `phpunit.xml`, `resources/views`, `routes/web.php`, `config/cafe.php`, `config/changelog.php`, `lang/`, `public/img/`, `app/Filament`, `app/Models`, `app/Support`, `app/Providers/Filament`, and the two controllers.

Anything else needs a rebuild (new migrations, composer packages, `bootstrap/providers.php`, the Dockerfile):

```bash
docker compose up -d --build
```

Migrations run automatically on container start (`docker/entrypoint.sh`).

Laravel is pinned to `^13.0` in the Dockerfile so rebuilds can't jump to a major Filament doesn't support yet.

## Tests and CI

```bash
docker compose exec -u www-data -e HOME=/tmp app php artisan test
```

36 feature tests in `tests/Feature/` (public page, settings, Historial/undo, photo optimizer, admin pages and forms via Livewire, live preview). They run in a few seconds against an in-memory SQLite database, never MySQL:

- `phpunit.xml` forces every test variable with both `<server force="true">` and `<env force="true">`. The container's real `DB_CONNECTION=mysql` lives in `$_SERVER`, which Laravel reads first; with `<env>` alone the tests would run against the live database and `RefreshDatabase` would wipe it.
- `tests/TestCase.php` checks the configuration Laravel actually booted with, before any trait touches the database, and stops the run unless it's `testing` + `sqlite :memory:`.

Keep both if you change the test setup.

**GitHub Actions** (`.github/workflows/ci.yml`) runs on every push to `main`, on pull requests and on demand. It builds the real Docker image (layers cached between runs), starts the full stack with throwaway secrets, then runs the tests, a smoke test of `/` and `/admin`, and a backup → restore cycle. On failure it prints the container logs.

## Releasing a version

Add an entry at the top of `config/changelog.php` (version, date, title, items in Spanish). The first entry is the version shown in the admin; **Novedades** lists them all. Use semver: new features bump the minor version, fixes the patch.

## Data and backups

Two named volumes survive rebuilds and `docker compose down`; `docker compose down -v` deletes them:

- `db-data`: MySQL (menu, settings, history, admin users)
- `cafe-storage`: uploaded photos, logo and favicon

### Automatic backups

The `backup` service (`docker/backup/`, runs in the `mysql:8.4` image) makes one archive a day in `./backups/`:

```
backups/arcana-2026-10-11_030000.tar.gz
├── database.sql   full mysqldump (--single-transaction, no locking)
├── uploads/       storage/app/public (photos, logo, favicon)
└── info.txt       date, database size, number of files
```

Settings in `.env` (defaults shown):

| Variable | Default | |
| --- | --- | --- |
| `BACKUP_TIME` | `03:00` | daily run time |
| `BACKUP_TZ` | `America/Mexico_City` | timezone for `BACKUP_TIME` |
| `BACKUP_KEEP_DAYS` | `14` | older archives are deleted after each successful backup |
| `BACKUP_UID` / `BACKUP_GID` | `1000` | host user that owns the archives (`id -u`, `id -g`) |

```bash
docker compose logs backup                              # schedule, results, failures
docker compose exec backup sh /scripts/backup.sh        # back up now
docker compose exec backup sh /scripts/backup.sh antes-de-cambios   # with a label in the name
```

`./backups/` is on the same disk as the site. Copy archives somewhere else regularly (another disk, cloud storage) so a disk failure doesn't take both.

### Restore

Replaces the whole database and all uploads with the archive's contents. It first takes a `-pre-restore` backup of the current state, so a restore can itself be undone.

```bash
docker compose exec backup sh /scripts/restore.sh       # lists available backups
docker compose stop app
docker compose exec backup sh /scripts/restore.sh /backups/arcana-2026-10-11_030000.tar.gz --yes
docker compose start app                                # also applies newer migrations, fixes file ownership
```

Without `--yes` it only shows what the archive contains. Restoring brings back the admin users and their passwords as they were at backup time.

## Production notes

- Set `APP_ENV=production` and `APP_DEBUG=false` in `.env`.
- Remove the dev bind mounts from `volumes:` in `docker-compose.yml` so the image is self-contained, but keep the `cafe-storage` line.
- Keep the `db-data` volume, and use strong `DB_PASSWORD` / `DB_ROOT_PASSWORD` values. MySQL is not published outside Docker.
- Every admin user has full access (`User::canAccessPanel()` returns true); only create accounts for people who should edit the site.
- Put the app behind a reverse proxy with HTTPS.
