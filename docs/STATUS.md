# Progress against the specification

Legend: ✅ done and tested · 🟡 done, not verified in real conditions, or partial · ⬜ not started

## MVP flow (§18)

| Step | Status |
|---|---|
| 1. Installation on WordPress | ✅ |
| 2. Activation of a valid licence | ✅ service + client tested together |
| 3. Product setup (T-shirt, cap, mug, sweatshirt, tote, poster, phone case…) | ✅ types, photo views, visual print frame |
| 4. Creating a design **directly on the real product photo** | ✅ tested in Chromium (desktop + mobile) |
| 5. Realistic preview | ✅ photo (folds, shadows, clipping, tint) · ✅ exact 3D mug · 🟡 AI 3D (mechanism tested with the simulator) |
| 6. Print file export | ✅ |
| 7. Add to cart | ✅ server-side price, immutable snapshot, photorealistic preview |
| 8. Order creation | ✅ block checkout, classic storage and HPOS |
| 9. Viewing in the admin | ✅ |
| 10. Sending to a provider or manual export | ✅ manual export · ⬜ POD connectors |

## Phases (§16)

| Phase | Status | Remaining |
|---|---|---|
| 0 — Research and architecture | 🟡 | Konva/Fabric comparative prototype, costed competitive study |
| 1 — Foundations | ✅ | — |
| 2 — 2D editor | ✅ / 🟡 | Done: layers, text, 3D/neon/shadow/glow/double-outline effects, curved text, gradients, 8 styles, **27 templates × 10 palettes**, **5,879 icons** with search, **QR codes**, **image filters** (B&W, sepia, negative, duotone, brightness, contrast), **images cropped to shapes**, **Google Fonts (1,950) and uploaded fonts**, merchant templates (created from a design, pack import/export), **groups, distribution, copy/paste style, alignment guides between objects, freehand drawing, lines and arrows, recent colours and eyedropper**. **3,240 text styles** (58 recipes × 30 palettes × fonts), **224 ready-made phrases** by occasion (FR/EN), **1,594 Fluent 3D and flat emojis** (MIT, installed from the admin). Remaining: licensed clipart library |
| 3 — 3D and realism | ✅ / 🟡 | Done: live realistic photo rendering, **true 360° rotation in WebGL** (body reconstructed row by row from the silhouettes, torso + sleeves, textures from the real photos; the design wraps around the body by arc length and also appears on the other faces in the 2D editor), **360° sequence of real photos** (24 to 72 photos: every angle is a real photo), **automatic splitting of a sheet of views** (+ mirror for the opposite side), projection onto any model, exact mug, AI model, **direct editing on the 3D model** (select and drag). The 3D hull reconstructed from silhouettes was removed (rendering judged unrealistic). Remaining: test with real Meshy/Stability keys and real studio photos; scaling and rotation directly in 3D |
| 4 — WooCommerce and production | ✅ | **Pricing by technique** (DTF, DTG, screen printing, embroidery, vinyl, sublimation, patch, engraving, UV — editable): price per cm², tiers, colours, embroidery stitches, setup, minimum, quantity discounts, production limits; identical calculation in the studio and on the server. Remaining: test the classic checkout |
| 5 — AI | ✅ / 🟡 | Done and tested with the simulator: generation, background removal, ×4 upscaling, product photo cut-out, 3D from photos, quotas, costs, server-side keys. Remaining: **a trial with your real keys** (Stability, remove.bg, OpenAI and Meshy adapters written but never called for real) |
| 6 — POD connectors | ⬜ | Contract ready (`ProviderInterface`); Printful/Printify to be developed in a sandbox |
| 7 — Hardening | 🟡 | External audit, multi-theme compatibility, production key, Envato validation |

## What is needed from you

1. **Studio photos of the product** (front, back, sides; plain background or transparent PNG): the rendering quality depends
   directly on them. The current demo photo is a free, creased photo used only for testing.
2. **API keys** for the AI providers you choose (Settings → AI), to enable and validate real calls.
3. For a rotation **with no distortion at all**, choose on the product page (PODStudio → "3D rotation / 360°"):
   a **sequence of 24 to 72 real photos**, a **ready GLB 3D file**, or — optionally — a **Meshy or Stability key**
   entered directly in that block to generate the model from the photos. Without any of these, the rotation is
   reconstructed from the 4 view photos ("Automatic" always picks the best available source).
