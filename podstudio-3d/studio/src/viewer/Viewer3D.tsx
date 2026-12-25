import { forwardRef, useEffect, useImperativeHandle, useRef, useState } from 'react';
import { garmentColor, modelKind, useStudio } from '../store';
import { renderZone } from '../render/zoneRenderer';
import { loadProductPhoto } from '../render/photo';
import type { DesignObject } from '../types';
import { t } from '../i18n';
import { Icon } from '../ui/Icon';
import { isLowPowerDevice, ViewerEngine, webglAvailable, type ViewName } from './engine';

/** Whether a point (mm, zone space) lies inside an object's rotated box. */
function pointInObject(o: DesignObject, p: { x: number; y: number }): boolean {
  const a = (-o.rotation * Math.PI) / 180;
  const dx = p.x - o.x;
  const dy = p.y - o.y;
  const lx = dx * Math.cos(a) - dy * Math.sin(a);
  const ly = dx * Math.sin(a) + dy * Math.cos(a);
  return Math.abs(lx) <= o.width / 2 && Math.abs(ly) <= o.height / 2;
}

export interface ViewerHandle {
  capture(size: number): Promise<Blob | null>;
  available(): boolean;
}

interface Props {
  mode: 'full' | 'mini';
  onExpand?: () => void;
}

const TEXTURE_DEBOUNCE_MS = 160;

export const Viewer3D = forwardRef<ViewerHandle, Props>(function Viewer3D({ mode, onExpand }, ref) {
  const hostRef = useRef<HTMLDivElement>(null);
  const engineRef = useRef<ViewerEngine | null>(null);
  const [status, setStatus] = useState<'loading' | 'ready' | 'unsupported' | 'lost'>(() => (webglAvailable() ? 'loading' : 'unsupported'));
  const [notice, setNotice] = useState('');
  const [spinning, setSpinning] = useState(false);

  const boot = useStudio((s) => s.boot);
  const doc = useStudio((s) => s.doc);
  const assets = useStudio((s) => s.assets);
  const activeZone = useStudio((s) => s.activeZone);
  const showAreas = useStudio((s) => s.showAreas);
  const toggleAreas = useStudio((s) => s.toggleAreas);
  const color = useStudio(garmentColor);

  useImperativeHandle(ref, () => ({
    capture: (size) => engineRef.current?.capture(size) ?? Promise.resolve(null),
    available: () => status === 'ready',
  }));

  // Engine lifecycle.
  useEffect(() => {
    if (status === 'unsupported' || !hostRef.current) return;
    const lowPower = isLowPowerDevice();
    let engine: ViewerEngine;
    try {
      engine = new ViewerEngine(hostRef.current, lowPower, () => setStatus('lost'));
    } catch {
      setStatus('unsupported');
      return;
    }
    engineRef.current = engine;
    let alive = true;
    (async () => {
      const zones = boot.config.zones;
      const kind = modelKind(boot);
      if (kind === 'model') {
        // Silhouette of the product on each view's photo, to align projections with the model.
        const boxes: Record<string, { x: number; y: number; w: number; h: number }> = {};
        await Promise.all(
          zones.filter((z) => z.photo).map(async (z) => {
            try {
              boxes[z.id] = (await loadProductPhoto(z.photo!.url)).bbox;
            } catch {
              // Without a readable photo the projection falls back to the whole model face.
            }
          }),
        );
        const ok = await engine.loadModel(boot.config.modelUrl, zones, boxes);
        if (!ok && alive) {
          setNotice(t('modelError'));
          setStatus('unsupported');
          return;
        }
      } else if (kind === 'mug') {
        engine.useMug(zones);
      } else {
        engine.useBuiltInShirt(zones);
      }
      if (alive) setStatus('ready');
    })();
    const ro = new ResizeObserver(() => engine.resize());
    ro.observe(hostRef.current);
    return () => {
      alive = false;
      ro.disconnect();
      engine.dispose();
      engineRef.current = null;
    };
    // The engine is created once per mount; model and zones come from boot data, which never changes.
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, []);

  useEffect(() => {
    // A real model textured from coloured photos keeps its own colour.
    const tint = boot.config.tintPhotos || modelKind(boot) !== 'model';
    engineRef.current?.setColor(tint ? color : '#ffffff');
  }, [color, status, boot]);

  // Re-render zone textures when the design changes (debounced; only zones that changed).
  const lastRendered = useRef(new Map<string, unknown>());
  useEffect(() => {
    if (status !== 'ready') return;
    const timer = window.setTimeout(async () => {
      const engine = engineRef.current;
      if (!engine) return;
      const lowPower = isLowPowerDevice();
      for (const zone of boot.config.zones) {
        if (!engine.hasSurface(zone.id)) continue;
        const objects = doc.zones[zone.id]?.objects ?? [];
        const outline = showAreas && zone.id === activeZone ? '#5E17EB' : undefined;
        const signature = [objects, outline, assets];
        const prev = lastRendered.current.get(zone.id) as unknown[] | undefined;
        if (prev && prev.every((v, i) => v === signature[i])) continue;
        lastRendered.current.set(zone.id, signature);
        if (!objects.some((o) => o.visible) && !outline) {
          engine.updateTexture(zone.id, null);
          continue;
        }
        const width = Math.round(Math.min(lowPower ? 512 : 1024, Math.max(256, zone.width_mm * (lowPower ? 1.7 : 3.4))));
        const canvas = await renderZone(zone, objects, assets, { width, outline });
        if (engineRef.current === engine) engine.updateTexture(zone.id, canvas);
      }
    }, TEXTURE_DEBOUNCE_MS);
    return () => window.clearTimeout(timer);
  }, [doc, assets, activeZone, showAreas, status, boot.config.zones]);

  // Direct 3D editing: grab an element on the model and drag it across the product's surface.
  const drag = useRef<{ id: string; zoneId: string; dx: number; dy: number } | null>(null);
  const zoneChangedIn3d = useRef(false);
  useEffect(() => {
    const host = hostRef.current;
    if (!host || mode !== 'full' || status !== 'ready') return;
    const toMm = (zoneId: string, u: number, v: number) => {
      const z = boot.config.zones.find((x) => x.id === zoneId)!;
      return { x: u * z.width_mm, y: v * z.height_mm };
    };
    const objectAt = (zoneId: string, p: { x: number; y: number }) => {
      const objects = useStudio.getState().doc.zones[zoneId]?.objects ?? [];
      return [...objects].reverse().find((o) => o.visible && !o.locked && pointInObject(o, p));
    };
    const down = (e: PointerEvent) => {
      const engine = engineRef.current;
      const hit = engine?.hitTest(e.clientX, e.clientY);
      if (!engine || !hit) return;
      const p = toMm(hit.zoneId, hit.u, hit.v);
      const target = objectAt(hit.zoneId, p);
      if (!target) return; // Empty fabric: let the camera orbit.
      e.stopPropagation();
      e.preventDefault();
      const st = useStudio.getState();
      if (st.activeZone !== hit.zoneId) {
        zoneChangedIn3d.current = true;
        st.setActiveZone(hit.zoneId);
      }
      st.select([target.id]);
      drag.current = { id: target.id, zoneId: hit.zoneId, dx: target.x - p.x, dy: target.y - p.y };
      engine.setControlsEnabled(false);
      host.setPointerCapture(e.pointerId);
      host.style.cursor = 'grabbing';
    };
    let frame = 0;
    const move = (e: PointerEvent) => {
      const engine = engineRef.current;
      if (!engine) return;
      cancelAnimationFrame(frame);
      frame = requestAnimationFrame(() => {
        if (drag.current) {
          const hit = engine.hitTest(e.clientX, e.clientY, drag.current.zoneId);
          if (!hit) return;
          const p = toMm(hit.zoneId, hit.u, hit.v);
          useStudio.getState().updateObject(drag.current.id, { x: Math.round((p.x + drag.current.dx) * 10) / 10, y: Math.round((p.y + drag.current.dy) * 10) / 10 }, 'drag3d');
        } else {
          const hit = engine.hitTest(e.clientX, e.clientY);
          host.style.cursor = hit && objectAt(hit.zoneId, toMm(hit.zoneId, hit.u, hit.v)) ? 'grab' : '';
        }
      });
    };
    const up = (e: PointerEvent) => {
      if (!drag.current) return;
      drag.current = null;
      engineRef.current?.setControlsEnabled(true);
      if (host.hasPointerCapture(e.pointerId)) host.releasePointerCapture(e.pointerId);
      host.style.cursor = 'grab';
    };
    host.addEventListener('pointerdown', down, true);
    host.addEventListener('pointermove', move);
    host.addEventListener('pointerup', up);
    host.addEventListener('pointercancel', up);
    return () => {
      cancelAnimationFrame(frame);
      host.removeEventListener('pointerdown', down, true);
      host.removeEventListener('pointermove', move);
      host.removeEventListener('pointerup', up);
      host.removeEventListener('pointercancel', up);
    };
  }, [mode, status, boot.config.zones]);

  // Follow the active print area with the camera (not when the customer picked it on the model itself).
  useEffect(() => {
    if (zoneChangedIn3d.current) {
      zoneChangedIn3d.current = false;
      return;
    }
    const zone = boot.config.zones.find((z) => z.id === activeZone);
    const view: Record<string, ViewName> = { front: 'front', back: 'back', left_sleeve: 'left', right_sleeve: 'right', left: 'left', right: 'right', wrap: 'front', top: 'front' };
    if (zone && view[zone.placement]) engineRef.current?.setView(view[zone.placement]);
  }, [activeZone, status, boot.config.zones]);

  useEffect(() => {
    engineRef.current?.resize();
  }, [mode]);

  if (status === 'unsupported' || status === 'lost') {
    return mode === 'full' ? (
      <div className="ps-viewer ps-viewer--fallback" role="status">
        {boot.product.image && <img src={boot.product.image} alt="" />}
        <p>{t('no3d')}</p>
      </div>
    ) : null;
  }

  return (
    <div className={`ps-viewer ps-viewer--${mode}`}>
      <div className="ps-viewer__canvas" ref={hostRef} />
      {status === 'loading' && <div className="ps-skeleton ps-viewer__loading" aria-label={t('loading')} />}
      {mode === 'mini' ? (
        <button type="button" className="ps-viewer__expand" onClick={onExpand} title={t('view3d')}>
          <Icon name="cube" />
        </button>
      ) : (
        <>
          <div className="ps-viewer__views" role="toolbar">
            {(['front', 'back', 'left', 'right'] as ViewName[]).map((v) => (
              <button key={v} type="button" className="ps-chip" onClick={() => engineRef.current?.setView(v)}>
                {t(v === 'front' ? 'viewFront' : v === 'back' ? 'viewBack' : v === 'left' ? 'viewLeft' : 'viewRight')}
              </button>
            ))}
            <button
              type="button"
              className={'ps-chip' + (spinning ? ' is-active' : '')}
              aria-pressed={spinning}
              onClick={() => {
                engineRef.current?.setAutoRotate(!spinning);
                setSpinning(!spinning);
              }}
              title={t('spin360')}
            >
              360°
            </button>
            <button type="button" className="ps-icon-btn" onClick={() => engineRef.current?.setView('reset')} title={t('resetView')}>
              <Icon name="reset" />
            </button>
            <button type="button" className={'ps-icon-btn' + (showAreas ? ' is-active' : '')} onClick={toggleAreas} title={t('showAreas')} aria-pressed={showAreas}>
              <Icon name="frame" />
            </button>
          </div>
          {notice && <div className="ps-viewer__notice">{notice}</div>}
          <p className="ps-viewer__note">{t('drag3dHint')}<br />{t('mockupNote')}</p>
        </>
      )}
    </div>
  );
});
