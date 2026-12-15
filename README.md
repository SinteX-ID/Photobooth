# Photobooth Web App (UMKM)

Browser-based photobooth kiosk built with Laravel 13 (PHP 8.5). Development runs
in Docker; **production is cPanel shared hosting** with no Docker, no daemons
and no ffmpeg. See [`docs/DEPLOY.md`](docs/DEPLOY.md) and
[`docs/SCHEDULING.md`](docs/SCHEDULING.md).

## Prerequisites

- Docker Desktop / Docker Engine with Compose v2

No PHP, Composer, or Node.js needs to be installed on the host.

## Stack

- Laravel 13 (`^13.0`) on PHP 8.5 (FPM)
- MariaDB 11.4 (the host's database)
- Caddy 2 (dev web server)
- Vite (built in a Node container)
- Queue: database driver, drained by cron (`--stop-when-empty`)
- Scheduler: `schedule:run` from cron (no daemon)

## Local setup (Docker only)

```bash
# 1) Build and start the stack (+ phpMyAdmin and the Vite dev server)
docker compose --profile dev up -d --build

# 2) Install PHP dependencies (first run / when vendor is missing)
docker compose exec app composer install

# 3) Create app key (first run)
docker compose exec app php artisan key:generate

# 4) Run migrations and seed settings + admin
docker compose exec app php artisan migrate --seed

# 5) Install frontend deps, then run Vite
docker compose run --rm node npm install
docker compose run --rm --service-ports --profile dev node npm run dev -- --host 0.0.0.0 --port 5173
```

Alternative: use the Makefile shortcuts (`make up`, `make test`, …).

## URLs

- Booth: <http://localhost:8000> (also reachable as `http://photo.localhost`
  through the dev proxy)
- phpMyAdmin (dev profile): <http://localhost:8080> (`photobooth` / `secret`)
- Vite dev server: <http://localhost:5173>

## Tests

```bash
# Fast hermetic run (SQLite in memory, never touches the dev database)
docker compose exec app php artisan test

# MariaDB 11.4 parity run (dedicated photobooth_test database)
docker compose exec app ./vendor/bin/phpunit -c phpunit.mariadb.xml

# Code style
docker compose exec app ./vendor/bin/pint
```

`phpunit.xml` sets every environment variable with `force="true"` so the suite
cannot pick up the containers' `APP_ENV`, database or cache settings.

## Videos

The browser records the session video (MP4 where supported, WebM otherwise) and
uploads it as-is. The server **never converts videos**: ffmpeg is not available
on the host, and `video_status` is `ready` as soon as the file is stored. A
normal recording is 15 s at ~2 Mbps (a few MB), and validation caps it at 20 MB.

## QR codes and download links

Screen 5 builds the QR **in the browser** with the vendored
`resources/js/vendor/qrcode.mjs` library. The QR always points to:

```
{public_base_url}/d/{code}
```

`public_base_url` comes from the settings API (`GET /api/v1/settings`) and is
empty by default. When it is empty the booth falls back to
`window.location.origin`, which is the address the kiosk was opened from.

This matters on a local machine:

- Opening the booth at `http://localhost:8000` makes the QR point to that same
  origin. A phone that scans it will try to open *its own* localhost, so the
  link will not load. `localhost` is still the best address for the camera,
  because browsers only allow camera access on `localhost` or HTTPS.
- For phone testing, leave the kiosk on `localhost` and set
  `public_base_url` to the computer's LAN address, for example:

```bash
docker compose exec app php artisan tinker --execute="App\Models\Setting::put('public_base_url', 'http://192.168.1.20:8000');"
```

  The phone must be on the same network. The booth camera keeps working because
  the kiosk itself is still on `localhost`, while the QR now opens the LAN
  address on the phone.
- On hosting, set `public_base_url` to the public HTTPS domain (for example
  `https://photo.example.com`) or leave it empty when the kiosk is opened on
  that same domain. HTTPS is required for the camera in production.

The download page is mobile-first (390 px) and lives at `/d/{code}`. Its routes
stream from the private disk and count downloads:

| Route | Response | Counter |
|---|---|---|
| `GET /d/{code}` | download page | — |
| `GET /d/{code}/photo/preview` | inline JPEG preview | — |
| `GET /d/{code}/photo` | JPEG attachment | `photo_downloads` |
| `GET /d/{code}/video` | video attachment | `video_downloads` |

Invalid codes return a friendly `404` page and count against the
`download-codes` limiter (30 attempts per hour per IP). Expired codes return
`410`. The page auto-starts only the photo download; the video is always a
manual tap. Safari on iPhone does not honor the `download` attribute, so the
page shows "Tahan foto untuk menyimpan ke galeri" instead of forcing a
navigation.

## Useful commands

```bash
# Start / stop
docker compose --profile dev up -d --build
docker compose down --remove-orphans

# App shell
docker compose exec app sh

# Artisan / tests / Pint
docker compose exec app php artisan test
docker compose exec app ./vendor/bin/pint

# Logs
docker compose logs -f --tail=200

# Fresh DB (LOCAL ONLY - destructive)
docker compose exec app php artisan migrate:fresh --seed

# Mimic the host's two cron lines (with disable_functions mirrored)
docker compose --profile cron run --rm scheduler
docker compose --profile cron run --rm worker
```

## Production

Upload a release zip to cPanel, point the document root at `public/`, create
`.env`, run `migrate --force --seed`, and add the two cron jobs. The full
procedure, host limits and verification steps are in
[`docs/DEPLOY.md`](docs/DEPLOY.md).

## Admin panel

`/admin` is the operator area (session login, `admin` middleware, dark theme):

- **Frame** — upload a PNG overlay (must be exactly 1200x1800 with a
  transparent hole in the centre of all 8 slots), check the alignment on the
  numbered slot grid, then activate. Frames can be reordered and deleted; the
  last active frame is protected.
- **Galeri** — paginated booth sessions with a date filter, thumbnail grid,
  inline photo/video, original download and single/bulk delete (files first,
  then rows).
- **Pengaturan** — business name, countdown, retention, video and print
  switches, public base URL, hashed operator PIN and the business logo shown on
  the welcome screen.
- **Voucher** — generate up to 100 readable 8-character codes at a time
  (alphabet without `0/O` and `1/I`), print a sheet, filter by status and delete
  unused codes. Used codes stay for the session history.

### Booth access

With **Wajibkan kode voucher** off (default) the booth behaves exactly as before.

- **Voucher mode** — the welcome screen shows an on-screen keypad. Posting
  `POST /api/v1/vouchers/redeem` reserves the code (`used_at`) and returns a
  15-minute signed token; the upload endpoint accepts that token once and links
  the code to the session, so a screenshot of the code cannot be reused.
  A `?voucher=CODE` link only prefills the keypad.
- **Operator mode** — long-press (1.5 s) the brandmark on the welcome screen to
  open the PIN pad. A correct PIN (`operator_pin_hash` from Pengaturan) returns a
  30-minute token that starts sessions without a voucher and opens a small menu
  (start session, restart session, switch camera, pending uploads, admin link).
  Wrong PINs are rate limited (5/min, 30/hour per IP); without a configured PIN
  the endpoint answers `403 operator_unavailable`.

Uploaded overlays and logos are re-encoded with GD into `public/frames` and
`public/branding` with random names, so those two directories must be writable
on the host (see [`docs/DEPLOY.md`](docs/DEPLOY.md)).

## Notes

- Do not install PHP/Composer/Node on the host; use Docker commands only.
- `.env` is local-only and must never be committed.
- Schema changes are migration-only.
- phpMyAdmin is for inspection only (dev profile).
- Photos and videos are private (`storage/app/private`) and streamed by
  controllers; there is no `storage:link` and no `public/storage`.
- Nothing in the app may call `exec`, `shell_exec`, `system`, `passthru`,
  `popen`, `proc_open`, `escapeshellarg`, `escapeshellcmd`, `mail`, `symlink`,
  `ini_set` or Symfony's Process class; `ForbiddenFunctionsTest` enforces it.
