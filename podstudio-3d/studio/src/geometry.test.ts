// Runs the same fixtures as tests/php/run.php so the live client checks match the server's.
import { describe, expect, it } from 'vitest';
import fixtures from '../../tests/fixtures/validation-cases.json';
import { clampCanvasSize, effectiveDpi, printPixels, surcharge, validate } from './geometry';
import type { Asset, DesignDoc, DesignObject, ImageObject, Zone } from './types';

const zone = fixtures.zone as Zone;
const asset: Asset = { ...fixtures.asset, kind: 'upload', mime: 'image/png', url: '' };

function docWith(o: Partial<DesignObject>): DesignDoc {
  const full = {
    id: 'case', name: '', opacity: 1, visible: true, locked: false, flipX: false, flipY: false,
    fill: '#5e17eb', stroke: '', strokeWidth: 0, fileId: asset.id, ...o,
  } as unknown as DesignObject;
  return { schemaVersion: 1, zones: { front: { objects: [full] } } };
}

describe('validation parity with the PHP server', () => {
  for (const c of fixtures.cases) {
    it(c.name, () => {
      const doc = docWith(c.object as Partial<DesignObject>);
      const r = validate(doc, [zone], { [asset.id]: asset }, false);
      expect([...r.errors, ...r.warnings].map((i) => i.code)).toEqual(c.codes);
      if ('dpi' in c) {
        expect(effectiveDpi(doc.zones.front.objects[0] as ImageObject, asset.width, asset.height)).toBe(c.dpi);
      }
    });
  }
});

describe('pricing and sizes', () => {
  it('adds the base fee and the fee of each used zone', () => {
    const back: Zone = { ...zone, id: 'back', fee: 5 };
    const doc = docWith({ type: 'rect', x: 1, y: 1, width: 1, height: 1, rotation: 0 });
    doc.zones.back = doc.zones.front;
    expect(surcharge(4, [zone, back], doc)).toBe(9);
  });

  it('computes print pixels like ProductConfig::print_pixels', () => {
    expect(printPixels(zone)).toEqual({ width: 3543, height: 4724 });
  });

  it('keeps large renders under the mobile canvas limit with the same aspect ratio', () => {
    const r = clampCanvasSize(7086, 9449);
    expect(r.width * r.height).toBeLessThanOrEqual(16_000_000);
    expect(Math.abs(r.width / r.height - 7086 / 9449)).toBeLessThan(0.001);
  });
});
