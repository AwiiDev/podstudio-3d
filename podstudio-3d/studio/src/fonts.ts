// Bundled fonts (SIL Open Font License 1.1, via Fontsource). Must match Settings::FONTS in PHP:
// the server rejects any other family. Imported here so Vite emits the @font-face CSS and woff2 files;
// they load into the main document (not the shadow root), which is where @font-face must live.

import '@fontsource/inter/latin-400.css';
import '@fontsource/inter/latin-700.css';
import '@fontsource/inter/latin-400-italic.css';
import '@fontsource/oswald/latin-400.css';
import '@fontsource/oswald/latin-700.css';
import '@fontsource/bebas-neue/latin-400.css';
import '@fontsource/roboto-slab/latin-400.css';
import '@fontsource/roboto-slab/latin-700.css';
import '@fontsource/pacifico/latin-400.css';
import '@fontsource/permanent-marker/latin-400.css';
import '@fontsource/lobster/latin-400.css';
import '@fontsource/playfair-display/latin-400.css';
import '@fontsource/playfair-display/latin-700.css';
import '@fontsource/playfair-display/latin-400-italic.css';

export const FONTS = ['Inter', 'Oswald', 'Bebas Neue', 'Roboto Slab', 'Pacifico', 'Permanent Marker', 'Lobster', 'Playfair Display'] as const;

let custom: string[] = [];

/** Loads the merchant's fonts into the page (they must live in the main document, not the shadow root). */
export function registerCustomFonts(fonts: { family: string; css: string }[] = []): void {
  custom = fonts.map((f) => f.family);
  for (const f of fonts) {
    if (document.querySelector(`link[data-podstudio-font="${CSS.escape(f.family)}"]`)) continue;
    const link = document.createElement('link');
    link.rel = 'stylesheet';
    link.href = f.css;
    link.dataset.podstudioFont = f.family;
    document.head.appendChild(link);
  }
}

/** Bundled fonts first, then the shop's own fonts. */
export function allFonts(): string[] {
  return [...FONTS, ...custom];
}
