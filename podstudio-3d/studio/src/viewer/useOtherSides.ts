import { useEffect, useState } from 'react';
import { useStudio } from '../store';
import type { ProductPhoto } from '../render/photo';
import type { Zone } from '../types';
import { canTurn, inkLayer, loadScene } from './scene';
import { photoFrame, turntable } from './turntable';

/**
 * What the other print areas put on the photo being edited: a design placed on the side that wraps
 * onto the back shows on the back photo too. Returned in the photo's pixel space, unshaded (the editor
 * applies the fabric's folds to it like to everything else), or null when nothing reaches this photo.
 */
export function useOtherSides(zone: Zone | undefined, photo: ProductPhoto | null): HTMLCanvasElement | null {
  const zones = useStudio((s) => s.boot.config.zones);
  const doc = useStudio((s) => s.doc);
  const assets = useStudio((s) => s.assets);
  const [overlay, setOverlay] = useState<HTMLCanvasElement | null>(null);

  // Only the other areas matter: edits to the current one must not trigger a re-render.
  const otherObjects = zone ? zones.filter((z) => z.id !== zone.id).map((z) => doc.zones[z.id]?.objects ?? []) : [];
  const others = JSON.stringify(otherObjects);
  const anything = otherObjects.some((list) => list.some((o) => o.visible));

  useEffect(() => {
    // Nothing designed elsewhere: no need to load the other photos at all.
    if (!zone || !photo || !anything || !canTurn(zones)) {
      setOverlay(null);
      return;
    }
    let alive = true;
    const timer = window.setTimeout(async () => {
      const gl = turntable();
      const scene = await loadScene(zones, false);
      const view = scene?.views.find((v) => v.zones.some((z) => z.id === zone.id));
      if (!gl || !scene || !view || view.photo !== photo) {
        if (alive) setOverlay(null);
        return;
      }
      const state = useStudio.getState();
      const inks = await Promise.all(scene.views.map((v) => inkLayer(v, state.doc, state.assets, zone.id)));
      if (!alive) return;
      if (inks.every((c) => !c)) {
        setOverlay(null);
        return;
      }
      gl.setScene(scene.views, scene.profile);
      const out = gl.render(photo.width, photo.height, view.angle, photoFrame(photo), inks, 'ink', null);
      const copy = document.createElement('canvas');
      copy.width = out.width;
      copy.height = out.height;
      copy.getContext('2d')!.drawImage(out, 0, 0);
      inks.forEach((c) => gl.dropInk(c));
      setOverlay(copy);
    }, 180);
    return () => {
      alive = false;
      window.clearTimeout(timer);
    };
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [zone?.id, photo, zones, others, anything, assets]);

  return overlay;
}
