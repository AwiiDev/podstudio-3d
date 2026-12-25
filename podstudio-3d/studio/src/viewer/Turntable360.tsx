import { useEffect, useRef, useState } from 'react';
import { garmentColor, useStudio } from '../store';
import { t } from '../i18n';
import { Icon } from '../ui/Icon';
import { loadSpinPhoto, preloadImages, tintedPhoto, type ProductPhoto } from '../render/photo';
import { inkLayer, loadScene, type Scene } from './scene';
import { photoFrame, stageFrame, turntable } from './turntable';

const RAD_PER_PX = 0.0105;
const AUTO_SPEED = 0.55; // rad/s, about 11 s per turn
const TAU = Math.PI * 2;
/** Minimum number of photos for a 360° sequence to be used instead of the reconstruction. */
export const MIN_SPIN_FRAMES = 8;

function shortest(from: number, to: number): number {
  return from + ((((to - from) % TAU) + TAU + Math.PI) % TAU) - Math.PI;
}

function frameIndex(theta: number, n: number): number {
  return ((Math.round((theta / TAU) * n) % n) + n) % n;
}

/**
 * One frame of a 360° photo sequence with the design laid on it: the real photo, the designs placed on
 * the body model at that angle, shaded by the photo's own folds and clipped to its silhouette.
 */
async function composeSpinFrame(url: string, angle: number, ref: ProductPhoto, scene: Scene | null, inks: (HTMLCanvasElement | null)[], tint: string | null): Promise<HTMLCanvasElement> {
  const photo = await loadSpinPhoto(url);
  const out = document.createElement('canvas');
  out.width = photo.width;
  out.height = photo.height;
  const ctx = out.getContext('2d')!;
  ctx.drawImage(tintedPhoto(photo, tint), 0, 0);
  const gl = turntable();
  if (gl && scene && inks.some(Boolean)) {
    gl.setScene(scene.views, scene.profile);
    // Same camera for every frame: the first photo fixes the rotation axis and the scale.
    const ink = gl.render(photo.width, photo.height, angle, photoFrame(ref), inks, 'ink', null);
    const layer = document.createElement('canvas');
    layer.width = photo.width;
    layer.height = photo.height;
    const lctx = layer.getContext('2d')!;
    lctx.drawImage(ink, 0, 0);
    lctx.globalCompositeOperation = 'source-atop';
    lctx.drawImage(photo.shadow, 0, 0);
    lctx.drawImage(photo.highlight, 0, 0);
    lctx.globalCompositeOperation = 'destination-in';
    lctx.drawImage(photo.mask, 0, 0);
    ctx.drawImage(layer, 0, 0);
  }
  return out;
}

/**
 * Real 360° view of a photographed product: it turns continuously (drag, inertia, auto-rotation, zoom)
 * and the design is laid on the turning body, wrapping from one side onto the next. With a 360° photo
 * sequence every angle shown is a real photo; with a few views the angles in between are rebuilt from
 * them.
 */
export function Turntable360() {
  const zones = useStudio((s) => s.boot.config.zones);
  const spinUrls = useStudio((s) => s.boot.config.spin);
  const doc = useStudio((s) => s.doc);
  const assets = useStudio((s) => s.assets);
  const color = useStudio(garmentColor);
  const tint = useStudio((s) => s.boot.config.tintPhotos);
  const activeZone = useStudio((s) => s.activeZone);
  const setActiveZone = useStudio((s) => s.setActiveZone);
  const setView = useStudio((s) => s.setView);
  const spin = spinUrls && spinUrls.length >= MIN_SPIN_FRAMES ? spinUrls : null;

  const [scene, setScene] = useState<Scene | null>(null);
  const [thumbs, setThumbs] = useState<string[]>([]);
  const [auto, setAuto] = useState(true);
  const [busy, setBusy] = useState(true);
  const canvasRef = useRef<HTMLCanvasElement>(null);
  const inks = useRef<(HTMLCanvasElement | null)[]>([]);
  const theta = useRef(0);
  const zoom = useRef(1);
  const velocity = useRef(0);
  const target = useRef<number | null>(null);
  const dragging = useRef<{ x: number; t: number } | null>(null);
  const dirty = useRef(true);
  const selfSelected = useRef(false);
  // 360° sequence: first photo (rotation axis and scale), composed frames, frame on screen.
  const spinRef = useRef<ProductPhoto | null>(null);
  const spinCache = useRef(new Map<number, HTMLCanvasElement>());
  const spinShown = useRef<{ index: number; canvas: HTMLCanvasElement | null; pending: number }>({ index: -1, canvas: null, pending: -1 });
  const tintColor = tint ? color : null;

  function resetSpin() {
    spinCache.current.clear();
    spinShown.current.index = -1;
    spinShown.current.pending = -1;
    dirty.current = true;
  }

  useEffect(() => {
    let alive = true;
    if (spin) {
      preloadImages(spin);
      loadSpinPhoto(spin[0]).then((p) => {
        spinRef.current = p;
        dirty.current = true;
      });
    }
    loadScene(zones, tint).then((s) => {
      if (!alive) return;
      if (!s) {
        // A sequence without view photos still turns; designs cannot be placed on it.
        setBusy(false);
        return;
      }
      setScene(s);
      const v = s.views.find((x) => x.zones.some((z) => z.id === useStudio.getState().activeZone));
      theta.current = v ? v.angle : 0;
      dirty.current = true;
    });
    return () => {
      alive = false;
    };
  }, [zones, tint, spin]);

  // Design layers per photo, rebuilt shortly after the design changes; thumbnails follow.
  useEffect(() => {
    if (!scene) return;
    let alive = true;
    const timer = window.setTimeout(async () => {
      const next = await Promise.all(scene.views.map((v) => inkLayer(v, doc, assets)));
      if (!alive) return;
      const gl = turntable();
      inks.current.forEach((c) => gl?.dropInk(c));
      inks.current = next;
      resetSpin();
      setBusy(false);
      if (!gl) return;
      gl.setScene(scene.views, scene.profile);
      const th: string[] = [];
      for (const v of scene.views) {
        if (!v.zones.length) continue;
        const out = gl.render(144, 168, v.angle, stageFrame(144, 168, 1.05), next, 'full', tintColor);
        th.push(out.toDataURL('image/png'));
      }
      setThumbs(th);
    }, 140);
    return () => {
      alive = false;
      window.clearTimeout(timer);
    };
  }, [scene, doc, assets, tintColor]);

  useEffect(resetSpin, [tintColor]);

  // Turn to the view of a print area chosen elsewhere (tabs, thumbnails).
  useEffect(() => {
    if (!scene) return;
    if (selfSelected.current) {
      selfSelected.current = false;
      return;
    }
    const v = scene.views.find((x) => x.zones.some((z) => z.id === activeZone));
    if (v) {
      setAuto(false);
      target.current = shortest(theta.current, v.angle);
    }
  }, [activeZone, scene]);

  /** Sizes the canvas to its box (device pixels). */
  function fit(canvas: HTMLCanvasElement): [number, number] {
    const dpr = Math.min(2, window.devicePixelRatio || 1);
    const w = Math.max(1, Math.round(canvas.clientWidth * dpr));
    const h = Math.max(1, Math.round(canvas.clientHeight * dpr));
    if (canvas.width !== w || canvas.height !== h) {
      canvas.width = w;
      canvas.height = h;
      dirty.current = true;
    }
    return [w, h];
  }

  /** Shows the real photo nearest to the current angle, composing it with the design on first use. */
  function drawSpin(canvas: HTMLCanvasElement, urls: string[]): void {
    const ref = spinRef.current;
    if (!ref) return;
    const n = urls.length;
    const index = frameIndex(theta.current, n);
    const shown = spinShown.current;
    const [w, h] = fit(canvas);
    if (index !== shown.index && shown.pending !== index) {
      const cached = spinCache.current.get(index);
      if (cached) {
        shown.index = index;
        shown.canvas = cached;
        dirty.current = true;
      } else {
        shown.pending = index;
        composeSpinFrame(urls[index], (index / n) * TAU, ref, scene, inks.current, tintColor).then((c) => {
          spinCache.current.set(index, c);
          while (spinCache.current.size > 36) spinCache.current.delete(spinCache.current.keys().next().value!);
          if (shown.pending === index) shown.pending = -1;
          // Shown if the customer is still on that angle (otherwise the next frame takes over).
          if (frameIndex(theta.current, n) === index) {
            shown.index = index;
            shown.canvas = c;
            dirty.current = true;
          }
        });
      }
    }
    if (!dirty.current) return;
    dirty.current = false;
    const ctx = canvas.getContext('2d')!;
    ctx.clearRect(0, 0, w, h);
    const frame = shown.canvas;
    if (!frame) return;
    const b = ref.bbox;
    const productH = h * 0.84 * zoom.current;
    const k = productH / (b.h * frame.height);
    const top = (h - productH) * 0.45;
    ctx.imageSmoothingQuality = 'high';
    ctx.drawImage(frame, w / 2 - (b.x + b.w / 2) * frame.width * k, top - b.y * frame.height * k, frame.width * k, frame.height * k);
  }

  // Render loop: only draws when the angle, zoom or content changed.
  useEffect(() => {
    const canvas = canvasRef.current;
    const gl = turntable();
    if (!canvas || !gl || (!scene && !spin)) return;
    let raf = 0;
    let last = performance.now();
    let settledFor = 0;
    const loop = () => {
      const now = performance.now();
      const dt = Math.min(0.05, (now - last) / 1000);
      last = now;
      const before = theta.current;
      if (!dragging.current) {
        if (auto) theta.current += AUTO_SPEED * dt;
        else if (target.current !== null) {
          theta.current += (target.current - theta.current) * Math.min(1, dt * 7);
          if (Math.abs(target.current - theta.current) < 0.002) {
            theta.current = target.current;
            target.current = null;
          }
        } else if (Math.abs(velocity.current) > 0.01) {
          theta.current += velocity.current * dt;
          velocity.current *= Math.pow(0.06, dt);
        }
      }
      const moving = theta.current !== before || !!dragging.current;
      settledFor = moving ? 0 : settledFor + dt;
      // Once the product rests, the print area facing the customer becomes the active one.
      if (scene && settledFor > 0.25 && settledFor - dt <= 0.25 && !auto) {
        let best = scene.views[0];
        for (const v of scene.views) if (Math.abs(shortest(theta.current, v.angle) - theta.current) < Math.abs(shortest(theta.current, best.angle) - theta.current)) best = v;
        const z = best.zones[0];
        if (z && z.id !== useStudio.getState().activeZone) {
          selfSelected.current = true;
          setActiveZone(z.id);
        }
      }
      if (spin) drawSpin(canvas, spin);
      else if (scene && (moving || dirty.current)) {
        dirty.current = false;
        const [w, h] = fit(canvas);
        gl.setScene(scene.views, scene.profile);
        const out = gl.render(w, h, theta.current, stageFrame(w, h, zoom.current), inks.current, 'full', tintColor);
        const ctx = canvas.getContext('2d')!;
        ctx.clearRect(0, 0, w, h);
        ctx.drawImage(out, 0, 0);
      }
      raf = requestAnimationFrame(loop);
    };
    raf = requestAnimationFrame(loop);
    const onResize = () => (dirty.current = true);
    window.addEventListener('resize', onResize);
    return () => {
      cancelAnimationFrame(raf);
      window.removeEventListener('resize', onResize);
    };
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [scene, spin, auto, tintColor, setActiveZone]);

  const onDown = (e: React.PointerEvent) => {
    setAuto(false);
    target.current = null;
    velocity.current = 0;
    dragging.current = { x: e.clientX, t: performance.now() };
    (e.target as HTMLElement).setPointerCapture(e.pointerId);
  };
  const onMove = (e: React.PointerEvent) => {
    const d = dragging.current;
    if (!d) return;
    const now = performance.now();
    // Dragging right brings the product's left-hand side (as seen) towards the customer.
    const delta = -(e.clientX - d.x) * RAD_PER_PX;
    theta.current += delta;
    velocity.current = (delta / Math.max(1, now - d.t)) * 1000;
    d.x = e.clientX;
    d.t = now;
  };
  const onUp = () => {
    if (dragging.current && performance.now() - dragging.current.t > 80) velocity.current = 0;
    dragging.current = null;
  };
  const onWheel = (e: React.WheelEvent) => {
    zoom.current = Math.min(2.6, Math.max(0.7, zoom.current * (e.deltaY < 0 ? 1.08 : 1 / 1.08)));
    dirty.current = true;
  };

  if (!turntable()) return null;
  const viewList = scene?.views.filter((v) => v.zones.length) ?? [];

  return (
    <div className="ps-mockups ps-turntable">
      <div className="ps-mockups__main">
        <div className="ps-turntable__floor" aria-hidden="true" />
        <canvas
          ref={canvasRef}
          className="ps-spin"
          onPointerDown={onDown}
          onPointerMove={onMove}
          onPointerUp={onUp}
          onPointerCancel={onUp}
          onWheel={onWheel}
          onDoubleClick={() => setView('2d')}
          aria-label={t('spinHint')}
          role="img"
        />
        {busy && (
          <div className="ps-turntable__loading">
            <span className="ps-spinner" />
          </div>
        )}
        <div className="ps-spin__tools">
          <button type="button" className={'ps-chip' + (auto ? ' is-active' : '')} aria-pressed={auto} onClick={() => { target.current = null; setAuto(!auto); }}>
            <Icon name="reset" size={14} /> {t('spin360')}
          </button>
          <span className="ps-spin__hint">{t('spinHint')}</span>
          {spin && <span className="ps-badge ps-badge--real">{t('realPhotos', spin.length)}</span>}
        </div>
      </div>
      {viewList.length > 1 && (
        <div className="ps-mockups__strip" role="tablist">
          {viewList.map((v, i) => {
            const z = v.zones[0];
            return (
              <button
                key={v.url + v.angle}
                type="button"
                role="tab"
                aria-selected={v.zones.some((x) => x.id === activeZone)}
                className={'ps-mockups__thumb' + (v.zones.some((x) => x.id === activeZone) ? ' is-active' : '')}
                onClick={() => {
                  setAuto(false);
                  target.current = shortest(theta.current, v.angle);
                  if (z.id !== activeZone) {
                    selfSelected.current = true;
                    setActiveZone(z.id);
                  }
                }}
                onDoubleClick={() => {
                  setActiveZone(z.id);
                  setView('2d');
                }}
              >
                {thumbs[i] ? <img src={thumbs[i]} alt="" /> : <span className="ps-skeleton" />}
                <span>{z.name}</span>
              </button>
            );
          })}
        </div>
      )}
      <p className="ps-viewer__note">{t(spin ? 'spinNote' : 'turntableNote')}</p>
    </div>
  );
}
