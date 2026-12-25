// Emoji library (Microsoft Fluent Emoji, MIT), installed by the merchant and served from their site.
// 3D style: 256 px pictures; flat style: vector drawings, rasterised at the size they are printed.

import type { DesignObject } from '../types';

export type EmojiStyle = '3d' | 'flat';
/** [name, category index, 3D file code points or ""] */
export type EmojiEntry = [string, number, string];

export interface EmojiManifest {
  categories: string[];
  size: number;
  emojis: EmojiEntry[];
}

/** Pixel size of the 3D pictures (the flat style is vector). */
export const EMOJI_3D_PX = 256;
/** Size the flat SVGs are given, so they stay sharp when drawn large. */
const FLAT_PX = 1024;

let config: { base: string; manifest: string } | null = null;
let manifest: Promise<EmojiManifest> | null = null;
const flat = new Map<number, Promise<Record<string, string>>>();
const images = new Map<string, HTMLImageElement>();
const pending = new Map<string, Promise<HTMLImageElement | null>>();

export function configureEmoji(c: { base: string; manifest: string } | null | undefined): void {
  config = c ?? null;
}

export function emojiAvailable(): boolean {
  return config !== null;
}

export function loadEmojiManifest(): Promise<EmojiManifest> {
  if (!config) return Promise.reject(new Error('emoji'));
  manifest ??= fetch(config.manifest).then((r) => {
    if (!r.ok) throw new Error('emoji');
    return r.json() as Promise<EmojiManifest>;
  });
  manifest.catch(() => (manifest = null));
  return manifest;
}

/** SVG bodies of one category (flat style). */
export function flatCategory(index: number): Promise<Record<string, string>> {
  let p = flat.get(index);
  if (!p && config) {
    p = fetch(`${config.base}/flat/${index}.json`).then((r) => r.json() as Promise<Record<string, string>>);
    p.catch(() => flat.delete(index));
    flat.set(index, p);
  }
  return p ?? Promise.resolve({});
}

export function emoji3dUrl(codepoints: string): string {
  return `${config?.base}/3d/${codepoints}.webp`;
}

export function flatDataUrl(body: string, size: number): string {
  const svg = `<svg xmlns="http://www.w3.org/2000/svg" width="${FLAT_PX}" height="${FLAT_PX}" viewBox="0 0 ${size} ${size}">${body}</svg>`;
  return 'data:image/svg+xml;charset=utf-8,' + encodeURIComponent(svg);
}

function load(src: string): Promise<HTMLImageElement> {
  return new Promise((resolve, reject) => {
    const img = new Image();
    img.crossOrigin = 'anonymous';
    img.onload = () => resolve(img);
    img.onerror = () => reject(new Error('emoji'));
    img.src = src;
  });
}

/** The picture of an emoji if already loaded (synchronous, for renderers). */
export function emojiImage(name: string, style: EmojiStyle): HTMLImageElement | null {
  return images.get(style + ':' + name) ?? null;
}

/** Loads the picture of an emoji; 3D falls back to flat for the few emojis without a 3D version. */
export function loadEmojiImage(name: string, style: EmojiStyle): Promise<HTMLImageElement | null> {
  const key = style + ':' + name;
  const hit = images.get(key);
  if (hit) return Promise.resolve(hit);
  let p = pending.get(key);
  if (!p) {
    p = (async () => {
      const m = await loadEmojiManifest();
      const entry = m.emojis.find((e) => e[0] === name);
      if (!entry) return null;
      let src: string;
      if (style === '3d' && entry[2]) src = emoji3dUrl(entry[2]);
      else {
        const bodies = await flatCategory(entry[1]);
        if (!bodies[name]) return null;
        src = flatDataUrl(bodies[name], m.size);
      }
      const img = await load(src);
      images.set(key, img);
      return img;
    })().catch(() => null);
    pending.set(key, p);
  }
  return p;
}

export async function ensureEmojis(objects: DesignObject[]): Promise<void> {
  await Promise.all(objects.filter((o) => o.type === 'emoji').map((o) => o.type === 'emoji' && loadEmojiImage(o.emoji, o.emojiStyle)));
}

/** Effective print resolution of a 3D emoji at its printed size (flat ones are vector). */
export function emojiDpi(o: { width: number; height: number }): number {
  return Math.floor(EMOJI_3D_PX / (Math.max(o.width, o.height) / 25.4));
}
