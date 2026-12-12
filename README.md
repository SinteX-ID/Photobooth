# Photobooth Web App (UMKM)

Browser-based photobooth kiosk built with Laravel 13 (PHP 8.5) and Docker.

## Prerequisites

- Docker Desktop / Docker Engine with Compose v2

No PHP, Composer, or Node.js needs to be installed on the host.

## Stack

- Laravel 13 (`^13.0`) on PHP 8.5 (FPM)
- MySQL 9.7.0
- Caddy 2 (web server)
- Vite (built in a Node container)
- Queue: database driver (`worker` container)
- Scheduler: `schedule:work` container

## Local setup (Docker only)

```bash
# 1) Build and start services
docker compose --profile dev up -d --build

# 2) Install PHP dependencies (first run / when vendor volume is missing)
docker compose exec app composer install

# 3) Create app key (first run)
docker compose exec app php artisan key:generate

# 4) Run migrations
docker compose exec app php artisan migrate

# 5) Install frontend deps and start Vite dev server
docker compose run --rm node npm install
docker compose run --rm --service-ports --profile dev node npm run dev -- --host 0.0.0.0 --port 5173
```

Alternative: use the Makefile shortcuts (`make up`, `make test`, etc.).

## URLs

- Booth: http://photo.localhost (Traefik dev proxy)
- phpMyAdmin (dev): http://db.photo.localhost (login: `photobooth` / `secret`)
- Vite dev server: http://localhost:5173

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

- Opening the booth at `http://photo.localhost` (or `http://localhost:8000`
  if that is how the stack is exposed) makes the QR point to that same origin.
  A phone that scans it will try to open *its own* localhost, so the link will
  not load. `localhost` is still the best address for the camera, because
  browsers only allow camera access on `localhost` or HTTPS.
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
| `GET /d/{code}/video` | MP4 attachment (`video_status=ready` only) | `video_downloads` |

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
```

## Production

```bash
docker compose -f docker-compose.yml -f docker-compose.prod.yml up -d --build
```

Production compose expects a server-side `.env` (not committed) with real secrets and `SERVER_NAME` set. Production runs with no bind mounts, no published DB/phpMyAdmin ports, read-only root filesystem, dropped capabilities, and resource limits.

## Notes

- Do not install PHP/Composer/Node on the host; use Docker commands only.
- `.env` is local-only and must never be committed.
- Schema changes are migration-only.
- phpMyAdmin is for inspection only (dev profile).
