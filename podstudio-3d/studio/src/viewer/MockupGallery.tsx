import { useEffect, useMemo, useRef, useState } from 'react';
import { garmentColor, useStudio } from '../store';
import { renderMockup } from '../render/mockup';
import { loadProductPhoto } from '../render/photo';
import type { Zone } from '../types';
import { t } from '../i18n';
import { Icon } from '../ui/Icon';

/** Turntable order: walking around the product clockwise, seen from above. */
const SPIN_ORDER: Record<string, number> = { front: 0, left: 1, left_sleeve: 1, back: 2, right: 3, right_sleeve: 3 };
const FRAME_HEIGHT = 1400;
const DEG_PER_PX = 0.45;

interface Frame {
  zone: Zone;
  canvas: HTMLCanvasElement;
}

/** Realistic mockup of a view, cropped to the product and scaled to a common height (same size in every frame). */
async function frameFor(zone: Zone, objects: Parameters<typeof renderMockup>[1], assets: Parameters<typeof renderMockup>[2], color: string | null): Promise<HTMLCanvasElement | null> {
  const mock = await renderMockup(zone, objects, assets, color);
  if (!mock || !zone.photo) return null;
  const b = (await loadProductPhoto(zone.photo.url)).bbox;
  const sw = b.w * mock.width;
  const sh = b.h * mock.height;
  const k = FRAME_HEIGHT / sh;
  const out = document.createElement('canvas');
  out.width = Math.round(sw * k);
  out.height = FRAME_HEIGHT;
  out.getContext('2d')!.drawImage(mock, b.x * mock.width, b.y * mock.height, sw, sh, 0, 0, out.width, out.height);
  return out;
}

/**
 * Photographic 360° viewer: every picture shown is a real product photo with the design composited on it.
 * Dragging turns around the product; between two photographed angles the views are blended with a slight
 * turn, and on release the viewer settles on the nearest real photo.
 */
export function MockupGallery() {
  const allZones = useStudio((s) => s.boot.config.zones);
  const zones = useMemo(() => allZones.filter((z) => z.photo).sort((a, b) => (SPIN_ORDER[a.placement] ?? 9) - (SPIN_ORDER[b.placement] ?? 9)), [allZones]);
  const doc = useStudio((s) => s.doc);
  const assets = useStudio((s) => s.assets);
  const color = useStudio(garmentColor);
  const tint = useStudio((s) => s.boot.config.tintPhotos);
  const activeZone = useStudio((s) => s.activeZone);
  const setActiveZone = useStudio((s) => s.setActiveZone);
  const setView = useStudio((s) => s.setView);

  const [frames, setFrames] = useState<Frame[]>([]);
  const [thumbs, setThumbs] = useState<Record<string, string>>({});
  const [auto, setAuto] = useState(false);
  const canvasRef = useRef<HTMLCanvasElement>(null);
  const pos = useRef(Math.max(0, zones.findIndex((z) => z.id === activeZone))); // position in frames (0 = first view)
  const target = useRef<number | null>(null);
  const velocity = useRef(0);
  const dragging = useRef<{ x: number; pos: number; t: number } | null>(null);

  // Render every view (debounced as the design changes).
  useEffect(() => {
    let alive = true;
    const timer = window.setTimeout(async () => {
      const next: Frame[] = [];
      const th: Record<string, string> = {};
      for (const zone of zones) {
        const canvas = await frameFor(zone, doc.zones[zone.id]?.objects ?? [], assets, tint ? color : null);
        if (!canvas) continue;
        next.push({ zone, canvas });
        const small = document.createElement('canvas');
        small.width = 120;
        small.height = Math.round((120 * canvas.height) / canvas.width);
        small.getContext('2d')!.drawImage(canvas, 0, 0, small.width, small.height);
        th[zone.id] = small.toDataURL('image/png');
      }
      if (alive) {
        setFrames(next);
        setThumbs(th);
      }
    }, 120);
    return () => {
      alive = false;
      window.clearTimeout(timer);
    };
  }, [zones, doc, assets, color, tint]);

  // Animation loop: drag, inertia, settle on the nearest photographed view, or auto-rotate with pauses.
  useEffect(() => {
    const canvas = canvasRef.current;
    if (!canvas || !frames.length) return;
    let raf = 0;
    let last = performance.now();
    let dwell = 0;
    const n = frames.length;
    const draw = () => {
      const now = performance.now();
      const dt = Math.min(0.05, (now - last) / 1000);
      last = now;
      if (!dragging.current) {
        if (auto && n > 1) {
          if (dwell > 0) dwell -= dt;
          else {
            const before = Math.floor(pos.current);
            pos.current += dt * 0.9;
            if (Math.floor(pos.current) !== before) {
              pos.current = Math.floor(pos.current);
              dwell = 0.9; // linger on each real photo
            }
          }
        } else if (Math.abs(velocity.current) > 0.02) {
          pos.current += velocity.current * dt;
          velocity.current *= Math.pow(0.04, dt);
        } else {
          const goal = target.current ?? Math.round(pos.current);
          pos.current += (goal - pos.current) * Math.min(1, dt * 9);
          if (Math.abs(goal - pos.current) < 0.001) {
            pos.current = goal;
            target.current = null;
          }
        }
      }
      render(canvas, frames, pos.current);
      raf = requestAnimationFrame(draw);
    };
    raf = requestAnimationFrame(draw);
    return () => cancelAnimationFrame(raf);
  }, [frames, auto]);

  // Keep the active print area in sync with the photo shown (and turn to it when a tab is clicked elsewhere).
  useEffect(() => {
    const i = frames.findIndex((f) => f.zone.id === activeZone);
    if (i < 0 || dragging.current) return;
    const n = frames.length;
    const current = ((Math.round(pos.current) % n) + n) % n;
    if (current !== i) target.current = Math.round(pos.current) + (((i - current + n + n / 2) % n) - n / 2);
  }, [activeZone, frames]);

  const onDown = (e: React.PointerEvent) => {
    setAuto(false);
    velocity.current = 0;
    target.current = null;
    dragging.current = { x: e.clientX, pos: pos.current, t: performance.now() };
    (e.target as HTMLElement).setPointerCapture(e.pointerId);
  };
  const onMove = (e: React.PointerEvent) => {
    const d = dragging.current;
    if (!d) return;
    const next = d.pos - ((e.clientX - d.x) * DEG_PER_PX) / 90;
    const now = performance.now();
    velocity.current = ((next - pos.current) / Math.max(1, now - d.t)) * 1000;
    d.t = now;
    pos.current = next;
  };
  const onUp = () => {
    dragging.current = null;
    // Report the photo we settle on as the active print area.
    const n = frames.length;
    const settle = Math.round(pos.current + velocity.current * 0.35);
    target.current = settle;
    velocity.current = 0;
    const f = frames[((settle % n) + n) % n];
    if (f && f.zone.id !== useStudio.getState().activeZone) setActiveZone(f.zone.id);
  };

  return (
    <div className="ps-mockups">
      <div className="ps-mockups__main">
        {frames.length ? (
          <canvas ref={canvasRef} className="ps-spin" onPointerDown={onDown} onPointerMove={onMove} onPointerUp={onUp} onPointerCancel={onUp} aria-label={t('spinHint')} role="img" />
        ) : (
          <div className="ps-skeleton ps-mockups__placeholder" />
        )}
        {frames.length > 1 && (
          <div className="ps-spin__tools">
            <button type="button" className={'ps-chip' + (auto ? ' is-active' : '')} aria-pressed={auto} onClick={() => setAuto(!auto)}>
              <Icon name="reset" size={14} /> 360°
            </button>
            <span className="ps-spin__hint">{t('spinHint')}</span>
          </div>
        )}
      </div>
      {zones.length > 1 && (
        <div className="ps-mockups__strip" role="tablist">
          {zones.map((z) => (
            <button key={z.id} type="button" role="tab" aria-selected={activeZone === z.id} className={'ps-mockups__thumb' + (activeZone === z.id ? ' is-active' : '')} onClick={() => { setAuto(false); setActiveZone(z.id); }} onDoubleClick={() => setView('2d')}>
              {thumbs[z.id] ? <img src={thumbs[z.id]} alt="" /> : <span className="ps-skeleton" />}
              <span>{z.name}</span>
            </button>
          ))}
        </div>
      )}
      <p className="ps-viewer__note">{t('mockupNote')}</p>
    </div>
  );
}

/** Draws the turntable at a fractional position: two neighbouring photos with a short "turn" between them. */
function render(canvas: HTMLCanvasElement, frames: Frame[], position: number): void {
  const dpr = Math.min(2, window.devicePixelRatio || 1);
  const w = canvas.clientWidth;
  const h = canvas.clientHeight;
  if (canvas.width !== Math.round(w * dpr) || canvas.height !== Math.round(h * dpr)) {
    canvas.width = Math.round(w * dpr);
    canvas.height = Math.round(h * dpr);
  }
  const ctx = canvas.getContext('2d')!;
  ctx.setTransform(dpr, 0, 0, dpr, 0, 0);
  ctx.clearRect(0, 0, w, h);
  const bg = ctx.createRadialGradient(w / 2, h * 0.45, 10, w / 2, h * 0.5, Math.max(w, h) * 0.7);
  bg.addColorStop(0, '#f7f6fb');
  bg.addColorStop(1, '#dcd9e6');
  ctx.fillStyle = bg;
  ctx.fillRect(0, 0, w, h);
  // Soft elliptical floor shadow (a squashed radial gradient, so it has no visible edges).
  ctx.save();
  ctx.translate(w / 2, h * 0.93);
  ctx.scale(1, 0.12);
  const floor = ctx.createRadialGradient(0, 0, 2, 0, 0, w * 0.3);
  floor.addColorStop(0, 'rgba(20,10,40,0.28)');
  floor.addColorStop(1, 'rgba(20,10,40,0)');
  ctx.fillStyle = floor;
  ctx.beginPath();
  ctx.arc(0, 0, w * 0.3, 0, Math.PI * 2);
  ctx.fill();
  ctx.restore();

  const n = frames.length;
  const base = Math.floor(position);
  const frac = position - base;
  const a = frames[((base % n) + n) % n].canvas;
  const b = frames[(((base + 1) % n) + n) % n].canvas;
  const ease = (x: number) => x * x * (3 - 2 * x);
  const mix = n > 1 ? ease(Math.min(1, Math.max(0, (frac - 0.2) / 0.6))) : 0;
  const scale = (h * 0.86) / FRAME_HEIGHT;
  const draw = (img: HTMLCanvasElement, alpha: number, squash: number, shift: number) => {
    if (alpha <= 0.002) return;
    const dw = img.width * scale * squash;
    const dh = img.height * scale;
    ctx.globalAlpha = alpha;
    ctx.drawImage(img, w / 2 - dw / 2 + shift * w, h * 0.06, dw, dh);
  };
  // The outgoing photo turns away (narrows, slides), the incoming one turns in.
  draw(a, 1 - mix, 1 - 0.22 * frac, -0.06 * frac);
  draw(b, mix, 0.78 + 0.22 * frac, 0.06 * (1 - frac));
  ctx.globalAlpha = 1;
}
