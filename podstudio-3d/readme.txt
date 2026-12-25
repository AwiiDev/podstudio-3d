=== PODStudio 3D ===
Contributors: awiidev
Requires at least: 6.5
Requires PHP: 8.2
Requires Plugins: woocommerce
Stable tag: 0.2.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

2D/3D product customization studio and print-on-demand production workflow for WooCommerce. 100% free, offered by AwiiDev.

== Description ==

Customers design their product (text, images, shapes, layers) in a 2D editor, preview it on a 3D model,
and add it to the cart. The price is computed on the server, the design is frozen with the cart line,
and print-ready PNG files (one per print area, at the configured DPI) are attached to the order.

* Works with simple and variable products, classic and block cart/checkout, HPOS.
* Assets load only on customizable product pages; the 3D engine loads when the studio opens.
* Customer files are stored privately and served only to their owner and shop managers.
* No external service is required for the core features.

PODStudio 3D is 100% free. It is offered by AwiiDev and is not for sale: if someone charged you for it,
the official version is free at https://awiidev.site/docs/podstudio-3d
(source code: https://github.com/AwiiDev/podstudio-3d).

== Installation ==

1. Upload the plugin and activate it (WooCommerce must be active). No licence key is needed.
2. Edit a product → "PODStudio" tab → enable customization → load the views for the product type → adjust print areas.
3. PODStudio → Settings → Techniques & prices: set your print techniques and prices.
4. PODStudio → Settings → Diagnostics: every line should be OK.

Full guide: https://awiidev.site/docs/podstudio-3d

== Third-party components ==

React, React DOM (MIT) · Konva, react-konva (MIT) · three.js (MIT) · Zustand (MIT) ·
Tabler Icons 3.31 — 5,879 icons (MIT, https://tabler.io/icons) · qrcode-generator (MIT) ·
Fonts imported by the merchant from Google Fonts are downloaded and self-hosted (open licences, mostly SIL OFL) ·
Fonts: Inter, Oswald, Bebas Neue, Roboto Slab, Pacifico, Permanent Marker, Lobster, Playfair Display
(SIL Open Font License 1.1, via Fontsource). The built-in T-shirt model is generated in code (no third-party asset).

== Changelog ==

= 0.2.0 =
* Free on every site: the studio no longer requires a licence.
* "100% free" notice after installation, with links to the documentation and the source code.
* Mobile studio top bar fits small screens; two missing French strings.

= 0.1.0 =
* First MVP build.
