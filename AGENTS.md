# Project: Photobooth Web App (UMKM) - Laravel 13, Docker for dev, shared hosting for production

## Goal
A browser-based photobooth kiosk. Flow: Welcome -> choose 4 or 8 photos -> choose frame -> camera opens, customer taps to start -> countdown 3-2-1 -> auto capture, repeat for all photos while a session video is recorded -> result screen with the composed image + QR code -> QR opens a mobile download page that auto-downloads the photo (video via button) -> operator can print. No online payment. Priorities in order: security, stability, low resource use, long-term maintainability. No iOS/iPad work unless I explicitly ask for it.

## Environments
- Development: Docker Compose on my laptop only. Never install PHP, Composer or Node on the host. Run everything with `docker compose exec app ...` and the `node` service.
- Production: cPanel SHARED HOSTING, NO Docker, no root, no long-running processes. Everything must work there.
- The dev containers must mirror the host: PHP 8.5, MariaDB 11.4 (image mariadb:11.4, DB_CONNECTION=mariadb), composer platform php 8.5.0. Do not use PHP syntax or database features newer than the host supports.

## Host facts and restrictions (measured 14 Dec 2026)
- LiteSpeed (lsphp) on CloudLinux, HTTPS active, mod_rewrite OK, timezone Asia/Jakarta.
- Extensions present: ctype, curl, dom, fileinfo, filter, gd (JPEG, PNG, WebP), hash, mbstring, openssl, pcre, pdo, pdo_mysql, session, tokenizer, xml, xmlwriter, zip, bcmath, intl, json, sodium.
- Limits: upload_max_filesize 64M, post_max_size 64M, memory_limit 256M, max_execution_time 30 s on the web.
- DISABLED functions: system, exec, shell_exec, passthru, popen, pclose, proc_open, proc_close, proc_get_status, proc_nice, proc_terminate, escapeshellarg, escapeshellcmd, symlink, mail, ini_alter, dl, pfsockopen, several posix_*. putenv is allowed. ffmpeg is NOT available.
- Therefore: never call exec, shell_exec, system, passthru, popen, proc_open, escapeshellarg, escapeshellcmd, mail, symlink or ini_set/ini_alter in production code paths, and never use the Symfony Process class. A test (ForbiddenFunctionsTest) enforces this.
- SSH and cron availability must be confirmed with booth:cron-check; assume no SSH.

## Docker (dev only)
- Services: app (php-fpm), web (Caddy), db (MariaDB 11.4), phpmyadmin (dev profile), node (dev/build profile), playwright (test profile), worker and scheduler (optional, `cron` profile, to mimic hosting cron).
- docker-compose.yml + docker-compose.override.yml. Pin image versions (never :latest). Run as a non-root user. No secrets in images or Git. The dev php-fpm pool mirrors the host's disable_functions (the CLI used by Composer does not).

## Production constraints (shared hosting)
- Scheduler: one cron `* * * * * <php binary> /path/artisan schedule:run`. Register every scheduled task with Schedule::call(...) or Schedule::job(...), NEVER Schedule::command() (it needs proc_open and escapeshellarg).
- Queue: database driver processed by cron `queue:work --stop-when-empty --max-time=55` every minute. Never assume a daemon; do not rely on job timeouts (pcntl is not available).
- No server-side video conversion. The browser records MP4; the server stores videos as-is (video_status is always 'ready').
- Document root is public/. Only public/ is web-reachable. .env is never web-reachable. storage/ and bootstrap/cache must be writable; nothing sensitive in public/.
- Release = zip built locally: composer install --no-dev -o and the Vite build (public/build), uploaded via File Manager/SFTP. No Composer or Node on the server.
- Keep a session upload (photo + video) normally under 20 MB (JPEG 0.85, video at most 15 s, about 2 Mbps).

## Stack (do not change without asking)
- Laravel 13.x, composer constraint ^13.0. Never upgrade to Laravel 14. PHP 8.5.
- Database: MariaDB via Eloquent + migrations. Schema changes ONLY via migrations. Migrations must be backward-compatible (add first, remove later). Collation utf8mb4.
- Views: Blade (+ anonymous components). JavaScript: vanilla ES modules, no framework. CSS: plain CSS with design tokens. No Tailwind, Livewire, Inertia or starter kits.
- Assets: Vite in the node container; production serves public/build only.
- Auth: Laravel session auth for the admin web UI; Laravel Sanctum tokens (with abilities and expiry) for admin API calls.
- Files: private disk (storage/app/private), served only through controllers with Content-Disposition. Never depend on storage:link.
- Image handling: GD only.
- Tests: Pest or PHPUnit (whatever the skeleton uses), Laravel Pint, Playwright for visual and E2E tests (dev/CI only).
- No extra Composer packages without asking (Laravel + Sanctum only). JS vendor libs (QR) are copied into resources/js/vendor. Timezone Asia/Jakarta, locale id.

## Folder conventions
app/Http/Controllers/{Booth,Download,Admin,Api/V1}; app/Http/Requests; app/Http/Resources; app/Jobs; app/Models; app/Services; app/Console/Commands
resources/views/{layouts,booth,download,admin,components}; resources/js/booth/*.js; resources/js/admin.js; resources/css/{tokens,base,components}.css
public/frames, public/fonts, public/sounds; design/figma (baseline PNGs); docker/; scripts/; tests/{Feature,Unit,Visual}; docs/

## API rules
- Versioned JSON under /api/v1 with ONE envelope: {ok:true,data:...} or {ok:false,error:{code,message,fields?}}. Additive changes only inside a version.
- FormRequests for validation, API Resources for output. The photo session table is booth_sessions (model BoothSession) because Laravel owns `sessions`.
- Frame layouts are neutral JSON. booth_sessions has device_id.

## Design fidelity (Figma is the source of truth)
- Figma file: https://www.figma.com/design/AXp3ThfV0D3Y3wvzUwIfVs, page '2. Hi-Fi Design'. Hi-Fi node ids: 7:3 welcome, 7:104 jumlah, 7:191 frame, 8:8 kamera siap, 8:52 hitung mundur, 8:92 hasil, 8:308 unduh HP.
- Baseline screenshots live in design/figma/*.png. The UI must match them: Playwright visual tests at 1280x720 (and 390x844 for the download page) pass with a max pixel difference ratio of 0.5%.
- Never change colors, fonts, spacing, radii or layout without being asked, and update the Figma baseline whenever the design is intentionally changed.
- Use the tokens below only through CSS variables; no magic numbers in components.

## Image/frame spec
- Canvas 1200x1800 px (4R 4x6in @300DPI). Two columns, each 4 slots.
- Slot size 540x380, radius 12. Slot x = column*600 + 30, slot y = 30 + row*410 (column 0..1, row 0..3).
- Footer area y 1640..1800 is part of the overlay. Overlay PNGs (transparent holes) are drawn ON TOP of photos.
- Mode 4: 4 different photos fill rows 0..3; the right column is an EXACT DUPLICATE of the left (twin strips, cut in half). Mode 8: 8 different photos, row-wise: index = row*2 + column.
- Cover-fit crop, never stretch. The session video is separate from the composed image.

## Design system (dark kiosk theme)
Colors (CSS variables): --bg #14102A; --surface #231B45; --surface-2 #2F2558; --border #4A3F7A; --accent #FF4D8D; --accent-2 #FFC857; --text #FFFFFF; --muted #B8B0D9; --success #3DDC97; --danger #FF5C5C.
Screen background: linear-gradient(135deg, #1B1240, #0F0B22) + two blurred glows (pink #FF4D8D 35% top-left, violet #6C4FFF 35% bottom-right).
Font Poppins. Sizes: Display 72/Bold, Heading-L 44/Bold, Heading-M 32/SemiBold, Body-L 22, Body-M 18, Caption 14, Button-L 28/SemiBold, Button-M 20/SemiBold.
Buttons are pills (radius 36px, height 72px, padding 0 40px): Primary = accent fill + pink glow; Secondary = surface-2 fill + 2px border; Ghost = transparent + 2px border + muted text.
Cards: radius 28px, fill surface, 2px border. Selected card: 4px accent border + glow + check badge. Step dots: current = wide accent pill.
Kiosk stage 1280x720 landscape scaled to any viewport. Download page: 390px mobile layout, same theme.
Screens: 1 Welcome | 2 Pilih Jumlah Foto (4 FOTO strip kembar / 8 FOTO 8 pose unik) | 3 Pilih Frame (6 cards) | 4a Camera ready (shutter, thumbnails, filter chips, REC pill) | 4b Countdown (big number in progress ring) | 5 Result (composed image + QR card + chips + CETAK with copies stepper + FOTO ULANG + SELESAI) | 6 Mobile download page.
6 frames: Classic Mono, Noir Gold, Pink Pop, Dreamy Pastel, Retro Sunset, Elegant Cream.

## Rules
1. UI text in Bahasa Indonesia. Code, comments, identifiers in English.
2. Touch targets >= 56px. Works at 1280x720 and on tablets in landscape.
3. Never trust client input: FormRequest validation, real MIME check with finfo, size limits, random filenames, re-encode images with GD. Never run external processes.
4. Public download codes: random 12+ chars, never sequential IDs.
5. Eloquent models use $fillable and casts. No raw SQL unless necessary, and always with bindings.
6. Small, commented code. No dead code, no leftover TODOs without telling me.
7. After each task: list changed files, how to run (docker compose commands), how to test manually, and make sure tests pass.
8. Do not install packages, change the stack, or change Docker images without asking.
9. Do not rewrite working files from earlier phases unless required; explain why.
10. Never run migrate:fresh or destructive commands outside local. Never commit .env or any secret.
11. Stop all camera/microphone tracks when leaving the camera screens.

## Run locally
docker compose up -d --build; docker compose exec app composer install; docker compose exec app php artisan migrate --seed; docker compose run --rm node npm install; docker compose run --rm --service-ports node npm run dev.
Booth http://localhost:8000, phpMyAdmin http://localhost:8080.