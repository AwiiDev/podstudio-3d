# Known limitations (v0.2.0-dev)

## Realism

- The realistic photo rendering (folds, shadows, displacement, tint) is computed from **the supplied photo**: its quality
  depends on the photo. Ideal: studio photo, white or light product, plain background or transparent PNG, soft lighting.
- Background detection without AI: flood fill from the edges + largest connected object. Works on plain backgrounds;
  on a busy background, or a product the same colour as the background, use "Remove background (AI)" or a transparent PNG.
- Variant tinting applies to photos of light-coloured products. For a product that is already coloured, turn off
  "Tint photos" and supply one photo per colour (not supported yet: one photo per view today).
- Photos served by a CDN without CORS headers: shown without realism effects (the browser forbids reading the pixels).
- **AI 3D**: models generated from photos (Meshy, Stability SF3D) are good but not perfect on
  garments (invented folds, approximate back). The 2D photo rendering remains the most faithful. No real call has been
  made yet: the full mechanism (job, waiting, GLB, media library, projection) was tested with the simulated provider.
- The 3D T-shirt generated in code now only appears when a T-shirt has neither a photo nor a model.
- **360° with 4 photos**: the angles between two photos are reconstructed (body as ellipses per row, sleeves as
  half-tubes). Faithful at the 4 photographed angles, approximate in between (folds, sleeves, side photos taken at
  three-quarter angle). Zero distortion: a 360° sequence of 24 to 72 real photos, a GLB model or AI generation.
- 360° sequence: the photos must come from the same fixed camera (same framing); the displayed angle jumps from photo
  to photo (no interpolation).
- The wrapped design follows a reconstructed shape: exact placement on the sides can differ by a few mm.
- Splitting a sheet of views: designed for mockup sheets on a plain or checkerboard background; views that
  touch or overlap must be separated by hand.

## AI

- **Stability AI, remove.bg, OpenAI and Meshy adapters: never called with a real key**. Use "Test connections"
  and then try each operation before opening them to customers.
- The costs shown are estimates entered by the merchant, not invoices.
- Image generation alone does not prevent counterfeiting: configurable list of forbidden words and the providers'
  content rules.

## Studio

- No clipart library (no resource with a verified licence); the 5,879 Tabler icons (MIT) take its place.
- Groups: one level only (no group inside a group). Freehand drawing limited to 4,000 points per stroke.
- The eyedropper uses the EyeDropper API: Chrome and Edge only (the button is hidden elsewhere).
- 3D emojis: 256 px images, sharp up to ~4 cm (warning beyond that; flat vector style recommended).
  Emoji search by English name only.
- Embroidery stitches estimated from the covered area: a digitiser's quote remains more accurate.
- Curved text: editing happens in the panel (no direct editing on the canvas for curved text).
- SVG not accepted. Pinch-zoom not supported on mobile.

## Print files

- Generated in the browser; the server checks format, dimensions and ratio and hashes the file, but cannot
  prove that the content matches the document. Canvas limit (~16.7 Mpx on iOS): reduced resolution is reported.
- Glow/neon/shadow effects produce semi-transparency: validate with the printer (DTG/DTF).
- RGB PNG only: no CMYK, no PDF.

## Commerce and compatibility

- No Printful/Printify connector (manual ZIP export + manifest).
- Tested on: WordPress 7.1.3 fr_FR, WooCommerce 11.2.1, PHP 8.2, MariaDB 10.4, Apache/XAMPP on Windows, the
  Twenty Twenty-Five theme, block checkout, classic and HPOS orders, Chromium (desktop 1440 px and mobile 390 px).
  Not tested: classic checkout, other themes, real Safari/Firefox, WPML/Polylang, caching, CDN, nginx.

## Licence

- Envato verification not tested against the real API. Service administration through the CLI only.
