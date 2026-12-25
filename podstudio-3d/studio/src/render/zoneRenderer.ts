// Off-screen rendering of one print area: 3D textures, previews and print files.

import Konva from 'konva';
import type { Asset, DesignObject, Zone } from '../types';
import { createNode } from './nodes';
import { fontsFor, imagesFor } from './assets';
import { ensureIcons } from './library';
import { ensureEmojis } from './emoji';

export interface RenderOptions {
  /** Output width in pixels; height follows the zone's aspect ratio. */
  width: number;
  background?: string;
  /** Dashed outline of the print area (3D "show print areas" mode only, never in print files). */
  outline?: string;
}

/**
 * Renders a zone at an arbitrary resolution. The stage is built at 1 px/mm and rasterised with a
 * pixel ratio, so the working canvas stays small while vectors and text are drawn at full resolution.
 */
export async function renderZone(zone: Zone, objects: DesignObject[], assets: Record<string, Asset>, opts: RenderOptions): Promise<HTMLCanvasElement> {
  await fontsFor(objects);
  await ensureIcons(objects);
  await ensureEmojis(objects);
  const images = await imagesFor(objects, assets);

  const container = document.createElement('div');
  const stage = new Konva.Stage({ container, width: Math.ceil(zone.width_mm), height: Math.ceil(zone.height_mm) });
  const layer = new Konva.Layer({ clipX: 0, clipY: 0, clipWidth: zone.width_mm, clipHeight: zone.height_mm, listening: false });
  stage.add(layer);

  if (opts.background) {
    layer.add(new Konva.Rect({ x: 0, y: 0, width: zone.width_mm, height: zone.height_mm, fill: opts.background }));
  }
  for (const o of objects) {
    if (!o.visible) continue;
    const node = createNode(o, 1, images);
    if (node) layer.add(node as Konva.Shape | Konva.Group);
  }
  if (opts.outline) {
    const inset = Math.max(0.5, zone.width_mm / 300);
    layer.add(
      new Konva.Rect({
        x: inset,
        y: inset,
        width: zone.width_mm - inset * 2,
        height: zone.height_mm - inset * 2,
        stroke: opts.outline,
        strokeWidth: inset,
        dash: [inset * 6, inset * 4],
      }),
    );
  }

  // +0.5 so floating-point error never rounds the output one pixel short of the requested width.
  const pixelRatio = (opts.width + 0.5) / zone.width_mm;
  const canvas = layer.toCanvas({ x: 0, y: 0, width: zone.width_mm, height: zone.height_mm, pixelRatio }) as HTMLCanvasElement;
  stage.destroy();
  return canvas;
}

export function canvasToPng(canvas: HTMLCanvasElement): Promise<Blob> {
  return new Promise((resolve, reject) => {
    canvas.toBlob((blob) => (blob ? resolve(blob) : reject(new Error('toBlob'))), 'image/png');
  });
}
