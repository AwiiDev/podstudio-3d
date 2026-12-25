// Image and font loading shared by the editor and the renderers.

import type { Asset, DesignObject } from '../types';

const images = new Map<string, HTMLImageElement>();
const pending = new Map<string, Promise<HTMLImageElement>>();

export function cachedImage(fileId: string): HTMLImageElement | undefined {
  return images.get(fileId);
}

export function loadImage(asset: Asset): Promise<HTMLImageElement> {
  const existing = images.get(asset.id);
  if (existing) return Promise.resolve(existing);
  let p = pending.get(asset.id);
  if (!p) {
    p = new Promise<HTMLImageElement>((resolve, reject) => {
      const img = new Image();
      img.decoding = 'async';
      img.onload = () => {
        images.set(asset.id, img);
        pending.delete(asset.id);
        resolve(img);
      };
      img.onerror = () => {
        pending.delete(asset.id);
        reject(new Error('image'));
      };
      img.src = asset.url;
    });
    pending.set(asset.id, p);
  }
  return p;
}

/** Loads every image referenced by `objects`; returns the map used by createNode(). */
export async function imagesFor(objects: DesignObject[], assets: Record<string, Asset>): Promise<Map<string, HTMLImageElement>> {
  const map = new Map<string, HTMLImageElement>();
  await Promise.all(
    objects
      .filter((o): o is Extract<DesignObject, { type: 'image' }> => o.type === 'image')
      .map(async (o) => {
        const asset = assets[o.fileId];
        if (!asset) return;
        try {
          map.set(o.fileId, await loadImage(asset));
        } catch {
          // A missing image is reported by validation; rendering continues without it.
        }
      }),
  );
  return map;
}

/** Ensures the fonts used by text objects are ready, so canvas text never falls back silently. */
export async function fontsFor(objects: DesignObject[]): Promise<void> {
  if (!('fonts' in document)) return;
  const wanted = new Set<string>();
  for (const o of objects) {
    if (o.type === 'text') wanted.add(`${o.fontStyle === 'normal' ? '' : o.fontStyle} 32px "${o.fontFamily}"`.trim());
  }
  await Promise.all([...wanted].map((f) => document.fonts.load(f).catch(() => undefined)));
}
