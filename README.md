# PODStudio 3D

**2D/3D product customizer for WooCommerce.** Your customers create their design right on the
product photo, see it in 3D, then add it to the cart. With each order you receive a transparent
300 DPI PNG print file for every print area.

**[Try the live demo →](https://awiidev.github.io/podstudio-3d/)** (a mug, no sign-up; everything stays in your browser)

> **100% free, offered by AwiiDev.** PODStudio 3D is not for sale: if someone charged you for it,
> you paid for a free product. The official version is a free download from the
> [Releases](https://github.com/AwiiDev/podstudio-3d/releases/latest) page, with the
> [documentation](https://awiidev.site/docs/podstudio-3d).

![The studio: 2D editor with a live 3D preview of the mug](docs/screenshots/studio-2d.webp)

## What the studio does

- **On the real photo.** The design follows the folds, shadows and colour of the selected variant.
- **Full editor.** Styled text, fonts, uploaded images, 5,879 icons, emojis, QR codes, shapes, layers and 27 ready-made templates.
- **3D preview.** A modelled mug, 360° rotation of garments from photos, or your own GLB model.
- **Print-ready files.** One transparent PNG per area, at real size, checked (resolution, overflow) and attached to the order.
- **Pricing by technique.** DTF, DTG, embroidery, screen printing, vinyl… per cm², per colour or per stitch, with quantity discounts. The price is always recalculated on the server.
- **Native WooCommerce.** Simple and variable products, cart, orders, dashboard and settings in the admin.
- **Mobile.** The studio takes the full screen and the tools move to bottom panels.

| 3D preview | On mobile | What the shop receives |
|---|---|---|
| ![Mug in 3D](docs/screenshots/mug-3d.webp) | ![Studio on mobile](docs/screenshots/mobile.webp) | ![Order summary with print file](docs/screenshots/recapitulatif.webp) |

The plugin is written in English and ships with a French translation. Other languages can be added from the `.pot` file.

## Install it on your shop

1. Download `podstudio-3d-<version>.zip` from the [Releases](https://github.com/AwiiDev/podstudio-3d/releases/latest) page.
2. In WordPress: **Plugins → Add New → Upload Plugin**, choose the ZIP, then **Activate**.
3. Edit a product, open the **PODStudio** tab and tick **"Enable customization"**.

No licence key is needed. The full guide (views, print areas, techniques, pricing in DA,
360° rotation) is at [awiidev.site/docs/podstudio-3d](https://awiidev.site/docs/podstudio-3d).

Need help installing or configuring it? **AwiiDev** can take care of it, from Algiers.

- WhatsApp: [+213 660 90 51 35](https://wa.me/213660905135?text=Hello%20AwiiDev%2C%20I%27m%20interested%20in%20PODStudio%203D.)
- Website: [awiidev.site](https://awiidev.site)
- Facebook: [facebook.com/awiidev](https://facebook.com/awiidev)

---

## For developers

```
POD/
├── podstudio-3d/            WordPress plugin (PHP 8.2+)
│   ├── podstudio-3d.php     Entry point
│   ├── includes/            PHP code (PODStudio\… namespace)
│   ├── admin/               Admin JS/CSS
│   ├── studio/              Customer studio: React + TypeScript + Konva + Three.js (Vite)
│   ├── assets/build/        Compiled studio (generated, not versioned)
│   ├── languages/           .pot, fr_FR (.json source → generated .l10n.php/.po)
│   ├── tests/               PHP unit tests, HTTP integration, shared fixtures
│   └── tools/               i18n, ZIP build
├── license-server/          Licence service (PHP 8.2 + SQLite/MySQL, Ed25519)
├── demo/                    Static demo (GitHub Pages): the real studio, with the server simulated in the browser
├── tools/build-demo.mjs     Copies the compiled studio into demo/studio
└── docs/                    Architecture, security, limitations, tests, 3D models
```

Requirements: WordPress 6.5+, WooCommerce, PHP 8.2+ with GD or Imagick (`sodium` recommended), Node 20+ to build the studio.

### Local setup

1. Copy or symlink `podstudio-3d/` into `wp-content/plugins/` of a local WordPress with WooCommerce.
2. Build the studio:

   ```bash
   cd podstudio-3d/studio
   npm install
   npm run build          # or: npm run dev (rebuilds on every save)
   ```

3. Activate the plugin, then tick "Enable customization" in a product's PODStudio tab.

Since version 0.2.0, the studio works on every site without a licence. The licence client and
`license-server/` remain in the code for optional services (updates from a server).

### Tests

```bash
php podstudio-3d/tests/php/run.php                                  # PHP unit tests (schema, validation, pricing, tokens)
cd podstudio-3d/studio && npx vitest run                            # TS unit tests (same cases as PHP)
php podstudio-3d/tests/integration/rest-flow.php http://localhost/<site> product/<product>
php license-server/tests/run.php                                    # licence service (HTTP + concurrency)
```

Results and scope: [docs/TESTING.md](docs/TESTING.md). Status of each phase: [docs/STATUS.md](docs/STATUS.md).

### Static demo

```bash
cd podstudio-3d/studio && npm ci && npm run build && cd ../..
node tools/build-demo.mjs
cd demo && python -m http.server 8080      # then http://localhost:8080
```

The [.github/workflows/pages.yml](.github/workflows/pages.yml) workflow does the same on every push to `main` and publishes `demo/` to GitHub Pages.

### Build the installable ZIP

```bash
cd podstudio-3d/studio && npm ci && npm run build && cd ../..
php podstudio-3d/tools/build-zip.php     # → dist/podstudio-3d-<version>.zip
```

The licence server's private keys stay in `license-server/var/`, which is never versioned.

## Licence

GPL-2.0-or-later, like WordPress. See [LICENSE](LICENSE). The demo emojis come from
[Fluent Emoji](https://github.com/microsoft/fluentui-emoji) (MIT) and the Anton font is under the SIL OFL.

© AwiiDev
