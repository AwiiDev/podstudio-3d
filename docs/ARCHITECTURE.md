# Architecture

## Overview

```
Browser (product page)                        WordPress / WooCommerce                         Licence service
──────────────────────                        ───────────────────────                         ───────────────
loader.js (2 KB) ── click ─► studio (lazy)    REST podstudio/v1 ─► DesignService              /v1/activate
  Shadow DOM, React                             │  DesignDocument (schema + validation)         /v1/refresh
  2D editor (Konva)     ── autosave PUT ──►     │  Pricing (server-side price)                  /v1/deactivate
  3D preview (Three.js)                         │  FileStore (private storage)                  /v1/update-check
  Print file            ── PNG per zone ──►     │                                               /v1/download (signed link)
  rendering                                     ├─ CartIntegration (price, snapshot)
                        ── /cart ──►            ├─ OrderIntegration (order CRUD, HPOS)         LicenseManager ◄─ Ed25519 token
                                                ├─ ProductionQueue (Action Scheduler)          Updater (SHA-256)
                                                └─ Admin (dashboard, designs, settings)
```

## PHP modules (`podstudio-3d/includes`)

| Folder | Role |
|---|---|
| `Install/` | Tables (`dbDelta`), capabilities, scheduled tasks |
| `Security/` | `Capabilities` (`podstudio_manage`), `Ownership` (user owner or guest cookie), `RateLimiter` |
| `Storage/` | `FileStore` (private files, image validation, re-encoding, authorised streaming), `Cleanup` (retention) |
| `Designs/` | `DesignDocument` (v1 schema, normalisation, quality checks), `DesignRepository` (persistence), `DesignService` (use cases) |
| `Products/` | `ProductConfig` (zones, fees, model, colours), `Pricing` |
| `Rest/` | `podstudio/v1` routes |
| `Woo/` | Cart and orders |
| `Production/` | Asynchronous preparation of production files, `ProviderInterface` contract |
| `License/` | `TokenVerifier` (Ed25519), `LicenseManager`, `Updater` |
| `AI/` | `AiSettings` (provider per operation, server-side keys, quotas, costs), `AiService` (asynchronous Action Scheduler jobs + lazy execution, result storage), `AiRest`, `Providers/` (Stability, remove.bg, OpenAI, Meshy, dev simulator), `GlbWriter` |
| `Admin/` | Menus, design list, design page, diagnostics, downloads, order screen |
| `Frontend/` | `StudioLoader` (conditional loading, boot data), `StudioStrings` (i18n, generated) |

## Data model

| Table | Content |
|---|---|
| `podstudio_designs` | public `uuid`, product/variation, owner (`owner_user_id` or hash of the guest token), `status`, `revision`, `document` (JSON), `validation`, `pricing`, `order_id` |
| `podstudio_files` | Uploads, previews, print files: generated relative path, verified MIME type, dimensions, `sha256`, design revision |
| `podstudio_design_assets` | Images referenced by each design (used for retention) |
| `podstudio_audit_log` | Admin actions and licence events (no secrets) |

Design lifecycle: `draft` (editable, autosave with optimistic revision) → `snapshot` (immutable
copy created when added to the cart, carries the print files) → `ordered` (linked to an order,
never purged automatically) → `archived`.

## Design document (v1 schema)

Physical units: millimetres in the zone's coordinate system; `(x, y)` is the object's **centre**,
`rotation` in degrees around the centre. Types: `text`, `image` (UUID reference to an uploaded
file + crop as fractions), `rect`, `ellipse`, `triangle`, `star`. The server rebuilds the
document from an allow-list of fields (everything else is ignored), and rejects fonts not on the
list, invalid colours, unknown zones, duplicate IDs and non-finite numbers.
The same set of cases (`tests/fixtures/validation-cases.json`) runs through the PHP validator and its
TypeScript mirror, so the warnings shown live match the server's.

## Realism (studio)

- `render/photo.ts`: analysis of a product photo (silhouette, shadow/highlight maps, displacement field,
  per-variant tint), cached.
- `editor/Canvas2D.tsx`: in photo mode, the scene is the product photo; the design is drawn, then shaded
  (`source-atop`) and clipped to the silhouette (`destination-in`) live.
- `render/mockup.ts`: final mockup (print displaced along the folds), used by the realistic preview and the cart.
- `viewer/engine.ts`: exact mug, real or AI GLB with per-view projection (`projectionFor`), stylised T-shirt as a last resort.
- `render/nodes.ts`: layered text (effects, `TextPath` curves, gradients), identical on screen and in print.

## Separation required by §5.4

1. **Source document**: the JSON above (database).
2. **2D zone render**: `render/zoneRenderer.ts`, a single drawing function (`render/nodes.ts`)
   shared by the editor, the textures and the export.
3. **3D texture**: zone render at 512–1024 px applied as a decal (built-in model) or on the UVs
   of a named mesh (GLB).
4. **Production export**: zone render at `width_mm / 25.4 × DPI` (3543 × 4724 px for
   300 × 400 mm at 300 DPI), transparent PNG, uploaded per zone, verified and hashed by the server.

## Add-to-cart flow

1. Forced save (revision up to date) → 2. local checks (blocking / confirmed warnings) →
3. render and upload one PNG per used zone → 4. 3D preview (768 px) → 5. `POST /designs/{id}/cart`:
the server revalidates the document, checks that the files exist with the right dimensions for **this**
revision, computes the price, creates the snapshot and adds the line to the cart. The line price is
recalculated on every cart calculation from the snapshot and a product re-read from the database.

At checkout (classic **and** blocks): the line receives `_podstudio_design` and the snapshot moves
to `ordered`. When the order moves to `processing`/`completed`, an asynchronous action verifies the SHA-256 of each
file and writes a production manifest on the line. Sending to a POD provider will be a separate,
idempotent step (`Production/Providers/ProviderInterface.php`).

## REST API (`/wp-json/podstudio/v1`)

| Method | Route | Role |
|---|---|---|
| POST | `/designs` | Create a draft for a customisable product |
| GET | `/designs/{uuid}` | Read a design (owner or manager) |
| PUT | `/designs/{uuid}` | Save (expected `revision` → 409 on conflict) |
| POST | `/designs/{uuid}/renders` | Print file (`kind=print`, `zone`) or preview (`kind=preview`) |
| POST | `/designs/{uuid}/cart` | Validate, freeze and add to cart |
| POST | `/uploads` | Upload an image (PNG/JPEG/WebP, re-encoded) |
| GET | `/files/{uuid}` | Serve a private file after an access check |

Every route that changes data requires the `X-PODStudio-Request: 1` header; signed-in users
also send `X-WP-Nonce`. Ownership is checked on the record on every call;
"does not exist" and "not yours" return the same 404.

## Technical choices

- **Konva** rather than Fabric.js for the 2D editor: declarative model through react-konva, simple off-screen
  rendering (`toCanvas` with `pixelRatio`) for high-resolution exports. *No comparative prototype
  was built* (requested in phase 0); to do if an uncovered need appears (curved text, filters).
- **Three.js directly** (no React Three Fiber): explicit lifecycle, on-demand rendering and full release
  of GPU resources are easier to guarantee.
- **Shadow DOM** for the studio: the theme's CSS does not break the studio, and vice versa.
- **Print files rendered in the browser**: no server-side rendering engine (Imagick + fonts)
  to install on the merchant's host. The server checks format, dimensions and ratio, and hashes the file.
  Limitation: see [KNOWN-LIMITATIONS.md](KNOWN-LIMITATIONS.md).
- **Licences**: separate service, Ed25519, 14-day tokens, 7-day grace period on the plugin side.
