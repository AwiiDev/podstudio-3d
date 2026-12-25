// Photorealistic mockup of one view: the real product photo (in the variant colour) with the print
// warped along the folds, shaded by the fabric and clipped to the product. Shows exactly what will be
// printed: elements outside the print area are cut, as they will be in production.

import type { Asset, DesignObject, Zone } from '../types';
import { renderZone } from './zoneRenderer';
import { compositePrint, loadProductPhoto, tintedPhoto } from './photo';

export async function renderMockup(zone: Zone, objects: DesignObject[], assets: Record<string, Asset>, color: string | null): Promise<HTMLCanvasElement | null> {
  if (!zone.photo || !zone.area) return null;
  const photo = await loadProductPhoto(zone.photo.url);
  const out = document.createElement('canvas');
  out.width = photo.width;
  out.height = photo.height;
  const ctx = out.getContext('2d')!;
  ctx.drawImage(tintedPhoto(photo, color), 0, 0);

  if (objects.some((o) => o.visible)) {
    const pxPerMm = (zone.area.w * photo.width) / zone.width_mm;
    const printW = Math.max(1, Math.round(zone.width_mm * pxPerMm));
    const zoneCanvas = await renderZone(zone, objects, assets, { width: printW });
    const layer = document.createElement('canvas');
    layer.width = photo.width;
    layer.height = photo.height;
    layer.getContext('2d')!.drawImage(zoneCanvas, zone.area.x * photo.width, zone.area.y * photo.height, printW, zone.height_mm * pxPerMm);
    ctx.drawImage(compositePrint(photo, layer), 0, 0);
  }
  return out;
}

/** Crops a mockup to the product with a margin and scales it to a square preview image. */
export async function mockupPreview(zone: Zone, objects: DesignObject[], assets: Record<string, Asset>, color: string | null, size: number): Promise<HTMLCanvasElement | null> {
  const mock = await renderMockup(zone, objects, assets, color);
  if (!mock || !zone.photo) return null;
  const photo = await loadProductPhoto(zone.photo.url);
  const b = photo.bbox;
  const side = Math.max(b.w * mock.width, b.h * mock.height) * 1.08;
  const cx = (b.x + b.w / 2) * mock.width;
  const cy = (b.y + b.h / 2) * mock.height;
  const out = document.createElement('canvas');
  out.width = out.height = size;
  const ctx = out.getContext('2d')!;
  ctx.fillStyle = '#f3f2f7';
  ctx.fillRect(0, 0, size, size);
  ctx.drawImage(mock, cx - side / 2, cy - side / 2, side, side, 0, 0, size, size);
  return out;
}
