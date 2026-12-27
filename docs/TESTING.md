# Test report

## Update of 29/10/2026 — 3D / 360° rotation source and optional AI

| Suite | Result |
|---|---|
| PHP unit tests (`tests/php/run.php`) | 94/94 (+5: source selection, model/sequence filtering) |
| WP-CLI admin (source + AI key from the product page) | 14/14: providers listed (Meshy, Stability), invalid key rejected, key saved and never returned or autoloaded, default provider assigned, connection test with a fake key → clean failure, job started with the chosen provider, fallback if the provider has no 3D, panel rendering |
| AI over HTTP (`tests/integration/ai-flow.php`) | 16/16 |
| Browser (`e2e/admin-render.mjs`) | 4 sources → correct panels, generation without a key → asks for the key, "Get a key" link per provider, malformed key → clear message; no JS errors (only the intentional 400) |

Not re-run: the full order flow (`rest-flow.php`), because drive C: had only ~70 MB free. The order code has not changed.

## Update of 28/10/2026 — true 360° rotation, techniques and pricing, text styles, emojis, performance

| Suite | Result |
|---|---|
| PHP unit tests | **89 / 89** (+ 8 pricing cases shared with the studio, techniques, emojis) |
| TypeScript unit tests | **47 / 47** (+ 360° body model, the same 8 pricing cases, 3,240 styles valid on the server) |
| HTTP / AI / licence flows | **33/33** (+ chosen technique billed, photo rejected for embroidery, fallback to the default technique) · 16/16 · 28/28 |
| Emoji library | real install from npm, SHA-512 checksum verified: 1,594 emojis (1,561 in 3D) in ~20 s |
| Browser | 0 errors: rotation at 0/22/45/…/180°, 360° sequence (24 test images, removed afterwards), techniques and price breakdown, styles, phrases, emojis, admin |
| Performance | opening 1.8 s → 1.0–1.7 s; long tasks 435 ms → < 210 ms (photo analysis in a Web Worker); 360° ready in 0.5–0.8 s, 60 fps |

Defects found and fixed: `atan(-0, x)` evaluated wrongly by some GPUs (mirrored design at 0°), front lettering
reappearing on the back through the sleeves, double sleeve (side photo mapped onto the torso), GLSL reserved word `half`,
wrong `Capabilities` namespace (critical admin error), technique cards overlapping.

## Update of 27/10/2026 — photographic 360°, sheet of views, Canva-style features

| Suite | Result |
|---|---|
| PHP unit tests | **73 / 73** (+ sheet splitting, mirror, drawing: point bounds, odd number and too many points rejected, group ID validated, arrow) |
| TypeScript unit tests | **27 / 27** (+ group/ungroup, whole-group selection, distribution, paste style filtered by type, recent colours) |
| HTTP / AI / licence flows | 30/30 · 16/16 · 28/28 |
| Browser (`e2e/canva.mjs`, `e2e/explore-spin.mjs`) | 0 errors: lines, arrow, star, freehand drawing on the polo shirt, Ctrl+G / Ctrl+Shift+G, distribution; 360° rotation by drag + automatic |

Defects found and fixed: print file for a "whole garment" zone (560 × 633 mm at 300 DPI = 49 Mpx)
rejected by the pixel limit for customer uploads — print renders are now limited to the size
of their zone; default arrow too thin and too long (tip clipped by the product silhouette) — size now
proportional to the zone; tint shared between a view and its mirror (cache keyed by photo).

## Update of 26/10/2026 (2) — templates, icons, fonts, QR, filters, 3D editing

| Suite | Result |
|---|---|
| PHP unit tests | **62 / 62** (+ icons, QR, filters/masks, templates: import without images, fit to frame, allow-list) |
| TypeScript unit tests | **23 / 23** (+ icons of existing templates, fonts, palettes, QR) |
| HTTP / AI / licence flows | 30/30 · 16/16 · 28/28 |
| Real Google Fonts import (Anton) | 3 WOFF2 hosted locally, CSS with no reference to Google, design accepted by the server; catalogue of 1,950 families |
| Browser | 0 errors: templates + palette, icon search, 3D editing on the mug (X 115 → 128.2 mm after dragging) |

Defects found and fixed: encoding corruption of two source files by a PowerShell command (re-read as ANSI),
squashed rows in the panels (flex-shrink), zero-height palette swatches (flex buttons in Chrome),
a transient Google Fonts catalogue failure cached for an hour (reduced to 10 min).

## Update of 26/10/2026 — photo realism, AI, text effects

| Suite | Command | Result |
|---|---|---|
| PHP unit tests | `php podstudio-3d/tests/php/run.php` | **53 / 53** (+ text effects, photo frame, 8 product presets) |
| TypeScript unit tests | `npx vitest run` | **18 / 18** (+ 3D projection onto any model) |
| Full HTTP flow | `tests/integration/rest-flow.php` | **30 / 30** |
| AI over HTTP (simulated provider) | `tests/integration/ai-flow.php` | **16 / 16**: generation, background removal, ×4, customer isolation, invalid prompt, quotas, merchant routes |
| Merchant AI (WP-CLI) | 3D model from photos | job → waiting → valid GLB → media library → assigned to the product |
| Licence service | `license-server/tests/run.php` | **28 / 28** |
| Browser (Playwright + Chromium) | `e2e/*.mjs` | 0 console errors: desktop/mobile studio, 8 text styles, realistic preview, 3D projection, AI panel, admin product screen |

Defects found in the browser and fixed: washed-out 3D colours (ACES → Neutral tone mapping), 3D mini-view
hiding the zone, stacked action buttons, stray dots around the cut-out product (largest connected object +
erosion), framing on the whole photo instead of the product, black background in the realistic preview (JPEG without transparency),
invisible style thumbnail (CSS specificity), view card layout broken by WooCommerce styles,
duplicate `GET /ai` call.

## v0.1.0 report (26/10/2026)

Environment: Windows 11, XAMPP (Apache 2.4, PHP 8.2.12, MariaDB 10.4.32), WordPress 7.1.3 fr_FR,
WooCommerce 11.2.1, Twenty Twenty-Five theme, Node 20.18.

| Suite | Command | Result |
|---|---|---|
| PHP unit tests | `php podstudio-3d/tests/php/run.php` | **40 / 40** |
| TypeScript unit tests | `cd podstudio-3d/studio && npx vitest run` | **12 / 12** |
| Type checking | `npx tsc --noEmit` | 0 errors |
| HTTP integration (classic storage) | `php podstudio-3d/tests/integration/rest-flow.php …` | **30 / 30** |
| HTTP integration (HPOS enabled, no sync) | same | **30 / 30** |
| Licence service | `php license-server/tests/run.php` | **28 / 28** (3 consecutive runs) |
| Licence client in WordPress | WP-CLI scenario (activation, server outage, modified token, clone, transfer) | as expected |
| Private updates | WP-CLI scenario (valid package, tampered package, foreign URL) | as expected |
| Diagnostics | Settings → Diagnostics | 14 OK, 1 warning (licence server not configured, before configuration) |

## Negative scenarios covered (§14.2)

Access to another customer's design (read, write) · direct download of another customer's file ·
reference to another customer's image · direct access to the private folder (403) · price sent by the browser
(ignored) · request without the anti-CSRF header (403) · PHP disguised as PNG · SVG with a script · PNG+PHP polyglot
(payload removed by re-encoding) · disallowed font · unknown zone · CSS injection in a colour ·
non-finite numbers · duplicate IDs · too many objects · stale revision (409) · print file with
wrong dimensions · cart without print files · variation of another product · modifying a
snapshot (409) · user without the capability on admin screens · `admin-post` without signing in.

Licence: reusing a token on another install · second site · same install from
another address · 12 concurrent activations (separate processes) → 1 success · wrong secret · clone
with copied ID and secret · modified payload · signature from another key · `alg: none`,
`HS256` · public key used as an HMAC secret · issued in the future · revocation · tampered download
link or link for another file · malformed JSON · injection in `install_id`.

## Defects found and fixed during testing

1. **Licence service — "database is locked" under concurrency**: a `SELECT` with an unclosed cursor
   kept an SQLite read transaction open; the next write failed immediately in WAL mode.
   The first concurrency test (through PHP's built-in HTTP server, which serialises requests) did not
   reveal it; it was replaced with 12 truly concurrent processes. Fix: `Database::one()`
   / `scalar()` always close the cursor.
2. **"Customise" button missing on block themes**: the template is rendered before
   `wp_enqueue_scripts`; boot data is now prepared on demand.
3. **DPI shown as 299 instead of 300** (truncation): rounding fixed.
4. **WordPress 6.7+ notice** about loading translations too early: moved to `init`.
5. **False-positive update test**: the tampered package was rejected because of a local URL,
   not the integrity check; the dev environment now explicitly allows the local host
   and the test really verifies the SHA-256.

## Not covered to date

Browser tests of the studio (interaction, WebGL, real export on mobile) · classic checkout ·
multi-theme/plugin compatibility · measured performance · external security audit.
