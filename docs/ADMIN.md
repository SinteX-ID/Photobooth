# Admin panel

The admin panel lives under `/admin` and uses Laravel session auth (no starter
kit). The public booth (`/`) and download pages (`/d/{code}`) stay open; only
`/admin/*` is protected.

## Creating the first admin

Admins are normal `users` rows with `is_admin = 1`. The seeder reads
`ADMIN_EMAIL` / `ADMIN_PASSWORD` so no credentials live in the repository:

1. Put the credentials in `.env`:

   ```dotenv
   ADMIN_EMAIL=owner@example.com
   ADMIN_PASSWORD=a-long-unique-password
   ```

2. Run the seeder:

   ```sh
   # local (Herd/artisan)
   php artisan db:seed --class=AdminSeeder

   # production containers
   docker compose -f docker-compose.yml -f docker-compose.prod.yml exec app \
     php artisan db:seed --class=AdminSeeder
   ```

The seeder is an `updateOrCreate` on `email`: running it again updates the
password and promotes that account to admin. It does nothing when either env
value is empty. `php artisan migrate --seed` also runs it through
`DatabaseSeeder`.

Sign in at `/admin/login`.

## Promoting an existing user

```sh
php artisan tinker
>>> App\Models\User::where('email', 'operator@example.com')->update(['is_admin' => true]);
```

Only accounts with `is_admin = true` pass the `admin` middleware. Guests are
redirected to `/admin/login` (the intended URL is remembered); authenticated
non-admins receive `403` and the dark "Akses ditolak" page.

## Sessions and cookies

- `POST /admin/login` regenerates the session ID before redirecting, so a
  pre-login session ID can never be reused.
- `POST /admin/logout` invalidates the session and rotates the CSRF token.
- Cookie defaults: `HttpOnly` on, `SameSite=Lax`, and `Secure` automatically
  when `APP_URL` starts with `https://`. Override with
  `SESSION_SECURE_COOKIE`, `SESSION_HTTP_ONLY`, `SESSION_SAME_SITE` if needed.
- The session cookie name is `photobooth-session` (`SESSION_COOKIE`).

## Login throttling (lockout)

The login form is limited to **5 attempts per minute per email + IP**
(`RateLimiter::for('admin-login')`, applied with `throttle:admin-login`). Once
the limit is reached:

- the sixth POST returns `429` with a `Retry-After` header and the dark
  "Terlalu banyak percobaan" page;
- even the correct password stays blocked until the window expires;
- successful logins count towards the same window.

To test it manually:

1. Go to `/admin/login` and submit a wrong password six times quickly (within
   one minute, same email). The sixth response is the 429 page.
2. Reset the limiter without waiting:

   ```sh
   php artisan cache:clear
   ```

The limiter uses the configured cache store (`CACHE_STORE=file` by default), so
`cache:clear` clears it. Automated coverage lives in
`tests/Feature/AdminAuthTest.php` (`test_login_is_locked_out_after_five_failed_attempts`).

## Dashboard

`GET /admin` shows:

| Card | Source |
|---|---|
| Sessions today | `booth_sessions` created since 00:00 |
| Total sessions | all `booth_sessions` rows |
| Session storage used | sum of file sizes under `storage/app/private/sessions` (the `local` disk) |
| Total prints | sum of `print_count` (sheets, not print jobs) |
| Total downloads | `photo_downloads + video_downloads` summed |
| Vouchers used today | `vouchers.used_at` since 00:00 |

Frame, Galeri, Voucher, and Pengaturan are placeholder pages in the admin shell
until their resource controllers land in a later phase.

## Routes

| Method | URI | Name |
|---|---|---|
| GET | `/admin/login` | `admin.login` |
| POST | `/admin/login` | `admin.login.store` |
| POST | `/admin/logout` | `admin.logout` |
| GET | `/admin` | `admin.dashboard` |
| GET | `/admin/frames` | `admin.frames.index` |
| GET | `/admin/gallery` | `admin.gallery.index` |
| GET | `/admin/vouchers` | `admin.vouchers.index` |
| GET | `/admin/settings` | `admin.settings.index` |

## Tests

```sh
php artisan test --filter="AdminAuthTest|AdminDashboardTest"
```

`AdminAuthTest` covers guest redirects, CSRF presence, successful login with
session ID rotation, intended-URL redirects, wrong credentials, non-admin
rejection (`403`), logout, and the lockout. `AdminDashboardTest` covers the
dashboard aggregates, including empty data.
