// Single source of truth for how a design object is drawn. Used by the interactive editor (react-konva),
// the realistic mockups, the 3D textures and the print files, so what the customer sees is what is printed.

import Konva from 'konva';
import type { DesignObject, DrawingObject, IconObject, ImageObject, QrObject, ShapeObject, TextObject } from '../types';
import { filteredImage, iconPath, maskPath, qrModules } from './library';
import { emojiImage } from './emoji';

/** Konva props shared by every object. `s` is pixels per millimetre. */
export function baseConfig(o: DesignObject, s: number) {
  const centred = o.type === 'ellipse';
  return {
    id: o.id,
    name: 'design-object',
    x: o.x * s,
    y: o.y * s,
    rotation: o.rotation,
    opacity: o.opacity,
    visible: o.visible,
    scaleX: o.flipX ? -1 : 1,
    scaleY: o.flipY ? -1 : 1,
    offsetX: centred ? 0 : (o.width * s) / 2,
    offsetY: centred ? 0 : (o.height * s) / 2,
  };
}

// ---------------------------------------------------------------- Text

/** Typography shared by straight and curved text (local coordinates, no transform). */
function typography(o: TextObject, s: number) {
  return {
    fontFamily: `"${o.fontFamily}", sans-serif`,
    fontSize: o.fontSize * s,
    fontStyle: o.fontStyle,
    letterSpacing: o.letterSpacing * s,
    fill: o.fill,
    stroke: o.stroke || undefined,
    strokeWidth: o.stroke ? o.strokeWidth * s : 0,
    fillAfterStrokeEnabled: true,
  };
}

export function isCurved(o: TextObject): boolean {
  return !!o.curveStyle && o.curveStyle !== 'none' && (o.curveStyle === 'circle' || Math.abs(o.curve ?? 0) >= 1);
}

/** Natural single-line length of the text in px at scale s. */
function lineLength(o: TextObject, s: number): number {
  const t = new Konva.Text({ ...typography(o, s), text: o.text.replace(/\n/g, ' ') });
  const w = t.width();
  t.destroy();
  return Math.max(1, w);
}

/** SVG path the curved text follows, in px. Returned path starts near (0, 0); bounds are measured later. */
export function curvePath(o: TextObject, s: number): string {
  const L = lineLength(o, s) * 1.02;
  const amount = Math.max(-100, Math.min(100, o.curve ?? 0)) / 100;
  switch (o.curveStyle) {
    case 'circle': {
      const R = L / (2 * Math.PI) + (o.fontSize * s) / 2;
      // Starts at the bottom and runs clockwise, so the text's middle sits at the top of the circle.
      return `M ${R} ${2 * R} A ${R} ${R} 0 1 1 ${R} 0 A ${R} ${R} 0 1 1 ${R} ${2 * R}`;
    }
    case 'wave': {
      const amp = Math.abs(amount) * o.fontSize * s * 0.9 * Math.sign(amount || 1);
      const waves = 2;
      const seg = L / (waves * 2);
      let d = `M 0 ${Math.abs(amp)}`;
      for (let i = 0; i < waves * 2; i++) {
        const y = Math.abs(amp) + (i % 2 === 0 ? -amp : amp) * 2;
        d += ` Q ${seg * i + seg / 2} ${y} ${seg * (i + 1)} ${Math.abs(amp)}`;
      }
      return d;
    }
    case 'arc':
    default: {
      const theta = Math.max(0.05, Math.abs(amount) * Math.PI * 1.6);
      const R = L / theta;
      const half = Math.min(theta / 2, Math.PI * 0.999);
      const x0 = R - R * Math.sin(half);
      const x1 = R + R * Math.sin(half);
      const dy = R - R * Math.cos(half);
      // amount > 0: arch (rainbow). amount < 0: smile.
      return amount >= 0
        ? `M ${x0} ${dy} A ${R} ${R} 0 ${half * 2 > Math.PI ? 1 : 0} 1 ${x1} ${dy}`
        : `M ${x0} 0 A ${R} ${R} 0 ${half * 2 > Math.PI ? 1 : 0} 0 ${x1} 0`;
    }
  }
}

interface Box {
  x: number;
  y: number;
  width: number;
  height: number;
}

const pathBoxCache = new Map<string, Box>();

/** Bounding box of curved text along its path (px), cached because Konva measures glyph by glyph. */
function curvedBox(o: TextObject, s: number): Box {
  const key = JSON.stringify([o.text, o.fontFamily, o.fontSize, o.fontStyle, o.letterSpacing, o.curveStyle, o.curve, o.stroke ? o.strokeWidth : 0, s]);
  let box = pathBoxCache.get(key);
  if (!box) {
    const node = new Konva.TextPath({ ...typography(o, s), text: o.text.replace(/\n/g, ' '), data: curvePath(o, s), align: 'center' });
    const r = node.getSelfRect();
    node.destroy();
    box = { x: r.x, y: r.y, width: Math.max(1, r.width), height: Math.max(1, r.height) };
    if (pathBoxCache.size > 300) pathBoxCache.clear();
    pathBoxCache.set(key, box);
  }
  return box;
}

export type TextLayer = { kind: 'text'; props: Konva.TextConfig } | { kind: 'path'; props: Konva.TextPathConfig };

/**
 * Layers of a text object in its local box (0,0)–(width·s, height·s): effect layers first, the text last.
 * The caller positions the box with baseConfig().
 */
export function textLayers(o: TextObject, s: number): TextLayer[] {
  const w = o.width * s;
  const h = o.height * s;
  const curved = isCurved(o);
  const typo = typography(o, s);

  let main: TextLayer;
  if (curved) {
    const box = curvedBox(o, s);
    main = { kind: 'path', props: { ...typo, text: o.text.replace(/\n/g, ' '), data: curvePath(o, s), align: 'center', x: -box.x + (w - box.width) / 2, y: -box.y + (h - box.height) / 2 } };
  } else {
    main = { kind: 'text', props: { ...typo, text: o.text, x: 0, y: 0, width: w, height: h, align: o.align, verticalAlign: 'middle', lineHeight: o.lineHeight, wrap: 'word' } };
  }

  if (o.gradientTo) {
    const a = ((o.gradientAngle ?? 90) * Math.PI) / 180;
    const cx = w / 2;
    const cy = h / 2;
    const r = Math.max(w, h) / 2;
    Object.assign(main.props, {
      fillPriority: 'linear-gradient',
      fillLinearGradientStartPoint: { x: cx - Math.cos(a) * r - (main.props.x ?? 0), y: cy - Math.sin(a) * r - (main.props.y ?? 0) },
      fillLinearGradientEndPoint: { x: cx + Math.cos(a) * r - (main.props.x ?? 0), y: cy + Math.sin(a) * r - (main.props.y ?? 0) },
      fillLinearGradientColorStops: [0, o.fill, 1, o.gradientTo],
    });
  }

  const effect = o.effect ?? 'none';
  const color = o.effectColor || '#000000';
  const size = (o.effectSize ?? 2) * s;
  const angle = ((o.effectAngle ?? 45) * Math.PI) / 180;
  const layers: TextLayer[] = [];
  const copy = (extra: Record<string, unknown>): TextLayer => ({ kind: main.kind, props: { ...main.props, fillPriority: 'color', ...extra } }) as TextLayer;

  switch (effect) {
    case 'shadow':
      Object.assign(main.props, { shadowColor: color, shadowBlur: size * 0.8, shadowOffsetX: Math.cos(angle) * size, shadowOffsetY: Math.sin(angle) * size, shadowOpacity: 0.55 });
      break;
    case 'glow':
      Object.assign(main.props, { shadowColor: color, shadowBlur: size * 2, shadowOpacity: 1, shadowOffsetX: 0, shadowOffsetY: 0 });
      break;
    case 'neon':
      // Wide halo under a bright core: two blurred copies, then the text itself glowing.
      layers.push(copy({ fill: color, stroke: color, strokeWidth: (o.fontSize * s) / 18, shadowColor: color, shadowBlur: size * 3, shadowOpacity: 1, opacity: 0.9 }));
      Object.assign(main.props, { shadowColor: color, shadowBlur: size, shadowOpacity: 1 });
      break;
    case 'extrude':
    case 'longShadow': {
      // Solid 3D depth: copies stepped along the angle, one pixel apart, under the face.
      const steps = Math.min(effect === 'longShadow' ? 160 : 80, Math.max(2, Math.round(size)));
      const opacity = effect === 'longShadow' ? 0.35 : 1;
      for (let i = steps; i >= 1; i--) {
        const d = (size * i) / steps;
        layers.push(copy({ x: (main.props.x ?? 0) + Math.cos(angle) * d, y: (main.props.y ?? 0) + Math.sin(angle) * d, fill: color, stroke: color, strokeWidth: (o.stroke ? o.strokeWidth * s : 0) + 0.5, opacity }));
      }
      break;
    }
    case 'outline2':
      layers.push(copy({ fill: color, stroke: color, strokeWidth: (o.stroke ? o.strokeWidth * s : 0) * 2 + size * 2, lineJoin: 'round' }));
      break;
  }
  layers.push(main);
  return layers;
}

/** Text box size (mm): straight text keeps its width and grows in height; curved text is measured. */
export function measureTextBox(o: TextObject): { width: number; height: number } {
  const S = 10;
  if (isCurved(o)) {
    const box = curvedBox(o, S);
    return { width: Math.max(2, Math.ceil((box.width / S) * 100) / 100), height: Math.max(1, Math.ceil((box.height / S) * 100) / 100) };
  }
  const node = new Konva.Text({ ...typography(o, S), text: o.text, width: o.width * S, lineHeight: o.lineHeight, wrap: 'word' });
  const h = node.height() / S;
  node.destroy();
  return { width: o.width, height: Math.max(1, Math.round(h * 100) / 100) };
}

/** Natural single-line width (mm) of a text, used when a text is created. */
export function measureTextWidth(o: TextObject): number {
  return Math.max(2, Math.ceil((lineLength(o, 10) / 10) * 1.04 * 100) / 100);
}

// ---------------------------------------------------------------- Shapes

export function shapeStyle(o: ShapeObject, s: number) {
  return {
    fill: o.fill || undefined,
    stroke: o.stroke || undefined,
    strokeWidth: o.stroke ? o.strokeWidth * s : 0,
    strokeScaleEnabled: false,
  };
}

export function trianglePoints(w: number, h: number): number[] {
  return [w / 2, 0, w, h, 0, h];
}

export function starPoints(w: number, h: number, n: number, inner: number): number[] {
  const pts: number[] = [];
  for (let i = 0; i < n * 2; i++) {
    const r = i % 2 === 0 ? 1 : inner;
    const a = (Math.PI * i) / n - Math.PI / 2;
    pts.push(w / 2 + (Math.cos(a) * r * w) / 2, h / 2 + (Math.sin(a) * r * h) / 2);
  }
  return pts;
}

// ---------------------------------------------------------------- Icons, QR codes, image masks

export function iconConfig(o: IconObject, s: number, data: string): Konva.PathConfig {
  const filledStyle = o.iconStyle === 'filled';
  return {
    data,
    scaleX: (o.width * s) / 24,
    scaleY: (o.height * s) / 24,
    fill: filledStyle ? o.fill : undefined,
    stroke: filledStyle ? undefined : o.fill,
    strokeWidth: filledStyle ? 0 : o.strokeWidth,
    lineCap: 'round',
    lineJoin: 'round',
  };
}

/** Draws a QR code as vector squares in its w × h box (crisp at any print size), with a 2-module quiet zone. */
export function qrScene(o: QrObject, s: number) {
  return (ctx: Konva.Context) => {
    const m = qrModules(o.data);
    const n = m.length + 4;
    const w = o.width * s;
    const h = o.height * s;
    const cell = Math.min(w, h) / n;
    const ox = (w - cell * n) / 2 + cell * 2;
    const oy = (h - cell * n) / 2 + cell * 2;
    const c = (ctx as unknown as { _context: CanvasRenderingContext2D })._context;
    if (o.background) {
      c.fillStyle = o.background;
      c.fillRect(0, 0, w, h);
    }
    c.fillStyle = o.fill;
    for (let r = 0; r < m.length; r++) {
      for (let col = 0; col < m.length; col++) {
        // Slight overlap avoids hairline gaps between modules when rasterised.
        if (m[r][col]) c.fillRect(ox + col * cell, oy + r * cell, cell + 0.35, cell + 0.35);
      }
    }
  };
}

export function maskClip(o: ImageObject, s: number): ((ctx: Konva.Context) => void) | undefined {
  if (!o.mask || o.mask === 'none') return undefined;
  return (ctx) => maskPath((ctx as unknown as { _context: CanvasRenderingContext2D })._context, o.mask!, o.width * s, o.height * s);
}

export function imageCrop(o: ImageObject, img: { width: number; height: number }) {
  return o.crop ? { x: o.crop.x * img.width, y: o.crop.y * img.height, width: o.crop.width * img.width, height: o.crop.height * img.height } : undefined;
}

/** Line and arrow: drawn along the middle of their box; the colour is the stroke, or the fill if no stroke. */
export function lineConfig(o: ShapeObject, s: number) {
  const w = o.width * s;
  const h = o.height * s;
  const color = o.stroke || o.fill || '#111111';
  const sw = Math.max(0.2, o.strokeWidth || 1) * s;
  return {
    points: [o.type === 'arrow' ? 0 : sw / 2, h / 2, w - (o.type === 'arrow' ? 0 : sw / 2), h / 2],
    stroke: color,
    fill: color,
    strokeWidth: sw,
    lineCap: 'round' as const,
    lineJoin: 'round' as const,
    pointerLength: Math.max(sw * 2.5, h * 0.9),
    pointerWidth: Math.max(sw * 2.5, h * 0.9),
  };
}

/** Freehand drawing: normalised points scaled to the box, smoothed. */
export function drawingConfig(o: DrawingObject, s: number) {
  const w = o.width * s;
  const h = o.height * s;
  return {
    points: o.points.map((v, i) => (i % 2 === 0 ? v * w : v * h)),
    stroke: o.stroke,
    strokeWidth: o.strokeWidth * s,
    tension: 0.45,
    lineCap: 'round' as const,
    lineJoin: 'round' as const,
  };
}

/** Imperative node for off-screen rendering. Call ensureIcons() first when the design has icons. */
export function createNode(o: DesignObject, s: number, images: Map<string, HTMLImageElement>): Konva.Node | null {
  switch (o.type) {
    case 'icon': {
      const data = iconPath(o.iconStyle, o.icon);
      if (!data) return null;
      const group = new Konva.Group(baseConfig(o, s));
      group.add(new Konva.Path(iconConfig(o, s, data)));
      return group;
    }
    case 'qr':
      return new Konva.Shape({ ...baseConfig(o, s), width: o.width * s, height: o.height * s, sceneFunc: qrScene(o, s) });
    case 'emoji': {
      const img = emojiImage(o.emoji, o.emojiStyle);
      return img ? new Konva.Image({ ...baseConfig(o, s), image: img, width: o.width * s, height: o.height * s }) : null;
    }
    case 'line':
      return new Konva.Line({ ...baseConfig(o, s), ...lineConfig(o, s) });
    case 'arrow':
      return new Konva.Arrow({ ...baseConfig(o, s), ...lineConfig(o, s) });
    case 'drawing':
      return new Konva.Line({ ...baseConfig(o, s), ...drawingConfig(o, s) });
    case 'text': {
      const group = new Konva.Group(baseConfig(o, s));
      for (const layer of textLayers(o, s)) group.add(layer.kind === 'path' ? new Konva.TextPath(layer.props) : new Konva.Text(layer.props));
      return group;
    }
    case 'image': {
      const img = images.get(o.fileId);
      if (!img) return null;
      const group = new Konva.Group({ ...baseConfig(o, s), clipFunc: maskClip(o, s) });
      group.add(new Konva.Image({ image: filteredImage(img, o), width: o.width * s, height: o.height * s, crop: imageCrop(o, { width: img.naturalWidth, height: img.naturalHeight }) }));
      return group;
    }
    case 'rect':
      return new Konva.Rect({ ...baseConfig(o, s), ...shapeStyle(o, s), width: o.width * s, height: o.height * s, cornerRadius: (o.cornerRadius ?? 0) * s });
    case 'ellipse':
      return new Konva.Ellipse({ ...baseConfig(o, s), ...shapeStyle(o, s), radiusX: (o.width * s) / 2, radiusY: (o.height * s) / 2 });
    case 'triangle':
      return new Konva.Line({ ...baseConfig(o, s), ...shapeStyle(o, s), points: trianglePoints(o.width * s, o.height * s), closed: true });
    case 'star':
      return new Konva.Line({
        ...baseConfig(o, s),
        ...shapeStyle(o, s),
        points: starPoints(o.width * s, o.height * s, o.numPoints ?? 5, o.innerRatio ?? 0.5),
        closed: true,
      });
  }
}
