# Printing (4x6) on Windows

Screen 5 prints directly from Chrome. The kiosk sends one print job with one
4x6 page per requested copy; there is no download step and no print dialog in
kiosk mode.

## How the kiosk prints

- `resources/css/app.css` declares `@page { size: 4in 6in; margin: 0 }` and a
  `@media print` block that hides the whole booth UI.
- Only `.print-root` reaches the printer. It is rendered by
  `resources/js/booth/print.js` and lives outside the scaled `.kiosk-stage`, so
  the screen transform can never shrink or offset the printed page.
- The composed JPEG fills the page exactly (`width/height: 100%`,
  `object-fit: fill`, `print-color-adjust: exact`).
- Each copy is its own `.print-page`; one `window.print()` call prints N pages.
  Useful when setting up, `dummy-4` in the result operator menu renders a test
  sheet without taking photos.

### What one sheet contains

| Case | Printed sheet |
|---|---|
| Mode 4 (4 photos) | Twin strips on one 4x6 sheet; cut it in half after printing |
| Mode 8 (8 photos) | One 4x6 sheet with 8 distinct poses |
| Single-strip frame + `print_two_up=1` | Same strip printed twice side by side |

`print_two_up` is detected automatically: a frame is single-strip when its
layout slots share one column, or when its composed canvas is narrower than
3:4 (for example a 600x1800 canvas for a 2x6 in strip). The six seeded frames
compose a full 1200x1800 sheet, so `print_two_up` does not change them.

## Settings

| Key | Values | Effect |
|---|---|---|
| `print_copies_default` | 1-4 (default 1) | Initial value of the copies stepper |
| `print_two_up` | 0/1 (default 0) | Duplicate single-strip frames side by side |
| `review_before_print` | 0/1 (default 0) | Show a confirmation preview before printing |

## Windows setup

1. Install the photo printer driver (manufacturer's own driver is safer than
   the generic Windows one).
2. Set it as the default printer: **Settings > Bluetooth & devices > Printers &
   scanners > [printer] > Set as default**.
3. Open **Printing preferences** for that printer and set:
   - Paper size: **4x6 in / 10x15 cm** (exact name depends on the driver)
   - Orientation: **Portrait**
   - Borderless: **on** (if supported)
   - Quality: **High / Photo**
4. Click **Apply/OK**, reopen the preferences and confirm the values stuck. If
   the driver has separate "paper source" or "photo tray" options, select the
   4x6 tray as well.
5. In Chrome's print preview (one manual test only), check that paper size is
   4x6, scale is **100%**, margins are **None**, and background graphics is on.
   Do not rely on Chrome dialog settings for production - kiosk printing uses
   the default printer settings, not the dialog.

## Run Chrome in kiosk printing mode

Create a desktop shortcut with:

- **Target**:
  ```bat
  "C:\Program Files\Google\Chrome\Application\chrome.exe" --kiosk --kiosk-printing http://localhost:8000
  ```
- **Start in**: the project folder (for example
  `C:\Projects\Photobooth`).

`--kiosk-printing` skips the print dialog and sends the job straight to the
default printer. Close any already running Chrome window first, or flags can be
ignored by the existing process. If the booth PC is also used for browsing, use
a dedicated profile:

```bat
"C:\Program Files\Google\Chrome\Application\chrome.exe" --kiosk --kiosk-printing --user-data-dir=%LOCALAPPDATA%\photobooth-kiosk http://localhost:8000
```

For a production instance replace `http://localhost:8000` with the real URL
(HTTPS is required for the camera).

## Borderless and margin calibration

1. Print one sheet with a test photo and measure the image: it must be
   101.6 x 152.4 mm (4 x 6 in).
2. If the printer cannot print borderless, the unprintable edge shows as a
   white strip. Fix it in the printer driver, not in the CSS:
   - enable **Borderless** / **Print without margins**;
   - set **Borderless expansion / overscan / bleed** to the lowest value that
     removes the white edge;
   - if the driver offers **Fit to printable area**, turn it off.
3. If the image is shifted to one side, use the driver's **Printable area** or
   **Offset** adjustment; move in 0.5 mm steps.
4. Keep Chrome page scale at 100%. Any "fit" or "shrink" option creates margins
   or a distorted image.

Do not change `@page` or the `.print-page` dimensions to compensate for a
printer: printers have physically unprintable edges and the fix belongs in the
driver.

## Manual test checklist

| Check | Steps | Expected |
|---|---|---|
| Size | Set 4x6 paper, print a dummy 4 sheet | Image is 101.6 x 152.4 mm, fills the sheet |
| No margins | Inspect all four edges against a light background | No white edge (or only the printer's unavoidable edge) |
| Orientation | Print a 4 sheet and an 8 sheet | Portrait, top of the photo at the top of the sheet |
| Copies | Stepper 1, print; stepper 2, print; stepper 4, print | Exactly 1, 2, and 4 sheets come out |
| Two-up | Frame with one slot column + `print_two_up=1` | The strip appears twice, side by side |
| Counter | After printing, check `booth_sessions.print_count` | Increased by the number of sheets |
| Review | `review_before_print=1`, tap CETAK | Preview opens; Batal prints nothing; Cetak sekarang prints |

Verify the counter with:

```sql
SELECT code, print_count, created_at
FROM booth_sessions
ORDER BY created_at DESC
LIMIT 5;
```

## Troubleshooting

| Symptom | Likely cause | Fix |
|---|---|---|
| White edges on all sides | Paper size is A4/Letter or borderless is off | Set 4x6 paper and enable borderless in the driver |
| White edge on one side only | Driver offset or unprintable edge | Adjust printable area/offset; enable borderless overscan |
| Photo rotated or upside down | Paper orientation is landscape, or the driver rotates 180 | Set portrait; disable driver rotation |
| Image shrunk with big margins | "Fit to page" / "Shrink to fit" enabled, or scaling < 100% | Turn fit off; keep scale 100% |
| Nothing prints | Printer offline, not default, or Chrome started without `--kiosk-printing` | Set default printer, check queue, relaunch Chrome |
| Print dialog appears | `--kiosk-printing` missing or Chrome reused an existing process | Close all Chrome windows and relaunch with the flag |
| Image stretched or cropped | A frame composes a canvas that is not 4x6 (2:3), e.g. a single strip left at 1200x1800 | Export single-strip frame overlays at 600x1800, or render a matching compose canvas |
| Colors look too dark/blue | Printer color profile, ink saving, or draft quality | Use the photo paper profile, quality High/Photo, disable ink saving |
| Color still off | Monitor and printer have different color handling | Calibrate the monitor, use the paper maker's ICC profile, avoid double color management in the driver |
| Two copies come out instead of one | A single-strip frame with `print_two_up=1` | Set `print_two_up=0` for that frame, or expect the duplicated strip |
| Entire page blank | Print layer rendered before the image loaded, or CSS changed | Re-run; check that `.print-root` is outside `.kiosk-stage` and `@media print` rules are intact |

## Code map

| File | Responsibility |
|---|---|
| `resources/views/layouts/booth.blade.php` | `@yield('print_layer')` outside the scaled stage |
| `resources/views/booth/index.blade.php` | CETAK card, confirm dialog, `.print-root` |
| `resources/css/app.css` | `@page`, `@media print`, print layer and dialog styles |
| `resources/js/booth/print.js` | Page building, image wait, two-up sheet, counter call |
| `app/Http/Controllers/Api/V1/BoothSessionController.php` | `POST /api/v1/booth-sessions/{code}/print` |
| `tests/Feature/PrintCounterTest.php` | Counter endpoint tests |
