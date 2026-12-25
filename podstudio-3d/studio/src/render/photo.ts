// Photo realism engine. From a real product photo it derives, once per photo:
// - a silhouette mask (alpha channel, or background removed by flood fill from the borders),
// - shadow and highlight maps from the fabric's luminance (folds, seams, grain),
// - a displacement field so prints bend with the folds in the final mockup,
// and per variant colour a recoloured product image. Prints are composited with these maps so they
// look printed on the fabric rather than pasted on top.

export interface ProductPhoto {
  width: number;
  height: number;
  source: HTMLCanvasElement;
  mask: HTMLCanvasElement;
  shadow: HTMLCanvasElement;
  highlight: HTMLCanvasElement;
  /** Horizontal and vertical displacement in pixels (working resolution), per pixel. */
  dispX: Float32Array;
  dispY: Float32Array;
  /** Bounding box of the product inside the photo, in fractions. */
  bbox: { x: number; y: number; w: number; h: number };
  /** Median luminance of the product (0..1): light garments are tinted, dark ones keep their colour. */
  baseLuminance: number;
  /** Silhouette opacity per pixel (0..255). */
  alpha: Uint8ClampedArray;
  /**
   * Realism maps packed for the GPU, RGBA per pixel: shadow strength, highlight strength, and the fold
   * displacement (x, y) stored as 128 + 4 × pixels.
   */
  maps: Uint8Array;
}

import { computeMaps, type PhotoMaps } from './photoMaps';

const MAX_SIDE = 1600;
const cache = new Map<string, Promise<ProductPhoto>>();
// Keyed by the photo object itself: two different photos can share size and luminance (e.g. a view and
// its mirror), so any key derived from their properties would collide.
const tintCache = new WeakMap<ProductPhoto, Map<string, HTMLCanvasElement>>();

function canvas(w: number, h: number): HTMLCanvasElement {
  const c = document.createElement('canvas');
  c.width = w;
  c.height = h;
  return c;
}

function loadImage(url: string): Promise<HTMLImageElement> {
  return new Promise((resolve, reject) => {
    const img = new Image();
    img.crossOrigin = 'anonymous';
    img.decoding = 'async';
    img.onload = () => resolve(img);
    img.onerror = () => reject(new Error('photo'));
    img.src = url;
  });
}

export function loadProductPhoto(url: string): Promise<ProductPhoto> {
  let p = cache.get(url);
  if (!p) {
    // Cross-origin photo without CORS headers: pixels cannot be read, so show it without realism maps.
    p = loadImage(url).then((img) => analyse(img).catch(() => plain(img)));
    p.catch(() => cache.delete(url));
    cache.set(url, p);
  }
  return p;
}

const SPIN_SIDE = 900;
const SPIN_CACHE = 12;
const spinCache = new Map<string, Promise<ProductPhoto>>();

/**
 * A frame of a 360° photo sequence: analysed at a smaller size, and only the most recent frames are kept,
 * since a sequence can have 72 photos.
 */
export function loadSpinPhoto(url: string): Promise<ProductPhoto> {
  let p = spinCache.get(url);
  if (p) {
    // Most recently used last.
    spinCache.delete(url);
    spinCache.set(url, p);
    return p;
  }
  p = loadImage(url).then((img) => analyse(img, SPIN_SIDE).catch(() => plain(img)));
  p.catch(() => spinCache.delete(url));
  spinCache.set(url, p);
  while (spinCache.size > SPIN_CACHE) spinCache.delete(spinCache.keys().next().value!);
  return p;
}

/** Downloads the frames ahead of time (decoding and analysis happen when a frame is shown). */
export function preloadImages(urls: string[]): void {
  for (const url of urls) {
    const img = new Image();
    img.crossOrigin = 'anonymous';
    img.src = url;
  }
}

async function analyse(img: HTMLImageElement, maxSide = MAX_SIDE): Promise<ProductPhoto> {
  const scale = Math.min(1, maxSide / Math.max(img.naturalWidth, img.naturalHeight));
  const w = Math.max(1, Math.round(img.naturalWidth * scale));
  const h = Math.max(1, Math.round(img.naturalHeight * scale));
  const source = canvas(w, h);
  const sctx = source.getContext('2d', { willReadFrequently: true })!;
  sctx.drawImage(img, 0, 0, w, h);
  const px = sctx.getImageData(0, 0, w, h).data;
  const n = w * h;

  const m = await mapsFor(px, w, h);
  const alpha = m.alpha;
  const layer = (values: Uint8ClampedArray, white: boolean) => {
    const c = canvas(w, h);
    const ctx = c.getContext('2d')!;
    const data = ctx.createImageData(w, h);
    for (let i = 0; i < n; i++) {
      if (white) data.data[i * 4] = data.data[i * 4 + 1] = data.data[i * 4 + 2] = 255;
      data.data[i * 4 + 3] = values[i];
    }
    ctx.putImageData(data, 0, 0);
    return c;
  };
  const shadow = layer(m.shadow, false);
  const highlight = layer(m.highlight, true);
  const mask = layer(alpha, true);

  // Keep the original pixels but drop the removed background.
  sctx.globalCompositeOperation = 'destination-in';
  sctx.drawImage(mask, 0, 0);
  sctx.globalCompositeOperation = 'source-over';

  return {
    width: w,
    height: h,
    source,
    mask,
    shadow,
    highlight,
    dispX: m.dispX,
    dispY: m.dispY,
    bbox: m.bbox,
    baseLuminance: m.median,
    alpha,
    maps: m.maps,
  };
}

function plain(img: HTMLImageElement): ProductPhoto {
  const scale = Math.min(1, MAX_SIDE / Math.max(img.naturalWidth, img.naturalHeight));
  const w = Math.max(1, Math.round(img.naturalWidth * scale));
  const h = Math.max(1, Math.round(img.naturalHeight * scale));
  const source = canvas(w, h);
  source.getContext('2d')!.drawImage(img, 0, 0, w, h);
  const mask = canvas(w, h);
  const mctx = mask.getContext('2d')!;
  mctx.fillStyle = '#fff';
  mctx.fillRect(0, 0, w, h);
  const maps = new Uint8Array(w * h * 4);
  for (let i = 0; i < w * h; i++) maps[i * 4 + 2] = maps[i * 4 + 3] = 128;
  return { width: w, height: h, source, mask, shadow: canvas(w, h), highlight: canvas(w, h), dispX: new Float32Array(w * h), dispY: new Float32Array(w * h), bbox: { x: 0, y: 0, w: 1, h: 1 }, baseLuminance: 0, alpha: new Uint8ClampedArray(w * h).fill(255), maps };
}






/**
 * The product photo in the variant colour. Light photos are recoloured (multiply keeps the folds);
 * a photo whose product is already dark is returned as is.
 */
export function tintedPhoto(photo: ProductPhoto, color: string | null): HTMLCanvasElement {
  if (!color || photo.baseLuminance < 0.45) return photo.source;
  let perPhoto = tintCache.get(photo);
  if (!perPhoto) {
    perPhoto = new Map();
    tintCache.set(photo, perPhoto);
  }
  const hit = perPhoto.get(color);
  if (hit) return hit;
  const c = canvas(photo.width, photo.height);
  const ctx = c.getContext('2d')!;
  ctx.drawImage(photo.source, 0, 0);
  ctx.globalCompositeOperation = 'multiply';
  ctx.fillStyle = color;
  ctx.fillRect(0, 0, c.width, c.height);
  // Dark colours lose too much texture with a pure multiply: lift the fabric's highlights back.
  ctx.globalCompositeOperation = 'source-atop';
  ctx.globalAlpha = 0.35;
  ctx.drawImage(photo.highlight, 0, 0);
  ctx.globalAlpha = 1;
  ctx.globalCompositeOperation = 'destination-in';
  ctx.drawImage(photo.mask, 0, 0);
  perPhoto.set(color, c);
  return c;
}

/**
 * Bends a print (already placed in photo pixel space) along the fabric folds, then shades and clips it.
 * `print` must have the photo's working size.
 */
export function compositePrint(photo: ProductPhoto, print: HTMLCanvasElement): HTMLCanvasElement {
  const { width: w, height: h } = photo;
  const src = print.getContext('2d', { willReadFrequently: true })!.getImageData(0, 0, w, h).data;
  const out = canvas(w, h);
  const octx = out.getContext('2d')!;
  const dst = octx.createImageData(w, h);
  for (let y = 0; y < h; y++) {
    for (let x = 0; x < w; x++) {
      const i = y * w + x;
      const sx = Math.min(w - 1, Math.max(0, Math.round(x - photo.dispX[i])));
      const sy = Math.min(h - 1, Math.max(0, Math.round(y - photo.dispY[i])));
      const j = (sy * w + sx) * 4;
      dst.data[i * 4] = src[j];
      dst.data[i * 4 + 1] = src[j + 1];
      dst.data[i * 4 + 2] = src[j + 2];
      dst.data[i * 4 + 3] = src[j + 3];
    }
  }
  octx.putImageData(dst, 0, 0);
  octx.globalCompositeOperation = 'source-atop';
  octx.drawImage(photo.shadow, 0, 0);
  octx.drawImage(photo.highlight, 0, 0);
  octx.globalCompositeOperation = 'destination-in';
  octx.drawImage(photo.mask, 0, 0);
  return out;
}

// ---------------------------------------------------------------- Worker

let worker: Worker | null | undefined;
let nextJob = 0;
const jobs = new Map<number, { resolve: (m: PhotoMaps) => void; px: Uint8ClampedArray; w: number; h: number }>();

/** Finishes the pending jobs on the main thread (worker unavailable). */
function drainInline(): void {
  for (const [id, job] of jobs) {
    jobs.delete(id);
    job.resolve(computeMaps(job.px, job.w, job.h));
  }
}

/** Runs the pixel analysis in a worker so the editor stays responsive (inline if workers are unavailable). */
function mapsFor(px: Uint8ClampedArray, w: number, h: number): Promise<PhotoMaps> {
  if (worker === undefined) {
    try {
      worker = new Worker(new URL('./photoWorker.ts', import.meta.url), { type: 'module' });
      worker.onmessage = (e: MessageEvent<{ id: number; maps: PhotoMaps }>) => {
        jobs.get(e.data.id)?.resolve(e.data.maps);
        jobs.delete(e.data.id);
      };
      // A worker that cannot start (e.g. blocked by a security policy).
      worker.onerror = () => {
        worker = null;
        drainInline();
      };
    } catch {
      worker = null;
    }
  }
  if (!worker) return Promise.resolve(computeMaps(px, w, h));
  const id = ++nextJob;
  return new Promise((resolve) => {
    // The worker receives its own copy; this one is kept in case it has to be done here after all.
    jobs.set(id, { resolve, px, w, h });
    worker!.postMessage({ id, px: px.slice(), w, h });
  });
}
