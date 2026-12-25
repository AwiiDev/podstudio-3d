import { describe, expect, it } from 'vitest';
import cases from '../../tests/fixtures/pricing-cases.json';
import { quote, resolveTechnique, techniqueIssues, zoneLine } from './pricing';
import type { DesignObject, Technique, Zone } from './types';

/** Same defaults as Techniques::sanitize_one() for the fields a case leaves out. */
function technique(partial: Partial<Technique>): Technique {
  return {
    id: 'x',
    name: partial.id ?? 'x',
    description: '',
    icon: 'layers',
    enabled: true,
    allow_photos: true,
    allow_gradients: true,
    flat: 0,
    per_cm2: 0,
    per_color: 0,
    per_1000_stitches: 0,
    per_text: 0,
    per_image: 0,
    per_graphic: 0,
    setup: 0,
    setup_per_color: 0,
    min: 0,
    max_colors: 0,
    max_width_mm: 0,
    max_height_mm: 0,
    photo_colors: 4,
    stitch_density: 2.8,
    tiers: [],
    discounts: [],
    ...partial,
    // The server sorts these rows.
    ...(partial.tiers ? { tiers: [...partial.tiers].sort((a, b) => a.max_cm2 - b.max_cm2) } : {}),
  };
}

function objects(list: Record<string, unknown>[]): DesignObject[] {
  return list.map((o, i) => ({ id: 'o' + i, name: '', rotation: 0, opacity: 1, visible: true, locked: false, flipX: false, flipY: false, stroke: '', strokeWidth: 0, ...o }) as unknown as DesignObject);
}

describe('pricing (same cases as the server)', () => {
  for (const c of cases.cases) {
    it(c.name, () => {
      const line = zoneLine(cases.zone as Zone, objects(c.objects), c.technique ? technique(c.technique as Partial<Technique>) : null, c.quantity);
      for (const [k, v] of Object.entries(c.expected)) {
        const got = ['area_cm2', 'colors', 'stitches'].includes(k) ? line.metrics![k as 'area_cm2'] : line[k as 'unit'];
        expect(got, k).toBeCloseTo(v as number, 4);
      }
    });
  }

  it('quotes the whole design: base fee plus each used area, chosen technique or default', () => {
    const dtf = technique({ id: 'dtf', per_cm2: 0.03, min: 4 });
    const emb = technique({ id: 'emb', flat: 10 });
    const zones = [{ ...cases.zone, id: 'front' }, { ...cases.zone, id: 'back', fee: 0 }] as Zone[];
    const doc = {
      schemaVersion: 1 as const,
      zones: {
        front: { objects: objects([{ type: 'rect', x: 150, y: 200, width: 100, height: 50, fill: '#f00' }]), technique: 'emb' },
        back: { objects: objects([{ type: 'rect', x: 150, y: 200, width: 100, height: 50, fill: '#f00' }]) },
      },
    };
    const q = quote({ baseFee: 1, zones, techniques: [dtf, emb], defaultTechnique: 'dtf' }, doc, 1);
    // 1 + (2 + 10 embroidery) + (0 + 4 DTF minimum)
    expect(q.total).toBe(17);
    expect(resolveTechnique([dtf, emb], 'nope', 'emb')!.id).toBe('emb');
  });

  it('reports the production limits of the chosen technique', () => {
    const screen = technique({ id: 'screen', name: 'Screen printing', allow_photos: false, max_colors: 1 });
    const doc = {
      schemaVersion: 1 as const,
      zones: { front: { objects: objects([{ type: 'image', x: 100, y: 100, width: 50, height: 50, fileId: 'f' }, { type: 'rect', x: 200, y: 200, width: 50, height: 50, fill: '#00f' }]) } },
    };
    const codes = techniqueIssues({ zones: [cases.zone as Zone], techniques: [screen] }, doc).map((i) => i.code);
    expect(codes).toEqual(['technique_photos', 'technique_colors']);
  });
});
