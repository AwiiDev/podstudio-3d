// Pure geometry and validation helpers. These mirror DesignDocument.php so the customer sees the
// same warnings live; the server remains the authority and re-checks everything.

import type { Asset, DesignDoc, DesignObject, Issue, ImageObject, Zone } from './types';
import { emojiDpi } from './render/emoji';
import { t } from './i18n';

export interface Bounds {
  left: number;
  top: number;
  right: number;
  bottom: number;
}

export function bounds(o: Pick<DesignObject, 'x' | 'y' | 'width' | 'height' | 'rotation'>): Bounds {
  const rad = (o.rotation * Math.PI) / 180;
  const cos = Math.abs(Math.cos(rad));
  const sin = Math.abs(Math.sin(rad));
  const hw = (o.width * cos + o.height * sin) / 2;
  const hh = (o.width * sin + o.height * cos) / 2;
  return { left: o.x - hw, top: o.y - hh, right: o.x + hw, bottom: o.y + hh };
}

export function effectiveDpi(o: ImageObject, pxWidth: number, pxHeight: number): number {
  const cw = o.crop ? o.crop.width : 1;
  const ch = o.crop ? o.crop.height : 1;
  const dpiW = (pxWidth * cw) / (o.width / 25.4);
  const dpiH = (pxHeight * ch) / (o.height / 25.4);
  return Math.floor(Math.min(dpiW, dpiH));
}

export function usedZones(doc: DesignDoc): string[] {
  return Object.entries(doc.zones)
    .filter(([, z]) => z.objects.some((o) => o.visible))
    .map(([id]) => id);
}

export function surcharge(baseFee: number, zones: Zone[], doc: DesignDoc): number {
  const used = new Set(usedZones(doc));
  return baseFee + zones.filter((z) => used.has(z.id)).reduce((sum, z) => sum + z.fee, 0);
}

export function validate(
  doc: DesignDoc,
  zones: Zone[],
  assets: Record<string, Asset>,
  blockLowDpi: boolean,
): { errors: Issue[]; warnings: Issue[] } {
  const errors: Issue[] = [];
  const warnings: Issue[] = [];
  if (usedZones(doc).length === 0) {
    errors.push({ code: 'empty_design', zone: '', objectId: '', message: t('issueEmpty') });
  }
  for (const zone of zones) {
    const objects = doc.zones[zone.id]?.objects ?? [];
    for (const o of objects) {
      if (!o.visible) continue;
      const label = o.name || o.type;
      const b = bounds(o);
      const tol = 0.5;
      if (b.right <= 0 || b.left >= zone.width_mm || b.bottom <= 0 || b.top >= zone.height_mm) {
        warnings.push({ code: 'outside_zone', zone: zone.id, objectId: o.id, message: t('issueOutside', label) });
      } else if (b.left < -tol || b.top < -tol || b.right > zone.width_mm + tol || b.bottom > zone.height_mm + tol) {
        warnings.push({ code: 'out_of_bounds', zone: zone.id, objectId: o.id, message: t('issueCropped', label) });
      }
      if (o.type === 'image') {
        const asset = assets[o.fileId];
        if (!asset) {
          errors.push({ code: 'missing_image', zone: zone.id, objectId: o.id, message: t('issueMissingImage') });
          continue;
        }
        const dpi = effectiveDpi(o, asset.width, asset.height);
        if (dpi < zone.min_dpi) {
          const issue = { code: 'low_dpi', zone: zone.id, objectId: o.id, message: t('issueLowDpi', label, dpi, zone.min_dpi), data: { dpi } };
          (blockLowDpi ? errors : warnings).push(issue);
        }
      }
      if (o.type === 'emoji' && o.emojiStyle === '3d') {
        const dpi = emojiDpi(o);
        if (dpi < zone.min_dpi) warnings.push({ code: 'low_dpi', zone: zone.id, objectId: o.id, message: t('issueEmojiDpi', dpi, zone.min_dpi), data: { dpi } });
      }
    }
  }
  return { errors, warnings };
}

/** Largest pixel size a browser can reliably allocate for a canvas (iOS Safari caps at ~16.7 MP). */
export function clampCanvasSize(width: number, height: number, maxArea = 16_000_000, maxSide = 16_384): { width: number; height: number; scale: number } {
  let scale = 1;
  if (width * height > maxArea) scale = Math.sqrt(maxArea / (width * height));
  scale = Math.min(scale, maxSide / width, maxSide / height);
  return { width: Math.floor(width * scale), height: Math.floor(height * scale), scale };
}

export function printPixels(zone: Zone): { width: number; height: number } {
  return {
    width: Math.round((zone.width_mm / 25.4) * zone.print_dpi),
    height: Math.round((zone.height_mm / 25.4) * zone.print_dpi),
  };
}

export function uid(): string {
  const bytes = new Uint8Array(9);
  crypto.getRandomValues(bytes);
  return 'o' + Array.from(bytes, (b) => b.toString(36).padStart(2, '0')).join('').slice(0, 14);
}
