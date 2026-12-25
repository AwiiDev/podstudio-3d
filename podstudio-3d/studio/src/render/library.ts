// Lazily loaded vector resources (icons) and per-object image processing (filters), shared by the editor
// and the off-screen renderers. Everything is cached; renderers call ensure*() before drawing.

import type { DesignObject, ImageObject } from '../types';
import qrcode from 'qrcode-generator';

type IconSet = Record<string, string>;
let outline: IconSet | null = null;
let filled: IconSet | null = null;
let loading: Promise<void> | null = null;

export function iconsLoaded(): boolean {
  return outline !== null && filled !== null;
}

export function loadIcons(): Promise<void> {
  loading ??= Promise.all([import('../generated/icons-outline.json'), import('../generated/icons-filled.json')]).then(([o, f]) => {
    outline = (o.default ?? o) as IconSet;
    filled = (f.default ?? f) as IconSet;
  });
  return loading;
}

export function iconPath(style: 'outline' | 'filled', name: string): string | null {
  return (style === 'filled' ? filled : outline)?.[name] ?? null;
}

export async function ensureIcons(objects: DesignObject[]): Promise<void> {
  if (objects.some((o) => o.type === 'icon')) await loadIcons();
}

// ---------------------------------------------------------------- QR codes

const qrCache = new Map<string, boolean[][]>();

/** Module matrix of a QR code (error correction M), cached by content. */
export function qrModules(data: string): boolean[][] {
  let m = qrCache.get(data);
  if (!m) {
    const qr = qrcode(0, 'M');
    qr.addData(data || ' ', 'Byte');
    qr.make();
    const n = qr.getModuleCount();
    m = Array.from({ length: n }, (_, r) => Array.from({ length: n }, (_, c) => qr.isDark(r, c)));
    if (qrCache.size > 50) qrCache.clear();
    qrCache.set(data, m);
  }
  return m;
}

// ---------------------------------------------------------------- Image filters

const filterCache = new Map<string, HTMLCanvasElement>();

function hex(c: string | undefined, fallback: [number, number, number]): [number, number, number] {
  const m = /^#([0-9a-f]{2})([0-9a-f]{2})([0-9a-f]{2})$/i.exec(c ?? '');
  return m ? [parseInt(m[1], 16), parseInt(m[2], 16), parseInt(m[3], 16)] : fallback;
}

export function hasFilter(o: ImageObject): boolean {
  return (o.filter && o.filter !== 'none') || !!o.brightness || !!o.contrast;
}

/**
 * Applies colour filters to the full-resolution source once, so prints keep every pixel.
 * Returns the original image when no filter is set.
 */
export function filteredImage(img: HTMLImageElement, o: ImageObject): HTMLImageElement | HTMLCanvasElement {
  if (!hasFilter(o)) return img;
  const key = [o.fileId, o.filter, o.filterColor1, o.filterColor2, o.brightness, o.contrast].join('|');
  const hit = filterCache.get(key);
  if (hit) return hit;
  const c = document.createElement('canvas');
  c.width = img.naturalWidth;
  c.height = img.naturalHeight;
  const ctx = c.getContext('2d', { willReadFrequently: true })!;
  ctx.drawImage(img, 0, 0);
  const data = ctx.getImageData(0, 0, c.width, c.height);
  const px = data.data;
  const b = ((o.brightness ?? 0) / 100) * 255;
  const k = Math.tan((((o.contrast ?? 0) / 100) * 0.95 + 1) * (Math.PI / 4)); // smooth contrast curve
  const d1 = hex(o.filterColor1, [30, 10, 80]);
  const d2 = hex(o.filterColor2, [255, 200, 60]);
  for (let i = 0; i < px.length; i += 4) {
    let r = px[i], g = px[i + 1], bl = px[i + 2];
    r = (r - 128) * k + 128 + b;
    g = (g - 128) * k + 128 + b;
    bl = (bl - 128) * k + 128 + b;
    const lum = 0.2126 * r + 0.7152 * g + 0.0722 * bl;
    switch (o.filter) {
      case 'grayscale':
        r = g = bl = lum;
        break;
      case 'sepia':
        [r, g, bl] = [lum * 1.07 + 20, lum * 0.95 + 10, lum * 0.75];
        break;
      case 'invert':
        [r, g, bl] = [255 - r, 255 - g, 255 - bl];
        break;
      case 'duotone': {
        const t = Math.min(1, Math.max(0, lum / 255));
        [r, g, bl] = [d1[0] + (d2[0] - d1[0]) * t, d1[1] + (d2[1] - d1[1]) * t, d1[2] + (d2[2] - d1[2]) * t];
        break;
      }
    }
    px[i] = r;
    px[i + 1] = g;
    px[i + 2] = bl;
  }
  ctx.putImageData(data, 0, 0);
  if (filterCache.size > 30) filterCache.clear();
  filterCache.set(key, c);
  return c;
}

// ---------------------------------------------------------------- Image masks

/** Draws the mask outline (w × h box) on a 2D context; used as a Konva clipFunc. */
export function maskPath(ctx: CanvasRenderingContext2D, mask: string, w: number, h: number): void {
  ctx.beginPath();
  switch (mask) {
    case 'circle':
      ctx.ellipse(w / 2, h / 2, w / 2, h / 2, 0, 0, Math.PI * 2);
      break;
    case 'rounded': {
      const r = Math.min(w, h) * 0.18;
      ctx.roundRect(0, 0, w, h, r);
      break;
    }
    case 'heart':
      ctx.moveTo(w / 2, h * 0.28);
      ctx.bezierCurveTo(w * 0.5, h * 0.05, 0, h * 0.02, 0, h * 0.34);
      ctx.bezierCurveTo(0, h * 0.62, w * 0.35, h * 0.78, w / 2, h);
      ctx.bezierCurveTo(w * 0.65, h * 0.78, w, h * 0.62, w, h * 0.34);
      ctx.bezierCurveTo(w, h * 0.02, w * 0.5, h * 0.05, w / 2, h * 0.28);
      break;
    case 'star':
      for (let i = 0; i < 10; i++) {
        const r = i % 2 === 0 ? 0.5 : 0.21;
        const a = (Math.PI * i) / 5 - Math.PI / 2;
        const x = w / 2 + Math.cos(a) * r * w;
        const y = h / 2 + Math.sin(a) * r * h * 1.05 + h * 0.03;
        if (i === 0) ctx.moveTo(x, y);
        else ctx.lineTo(x, y);
      }
      break;
    case 'hexagon':
      for (let i = 0; i < 6; i++) {
        const a = (Math.PI / 3) * i - Math.PI / 2;
        const x = w / 2 + (Math.cos(a) * w) / 2;
        const y = h / 2 + (Math.sin(a) * h) / 2;
        if (i === 0) ctx.moveTo(x, y);
        else ctx.lineTo(x, y);
      }
      break;
    case 'arch':
      ctx.moveTo(0, h);
      ctx.lineTo(0, w / 2);
      ctx.arc(w / 2, w / 2, w / 2, Math.PI, 0);
      ctx.lineTo(w, h);
      break;
    default:
      ctx.rect(0, 0, w, h);
  }
  ctx.closePath();
}
