// Live price of the design. Mirrors includes/Products/Pricing.php and includes/Pricing/Metrics.php so the
// customer sees the exact amount while designing; the server computes it again and is the authority.
// Both are checked against tests/fixtures/pricing-cases.json.

import type { DesignDoc, DesignObject, Issue, Technique, Zone } from './types';
import { bounds, usedZones } from './geometry';
import { t } from './i18n';

const COVERAGE: Record<string, number> = {
  text: 0.35,
  image: 0.8,
  icon: 0.4,
  qr: 0.5,
  line: 0.3,
  arrow: 0.3,
  drawing: 0.2,
  shape: 0.85,
  outline: 0.15,
};

export interface Metrics {
  width_mm: number;
  height_mm: number;
  area_cm2: number;
  colors: string[];
  photos: number;
  gradients: boolean;
  stitches: number;
  texts: number;
  images: number;
  graphics: number;
}

/** PHP's round(): half away from zero, at a number of decimals. */
function round(v: number, decimals: number): number {
  const k = 10 ** decimals;
  return (Math.sign(v) * Math.round(Math.abs(v) * k + 1e-9)) / k;
}

export function measure(objects: DesignObject[], zone: Pick<Zone, 'width_mm' | 'height_mm'>, stitchDensity = 2.8): Metrics {
  let box: [number, number, number, number] | null = null;
  const colors = new Set<string>();
  let photos = 0;
  let gradients = false;
  let stitches = 0;
  const counts = { texts: 0, images: 0, graphics: 0 };
  const add = (c: unknown) => {
    if (typeof c === 'string' && c !== '') colors.add(c.toLowerCase());
  };
  for (const o of objects) {
    if (!o.visible) continue;
    const b = bounds(o);
    const left = Math.max(0, b.left);
    const top = Math.max(0, b.top);
    const right = Math.min(zone.width_mm, b.right);
    const bottom = Math.min(zone.height_mm, b.bottom);
    if (right <= left || bottom <= top) continue;
    box = box ? [Math.min(box[0], left), Math.min(box[1], top), Math.max(box[2], right), Math.max(box[3], bottom)] : [left, top, right, bottom];
    const r = o as unknown as Record<string, unknown>;
    const stroked = !!r.stroke && Number(r.strokeWidth ?? 0) > 0;
    let key: string;
    switch (o.type) {
      case 'text':
        counts.texts++;
        add(o.fill);
        if (stroked) add(o.stroke);
        if ((o.effect ?? 'none') !== 'none') {
          add(o.effectColor ?? '');
          if (['glow', 'neon', 'shadow', 'longShadow'].includes(o.effect!)) gradients = true;
        }
        if (o.gradientTo) {
          add(o.gradientTo);
          gradients = true;
        }
        key = 'text';
        break;
      case 'image':
        counts.images++;
        photos++;
        key = 'image';
        break;
      case 'icon':
        counts.graphics++;
        add(o.fill);
        key = 'icon';
        break;
      case 'emoji':
        // Full-colour artwork, priced and limited like a picture.
        counts.graphics++;
        photos++;
        key = 'icon';
        break;
      case 'qr':
        counts.graphics++;
        add(o.fill);
        add(o.background);
        key = 'qr';
        break;
      case 'line':
      case 'arrow':
      case 'drawing':
        counts.graphics++;
        add(r.stroke);
        key = o.type;
        break;
      default:
        counts.graphics++;
        add(r.fill);
        if (stroked) add(r.stroke);
        key = r.fill ? 'shape' : 'outline';
    }
    stitches += (right - left) * (bottom - top) * COVERAGE[key] * stitchDensity;
  }
  const bw = box ? box[2] - box[0] : 0;
  const bh = box ? box[3] - box[1] : 0;
  return {
    width_mm: round(bw, 2),
    height_mm: round(bh, 2),
    area_cm2: round((bw * bh) / 100, 2),
    colors: [...colors],
    photos,
    gradients,
    stitches: round(stitches / 100, 0) * 100,
    ...counts,
  };
}

export function colorCount(m: Metrics, tech: Technique): number {
  return m.colors.length + (m.photos ? tech.photo_colors : 0);
}

export interface ZoneLine {
  technique: string;
  fee: number;
  unit: number;
  setup: number;
  discount: number;
  metrics?: { width_mm: number; height_mm: number; area_cm2: number; colors: number; stitches: number };
  total: number;
}

export function zoneLine(zone: Pick<Zone, 'fee' | 'width_mm' | 'height_mm'>, objects: DesignObject[], tech: Technique | null, quantity: number): ZoneLine {
  const fee = zone.fee;
  if (!tech) return { technique: '', fee, unit: 0, setup: 0, discount: 0, total: round(fee, 4) };
  const m = measure(objects, zone, tech.stitch_density);
  const colors = colorCount(m, tech);
  let size = m.area_cm2 * tech.per_cm2;
  if (tech.tiers.length) {
    const tier = tech.tiers.find((row) => m.area_cm2 <= row.max_cm2) ?? tech.tiers[tech.tiers.length - 1];
    size = tier.price;
  }
  let unit =
    tech.flat +
    size +
    colors * tech.per_color +
    (m.stitches / 1000) * tech.per_1000_stitches +
    m.texts * tech.per_text +
    m.images * tech.per_image +
    m.graphics * tech.per_graphic;
  unit = Math.max(tech.min, unit);
  let discount = 0;
  for (const row of tech.discounts) if (quantity >= row.min_qty) discount = row.percent;
  unit = unit * (1 - discount / 100);
  const setup = tech.setup + colors * tech.setup_per_color;
  return {
    technique: tech.id,
    fee,
    unit: round(unit, 4),
    setup: round(setup, 4),
    discount,
    metrics: { width_mm: m.width_mm, height_mm: m.height_mm, area_cm2: m.area_cm2, colors, stitches: m.stitches },
    total: round(fee + unit + setup / quantity, 4),
  };
}

export function resolveTechnique(offered: Technique[], chosen: string | undefined, fallback: string | undefined): Technique | null {
  return offered.find((x) => x.id === chosen) ?? offered.find((x) => x.id === fallback) ?? offered[0] ?? null;
}

export interface Quote {
  base_fee: number;
  zones: Record<string, number>;
  lines: Record<string, ZoneLine>;
  total: number;
}

export function quote(config: { baseFee: number; zones: Zone[]; techniques?: Technique[]; defaultTechnique?: string }, doc: DesignDoc, quantity: number): Quote {
  const qty = Math.max(1, Math.floor(quantity));
  const offered = config.techniques ?? [];
  const lines: Record<string, ZoneLine> = {};
  const amounts: Record<string, number> = {};
  for (const id of usedZones(doc)) {
    const zone = config.zones.find((z) => z.id === id);
    if (!zone) continue;
    const tech = resolveTechnique(offered, doc.zones[id].technique, config.defaultTechnique);
    lines[id] = zoneLine(zone, doc.zones[id].objects, tech, qty);
    amounts[id] = lines[id].total;
  }
  return { base_fee: config.baseFee, zones: amounts, lines, total: round(config.baseFee + Object.values(amounts).reduce((a, b) => a + b, 0), 2) };
}

/** Production limits of the chosen techniques (same rules and messages as the server). */
export function techniqueIssues(config: { zones: Zone[]; techniques?: Technique[]; defaultTechnique?: string }, doc: DesignDoc): Issue[] {
  const issues: Issue[] = [];
  const offered = config.techniques ?? [];
  for (const id of usedZones(doc)) {
    const zone = config.zones.find((z) => z.id === id);
    const tech = zone ? resolveTechnique(offered, doc.zones[id].technique, config.defaultTechnique) : null;
    if (!zone || !tech) continue;
    const m = measure(doc.zones[id].objects, zone, tech.stitch_density);
    const issue = (code: string, message: string): Issue => ({ code, zone: id, objectId: '', message });
    if (!tech.allow_photos && m.photos) issues.push(issue('technique_photos', t('techPhotos', tech.name)));
    if (!tech.allow_gradients && m.gradients) issues.push(issue('technique_gradients', t('techGradients', tech.name)));
    const colors = colorCount(m, tech);
    if (tech.max_colors > 0 && colors > tech.max_colors) issues.push(issue('technique_colors', t('techColors', tech.name, tech.max_colors, colors)));
    if ((tech.max_width_mm > 0 && m.width_mm > tech.max_width_mm + 0.5) || (tech.max_height_mm > 0 && m.height_mm > tech.max_height_mm + 0.5)) {
      issues.push(issue('technique_size', t('techSize', tech.name, tech.max_width_mm, tech.max_height_mm)));
    }
  }
  return issues;
}
