# Panduan Prompt AI CLI: Photobooth dengan Laravel 13, Docker (Dev), dan Shared Hosting

*Prompt bertahap dari nol sampai produksi di shared hosting. Docker hanya untuk pengembangan di laptop; tampilan diukur terhadap desain Figma. Aplikasi iOS ditunda sampai Anda memintanya. Dicek per 10 Des 2026.*

## 1. Rekomendasi Arsitektur

Pembagian peran: **Docker dipakai hanya di laptop untuk pengembangan** (lingkungan sama untuk semua dan mudah diulang dari nol). **Produksi berjalan di shared hosting tanpa Docker.** Laravel 13 + Blade + JavaScript vanilla + MySQL tetap cocok, dengan beberapa penyesuaian karena shared hosting tidak punya proses yang berjalan terus-menerus, biasanya tanpa ffmpeg, dan versi PHP serta database ditentukan penyedia hosting. Aplikasi iOS tidak termasuk rencana ini; API `/api/v1` tetap dijaga rapi agar pintu itu tidak tertutup.

| Komponen | Pengembangan (Docker di laptop) | Produksi (shared hosting) |
| --- | --- | --- |
| PHP | 8.5 | Versi tertinggi di MultiPHP Manager (minimal 8.3, syarat Laravel 13). Jika hosting belum menyediakan 8.5, samakan PHP di Docker dengan hosting dan set `composer config platform.php <versi hosting>` agar paket cocok. |
| Framework | Laravel 13.x, `^13.0` | Sama. Rilis 17 Mar 2026; bug fix sampai Q3 2027, patch keamanan sampai 17 Mar 2028. Laravel 14 butuh PHP 8.4+: jangan dipakai dulu. |
| Database | Samakan dengan hosting (MySQL 8.x atau MariaDB) di compose | Yang disediakan hosting. Skema hanya lewat migrasi; hindari fitur khusus MySQL 9 agar portabel. |
| phpMyAdmin | Container (profil dev) | phpMyAdmin bawaan cPanel |
| Web server | Caddy (dev) | Apache atau LiteSpeed + `.htaccess`, document root ke `public/` |
| Queue | Driver `database`, container worker | Driver `database`, diproses cron `queue:work --stop-when-empty` tiap menit |
| Scheduler | Container scheduler | Satu cron `schedule:run` tiap menit |
| Video | Browser merekam MP4 | Tanpa ffmpeg di server; job normalisasi hanya berjalan jika ffmpeg tersedia |
| Build aset | Vite di container node | Build di laptop, unggah `public/build` |
| Uji tampilan | Playwright terhadap baseline Figma | Hanya di dev dan CI |
| Login dan API | Session Laravel (admin) + Sanctum | Sama |

**Penyesuaian wajib untuk shared hosting:**

1. **Samakan versi PHP dan database** antara Docker dan hosting sebelum membangun lebih jauh (cek di cPanel). Ini penyebab terbesar "jalan di laptop, error di hosting".
2. **Document root ke `public/`.** Di cPanel arahkan domain atau subdomain ke folder `public`; kalau tidak bisa, letakkan app di luar `public_html` dan isi `public` di dalamnya, lalu ubah path di `index.php`.
3. **Build di laptop.** `composer install --no-dev -o` dan `npm run build` dijalankan lewat Docker, lalu unggah `vendor/` dan `public/build` (zip).
4. **Migrasi.** Dengan SSH: `php artisan migrate --force`. Tanpa SSH: impor dump database lewat phpMyAdmin, atau rute migrasi sekali pakai yang dilindungi token dan dihapus setelahnya.
5. **Cron.** Dua entri: `schedule:run` dan `queue:work --stop-when-empty --max-time=55`, keduanya tiap menit.
6. **Batas unggah.** Naikkan `upload_max_filesize` dan `post_max_size` lewat `.user.ini` jika diizinkan. Video 15 detik pada sekitar 2 Mbps hanya sekitar 4 MB; jika batas hosting kecil, turunkan bitrate.
7. **Video.** Tanpa ffmpeg, video tidak diubah di server. Pastikan browser booth merekam MP4 (uji sejak Fase 5); jika hanya WebM, video tetap bisa diunduh tetapi mungkin tidak terputar di iPhone.

**Keamanan di shared hosting** (tanpa isolasi container, disiplin lebih penting):

- HTTPS wajib (AutoSSL) + HSTS; `APP_DEBUG=false`; `.env` di luar folder web atau diblokir `.htaccess`.
- Izin file 644/755, `storage` dan `bootstrap/cache` 775; tidak ada file `.git`, backup, atau dump di folder web.
- Hanya `public/` yang terjangkau web; file sesi disimpan di disk privat dan dialirkan lewat controller.
- Rate limiting Laravel di login, unggah, voucher, PIN operator, dan kode unduhan; CSP dan header keamanan lewat middleware dan `.htaccess`.
- Verifikasi dua langkah untuk akun hosting dan cPanel, password kuat, dan SFTP (bukan FTP polos).
- Pembaruan dependensi terjadwal (`composer audit`, `npm audit`) dan backup rutin (backup cPanel + backup aplikasi terenkripsi).

**Alternatif yang saya pertimbangkan:**

| Opsi | Cocok jika | Kekurangan |
| --- | --- | --- |
| **A. Shared hosting + Docker untuk dev** (dipilih) | Anggaran minim, satu pengembang | Tanpa ffmpeg dan worker permanen; versi PHP dan DB ditentukan hosting |
| B. VPS + Docker | Trafik atau kebutuhan ffmpeg naik | Biaya dan perawatan server; bisa dipertimbangkan nanti tanpa menulis ulang aplikasi |
| C. PHP native tanpa framework | Hosting paling minim | Login, CSRF, validasi, dan migrasi ditulis sendiri: lebih rawan celah |

Sumber: [Laravel News: release cycle](https://laravel-news.com/laravel-releases) dan [php.net: supported versions](https://www.php.net/supported-versions.php), dibuka 10 Des 2026.

## 2. Cara Memakai

**Aturan emas:**

1. **Satu fase = satu sesi.** Jangan tempel beberapa fase sekaligus; tugas terlalu besar membuat kode setengah jadi.
2. **Mulai dari `AGENTS.md`** (bagian 3). Agent membacanya di setiap sesi sehingga aturan proyek, Docker, dan desain tidak terlupa.
3. **Semua perintah lewat container:** `docker compose exec app php artisan ...`, `docker compose exec app composer test`. Jangan memasang PHP atau Node langsung di laptop.
4. **Setelah tiap fase:** jalankan tes, uji manual, lalu `git commit`. Pada fase UI, jalankan juga tes visual terhadap Figma (Fase 3 dan seterusnya).
5. **Gunakan mode plan** untuk fase besar (0, 4, 5, 6, 8, 9, 18): minta rencana dulu, setujui, baru eksekusi.
6. **Tempel error apa adanya**, termasuk `docker compose logs --tail=100 app` dan `storage/logs/laravel.log` (template di bagian 6).
7. **Prompt berbahasa Inggris** karena agent coding lebih akurat; teks antarmuka tetap Bahasa Indonesia (sudah diminta di dalam prompt).

**Lingkungan pengembangan:** Docker Desktop (Windows memakai WSL2) atau Docker Engine di Linux/macOS, Git, dan editor. Tidak ada PHP, Composer, atau Node di laptop; semuanya di container, dan **Docker tidak dipakai di produksi**. Alamat lokal: booth `http://localhost:8000`, phpMyAdmin `http://localhost:8080`, Vite `http://localhost:5173`. Kamera berfungsi di `http://localhost` tanpa HTTPS.

**Persiapan manual sebelum mulai:**

- Ekspor 6 frame dari Figma: sembunyikan layer "Sample photos" dan "Garis potong", lalu ekspor layer **"Overlay (export PNG)"** sebagai PNG 1x (1200x1800). Simpan sebagai `frame-1-classic-mono.png` sampai `frame-6-elegant-cream.png` di `public/frames/`.
- Ekspor **screenshot tiap layar Hi-Fi** dari Figma sebagai PNG ke `design/figma/` (baseline tes visual): `1-welcome.png`, `2-jumlah.png`, `3-frame.png`, `4a-kamera-siap.png`, `4b-hitung-mundur.png`, `5-hasil.png` (semua 1280x720) dan `6-unduh.png` (390x844). File Figma: [Photobooth Web](https://www.figma.com/design/AXp3ThfV0D3Y3wvzUwIfVs), halaman "2. Hi-Fi Design".
- Unduh font **Poppins** (Regular, Medium, SemiBold, Bold) format `.woff2` ke `public/fonts/`.
- Opsional: pasang MCP Figma di CLI Anda agar agent bisa membaca desain langsung.
- **Cek hosting Anda** (cPanel) dan catat: versi PHP yang tersedia, versi MySQL/MariaDB, ekstensi PHP (gd, fileinfo, mbstring, pdo\_mysql, ctype, openssl, tokenizer, xml, curl), ada tidaknya SSH/Terminal, batas `upload_max_filesize` dan `post_max_size`, fitur cron, dan ada tidaknya ffmpeg. Hasilnya dipakai di Fase 11A.

**Peta fase:**

| Fase | Hasil | Tingkat |
| --- | --- | --- |
| 0 | Docker (dev), Laravel 13 di PHP 8.5, token desain, Vite, AGENTS.md | Persiapan |
| 1 | Migrasi, model, seeder (6 frame) | Fondasi |
| 2 | API v1 dasar + Sanctum (settings, frames) | Fondasi |
| 3 | Kerangka UI booth (3 layar) + tes visual Playwright terhadap Figma | MVP |
| 4 | Kamera, ketuk untuk foto, hitung mundur, 4/8 foto, ulang | MVP |
| 5 | Perekaman video sesi | MVP |
| 6 | Komposisi frame (4 foto kembar, 8 foto unik) | MVP |
| 7 | Filter | MVP |
| 8 | Unggah sesi + normalisasi video opsional (jika ada ffmpeg) | MVP |
| 9 | Hasil, QR, halaman unduh otomatis | MVP |
| 10 | Cetak | MVP |
| 11 | Login admin dan layout admin | Lengkap |
| 11A | **Penyesuaian ke shared hosting** (samakan versi, cron, ffmpeg opsional) | Lengkap |
| 12 | Admin: frame, galeri, pengaturan | Lengkap |
| 13 | Mode operator dan voucher | Lengkap |
| 14 | Pembersihan dan backup lewat cron | Stabil |
| 15 | Pengerasan keamanan untuk shared hosting | Stabil |
| 16 | Mode kiosk dan antrean offline | Final |
| 17 | Pengujian otomatis (fitur, visual, E2E) | Final |
| 18 | Deploy ke shared hosting | Final |
| 19 | QA akhir dan dokumentasi | Final |

**Titik MVP:** selesai Fase 10. Booth sudah bisa dipakai jualan di lokal (foto, video, frame, QR, cetak), meski belum ada panel admin. Aplikasi iOS/iPad tidak termasuk jalur ini dan baru dibuat bila Anda memintanya.

## 3. Prompt Master: File Konteks (AGENTS.md)

Buat file `AGENTS.md` di root proyek lewat prompt Fase 0 (kalau sudah ada, perbarui lewat Fase 11A). Ini "otak" proyek yang dibaca ulang setiap sesi, berisi tumpukan teknologi, aturan Docker (dev) dan shared hosting (produksi), aturan kesesuaian dengan Figma, dan seluruh spesifikasi desain.

```
# Project: Photobooth Web App (UMKM) - Laravel 13, Docker for dev, shared hosting for production

## Goal
A browser-based photobooth kiosk. Flow: Welcome -> choose 4 or 8 photos -> choose frame -> camera opens, customer taps to start -> countdown 3-2-1 -> auto capture, repeat for all photos while a session video is recorded -> result screen with the composed image + QR code -> QR opens a mobile download page that auto-downloads the photo (video via button) -> operator can print. No online payment. Priorities in order: security, stability, low resource use, long-term maintainability. No iOS/iPad work unless I explicitly ask for it.

## Environments
- Development: Docker Compose on my laptop only. Never install PHP, Composer or Node on the host. Run everything with `docker compose exec app ...` and the `node` service.
- Production: cPanel-style SHARED HOSTING, NO Docker, no root, no long-running processes, usually no ffmpeg, PHP and database versions are whatever the host offers. Everything must work there.
- Therefore: the dev containers must mirror the hosting versions of PHP and the database (use the versions I report; composer platform php is set to the hosting PHP version). Do not use PHP syntax or MySQL features newer than the hosting supports.

## Docker (dev only)
- Services: app (php-fpm), web (Caddy), db, phpmyadmin (dev profile), node (dev/build profile), playwright (test profile), worker and scheduler (optional, to mimic cron).
- docker-compose.yml + docker-compose.override.yml. Pin image versions (never :latest). Run as a non-root user in containers. No secrets in images or Git.

## Production constraints (shared hosting)
- Scheduler: one cron `* * * * * php artisan schedule:run`. Queue: database driver processed by cron `php artisan queue:work --stop-when-empty --max-time=55` every minute. Never assume a daemon.
- ffmpeg is NOT guaranteed. Video normalization (NormalizeVideo job) runs only when ffmpeg is available (config booth.video_normalize = auto|off) and must degrade gracefully (keep the original file, status ready).
- Document root is public/. Only public/ is web-reachable. .env is never web-reachable. storage/ and bootstrap/cache must be writable; nothing sensitive in public/.
- Release = zip built locally: composer install --no-dev -o and the Vite build (public/build), uploaded via File Manager/SFTP. No Composer or Node on the server.
- Upload limits come from the host (.user.ini when allowed). Keep videos small (about 15 s, about 2 Mbps).

## Stack (do not change without asking)
- Laravel 13.x, composer constraint ^13.0. Never upgrade to Laravel 14. PHP 8.3+ (dev image 8.5 or the hosting version).
- Database: MySQL/MariaDB via Eloquent + migrations. Schema changes ONLY via migrations. Migrations must be backward-compatible (add first, remove later). Collation utf8mb4.
- Views: Blade (+ anonymous components). JavaScript: vanilla ES modules, no framework. CSS: plain CSS with design tokens. No Tailwind, Livewire, Inertia or starter kits.
- Assets: Vite in the node container; production serves public/build only.
- Auth: Laravel session auth for the admin web UI; Laravel Sanctum tokens (with abilities and expiry) for admin API calls.
- Files: private disk (storage/app/private), served only through controllers with Content-Disposition. Never depend on storage:link (symlinks may be disabled on the host).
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
3. Never trust client input: FormRequest validation, real MIME check with finfo, size limits, random filenames, re-encode images with GD, treat videos as untrusted (external processes only with argument arrays and timeouts).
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
```

## 4. Prompt Per Fase

### Fase 0: Docker (Dev), Laravel 13, Token Desain, Vite

```
Read AGENTS.md (create it first with the content I paste below if it does not exist). Then set up the project in this folder. Docker is for LOCAL DEVELOPMENT ONLY (do not install PHP, Composer or Node on the host); production is shared hosting without Docker, so do not create production compose files.
1) Create docker/Dockerfile (dev image on the official PHP FPM image, PHP 8.5 unless I tell you my hosting version, non-root user, PHP extensions: pdo_mysql, gd, intl, zip, bcmath, opcache, pcntl; php.ini with upload_max_filesize=64M, post_max_size=64M, max_execution_time=120), docker/Caddyfile (serves public/, php_fastcgi to app, plain HTTP on :8000), docker-compose.yml (app, web, db, with healthchecks and named volumes; db image and version configurable through .env so I can match my hosting's MySQL/MariaDB), docker-compose.override.yml (bind-mount the code, phpmyadmin on 127.0.0.1:8080, node service with Vite on 5173, db published on 127.0.0.1 only; optional worker and scheduler services behind a `cron` profile to mimic hosting cron), .dockerignore, and a Makefile with shortcuts (up, down, logs, shell, test, fresh, build).
2) Create the Laravel 13 app inside the app container (composer create-project laravel/laravel:^13.0, no starter kit). Configure .env.example for the compose network (DB_HOST=db, DB_DATABASE=photobooth, passwords from env), APP_TIMEZONE=Asia/Jakarta, APP_LOCALE=id, SESSION_DRIVER=file, CACHE_STORE=file, QUEUE_CONNECTION=database (create the jobs tables). Remove the default welcome page.
3) Design tokens: resources/css/tokens.css, base.css (reset, Poppins @font-face from /fonts, screen background gradient + glow helpers) and components.css (.btn variants, .card, .card-selected, .pill, .step-dots) exactly per the design system in AGENTS.md. Vite entries: resources/css/app.css, resources/js/booth/main.js, resources/js/admin.js. Create layouts/booth.blade.php and a route / showing 'Photobooth siap'.
4) Verify: `docker compose up -d --build` works; phpMyAdmin at :8080 can log in; `docker compose exec app php artisan test` passes; healthchecks are green. Write README.md with the commands. Make the first git commit (.env ignored).
<paste AGENTS.md content here>
```

**Selesai jika:** `docker compose up -d --build` menjalankan semua container sehat, `http://localhost:8000` menampilkan "Photobooth siap" bertema gelap dengan Poppins, phpMyAdmin bisa login, dan tes lulus.

### Fase 1: Migrasi, Model, Seeder

```
Implement the data layer with migrations, models and seeders (MySQL). Tables:
- frames: id, name, slug unique, overlay_path, thumb_path nullable, layout_json (json), photo_mode enum('4','8','both') default 'both', sort_order int, is_active bool, timestamps
- booth_sessions: id, code char(12) unique, photo_path, video_path nullable, photo_mode tinyint, frame_id nullable FK (nullOnDelete), device_id string(50) nullable, expires_at datetime indexed, photo_downloads / video_downloads / print_count unsigned int default 0, timestamps (index on created_at)
- vouchers: id, code unique, used_at nullable, timestamps
- settings: key string primary, value text
- users: keep Laravel's default table and add is_admin boolean default false.
Models Frame, BoothSession, Voucher, Setting with $fillable, casts (layout_json as array, dates), relations, scope BoothSession::expired(), and Setting::get($key, $default) / Setting::put($key, $value) backed by the cache. A trait HasPublicCode generates unique lowercase alphanumeric 12-char codes. Seeders: SettingSeeder (countdown_seconds=3, retention_days=7, business_name='Nama Usaha', video_enabled=1, video_max_seconds=20, video_audio=0, require_voucher=0, operator_pin_hash=null, public_base_url='', print_copies_default=1, print_two_up=0, review_before_print=0), FrameSeeder (the 6 frames with overlay public/frames/frame-N-slug.png and layout_json per AGENTS.md: canvas 1200x1800, 8 slots, paper 4x6), AdminSeeder (reads ADMIN_EMAIL and ADMIN_PASSWORD from .env). Add the artisan command frames:placeholders that generates simple placeholder overlay PNGs with GD (transparent holes at the slot positions) for any missing file, so I can develop before exporting the Figma frames. Add factories. Tests: seeders run, Setting get/put works, codes are unique. Explain how to check the tables in phpMyAdmin.
```

### Fase 2: API v1 Dasar dan Sanctum

```
Create the API foundation in routes/api.php under the prefix v1 (run `php artisan install:api` if Sanctum is not installed). Build one envelope helper (ApiResponse::ok($data), ApiResponse::error($code, $message, $status, $fields)) and register exception rendering so every /api/* error (422 validation, 404, 401, 403, 429, 500) returns {ok:false,error:{code,message,fields?}}. Endpoints: GET /api/v1/settings (public: countdown_seconds, business_name, video_enabled, video_max_seconds, require_voucher and nothing else); GET /api/v1/frames (active frames ordered by sort_order through FrameResource: id, name, slug, overlay_url, thumb_url, layout, photo_mode); GET /api/v1/health; POST /api/v1/auth/login (email + password for is_admin users, returns a Sanctum token named after the device) and POST /api/v1/auth/logout. Named rate limiters in AppServiceProvider: api-public 120/min per IP, auth 5/min per IP+email. Write docs/API.md with curl examples. Feature tests for every endpoint and for the error envelope.
```

### Fase 3: Kerangka UI Booth dan Tes Visual terhadap Figma

```
Build the booth UI shell and the visual-regression harness.
UI: GET / renders resources/views/booth/index.blade.php (layout booth). Create anonymous Blade components <x-btn variant=primary|secondary|ghost>, <x-card :selected>, <x-step-dots :current :total>. Write the screen router in resources/js/booth/app.js (no framework), state in state.js ({mode, frame, photos, video, filter}), and scale the fixed 1280x720 stage to the viewport keeping the aspect ratio. Implement screens 1-3 so they match the Figma baselines design/figma/1-welcome.png, 2-jumlah.png and 3-frame.png (open and study these images): welcome (logo, business name from GET /api/v1/settings, tagline, MULAI, tilted mini strips), pilih jumlah (two cards with sheet previews, badges, buttons, step dots 1 of 4, Ghost back button), pilih frame (fetch GET /api/v1/frames, cards with overlay preview, selected state, step dots 2 of 4, Lanjut). Lanjut goes to a placeholder camera screen.
Design QA: set up Playwright in tests/Visual (compose service `playwright`, profile `test`) with one test per screen that loads the page at 1280x720 with deterministic data (seeded frames, fixed business name, animations disabled, fonts loaded) and compares to design/figma/*.png using toHaveScreenshot with maxDiffPixelRatio 0.005. If a screen differs, fix the CSS or markup, never the baseline. Save diff images under tests/Visual/results and report the remaining differences.
Add a feature test that GET / returns 200. Explain how to run: docker compose --profile test run --rm playwright.
```

**Selesai jika:** tiga layar identik dengan Figma (tes visual lulus pada ambang 0,5%) dan bisa berpindah layar.

### Fase 4: Kamera, Ketuk untuk Foto, Hitung Mundur

```
Implement the camera and capture flow (screens 4a and 4b) in resources/js/booth/camera.js and session.js.
Camera: getUserMedia with ideal 1920x1080; the preview is mirrored by CSS only (captured pixels are NOT mirrored). Remember the chosen deviceId in localStorage with a small camera selector in a hidden operator menu. Friendly Indonesian errors for permission denied / no camera / camera busy, with a 'Coba lagi' button. Always stop tracks when leaving the screen.
Flow (state machine: idle, ready, countdown, capturing, review): the camera opens in 'ready' showing the preview, the 'Foto 2 dari N' pill, N thumbnail slots, the shutter button and 'Ketuk layar untuk foto'. On tap, run the 3-2-1 countdown (countdown_seconds from settings) with the big number inside an SVG progress ring, then flash + capture a frame to a canvas and store it; repeat until N photos exist (N = 4 or 8 from state.mode). Optional shutter sound (public/sounds/shutter.mp3, ignore if missing).
Review screen: grid of thumbnails, tap one to retake only that photo, 'Ulang semua', and 'Lanjut'. Do not record video yet. Expose photos as canvases in state.photos. Explain how to test each state and the error cases.
```

### Fase 5: Perekaman Video Sesi

```
Add session video recording with MediaRecorder in resources/js/booth/recorder.js.
- Start when the first countdown begins, stop after the last photo.
- Choose the mimeType by MediaRecorder.isTypeSupported in this order: 'video/mp4;codecs=avc1', 'video/mp4', 'video/webm;codecs=vp9', 'video/webm;codecs=vp8', 'video/webm'. Expose the chosen type and file extension, and console.warn clearly when only WebM is available (iPhone playback risk).
- videoBitsPerSecond about 2.5 Mbps, record at up to 720p, no audio unless the video_audio setting is 1.
- Respect video_max_seconds: cap by stopping early if the session runs longer, and tell me about the limitation (do not hack container headers).
- If video_enabled=0 or MediaRecorder is unsupported, skip video silently and continue normally.
- Produce a Blob in state.video. Add a hidden operator debug panel showing mime type, size and a preview <video>.
Explain how to test on Chrome and Safari/iPad and what to check for MP4 playback on iPhone.
```

### Fase 6: Komposisi Frame (4 Kembar dan 8 Unik)

```
Implement composition in resources/js/booth/compose.js exporting composeFinal(photoCanvases, frame, {mode, filter, businessName}) that returns a 1200x1800 canvas.
Rules from AGENTS.md: slots at x = col*600 + 30, y = 30 + row*410, size 540x380, radius 12. Draw each photo with a cover-fit crop clipped to the rounded slot, then draw the overlay PNG on top. Mode 4: photo i goes in row i of BOTH columns (the right column is an exact duplicate of the left). Mode 8: photo index = row*2 + col. Preload the overlay (same origin) and await decode. Keep full resolution for the output and show the preview scaled with CSS.
Add the result preview on the left of screen 5 with a soft shadow. Add a hidden operator debug helper that composes with 4 or 8 colored dummy photos so frames can be tested without a camera. Check that all 6 overlays line up with the slot holes and report any mismatch. Explain how to test.
```

### Fase 7: Filter

```
Add filters in resources/js/booth/filters.js: Normal, Hitam Putih, Sepia, Cerah, Hangat, Dingin. Use ctx.filter when supported with a pixel-loop fallback for older Safari. Filters apply to PHOTOS only (before drawing the overlay), never to the frame. Add the filter chips (as in the camera design) to the review screen with live CSS-filter previews on the thumbnails; the choice is stored in state.filter and used by composeFinal. Do the heavy processing only for the final compose. Explain how to add another filter.
```

### Fase 8: Unggah Sesi dan Normalisasi Video (opsional)

```
Implement POST /api/v1/booth-sessions (multipart) with fields: photo (JPEG blob), video (optional), photo_mode (4|8), frame_id, device_id, voucher_code (required only when the require_voucher setting is 1).
Backend: StoreBoothSessionRequest (photo: image mimes jpeg,png, max 8 MB; video: mimetypes video/mp4,video/webm,video/quicktime, max 40 MB; frame_id exists; photo_mode in 4,8) plus a real MIME check with finfo. Service App\Services\BoothSessionStorage re-encodes the photo through GD (strips metadata), stores photo and video on the private local disk under sessions/YYYY/MM with random file names, creates the BoothSession with a unique 12-char code and expires_at = now + retention_days, and returns BoothSessionResource {code, download_url, expires_at, video_status}. If a voucher is required, mark it used atomically (UPDATE ... WHERE used_at IS NULL inside a DB transaction, check affected rows). Named rate limiter 'uploads': 60 per hour per IP. PHP upload limits come from docker/php.ini in dev and from the host in production (document them in docs/DEPLOY.md).
Video normalization is OPTIONAL because shared hosting usually has no ffmpeg: add booth_sessions.video_status (none|pending|ready|failed) and config booth.video_normalize (auto|on|off; auto = only if ffmpeg is found). When enabled, the queued job NormalizeVideo uses Symfony Process with an ARGUMENT ARRAY (never a shell string), a 120 s timeout, to convert the upload to MP4 H.264 (yuv420p, max 720p height, -movflags +faststart, crf about 28, cut to video_max_seconds), verifies it with ffprobe, replaces the stored file and sets video_status=ready; on failure retry twice then set failed and keep the original. When ffmpeg is NOT available the upload is stored as-is and video_status=ready immediately. The download page must never show 'sedang diproses' forever.
Client (resources/js/booth/upload.js): after review, compose the final canvas, toBlob('image/jpeg', 0.9), upload with progress ('Menyimpan foto...'). On failure keep the blobs in memory, show 'Gagal menyimpan' + 'Coba lagi', and never lose the photo. Feature tests: valid upload, non-image rejected, oversize rejected, voucher double use rejected, rate limit, job success, failure and ffmpeg-missing paths (fake process). Explain how to test failure by stopping the web container.
```

### Fase 9: Hasil, QR, dan Halaman Unduh Otomatis

```
Build screen 5 and the public download page.
Screen 5 (design in AGENTS.md): left = composed result; right = heading 'Foto kamu siap!', helper text, a QR card (white card, dark QR), chips (Foto JPG, Video N dtk, Aktif N hari), a small video thumbnail with a play icon, the CETAK button area (printing comes next phase), copies stepper, 'FOTO ULANG', 'SELESAI'. Generate the QR client-side with a small vendored library in resources/js/vendor, pointing to {public_base_url setting or location.origin}/d/{code}.
Backend: DownloadController with routes GET /d/{code} (Blade page, mobile layout 390px, same theme: photo, success row 'Unduhan foto dimulai otomatis', primary 'Unduh Foto', a video card with 'Unduh Video', 'Berlaku sampai {date}'), GET /d/{code}/photo and GET /d/{code}/video that stream from the private disk with Content-Disposition: attachment and increment photo_downloads / video_downloads. The page auto-starts the photo download on load by navigating to /d/{code}/photo (never two automatic downloads at once). Friendly pages for invalid or expired codes. Rate limiter 'download-codes': 30 invalid-code attempts per hour per IP. Add the Web Share button when navigator.share exists and the hint 'Tahan foto untuk menyimpan ke galeri' for iPhone. Feature tests: valid code downloads, expired 410 page, invalid 404 page with rate limit. Explain in README how the QR works on localhost (same WiFi + LAN IP) versus on the hosting domain.
```

### Fase 10: Cetak

```
Implement printing on screen 5.
- A print-only container with the composed image; CSS @page { size: 4in 6in; margin: 0 }, the image fills the page exactly, print-color-adjust: exact.
- Mode 4 already holds twin strips on one 4x6 sheet, so one print is cut in half. Support the print_two_up setting for single-strip frames (print the strip twice side by side).
- The CETAK button prints N copies (stepper 1-4, default from print_copies_default) after the image has fully loaded, and calls POST /api/v1/booth-sessions/{code}/print to increment print_count. Optional confirmation preview controlled by review_before_print.
- Write docs/PRINTING.md: Windows steps to run Chrome as `chrome.exe --kiosk --kiosk-printing http://localhost:8000`, set the default printer and 4x6 paper, borderless settings, margin calibration, and troubleshooting (white edges, wrong orientation, color shift).
Test checklist: size, no margins, orientation, copies. Add a feature test for the print counter endpoint.
```

> **Titik MVP tercapai.** Lakukan uji lapangan kecil sebelum lanjut.

### Fase 11: Login Admin dan Layout Admin

```
Implement the admin web login with Laravel session auth (no starter kit): GET/POST /admin/login, POST /admin/logout, middleware `admin` (authenticated AND is_admin) protecting everything under /admin. Login throttling: RateLimiter 5 attempts per minute per email+IP. Regenerate the session on login; cookies HttpOnly, SameSite=Lax (Secure when APP_URL is https). Create the admin Blade layout in the same dark theme: sidebar (Dashboard, Frame, Galeri, Voucher, Pengaturan, Keluar). Dashboard cards: sessions today / total, disk used by storage/app/private/sessions, total prints, total downloads, vouchers used today. Forms use @csrf. Feature tests: guests are redirected, non-admins get 403, lockout works. Explain how to create the first admin (AdminSeeder) and test lockout.
```

### Fase 11A: Penyesuaian ke Shared Hosting (jalankan sekarang jika sudah melewati Fase 11)

Produksi ternyata shared hosting tanpa Docker, jadi aplikasi harus diselaraskan dengan batasan hosting sebelum fitur ditambah. Isi dulu data hosting Anda di bagian `<...>`.

```
Adapt the project to its REAL production target: shared hosting without Docker. Hosting facts (I filled these in): PHP version <X>, database <MySQL or MariaDB + version>, available PHP extensions <list>, SSH <yes/no>, cron <yes/no>, upload_max_filesize / post_max_size <values>, ffmpeg <yes/no>.
1) Replace AGENTS.md with the latest version I paste below (it now says: Docker for dev only, shared hosting for production, no iOS work unless asked).
2) Align dev with hosting: set the PHP and database versions in the Docker .env to match my hosting, run `composer config platform.php <hosting PHP>` and `composer update` so dependencies resolve for that version, then make sure all tests pass. Run every migration against the hosting-equivalent database image and fix incompatibilities (JSON/enum columns, index lengths, collation utf8mb4). Report anything that uses a feature newer than my hosting supports.
3) Queue and scheduler without daemons: verify that jobs work with `php artisan queue:work --stop-when-empty --max-time=55` and the scheduler with `php artisan schedule:run`. Add `php artisan booth:cron-check` that prints the pending job count and the last scheduler heartbeat (stored in the database) so I can confirm cron works on the host. Write docs/SCHEDULING.md with the two cPanel cron lines (tell me to check the real PHP path). Keep the optional worker/scheduler containers under a `cron` compose profile for local testing.
4) Make NormalizeVideo conditional per Fase 8 (config booth.video_normalize auto|on|off; with ffmpeg missing keep the original and mark ready). Add or fix tests.
5) Remove production-only Docker artifacts if they exist (docker-compose.prod.yml, HTTPS Caddy config, production hardening) or move them to docs/optional-vps/ with a note that they are not used. Make sure nothing in the app needs root, shell tools or symlinks (no storage:link, no exec() without a guard and a fallback).
6) Verify file serving works without symlinks, public/.htaccess is correct, and no sensitive file sits under public/.
Report the changes, the risks you found, and what I still need to check on the hosting. Run all tests.
<paste the latest AGENTS.md here>
```

### Fase 12: Admin untuk Frame, Galeri, dan Pengaturan

```
Build three admin sections (resource controllers + FormRequests, dark theme, flash messages, all behind the admin middleware):
1) /admin/frames: list with thumbnails, toggle active, drag/reorder (sort_order), delete, and upload of a new overlay PNG. Validation: must be PNG, exactly 1200x1800, and the center pixel of every one of the 8 standard slots must be fully transparent (check with GD); reject otherwise with a clear message. Add a slot checker in admin.js that draws the uploaded overlay over 8 numbered rectangles at the standard slot positions so I can verify alignment before activating.
2) /admin/gallery: paginated grid of booth sessions (thumbnail via a controller route, created time, mode, downloads, prints, expiry), view photo/video, download the original, delete one or many (files first, then rows), filter by date.
3) /admin/settings: countdown_seconds, retention_days, business_name, video_enabled, video_max_seconds, video_audio, public_base_url, print_copies_default, print_two_up, review_before_print, require_voucher, operator PIN (stored hashed), logo upload shown on the booth. Validate everything in FormRequests and clear the settings cache on save.
Feature tests for upload validation and deletion.
```

### Fase 13: Mode Operator dan Voucher

```
Implement booth access control (setting require_voucher). Operator mode: a hidden long-press area on the welcome screen opens a PIN pad; POST /api/v1/operator/verify checks the hashed PIN (rate limited) and returns a short-lived signed session token that lets the operator start a session without a voucher and opens the operator menu (restart session, switch camera, pending uploads count, link to /admin). Voucher mode: when require_voucher=1 the welcome screen shows a large on-screen keypad; POST /api/v1/vouchers/redeem validates the code and reserves it atomically (UPDATE ... WHERE used_at IS NULL inside a transaction, check affected rows), returning a short-lived signed token that the upload endpoint requires. /admin/vouchers: generate N codes (8 chars, alphabet without 0/O/1/I), list their status, print a sheet, delete unused ones. Add the vouchers-used-per-day summary to the dashboard. With require_voucher=0 the flow stays exactly as before. Feature tests for double redeem and invalid PIN.
```

### Fase 14: Pembersihan dan Backup lewat Cron

```
Create artisan commands and schedule them in routes/console.php (production runs them through the single cron `schedule:run`; no daemons).
1) booth:cleanup - delete BoothSession rows where expires_at < now (delete the files first, then the rows; log failures; never delete a row if its file deletion failed unexpectedly), remove empty folders. Schedule daily at 03:00 with withoutOverlapping().
2) booth:backup - must work on shared hosting where mysqldump or exec() may be disabled: export the database with a pure-PHP, chunked, cursor-based SQL dump (all tables, schema + data), add settings, session metadata and public/frames in a ZipArchive, then ENCRYPT the archive with libsodium (sodium_crypto_box_seal using a public key from env; the private key stays offline on my machine) and write YYYY-MM-DD.zip.enc to storage/app/private/backups, keeping the last 14. Schedule daily at 03:30. Backups must never sit in a web-reachable folder.
3) docs/BACKUP.md: how to download backups regularly through SFTP or the cPanel File Manager (and enable the host's own cPanel backups as a second layer), how to decrypt and restore step by step on a local machine, and scripts/restore-test.sh (runs in Docker: decrypt the latest backup, restore into a temporary database and run sanity queries). Remind me to run the restore test monthly.
4) An admin button 'Jalankan pembersihan sekarang' that runs the cleanup safely.
Write tests for cleanup (expired removed, active kept, failed deletion keeps the row), backup (encrypt/decrypt round trip, retention). Explain how to verify cron on the host with booth:cron-check.
```

### Fase 15: Pengerasan Keamanan (Shared Hosting)

```
Do a security hardening pass for a SHARED HOSTING deployment (no container isolation). First produce a short audit report, then fix. Application: every model has $fillable (no $guarded = []); all validation lives in FormRequests; Blade output escaped, no {!! !!} on user data; CSRF on every web POST and AJAX call; Sanctum tokens with abilities and expiry; named rate limiters on login, upload, voucher, operator PIN and download codes; upload endpoint (MIME, size, GD re-encode, random names, no path traversal); external processes only through argument arrays with timeouts and guarded by availability checks; files served only through controllers on the private disk; a SecurityHeaders middleware plus public/.htaccess headers (X-Content-Type-Options, X-Frame-Options DENY except where needed, Referrer-Policy, HSTS when HTTPS, a CSP allowing self, blob:, data:, and a Permissions-Policy that allows camera and microphone for this origin only); production config APP_DEBUG=false, secure cookies; admin password policy; optional admin 2FA if it can be done without new packages.
Hosting layer: verify public/.htaccess disables directory listing and blocks dotfiles and sensitive extensions (.env, .git, .sql, .zip, .log), that only public/ is web-reachable (document the fallback layout with the app outside public_html), that storage/, vendor/ and bootstrap/ cannot be requested over HTTP (write a script scripts/check-exposure.sh that curls a list of sensitive paths against a URL and expects 403/404), recommended file permissions (644/755, storage 775), and a 'who can access cPanel/SFTP' checklist (2-step verification, strong passwords, SFTP not FTP).
Supply chain: run `composer audit` and `npm audit` and report; add a documented monthly update routine in docs/MAINTENANCE.md.
Do not change features. List every changed file and add tests for the new middleware.
```

### Fase 16: Mode Kiosk dan Antrean Offline

```
Polish for a touch kiosk and add resilience (resources/js/booth).
1) Kiosk: idle timeout (60 s) resets to the welcome screen and wipes photos/video from memory; disable text selection, context menu, pinch-zoom and pull-to-refresh on the booth; fullscreen on the first tap; attract mode on the welcome screen; auto-reset after SELESAI.
2) Offline upload queue: if POST /api/v1/booth-sessions fails, store the final photo (and video) in IndexedDB with metadata, retry with exponential backoff, show a pending counter in the operator menu, and show 'Foto akan tersedia setelah tersambung' instead of the QR while offline. Printing must still work offline.
3) A service worker (served from public/sw.js) that caches the static booth shell (built Vite assets, fonts, frame overlays) so the booth still loads if the server is briefly unreachable. Version the cache and give the operator a way to clear it.
4) A global error boundary showing 'Terjadi masalah, hubungi operator' and logging details.
Do not break existing flows. Explain how to test offline mode with DevTools.
```

### Fase 17: Pengujian Otomatis (Fitur, Visual, E2E)

```
Strengthen the automated tests and add CI (all run in Docker on my laptop or in CI, never on the hosting).
1) Feature tests (`docker compose exec app composer test`, which runs Pint --test then the suite): settings and frames API; the error envelope; auth login/logout and token abilities; upload validation (non-image, oversize, wrong MIME, missing frame); voucher atomic use and double redeem; operator PIN rate limit; download page (valid, expired, invalid, rate limit); print counter; admin access control; frame upload validation (size, alpha slots); cleanup and backup commands (including the encrypt/decrypt round trip); NormalizeVideo with and without ffmpeg; security headers. Use factories and Storage::fake.
2) Visual tests (Playwright container): all 7 Figma screens against design/figma/*.png at maxDiffPixelRatio 0.005, plus an admin layout smoke test.
3) E2E tests (Playwright, Chromium with --use-fake-device-for-media-stream and --use-fake-ui-for-media-stream): choose 4 photos -> choose a frame -> tap -> countdown -> 4 captures -> upload -> QR visible -> open /d/{code} -> photo download starts; repeat for 8 photos; offline queue (block the network, then restore).
4) .github/workflows/ci.yml: build the dev image, run composer audit, Pint, the test suite and Playwright; fail on failures or high-severity audit findings.
5) Write docs/TESTING.md as the manual test plan: camera denied or unplugged mid-session; 4 and 8 photo flows with all 6 frames; retake; video on/off and playback on iPhone and Android; upload failure and offline queue; QR on iPhone and Android; expired and invalid codes; voucher double use; idle reset; print size and copies; power loss during a session; cron not running on the host.
Report what could not be tested automatically.
```

### Fase 18: Deploy ke Shared Hosting

```
Prepare deployment to cPanel shared hosting (no Docker on the server). Use my hosting facts from Fase 11A. Write docs/DEPLOY.md and the scripts:
1) scripts/build-release.sh (and a .ps1 version for Windows) that builds everything through Docker: `docker compose run --rm app composer install --no-dev --optimize-autoloader` (using the platform PHP version), `docker compose run --rm node npm ci && npm run build`, then creates release.zip excluding .git, node_modules, tests, design/, docker/, .env, storage/app/private contents, backups and any dev-only files.
2) Two supported server layouts with exact edits: (a) document root pointed at the public/ folder; (b) the app in ~/photobooth and the contents of public/ in public_html with the paths in index.php adjusted. Provide the .htaccess for each and make sure `.env` is unreachable.
3) Production .env template (APP_ENV=production, APP_DEBUG=false, APP_URL=https://..., DB_* from cPanel, SESSION_SECURE_COOKIE=true, QUEUE_CONNECTION=database, booth.video_normalize=auto) and how to generate APP_KEY locally and set it.
4) Database: with SSH run `php artisan migrate --force` then the settings seeder; without SSH, import a dump generated locally through phpMyAdmin, or use a one-time migration route protected by a secret token from .env that deletes itself afterwards.
5) Required PHP extensions (ctype, curl, dom, fileinfo, filter, gd, hash, mbstring, openssl, pcre, pdo_mysql, session, tokenizer, xml, sodium), `.user.ini` to raise upload_max_filesize, post_max_size (64M or the host maximum) and max_execution_time, writable storage/ and bootstrap/cache/, the two cron lines from docs/SCHEDULING.md, `php artisan config:cache route:cache view:cache` run on the server only, AutoSSL, and optional Cloudflare notes (trusted proxies).
6) An update routine: how to ship a new release.zip safely (maintenance mode with `php artisan down`, upload, migrate, caches, `up`), how to roll back (keep the previous zip and a pre-migration database backup), and a go-live checklist (HTTPS works, camera works over HTTPS on the booth device, cron heartbeat visible via booth:cron-check, scripts/check-exposure.sh passes, backups downloaded and restored once, rate limits verified).
Do not break local development.
```

### Fase 19: QA Akhir dan Dokumentasi

```
Final QA and documentation. 1) Review the whole codebase for bugs, duplicated logic, dead code, N+1 queries, leaked secrets and inconsistent Indonesian wording; fix what is safe and list what you did not change and why. 2) Run composer test, the Playwright suites and docs/TESTING.md and report results; confirm the visual tests still match Figma. 3) Finish README.md (features, requirements, quick start with Docker for development, admin guide, printing guide, backup and restore guide, deploy summary for shared hosting, troubleshooting: camera not detected, printer margins, QR not opening on phones, 500 error after deploy, cron not running, disk full, upload too large) and docs/OPERATOR_GUIDE.md in simple Indonesian for non-technical staff (daily start, what to do if something breaks, reprint, check storage). 4) Tag v1.0.0 and summarize the changelog.
```

### Aplikasi iOS/iPad (Ditunda)

Tidak ada fase di jalur ini. Aplikasi iOS atau iPad baru dikerjakan setelah Anda memintanya; saat itu prompt-nya disusun khusus. Yang tetap dijaga sekarang hanya API `/api/v1` yang rapi (envelope konsisten, perubahan hanya menambah), sehingga pintu itu tetap terbuka tanpa pekerjaan tambahan.

## 5. Uji Wajib per Titik

| Setelah fase | Tes minimal |
| --- | --- |
| 0 | `docker compose up -d --build` sehat, halaman "Photobooth siap" tampil, phpMyAdmin bisa login, tes lulus |
| 1 | Tabel terbentuk (cek di phpMyAdmin), 6 frame ter-seed, admin bisa dibuat |
| 2 | `curl` ke `/api/v1/settings` dan `/api/v1/frames` mengembalikan envelope yang benar |
| 3 | Tiga layar lulus tes visual terhadap Figma (selisih piksel kurang dari 0,5%) |
| 4 | 4 dan 8 foto terambil berurutan, ulang satu foto bekerja |
| 5 | Video terekam dan bisa diputar; catat formatnya (MP4 atau WebM) |
| 6 | Keenam frame pas dengan lubang slot; mode 4 menduplikasi kolom kiri ke kanan |
| 8 | File masuk `storage/app/private`, baris tercatat di DB, gagal unggah tidak menghilangkan foto; tanpa ffmpeg video tetap tersimpan dan tidak macet di status "diproses" |
| 9 | QR terbaca iPhone dan Android, foto terunduh otomatis, video lewat tombol; layar hasil dan halaman unduh lulus tes visual |
| 10 | Cetak 4x6 tanpa margin putih, jumlah salinan benar |
| 11A | Tes lulus pada PHP dan database yang sama dengan hosting; `booth:cron-check` menampilkan antrean dan heartbeat scheduler |
| 14 | Backup terenkripsi terbentuk, bisa didekripsi dan dipulihkan lewat `restore-test.sh` |
| 15 | `check-exposure.sh` lulus (`.env`, `storage`, `vendor` tidak bisa diakses lewat web); `composer audit` dan `npm audit` bersih dari temuan tinggi |
| 16 | Cabut internet saat sesi: foto tetap bisa dicetak, antrean terunggah saat online |
| 17 | Semua tes (fitur, visual, E2E) hijau di CI |
| 18 | Situs berjalan di HTTPS hosting, kamera berfungsi di perangkat booth, cron berjalan, unggah foto + video lolos batas PHP hosting |

## 6. Prompt Pendukung

### Template laporan bug

```
Bug: <expected vs actual>.
Steps to reproduce: <1, 2, 3>.
Environment: <local Docker or shared hosting (PHP/DB versions), browser/device>.
Error output pasted exactly (browser console, `docker compose logs --tail=100 app web` when local, and the last lines of storage/logs/laravel.log):
<paste>
Find the root cause first and explain it in 2-3 sentences. Then fix it with the smallest change possible. Do not refactor unrelated code. Add or adjust a test that would have caught it, and tell me how to verify.
```

### Tinjauan akhir tiap fase

```
Review this phase's changes as a strict senior Laravel engineer. Check: security (mass assignment, validation in FormRequests, authorization, rate limits, file handling), N+1 queries, migrations that are unsafe to run on production data, memory leaks in the browser (MediaStream tracks, MediaRecorder chunks, large canvases not released), mismatch with the design rules in AGENTS.md, and rule violations. List issues by severity, then fix the high and medium ones and run `composer test`.
```

### Mencocokkan hasil dengan desain Figma

```
Run the visual tests (docker compose --profile test run --rm playwright) and open the diff images. For every screen that differs from design/figma/*.png, list the deviation (colors, Poppins sizes and weights, pill buttons, card radius 28, step dots, glow, spacing, alignment), then fix the CSS or markup without changing behavior and re-run until the diff ratio is below 0.5%. Never edit the baseline PNGs to make a test pass. If you have Figma MCP access, read the node from the Figma file (ids in AGENTS.md) and compare numeric values too.
```

### Error 500 setelah deploy ke shared hosting

```
The app returns HTTP 500 (or a blank page) on the shared hosting after deploy. Based on docs/DEPLOY.md, give me a numbered checklist ordered by likelihood (wrong PHP version selected in cPanel, missing PHP extension, vendor/ not uploaded or built for a different PHP version, APP_KEY missing, .env not found or wrong DB credentials, storage/ and bootstrap/cache not writable, wrong document root or missing .htaccess, stale config/route cache, upload limits, cron not running), with the exact cPanel step or command to verify each and what storage/logs/laravel.log or the cPanel error log should show. Do not change code unless a bug is found.
```

### Saat agent melenceng

```
Stop. You changed things outside this task's scope. Use git to restore the unrelated files, then redo only: <task>. Follow AGENTS.md rule 9.
```

### Menambah fitur baru

```
I want to add: <feature>. Read AGENTS.md and the relevant files first. Give me a short plan (files touched, migrations, endpoints, risks, tests, how to verify) and wait for my approval before writing code.
```

## 7. Tips Agar Hasil Maksimal

- **Commit tiap fase** dengan pesan jelas (`phase 6: frame composition`) supaya mudah kembali bila agent merusak sesuatu.
- **Jalankan tes di akhir setiap fase,** termasuk tes visual Figma pada fase UI.
- **Samakan versi PHP dan database di Docker dengan hosting** (Fase 11A). Itu pencegah error "jalan di laptop, gagal di hosting" yang paling efektif.
- **Jangan ubah skema di phpMyAdmin.** Semua perubahan lewat migrasi; phpMyAdmin dipakai untuk melihat data dan mengimpor dump.
- **Uji deploy lebih awal:** unggah rilis kecil ke hosting setelah Fase 11A dan pastikan PHP, HTTPS, document root, dan cron benar sebelum menumpuk fitur.
- **Uji di perangkat booth sungguhan** (kamera, printer, layar, browser) sejak Fase 4, terutama format video di Fase 5.
- **Fase paling rawan:** 5 (video), 6 (komposisi), 8 (unggah), 9 (unduh otomatis), 11A (versi hosting), 15 (keamanan), 18 (deploy). Pakai model terkuat dan mode plan di sana.
- **Kalau konteks agent penuh,** mulai sesi baru: "Read AGENTS.md and the current code, then continue with Phase X."
- **Jangan mengejar sempurna di MVP.** Selesaikan Fase 0-10, pakai di lapangan, lalu prioritaskan sisanya.

---

*Dokumen ini bisa dikembangkan lagi, misalnya panduan pindah ke VPS bila trafik membesar, atau prompt aplikasi iOS ketika Anda memintanya.*
