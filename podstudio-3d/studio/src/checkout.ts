// Add-to-cart pipeline: save → render one print file per used area → preview → server-side cart.
// The server re-validates the design, checks every print file and computes the price itself.

import { ApiError, type Api } from './api';
import { garmentColor, useStudio } from './store';
import { clampCanvasSize, printPixels, usedZones } from './geometry';
import { canvasToPng, renderZone } from './render/zoneRenderer';
import { mockupPreview } from './render/mockup';
import type { Validation } from './types';
import type { ViewerHandle } from './viewer/Viewer3D';
import { t } from './i18n';

export type CheckoutResult =
  | { ok: true; cartUrl: string }
  | { ok: false; message: string; validation?: Validation; conflict?: boolean };

export async function runCheckout(api: Api, flush: () => Promise<boolean>, viewer: ViewerHandle | null, onStep: (label: string) => void): Promise<CheckoutResult> {
  onStep(t('stepSaving'));
  if (!(await flush())) {
    const conflict = useStudio.getState().saveState === 'conflict';
    return { ok: false, message: conflict ? t('conflictTitle') : t('errorGeneric'), conflict };
  }

  const s = useStudio.getState();
  const design = s.design;
  if (!design) return { ok: false, message: t('errorGeneric') };

  try {
    const used = usedZones(s.doc);
    for (const zoneId of used) {
      const zone = s.boot.config.zones.find((z) => z.id === zoneId);
      if (!zone) continue;
      onStep(t('stepPrint', zone.name));
      const target = printPixels(zone);
      const size = clampCanvasSize(target.width, target.height);
      const canvas = await renderZone(zone, s.doc.zones[zoneId].objects, s.assets, { width: size.width });
      const png = await canvasToPng(canvas);
      canvas.width = canvas.height = 0; // Release the bitmap immediately on memory-constrained devices.
      await api.uploadRender(design.id, design.revision, 'print', zoneId, png);
    }

    onStep(t('stepPreview'));
    // Preview priority: photorealistic mockup of the first photographed view, then the 3D model, then a flat render.
    let preview: Blob | null = null;
    const photoZone = s.boot.config.zones.find((z) => z.photo && used.includes(z.id));
    if (photoZone) {
      const canvas = await mockupPreview(photoZone, s.doc.zones[photoZone.id].objects, s.assets, s.boot.config.tintPhotos ? garmentColor(s) : null, 768);
      if (canvas) preview = await canvasToPng(canvas);
    }
    if (!preview && viewer?.available()) preview = await viewer.capture(768);
    if (!preview && used[0]) {
      const zone = s.boot.config.zones.find((z) => z.id === used[0])!;
      const canvas = await renderZone(zone, s.doc.zones[used[0]].objects, s.assets, { width: 768, background: garmentColor(s) });
      preview = await canvasToPng(canvas);
    }
    if (preview) await api.uploadRender(design.id, design.revision, 'preview', '', preview);

    onStep(t('stepCart'));
    const res = await api.addToCart(design.id, design.revision, s.variationId, s.quantity, s.attributes);
    return { ok: true, cartUrl: res.cartUrl };
  } catch (e) {
    if (e instanceof ApiError) {
      if (e.status === 422 && e.data.validation) return { ok: false, message: e.message, validation: e.data.validation as Validation };
      if (e.status === 409 && e.code === 'podstudio_conflict') return { ok: false, message: e.message, conflict: true };
      if (e.code !== 'network' && e.message) return { ok: false, message: e.message };
    }
    return { ok: false, message: t('errorGeneric') };
  }
}
