# Deployment notes

Production runs the same images as development, via
`docker compose -f docker-compose.yml -f docker-compose.prod.yml up -d --build`.
Four containers matter for uploads and video:

| Service | Role |
|---|---|
| `app` | PHP-FPM: accepts `POST /api/v1/booth-sessions`, re-encodes the photo with GD |
| `web` | Caddy: TLS, static assets, reverse proxy to `app` |
| `worker` | `php artisan queue:work`: runs `App\Jobs\NormalizeVideo` (ffmpeg/ffprobe) |
| `scheduler` | `php artisan schedule:work` (cleanup, backups) |

`ffmpeg`, `ffprobe`, and `nice` are installed in the runtime image
(`docker/Dockerfile`), so the worker can normalize videos. If the worker is
stopped, uploads still succeed but `video_status` stays `pending`.

## PHP upload limits (`docker/php.ini`)

The limits are baked into the image at `/usr/local/etc/php/conf.d/99-photobooth.ini`.

| Setting | Value | Why |
|---|---|---|
| `file_uploads` | `On` | required for multipart uploads |
| `upload_max_filesize` | `64M` | largest single file; request validation caps video at 40 MB |
| `post_max_size` | `64M` | must cover photo (8 MB) + video (40 MB) + multipart overhead |
| `max_file_uploads` | `20` | one photo + one video per request; headroom |
| `memory_limit` | `256M` | GD decode + re-encode of a 1200×1800 canvas |
| `max_execution_time` | `120` | upload + GD work (ffmpeg runs in the worker, not here) |
| `max_input_time` | `120` | multipart parsing |

Laravel's validation limits are independent and stricter:
photo `max:8192` KB (8 MB), video `max:40960` KB (40 MB). If PHP rejects a
payload before Laravel sees it, the API returns the standard `413` error
envelope (`http_error`); the client shows "Gagal menyimpan".

Do not lower `post_max_size` below `48M + overhead`, and remember to rebuild
the image after changing `docker/php.ini`.

## Queue timing for video normalization

`NormalizeVideo` runs an ffmpeg process with a 120 s hard timeout and verifies
the result with ffprobe. The timings must stay in this order:

- ffmpeg/ffprobe process timeout: **120 s** (`CommandRunner::run(..., 120)`)
- job `$timeout`: **160 s**
- worker `queue:work --timeout`: **180 s** (`docker-compose.yml`)
- database queue `retry_after`: **200 s** (`DB_QUEUE_RETRY_AFTER` in `docker-compose.yml`)

`retry_after` must be greater than the worker timeout, otherwise a second
worker can pick up a job that is still running and normalize the same video
twice. After changing queue code or timings:

```sh
docker compose exec app php artisan queue:restart
docker compose logs -f worker
```

`video_status` lifecycle: `none` (no video) → `pending` (uploaded, job queued)
→ `ready` (MP4/H.264 stored) or `failed` (retried 3 times; the original upload
is kept). The download page hides the video button while the status is
`pending` or `failed` and shows an explanatory note instead.

## Download page and QR links

The public download pages are served by `DownloadController`:

| Route | Purpose |
|---|---|
| `GET /d/{code}` | mobile download page (valid code, not expired) |
| `GET /d/{code}/photo/preview` | inline JPEG preview used by the page; does not increment counters |
| `GET /d/{code}/photo` | JPEG attachment; increments `photo_downloads` |
| `GET /d/{code}/video` | MP4 attachment once `video_status=ready`; increments `video_downloads` |

Codes are lowercase 12-character alphanumeric strings; the lookup normalizes
whatever casing the visitor used. Expired sessions return `410`, unknown codes
return a friendly `404`, and a video that is still normalizing returns `409`.

The QR is generated client-side by the kiosk, not by the server. It points to
`{public_base_url}/d/{code}`, falling back to `window.location.origin` when the
setting is empty. Set the setting to the public HTTPS domain in production:

```sh
docker compose exec app php artisan tinker --execute="App\Models\Setting::put('public_base_url', 'https://photo.example.com');"
```

If the kiosk is opened on `localhost` (needed for camera access without HTTPS),
a phone cannot use a `localhost` QR. Set `public_base_url` to the server's LAN
address for local phone testing, as described in the README.

Invalid-code attempts are limited by the `download-codes` limiter: **30
attempts per hour per IP**. Valid page views and file downloads do not touch
this limiter, so a visitor can refresh a working page without being blocked.
The page starts only the photo download automatically; video downloads are
always manual, and iPhone Safari is shown a long-press hint instead.

## Storage and retention

Uploads live on the private local disk (`storage/app/private`) inside the
`app_storage` volume:

```
storage/app/private/sessions/YYYY/MM/<uuid>.jpg
storage/app/private/sessions/YYYY/MM/<uuid>.mp4
```

The photo is re-encoded through GD, so EXIF/metadata is stripped. Sessions
expire after `retention_days` (default 7); the cleanup command removes files
before rows. Back up the `app_storage` volume together with the database.

## Upload rate limit

`POST /api/v1/booth-sessions` uses the named limiter `uploads`: **60 requests
per hour per IP**. It is registered in `app/Providers/AppServiceProvider.php`
and returns the standard `429` envelope.

## Manual checks

```sh
# valid upload
curl -i -F photo=@sheet.jpg -F photo_mode=4 -F frame_id=1 \
  -F device_id=kiosk-1 http://photo.localhost/api/v1/booth-sessions

# with a video
curl -i -F photo=@sheet.jpg -F video=@take.webm -F photo_mode=4 \
  -F frame_id=1 http://photo.localhost/api/v1/booth-sessions
```

Then check `booth_sessions.video_status` and
`storage/app/private/sessions/YYYY/MM/`. `ready` means the MP4 exists and the
original was deleted.

### Testing an upload failure

The kiosk must already be loaded, because stopping `web` also stops loading new
pages:

1. Start a session and go to screen 5.
2. `docker compose stop web`
3. Tap "Lanjut". The XHR fails; the screen shows "Gagal menyimpan" and
   "Coba lagi", and the composed photo stays in memory.
4. `docker compose start web`, tap "Coba lagi". The retried request returns 201
   and the code appears.

## Troubleshooting

| Symptom | Check |
|---|---|
| `413` from the API | `post_max_size` / `upload_max_filesize` in `docker/php.ini` |
| `video_status=pending` forever | worker running? `docker compose logs worker` |
| `video_status=failed` | ffmpeg/ffprobe errors in worker logs; original file is kept |
| `419`/CSRF | uploads are API routes; a CSRF token must not be sent |
| 502 from Caddy | `app` container health (`php-fpm -t`) |
| Disk full | `docker compose exec app df -h storage/app/private`; run cleanup |
