# Deploying to cPanel shared hosting

Production is **cPanel shared hosting** (LiteSpeed/lsphp on CloudLinux, PHP
8.5, MariaDB 11.4). There is no Docker, no root, no SSH requirement, no
long-running process, and no ffmpeg. This directory (`docs/`) contains the
only deployment docs that matter; the Docker files are for local development.

Related: [`SCHEDULING.md`](SCHEDULING.md) (the two cron jobs),
[`ADMIN.md`](ADMIN.md), [`PRINTING.md`](PRINTING.md).

## 1. Build the release locally

Build on your laptop, upload the result. **Never run Composer or Node on the
server.**

```bash
# PHP dependencies without dev packages, optimised autoloader
docker compose --profile dev run --rm tools composer install \
  --no-dev --prefer-dist --no-interaction --optimize-autoloader

# Frontend assets into public/build
docker compose run --rm node npm ci
docker compose run --rm node npm run build

# Then zip the application (PowerShell example)
Compress-Archive -Path app,bootstrap,config,database,public,resources,routes,storage,vendor,artisan,composer.json,composer.lock -DestinationPath photobooth-release.zip
```

Do not include `.env`, `node_modules/`, `.git/`, `tests/`, `docker/`,
`docker-compose*.yml`, or `public/hot`. `public/build/` **is** required.
`vendor/` **is** required.

## 2. Upload and lay out the files

Upload the zip via **File Manager** or SFTP and extract it outside the web
root, then point the domain's document root at `public/`:

```
/home/CPANELUSER/photobooth/        <- application (NOT web-reachable)
├── app/ bootstrap/ config/ database/ resources/ routes/ storage/ vendor/
├── artisan
├── .env                            <- created on the server, never uploaded
└── public/                         <- document root
    ├── index.php                   <- adjusted paths (see below)
    ├── .htaccess
    ├── build/ frames/ fonts/ sounds/
    └── ...
```

In cPanel → **Domains → Manage**, set the document root of the domain or
subdomain to `public`. If the host only allows `public_html`, the alternative
is to upload the whole app to `public_html` and edit `public/index.php`:

```php
// public/index.php — points one level up when the app lives outside public/
require __DIR__.'/../photobooth/vendor/autoload.php';
$app = require_once __DIR__.'/../photobooth/bootstrap/app.php';
```

Either way, **only `public/` is web-reachable**. `.env`, `storage/` and
`vendor/` must never be inside the document root.

## 3. Create `.env` on the server

Copy `.env.example` to `.env` (File Manager → New File) and set:

```dotenv
APP_NAME="Photobooth"
APP_ENV=production
APP_DEBUG=false
APP_KEY=base64:...            # generate locally: php artisan key:generate --show
APP_URL=https://photo.example.com

APP_LOCALE=id
APP_TIMEZONE=Asia/Jakarta
LOG_LEVEL=error

DB_CONNECTION=mariadb
DB_HOST=localhost
DB_PORT=3306
DB_DATABASE=cpaneluser_photobooth
DB_USERNAME=cpaneluser_photobooth
DB_PASSWORD=...
DB_CHARSET=utf8mb4
DB_COLLATION=utf8mb4_unicode_ci   # match SHOW VARIABLES LIKE 'collation%'

SESSION_DRIVER=file
CACHE_STORE=file
QUEUE_CONNECTION=database
FILESYSTEM_DISK=local

MAIL_MAILER=log               # mail() is disabled; send mail over SMTP if needed
```

`APP_DEBUG=false` is mandatory: with debug on, stack traces can expose
credentials. `APP_URL` must be the real HTTPS URL (camera access requires
HTTPS, and the session cookie becomes `Secure` automatically).

## 4. Database

Create the database and user in cPanel → **MySQL® Databases** (grant all
privileges on that database only). Then run migrations through **Terminal** if
the host offers it, or through a one-off cron job:

```sh
/opt/alt/php85/usr/bin/php /home/CPANELUSER/photobooth/artisan migrate --force --seed
```

The seeder creates the admin user from `ADMIN_EMAIL` / `ADMIN_PASSWORD` in
`.env`. Set them **before** seeding, then remove them from `.env` afterwards.

Schema changes are migration-only and must be backward compatible: add the new
column, deploy, backfill, and drop the old one in a later release.

## 5. Permissions

Only these trees must be writable by the PHP user:

```
storage/                 (logs, framework cache, sessions, app/private)
bootstrap/cache/
public/frames/           (frame overlays uploaded from /admin/frames)
public/branding/         (business logo uploaded from /admin/settings)
```

Set them to `755` for directories / `644` for files (cPanel default) and let
the host's PHP user own them; do **not** use `777`. `vendor/`, `config/`,
`.env` and the rest of `public/` stay read-only. If `public/frames` or
`public/branding` is not writable, the admin page shows a validation error
instead of a 500; fix the permissions on the directory (or upload the file via
File Manager into the matching folder, keeping the generated filename).

Each of those directories has its own `.htaccess` that refuses to execute
`.php`/`.phtml`/`.phar` files, as a second line of defence on top of the admin
validation (PNG/JPEG/WebP only, re-encoded with GD, random filenames).

## 6. Cron

Two cron jobs, both every minute. Full details and how to verify the PHP path:
[`SCHEDULING.md`](SCHEDULING.md).

```cron
* * * * * /opt/alt/php85/usr/bin/php /home/CPANELUSER/photobooth/artisan schedule:run
* * * * * /opt/alt/php85/usr/bin/php /home/CPANELUSER/photobooth/artisan queue:work --stop-when-empty --max-time=55
```

## 7. Cache the config and routes

Once `.env` is final, run these on the server (Terminal or one-off cron):

```sh
/opt/alt/php85/usr/bin/php artisan optimize        # config + routes + views
/opt/alt/php85/usr/bin/php artisan queue:restart    # if a previous worker is stuck
```

After **any** `.env` or config change, run `php artisan optimize:clear` then
`php artisan optimize` again. `bootstrap/cache/` must be writable for this.

## 8. File serving (no symlinks)

Photos and videos live on the **private** disk (`storage/app/private`) and are
only ever streamed by `DownloadController` with a `Content-Disposition`
header. There is no `storage:link`, no `public/storage` directory, and no
`config/filesystems.php` `links` entry — `symlink()` is disabled on the host.

| Route | Response | Counter |
|---|---|---|
| `GET /d/{code}` | mobile download page | — |
| `GET /d/{code}/photo/preview` | inline JPEG preview | — |
| `GET /d/{code}/photo` | JPEG attachment | `photo_downloads` |
| `GET /d/{code}/video` | video attachment | `video_downloads` |

Static assets (`public/build`, `public/frames`, `public/branding`,
`public/fonts`, `public/sounds`) are served directly by LiteSpeed.
`public/.htaccess` denies dotfiles and source/backup extensions, and disables
directory listing.

## 8b. Admin panel

`/admin` (session login, `admin` middleware) has three working sections plus a
dashboard:

| Section | What it does |
|---|---|
| Frame | Upload a PNG overlay (validated: PNG, exactly 1200x1800, centre of all 8 slots fully transparent), verify alignment with the slot checker, activate/deactivate, reorder, delete. |
| Galeri | Paginated booth sessions, date filter, inline photo/video preview, original download, single and bulk delete (files first, then rows). |
| Pengaturan | Business name, countdown, retention, video/print/voucher switches, public base URL, hashed operator PIN, business logo. |
| Voucher | Generate readable 8-character codes (alphabet without `0/O` and `1/I`), print a sheet, filter by status, delete unused codes. |

Notes:

- A newly uploaded frame starts **inactive**. The card's “Cek slot” button draws
  the overlay over the numbered slot grid; activate only after the holes line up.
- The last active frame cannot be deactivated or deleted (the booth would have
  nothing to show).
- Deleting a frame deletes its overlay file. For the six shipped frames,
  `/opt/alt/php85/usr/bin/php artisan frames:placeholders --force` regenerates
  the default PNGs.
- Admin downloads are for the operator and deliberately do **not** increment
  `photo_downloads` / `video_downloads`; those counters only track visitors.
- Settings are written through `Setting::put()` and the cache keys are cleared
  on save, so the booth sees new values on its next page load.
- The operator PIN is stored only as a `Hash::make()` digest and is never
  rendered. With **Wajibkan kode voucher** on, visitors redeem a code on the
  welcome keypad (`POST /api/v1/vouchers/redeem`, 10/min + 60/hour per IP) and
  the upload accepts that 15-minute token exactly once; long-pressing the
  brandmark opens the operator PIN pad (`POST /api/v1/operator/verify`, 5/min +
  30/hour per IP, `403 operator_unavailable` when no PIN is set). Both tokens are
  `Crypt`-sealed payloads kept in page memory only — no extra table, no cron.
- The logo is re-encoded to PNG (max 600 px wide, transparency kept) in
  `public/branding` and shown in the welcome brandmark only.

## 9. Upload limits and video

The host allows `upload_max_filesize = 64M` and `post_max_size = 64M`, with a
30 s web timeout and 256 MB memory. A normal session is far below that:

| Limit | Value | Enforced by |
|---|---|---|
| Photo | 8 MB | `StoreBoothSessionRequest` `max:8192` |
| Video | 20 MB | `StoreBoothSessionRequest` `max:20480` |
| Video length | 15 s | `video_max_seconds` setting + browser timer |
| Video bitrate | ~2 Mbps | `VIDEO_BITS_PER_SECOND` in `resources/js/booth/recorder.js` |
| Session (photo + video) | normally < 20 MB | JPEG quality 0.85 + the above |

If PHP drops the whole body because it exceeds `post_max_size`, the API answers
`413` with `error.code = payload_too_large` and a friendly Indonesian message;
the kiosk shows it instead of a generic failure.

**No server-side video conversion.** ffmpeg does not exist on the host, so the
browser records MP4 (Safari/iOS and Chrome support `video/mp4`), the server
stores the bytes as-is, and `video_status` is always `ready` when a file
exists. When a browser can only record WebM, the file is still stored as
`.webm`; note that iPhone/iPad Safari cannot play WebM — the browser logs a
warning and the video may not play on those devices. Server-side conversion is
explicitly out of scope for this host.

Keep `retention_days` (default 7) reasonable: every session keeps a JPEG plus
a video on a shared-hosting quota.

## 10. Manual checks after deploy

There is no local PHP on the host except the Selector binary; use it directly.

```sh
# From Terminal, or as a one-off cron, in the project root:
/opt/alt/php85/usr/bin/php artisan about
/opt/alt/php85/usr/bin/php artisan booth:cron-check
```

Then, from any machine:

```bash
# health endpoint
curl -i https://photo.example.com/up

# API settings
curl -i https://photo.example.com/api/v1/settings

# valid upload (use a real JPEG)
curl -i -F photo=@sheet.jpg -F photo_mode=4 -F frame_id=1 \
  -F device_id=kiosk-1 https://photo.example.com/api/v1/booth-sessions
```

Open the returned `/d/{code}` URL. Confirm:
- the photo preview loads and the photo download starts,
- `storage/app/private/sessions/YYYY/MM/` contains the `.jpg` and any video,
- `/admin` loads over HTTPS and login works,
- `booth:cron-check` reports a fresh heartbeat and `pending jobs = 0` after a
  minute.

## Troubleshooting

| Symptom | Check |
|---|---|
| `500` on every page | `storage/logs/laravel.log`; usually `storage/` or `bootstrap/cache/` not writable, or a stale `bootstrap/cache/config.php` after a `.env` change (`artisan optimize:clear`) |
| `403` from LiteSpeed | document root points at the project root instead of `public/` |
| `404` on `/d/{code}` | `.htaccess` not uploaded, `mod_rewrite` off, or code expired |
| `413` at upload | `payload_too_large` is expected when PHP rejects a >64 MB request; check real video size |
| Photos/videos missing | `storage/app/private` not writable, or `FILESYSTEM_DISK` not `local` |
| Heartbeat stale | scheduler cron not running or using the wrong PHP path |
| `pending jobs` grows | queue cron failing; read `storage/logs/queue.log` |
| Video does not play on iPhone | the browser recorded WebM; re-record on Safari or accept MP4-only |
| `419`/CSRF | uploads are API routes; a CSRF token must not be sent |
| Frame/logo upload fails with "gagal diproses" | `public/frames` or `public/branding` not writable by the PHP user |
| Overlay rejected by size | the PNG is not exactly 1200x1800; the message states the real size |

## Optional VPS (not used for this deployment)

A hardened Docker Compose variant is kept in
[`optional-vps/docker-compose.prod.yml`](optional-vps/docker-compose.prod.yml)
for a future self-managed VPS. It is **not** part of the current target and
requires root, a Docker daemon and long-running workers.
