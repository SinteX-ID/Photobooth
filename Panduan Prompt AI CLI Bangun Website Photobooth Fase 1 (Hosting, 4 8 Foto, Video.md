# Panduan Prompt AI CLI: Photobooth dengan Docker, PHP 8.5, Laravel 13, dan MySQL

*Prompt bertahap dari nol sampai produksi di VPS, dengan tampilan yang diukur terhadap desain Figma dan backend yang siap dipakai aplikasi iPad nanti. Dicek per 10 Des 2026.*

## 1. Rekomendasi Arsitektur

Docker Compose + Laravel 13 di PHP 8.5 + Blade + MySQL 9.7 LTS adalah fondasi yang tepat untuk photobooth yang harus stabil, ringan, aman, dan nanti dipakai aplikasi iPad. Satu konsekuensi besar: **Docker tidak bisa dijalankan di shared hosting.** Produksi butuh VPS kecil (2 vCPU, 2-4 GB RAM) atau mini-PC di lokasi booth. Imbalannya: lingkungan identik dari laptop sampai produksi, ffmpeg untuk memperbaiki video, queue worker, dan kontrol penuh atas keamanan. Biaya naik sedikit dan Anda yang merawat server (update OS, firewall, backup); Fase 18 menyiapkan skrip dan checklist untuk itu.

| Komponen | Pilihan | Alasan |
| --- | --- | --- |
| Orkestrasi | Docker Compose; satu image aplikasi dipakai untuk `app`, `worker`, dan `scheduler` | Lingkungan sama di dev dan produksi; update dengan satu perintah; rollback dengan tag image sebelumnya. |
| PHP | 8.5 (php-fpm, image resmi) | Laravel 13 mendukung PHP 8.3 sampai 8.5. PHP 8.5 didukung aktif sampai 31 Des 2027 dan patch keamanan sampai 31 Des 2029. Laravel 14 (Q1 2027) butuh PHP 8.4+, jadi jalur upgrade aman. PHP 8.6 (rilis 19 Nov 2026) dipakai setelah paket teruji. |
| Framework | Laravel 13.x, kendala `^13.0` | Rilis 17 Mar 2026; bug fix sampai Q3 2027, patch keamanan sampai 17 Mar 2028. Jangan pindah ke Laravel 14 sebelum stabil. |
| Web server | Caddy (container) | HTTPS otomatis (Let's Encrypt), konfigurasi pendek, header keamanan mudah. |
| Database | MySQL 9.7 LTS (cadangan: 8.4 LTS) | 9.7 adalah LTS terbaru: tanpa penghapusan fitur dalam seri, 5 tahun dukungan premier + 3 tahun extended. Skema hanya lewat migrasi. Port 3306 tidak dibuka ke luar. |
| phpMyAdmin | Container terpisah, profil `dev` | Alat pengelola, bukan database. Di produksi tidak dibuka publik: hanya lewat SSH tunnel atau allowlist IP. |
| Queue dan scheduler | Container `worker` (`queue:work`) dan `scheduler` (`schedule:work`), queue driver `database` | Pekerjaan berat (video) berjalan di belakang layar tanpa memperlambat unggahan. Tanpa Redis dulu agar tetap ringan. |
| Video | ffmpeg di dalam image; job menormalkan ke MP4 H.264 | Menyelesaikan masalah WebM yang tidak bisa diputar di iPhone. |
| Tampilan | Blade + CSS biasa (token Figma) + JavaScript ES modules; Vite di container `node` (dev dan build saja) | Produksi tidak membawa Node. |
| Login dan API | Session Laravel untuk admin; Sanctum untuk API dan iPad | Token per perangkat, bisa dicabut. |
| Uji tampilan | Playwright (container) membandingkan screenshot dengan baseline dari Figma | Tampilan tidak melenceng dari desain seiring waktu. |
| Operasional | Healthcheck container, log ke stdout, backup terenkripsi ke luar server | Stabil dan bisa dipulihkan. |

**Mengapa siap untuk iPad dan jangka panjang:**

- **API-first dan berversi** (`/api/v1`) dengan kontrak OpenAPI. Menambah field boleh; mengubah perilaku berarti `/api/v2`. Aplikasi iPad lama tetap jalan saat server diperbarui.
- **Token per perangkat** (device registration + Sanctum): setiap iPad bisa dicabut tanpa mengganggu yang lain.
- **Layout frame JSON yang netral** dipakai web dan iPad, sehingga hasil foto identik di keduanya.
- **Migrasi kompatibel mundur** (tambah dulu, hapus belakangan) agar deploy tidak merusak klien lama.
- **Booth web tetap jadi cadangan** di Safari iPad bila aplikasi bermasalah.
- **Versi di-pin** (tag image, `composer.lock`, `package-lock.json`) dan dipantau Renovate atau Dependabot.

**Keamanan berlapis:**

- Container berjalan sebagai user non-root, filesystem aplikasi read-only bila memungkinkan, `cap_drop: ALL`, batas memori dan CPU.
- Rahasia hanya lewat `.env` di server (tidak pernah di image atau Git).
- MySQL dan phpMyAdmin tidak terekspos ke internet; hanya port 80/443 (Caddy) dan SSH.
- Firewall `ufw`, login SSH hanya dengan key, `fail2ban`, `unattended-upgrades` untuk OS.
- Header keamanan dan CSP di Caddy, rate limiting Laravel di login, unggah, voucher, PIN operator, dan kode unduhan.
- Pemindaian rutin: `composer audit`, `npm audit`, dan Trivy untuk image.
- Backup harian terenkripsi ke penyimpanan di luar server, plus uji pemulihan terjadwal.

**Alternatif yang saya pertimbangkan:**

| Opsi | Cocok jika | Kekurangan |
| --- | --- | --- |
| **A. Docker Compose di VPS** (dipilih) | Booth butuh QR unduhan publik, admin jarak jauh, dan iPad nanti | Anda merawat server; biaya VPS bulanan |
| B. Docker Compose di mini-PC atau laptop booth | Acara tanpa internet, semua lokal | Unduhan hanya lewat WiFi lokal; backup dan akses jarak jauh manual. Compose yang sama tetap bisa dipakai |
| C. Shared hosting tanpa Docker | Anggaran paling kecil | Tidak mendukung Docker, ffmpeg, atau worker; dikeluarkan dari rencana ini |
| D. Kubernetes atau PaaS terkelola | Banyak booth dan trafik besar | Berlebihan untuk UMKM; bisa dipertimbangkan jauh di depan |

Sumber: [Laravel News: release cycle](https://laravel-news.com/laravel-releases), [php.net: supported versions](https://www.php.net/supported-versions.php), dan [MySQL 9.7: Innovation dan LTS](https://dev.mysql.com/doc/refman/9.7/en/mysql-releases.html), dibuka 10 Des 2026.

## 2. Cara Memakai

**Aturan emas:**

1. **Satu fase = satu sesi.** Jangan tempel beberapa fase sekaligus; tugas terlalu besar membuat kode setengah jadi.
2. **Mulai dari `AGENTS.md`** (bagian 3). Agent membacanya di setiap sesi sehingga aturan proyek, Docker, dan desain tidak terlupa.
3. **Semua perintah lewat container:** `docker compose exec app php artisan ...`, `docker compose exec app composer test`. Jangan memasang PHP atau Node langsung di laptop.
4. **Setelah tiap fase:** jalankan tes, uji manual, lalu `git commit`. Pada fase UI, jalankan juga tes visual terhadap Figma (Fase 3 dan seterusnya).
5. **Gunakan mode plan** untuk fase besar (0, 4, 5, 6, 8, 9, 18): minta rencana dulu, setujui, baru eksekusi.
6. **Tempel error apa adanya**, termasuk `docker compose logs --tail=100 app` dan `storage/logs/laravel.log` (template di bagian 6).
7. **Prompt berbahasa Inggris** karena agent coding lebih akurat; teks antarmuka tetap Bahasa Indonesia (sudah diminta di dalam prompt).

**Lingkungan pengembangan:** Docker Desktop (Windows memakai WSL2) atau Docker Engine di Linux/macOS, Git, dan editor. Tidak ada PHP, Composer, atau Node di laptop; semuanya di container. Alamat lokal: booth `http://localhost:8000`, phpMyAdmin `http://localhost:8080`, Vite `http://localhost:5173`. Kamera berfungsi di `http://localhost` tanpa HTTPS. Untuk menguji dari iPad di jaringan yang sama dipakai HTTPS lokal dengan Caddy, karena Safari mewajibkan HTTPS untuk kamera selain di localhost.

**Persiapan manual sebelum mulai:**

- Ekspor 6 frame dari Figma: sembunyikan layer "Sample photos" dan "Garis potong", lalu ekspor layer **"Overlay (export PNG)"** sebagai PNG 1x (1200x1800). Simpan sebagai `frame-1-classic-mono.png` sampai `frame-6-elegant-cream.png` di `public/frames/`.
- Ekspor **screenshot tiap layar Hi-Fi** dari Figma sebagai PNG ke `design/figma/` (baseline tes visual): `1-welcome.png`, `2-jumlah.png`, `3-frame.png`, `4a-kamera-siap.png`, `4b-hitung-mundur.png`, `5-hasil.png` (semua 1280x720) dan `6-unduh.png` (390x844). File Figma: [Photobooth Web](https://www.figma.com/design/AXp3ThfV0D3Y3wvzUwIfVs), halaman "2. Hi-Fi Design".
- Unduh font **Poppins** (Regular, Medium, SemiBold, Bold) format `.woff2` ke `public/fonts/` agar booth tampil benar tanpa internet.
- Opsional: pasang MCP Figma di CLI Anda agar agent bisa membaca desain langsung. Tidak wajib: spesifikasi dan baseline sudah ada di repo.
- Untuk Fase 18: siapkan VPS Ubuntu LTS, domain, dan DNS A record yang menunjuk ke VPS.

**Peta fase:**

| Fase | Hasil | Tingkat |
| --- | --- | --- |
| 0 | Docker Compose, Laravel 13 di PHP 8.5, token desain, Vite, AGENTS.md | Persiapan |
| 1 | Migrasi, model, seeder (6 frame) | Fondasi |
| 2 | API v1 dasar + Sanctum (settings, frames) | Fondasi |
| 3 | Kerangka UI booth (3 layar) + tes visual Playwright terhadap Figma | MVP |
| 4 | Kamera, ketuk untuk foto, hitung mundur, 4/8 foto, ulang | MVP |
| 5 | Perekaman video sesi | MVP |
| 6 | Komposisi frame (4 foto kembar, 8 foto unik) | MVP |
| 7 | Filter | MVP |
| 8 | Unggah sesi + job ffmpeg (video MP4) | MVP |
| 9 | Hasil, QR, halaman unduh otomatis | MVP |
| 10 | Cetak | MVP |
| 11 | Login admin dan layout admin | Lengkap |
| 12 | Admin: frame, galeri, pengaturan | Lengkap |
| 13 | Mode operator dan voucher | Lengkap |
| 14 | Scheduler, pembersihan, backup terenkripsi | Stabil |
| 15 | Pengerasan keamanan (aplikasi dan container) | Stabil |
| 16 | Mode kiosk dan antrean offline | Final |
| 17 | Pengujian otomatis (fitur, visual, E2E) | Final |
| 18 | Deploy ke VPS dengan Docker Compose + Caddy | Final |
| 19 | QA akhir dan dokumentasi | Final |
| 20 | Persiapan aplikasi iPad (Fase 2 proyek) | Lanjutan |

**Titik MVP:** selesai Fase 10. Booth sudah bisa dipakai jualan di lokal (foto, video, frame, QR, cetak), meski belum ada panel admin.

## 3. Prompt Master: File Konteks (AGENTS.md)

Buat file `AGENTS.md` di root proyek lewat prompt Fase 0. Ini "otak" proyek yang dibaca ulang setiap sesi, berisi tumpukan teknologi, aturan Docker dan keamanan, aturan kesesuaian dengan Figma, dan seluruh spesifikasi desain.

```
# Project: Photobooth Web App (UMKM) - Docker + Laravel 13 (PHP 8.5)

## Goal
A browser-based photobooth kiosk. Flow: Welcome -> choose 4 or 8 photos -> choose frame -> camera opens, customer taps to start -> countdown 3-2-1 -> auto capture, repeat for all photos while a session video is recorded -> result screen with the composed image + QR code -> QR opens a mobile download page that auto-downloads the photo (video via button) -> operator can print. No online payment. Next project phase: a native iPad app (Swift) that uses the SAME backend, so the backend is API-first, versioned and documented. Priorities in order: security, stability, low resource use, long-term maintainability.

## Runtime: Docker only
- Never install PHP, Composer or Node on the host. Run everything with `docker compose exec app ...` (php artisan, composer, tests) and the `node` service (npm, Vite).
- Compose files: docker-compose.yml (base), docker-compose.override.yml (dev, loaded automatically), docker-compose.prod.yml (production).
- Services: app (php-fpm), web (Caddy), db (MySQL), phpmyadmin (dev profile ONLY), worker (queue:work), scheduler (schedule:work), node (dev/build profile), playwright (test profile).
- One multi-stage Dockerfile: composer stage, node build stage (Vite assets), and a minimal runtime stage that runs as a non-root user (uid 1000), contains no dev dependencies in production, has ffmpeg and the needed PHP extensions (pdo_mysql, gd, intl, zip, bcmath, opcache, pcntl).
- Image tags: php 8.5 fpm image, caddy 2, MySQL 9.7 LTS (fallback 8.4 LTS), phpMyAdmin official image. Verify every tag exists on Docker Hub before using it and pin exact versions (never :latest).
- Production hardening: no secrets in images or Git (env_file from the server .env), db and phpmyadmin publish no ports, read-only root filesystem for app with tmpfs for /tmp and named volumes for storage, cap_drop ALL, no-new-privileges, healthchecks, memory/CPU limits, logs to stdout.

## Stack (do not change without asking)
- Laravel 13.x, composer constraint ^13.0. Never upgrade to Laravel 14. PHP 8.5.
- Database: MySQL via Eloquent + migrations. Schema changes ONLY via migrations (phpMyAdmin is for inspection, never the source of truth). Migrations must be backward-compatible (add first, remove later) because old iPad app versions will keep calling the API.
- Views: Blade (+ anonymous components). JavaScript: vanilla ES modules, no framework. CSS: plain CSS with design tokens. No Tailwind, Livewire, Inertia or starter kits.
- Assets: Vite in the node container. Production image serves the built public/build only.
- Auth: Laravel session auth for the admin web UI; Laravel Sanctum personal access tokens (per device, with abilities and expiry) for the API and the iPad app.
- Files: private disk (storage/app/private), served only through controllers with Content-Disposition. Never depend on storage:link.
- Queue: database driver, processed by the worker container. Scheduler: scheduler container.
- Video: browser records MP4 when possible; a queued job normalizes every uploaded video to MP4 H.264 with ffmpeg (so iPhone playback always works).
- Tests: Pest or PHPUnit (whatever the skeleton uses), Laravel Pint, Playwright for visual and E2E tests.
- No extra Composer packages without asking (Laravel + Sanctum only). JS vendor libs (QR) are copied into resources/js/vendor. Timezone Asia/Jakarta, locale id.

## Folder conventions
app/Http/Controllers/{Booth,Download,Admin,Api/V1}; app/Http/Requests; app/Http/Resources; app/Jobs; app/Models; app/Services; app/Console/Commands
resources/views/{layouts,booth,download,admin,components}; resources/js/booth/*.js; resources/js/admin.js; resources/css/{tokens,base,components}.css
public/frames, public/fonts, public/sounds; design/figma (baseline PNGs); docker/ (Dockerfile, Caddyfile, php.ini, mysql config); tests/{Feature,Unit,Visual}; docs/

## API-first rules (for the iPad app)
- Versioned JSON under /api/v1 with ONE envelope: {ok:true,data:...} or {ok:false,error:{code,message,fields?}}. docs/openapi.yaml is the contract and is updated with every endpoint change.
- Additive changes only inside a version; breaking changes go to /api/v2.
- FormRequests for validation, API Resources for output. The photo session table is booth_sessions (model BoothSession) because Laravel owns `sessions`.
- Frame layouts are neutral JSON shared by web and iPad. booth_sessions has device_id.

## Design fidelity (Figma is the source of truth)
- Figma file: https://www.figma.com/design/AXp3ThfV0D3Y3wvzUwIfVs, page '2. Hi-Fi Design'. Hi-Fi node ids: 7:3 welcome, 7:104 jumlah, 7:191 frame, 8:8 kamera siap, 8:52 hitung mundur, 8:92 hasil, 8:308 unduh HP.
- Baseline screenshots live in design/figma/*.png. The UI must visually match them: Playwright visual tests at 1280x720 (and 390x844 for the download page) must pass with a max pixel difference ratio of 0.5%.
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
Kiosk stage 1280x720 landscape scaled to any viewport (iPad landscape included). Download page: 390px mobile layout, same theme.
Screens: 1 Welcome | 2 Pilih Jumlah Foto (4 FOTO strip kembar / 8 FOTO 8 pose unik) | 3 Pilih Frame (6 cards) | 4a Camera ready (shutter, thumbnails, filter chips, REC pill) | 4b Countdown (big number in progress ring) | 5 Result (composed image + QR card + chips + CETAK with copies stepper + FOTO ULANG + SELESAI) | 6 Mobile download page.
6 frames: Classic Mono, Noir Gold, Pink Pop, Dreamy Pastel, Retro Sunset, Elegant Cream.

## Rules
1. UI text in Bahasa Indonesia. Code, comments, identifiers in English.
2. Touch targets >= 56px. Works at 1280x720 and iPad landscape.
3. Never trust client input: FormRequest validation, real MIME check with finfo, size limits, random filenames, re-encode images with GD, treat videos as untrusted (ffmpeg runs with timeouts, no shell string concatenation).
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

### Fase 0: Docker, Laravel 13 (PHP 8.5), Token Desain, Vite

```
Read AGENTS.md (create it first with the content I paste below if it does not exist). Then set up the project in this folder using Docker only (do not install PHP, Composer or Node on the host).
1) Create docker/Dockerfile (multi-stage: composer deps, node asset build, runtime on the official PHP 8.5 FPM image running as a non-root user; install the PHP extensions and ffmpeg listed in AGENTS.md; production php.ini with opcache, upload_max_filesize=64M, post_max_size=64M, max_execution_time=120, expose_php=Off), docker/Caddyfile (serves public/, php_fastcgi to app, zstd/gzip, security headers, automatic HTTPS in prod and plain HTTP on :8000 in dev), docker-compose.yml (app, web, db, worker, scheduler, with healthchecks and named volumes), docker-compose.override.yml (dev: bind-mount the code, phpmyadmin on 127.0.0.1:8080, node service with Vite on 5173, db published on 127.0.0.1 only), docker-compose.prod.yml (no bind mounts, no published db or phpmyadmin, read-only root filesystem + tmpfs, cap_drop ALL, no-new-privileges, resource limits, restart: unless-stopped), .dockerignore, and a Makefile with shortcuts (up, down, logs, shell, test, fresh, build).
2) Create the Laravel 13 app inside the app container (composer create-project laravel/laravel:^13.0, no starter kit). Configure .env.example for the compose network (DB_HOST=db, DB_DATABASE=photobooth, passwords from env), APP_TIMEZONE=Asia/Jakarta, APP_LOCALE=id, SESSION_DRIVER=file, CACHE_STORE=file, QUEUE_CONNECTION=database (create the jobs tables). Remove the default welcome page.
3) Design tokens: resources/css/tokens.css, base.css (reset, Poppins @font-face from /fonts, screen background gradient + glow helpers) and components.css (.btn variants, .card, .card-selected, .pill, .step-dots) exactly per the design system in AGENTS.md. Vite entries: resources/css/app.css, resources/js/booth/main.js, resources/js/admin.js. Create layouts/booth.blade.php and a route / showing 'Photobooth siap'.
4) Verify: `docker compose up -d --build` works; phpMyAdmin at :8080 can log in to MySQL (if MySQL 9.7 is incompatible with phpMyAdmin, tell me and fall back to 8.4 LTS); `docker compose exec app php artisan test` passes; all healthchecks are green. Write README.md with the commands. Make the first git commit (.env ignored).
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

### Fase 8: Unggah Sesi dan Normalisasi Video (ffmpeg)

```
Implement POST /api/v1/booth-sessions (multipart) with fields: photo (JPEG blob), video (optional), photo_mode (4|8), frame_id, device_id, voucher_code (required only when the require_voucher setting is 1).
Backend: StoreBoothSessionRequest (photo: image mimes jpeg,png, max 8 MB; video: mimetypes video/mp4,video/webm,video/quicktime, max 40 MB; frame_id exists; photo_mode in 4,8) plus a real MIME check with finfo. Service App\Services\BoothSessionStorage re-encodes the photo through GD (strips metadata), stores photo and video on the private local disk under sessions/YYYY/MM with random file names, creates the BoothSession with a unique 12-char code and expires_at = now + retention_days, and returns BoothSessionResource {code, download_url, expires_at, video_status}. If a voucher is required, mark it used atomically (UPDATE ... WHERE used_at IS NULL inside a DB transaction, check affected rows). Named rate limiter 'uploads': 60 per hour per IP. PHP upload limits come from docker/php.ini (document them in docs/DEPLOY.md).
Video normalization: add a migration for booth_sessions.video_status (none|pending|ready|failed). After upload, dispatch the queued job NormalizeVideo (runs in the worker container): use Symfony Process with an ARGUMENT ARRAY (never a shell string), a 120 s timeout and `nice`, to convert the upload to MP4 H.264 (yuv420p, scale to max 720p height, -movflags +faststart, crf about 28, cut to video_max_seconds, audio only if video_audio=1), verify the output with ffprobe (duration, codec), replace the stored file, delete the original, set video_status=ready; on failure retry 2 times then set failed and keep the original. The download page must handle pending and failed (button hidden or 'Video sedang diproses').
Client (resources/js/booth/upload.js): after review, compose the final canvas, toBlob('image/jpeg', 0.9), upload with progress ('Menyimpan foto...'). On failure keep the blobs in memory, show 'Gagal menyimpan' + 'Coba lagi', and never lose the photo. Feature tests: valid upload, non-image rejected, oversize rejected, voucher double use rejected, rate limit, job success and failure paths (fake process). Explain how to test failure by stopping the web container.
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

### Fase 14: Scheduler, Pembersihan, dan Backup Terenkripsi

```
Create artisan commands and schedule them in routes/console.php (the scheduler container runs `php artisan schedule:work`).
1) booth:cleanup - delete BoothSession rows where expires_at < now (delete the files first, then the rows; log failures; never delete a row if its file deletion failed unexpectedly), remove empty folders. Schedule daily at 03:00 with withoutOverlapping().
2) booth:backup - mysqldump the database from the db container (the app image includes the MySQL client), add storage/app/private/sessions metadata, settings and public/frames, then ENCRYPT the archive (age or gpg with a public key from env; the private key is never on the server) into the `backups` named volume as YYYY-MM-DD.tar.age; keep the last 14. Schedule daily at 03:30.
3) docs/BACKUP.md: how to copy backups off the server with rclone from a host cron (to cloud storage), how to restore step by step, and scripts/restore-test.sh which restores the latest backup into a temporary MySQL container and runs sanity queries (schedule it monthly and tell me to run it).
4) An admin button 'Jalankan pembersihan sekarang' that runs the cleanup safely.
Write tests for cleanup (expired removed, active kept, failed deletion keeps the row) and for backup retention. Explain how to verify the scheduler container is running (`docker compose logs scheduler`).
```

### Fase 15: Pengerasan Keamanan (Aplikasi dan Container)

```
Do a security hardening pass. First produce a short audit report, then fix. Application: every model has $fillable (no $guarded = []); all validation lives in FormRequests; Blade output escaped, no {!! !!} on user data; CSRF on every web POST and AJAX call; Sanctum tokens with abilities and expiry; named rate limiters on login, upload, voucher, operator PIN and download codes; upload endpoint (MIME, size, GD re-encode, random names, no path traversal); ffmpeg only through argument arrays with timeouts; files served only through controllers on the private disk; SecurityHeaders middleware and Caddy headers (X-Content-Type-Options, X-Frame-Options DENY except where needed, Referrer-Policy, HSTS in prod, a CSP allowing self, blob:, data:, and a Permissions-Policy that allows camera and microphone for this origin only); production config APP_DEBUG=false, secure cookies, trusted proxies; admin password policy.
Containers: non-root user, read-only root filesystem with tmpfs and named volumes for writable paths, cap_drop ALL, no-new-privileges, no published ports except Caddy 80/443, db and phpmyadmin unreachable from outside, memory/CPU limits, healthchecks, pinned image versions, no secrets in images (check `docker history` and the final layers), .env.example without real values.
Supply chain: run `composer audit`, `npm audit` and a Trivy scan of the built image, and report findings; add a documented update routine (Renovate or Dependabot config) in docs/MAINTENANCE.md.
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
Strengthen the automated tests and add CI.
1) Feature tests (`docker compose exec app composer test`, which runs Pint --test then the suite): settings and frames API; the error envelope; auth login/logout and token abilities; upload validation (non-image, oversize, wrong MIME, missing frame); voucher atomic use and double redeem; operator PIN rate limit; download page (valid, expired, invalid, rate limit); print counter; admin access control; frame upload validation (size, alpha slots); cleanup and backup commands; NormalizeVideo job; security headers. Use factories and Storage::fake.
2) Visual tests (Playwright container): all 7 Figma screens against design/figma/*.png at maxDiffPixelRatio 0.005, including the admin layout smoke test.
3) E2E tests (Playwright, Chromium with --use-fake-device-for-media-stream and --use-fake-ui-for-media-stream): choose 4 photos -> choose a frame -> tap -> countdown -> 4 captures -> upload -> QR visible -> open /d/{code} -> photo download starts; repeat for 8 photos; offline queue (block the network, then restore).
4) A light load test with k6: 50 concurrent users on the download page and 10 concurrent uploads; report p95 latency and memory of the containers.
5) .github/workflows/ci.yml: build the image, run composer audit, Pint, the test suite, Playwright, and a Trivy scan; fail on high or critical findings.
6) Write docs/TESTING.md as the manual test plan: camera denied or unplugged mid-session; 4 and 8 photo flows with all 6 frames; retake; video on/off and playback on iPhone and Android; upload failure and offline queue; QR on iPhone and Android; expired and invalid codes; voucher double use; idle reset; print size and copies; power loss during a session; container restart during an upload.
Report what could not be tested automatically.
```

### Fase 18: Deploy ke VPS dengan Docker Compose + Caddy

```
Prepare production deployment on a small Ubuntu LTS VPS (2 vCPU, 2-4 GB RAM). Write docs/DEPLOY.md and the scripts:
1) Server hardening checklist with exact commands: non-root sudo user, SSH key login only (password login disabled), ufw allowing only 22/80/443, fail2ban, unattended-upgrades, a swap file, Docker Engine + compose plugin, log rotation (json-file max-size/max-file), timezone.
2) Production config: .env template (APP_ENV=production, APP_DEBUG=false, APP_URL=https://..., strong DB passwords, Sanctum and session settings, SESSION_SECURE_COOKIE=true), how to generate APP_KEY, MySQL tuning for small RAM (innodb_buffer_pool_size about 256M, max_connections low), Caddy with the real domain and automatic HTTPS.
3) scripts/deploy.sh: pull the pinned image (built by CI and pushed to GHCR, or built on the server), run `docker compose -f docker-compose.yml -f docker-compose.prod.yml up -d`, run `php artisan migrate --force`, warm caches (config, route, view, event), wait for healthchecks, and automatically roll back to the previous image tag if the healthcheck fails. Also scripts/rollback.sh.
4) First-run steps: create the admin, seed settings and frames, upload frame PNGs, set public_base_url.
5) phpMyAdmin in production: never public. Provide a `tools` compose profile bound to 127.0.0.1 and the SSH tunnel command (`ssh -L 8080:127.0.0.1:8080 user@server`), plus how to stop it afterwards.
6) Operations: host cron for rclone offsite backup sync, uptime monitoring suggestion (external pinger on /api/v1/health), disk usage alert, `docker compose logs` cheat sheet, upgrade routine (monthly OS updates, image updates, composer/npm audit), and a go-live checklist (HTTPS grade, ports scan, backups restored once, rate limits verified, camera works over HTTPS on the iPad).
Do not break local development.
```

### Fase 19: QA Akhir dan Dokumentasi

```
Final QA and documentation. 1) Review the whole codebase and Docker setup for bugs, duplicated logic, dead code, N+1 queries, leaked secrets and inconsistent Indonesian wording; fix what is safe and list what you did not change and why. 2) Run composer test, the Playwright suites and docs/TESTING.md and report results; confirm the visual tests still match Figma. 3) Finish README.md (features, requirements, quick start with Docker, admin guide, printing guide, backup and restore guide, troubleshooting: camera not detected, printer margins, QR not opening on phones, container unhealthy, disk full, 502 from Caddy) and docs/OPERATOR_GUIDE.md in simple Indonesian for non-technical staff (daily start, what to do if something breaks, reprint, check storage). 4) Tag v1.0.0 and summarize the changelog.
```

### Fase 20: Persiapan Aplikasi iPad (Fase 2 Proyek)

```
Prepare the backend for the future native iPad app without changing booth behavior.
1) docs/openapi.yaml describing every /api/v1 endpoint (requests, responses, error codes, auth, abilities), and a test that fails when a route is missing from the spec.
2) Device registration: a devices table and POST /api/v1/devices (name, platform, app_version) returning device_id and a Sanctum token with limited abilities (create sessions, read settings and frames, redeem vouchers; no admin abilities). Admin can list and revoke devices in /admin/devices. Use device_id on booth sessions.
3) GET /api/v1/app-config returning min_app_version, latest_app_version and maintenance flag so the app can force an update; ETag and frames_version on GET /api/v1/frames so the app can cache overlays; configurable CORS.
4) docs/IPAD_NOTES.md: native SwiftUI structure; AVFoundation for camera and MP4 H.264 recording (AVAssetWriter); composing the final image with Core Graphics from the same layout_json and overlay PNGs; AirPrint (UIPrintInteractionController) for 4x6 printing; Guided Access or Single App Mode via MDM for kiosk lock; offline queue with background URLSession uploads and a local store; token in Keychain; HTTPS only (App Transport Security); the QR/download page stays web-based; the web booth in Safari remains the fallback. Mention that publishing needs an Apple Developer account and a Mac.
Do not implement the iPad app.
```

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
| 8 | File masuk `storage/app/private`, baris tercatat di DB, job ffmpeg menghasilkan MP4 yang bisa diputar di iPhone, gagal unggah tidak menghilangkan foto |
| 9 | QR terbaca iPhone dan Android, foto terunduh otomatis, video lewat tombol; layar hasil dan halaman unduh lulus tes visual |
| 10 | Cetak 4x6 tanpa margin putih, jumlah salinan benar |
| 14 | Backup terenkripsi terbentuk dan `restore-test.sh` berhasil memulihkan data |
| 15 | Tidak ada celah ke `.env`, `storage`, atau file sesi; port database tertutup; `composer audit`, `npm audit`, dan Trivy bersih dari temuan tinggi |
| 16 | Cabut internet saat sesi: foto tetap bisa dicetak, antrean terunggah saat online |
| 17 | Semua tes (fitur, visual, E2E) hijau di CI; uji beban k6 lulus |
| 18 | Situs berjalan di HTTPS VPS, kamera berfungsi di iPad, healthcheck hijau, rollback otomatis teruji |

## 6. Prompt Pendukung

### Template laporan bug

```
Bug: <expected vs actual>.
Steps to reproduce: <1, 2, 3>.
Environment: <local Docker or VPS, browser/device (e.g. iPad Safari 18)>.
Error output pasted exactly (browser console, `docker compose logs --tail=100 app web worker`, and the last lines of storage/logs/laravel.log):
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

### Container tidak sehat atau 502/500 setelah deploy

```
After deploying, the site shows 502 or 500, or a container is unhealthy. Based on docs/DEPLOY.md, give me a numbered checklist ordered by likelihood (container crash loop, wrong .env or missing APP_KEY, DB not ready or wrong credentials, php-fpm socket/port mismatch with Caddy, volume permissions on storage and bootstrap/cache, stale config cache, wrong domain or DNS so HTTPS fails, out of memory or disk), with the exact command to verify each (`docker compose ps`, `docker compose logs --tail=100 <service>`, `docker compose exec app php artisan about`, `df -h`, `free -m`) and what the output should look like. Do not change code unless a bug is found.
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
- **Jalankan tes di akhir setiap fase,** termasuk tes visual Figma pada fase UI. Tes membuat agent menemukan regresi sendiri.
- **Jangan ubah skema di phpMyAdmin.** Semua perubahan lewat migrasi; phpMyAdmin dipakai untuk melihat data dan mengimpor dump.
- **Pin semua versi** (image Docker, `composer.lock`, `package-lock.json`) dan perbarui terjadwal, bukan sembarang waktu. Itu kunci stabil dan aman jangka panjang.
- **Uji di perangkat booth sungguhan** (iPad, kamera, printer) sejak Fase 4, terutama video di Fase 5 dan HTTPS lokal untuk kamera.
- **Fase paling rawan:** 0 (Docker), 5 (video), 6 (komposisi), 8 (unggah + ffmpeg), 9 (unduh otomatis), 15 (keamanan), 18 (deploy). Pakai model terkuat dan mode plan di sana.
- **Kalau konteks agent penuh,** mulai sesi baru: "Read AGENTS.md and the current code, then continue with Phase X."
- **Uji deploy lebih awal:** pasang versi kosong (Fase 0) di VPS dan pastikan HTTPS, firewall, dan backup berjalan sebelum menumpuk fitur.
- **Jangan mengejar sempurna di MVP.** Selesaikan Fase 0-10, pakai di lapangan, lalu prioritaskan sisanya.

---

*Dokumen ini bisa dikembangkan lagi, misalnya prompt untuk membangun aplikasi iPad setelah Fase 20 selesai, atau panduan memindahkan ke beberapa VPS bila jumlah booth bertambah.*
