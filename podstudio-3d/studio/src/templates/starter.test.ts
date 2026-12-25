import { describe, expect, it } from 'vitest';
import outline from '../generated/icons-outline.json';
import filled from '../generated/icons-filled.json';
import { PALETTES, STARTER_TEMPLATES, recolor } from './starter';
import { FONTS } from '../fonts';
import { qrModules } from '../render/library';

describe('starter templates', () => {
  it('only use icons that exist in the bundled set', () => {
    for (const tpl of STARTER_TEMPLATES) {
      for (const o of tpl.objects) {
        if (o.type !== 'icon') continue;
        const set = (o.iconStyle === 'filled' ? filled : outline) as Record<string, string>;
        expect(set[o.icon], `${tpl.id} uses ${o.iconStyle} icon "${o.icon}"`).toBeTruthy();
      }
    }
  });

  it('only use bundled fonts and stay inside their 100 mm box', () => {
    for (const tpl of STARTER_TEMPLATES) {
      for (const o of tpl.objects) {
        if (o.type === 'text') expect(FONTS as readonly string[]).toContain(o.fontFamily);
        expect(o.x).toBeGreaterThanOrEqual(0);
        expect(o.x).toBeLessThanOrEqual(100);
      }
    }
  });

  it('have unique ids', () => {
    const ids = STARTER_TEMPLATES.map((t) => t.id);
    expect(new Set(ids).size).toBe(ids.length);
  });

  it('recolour consistently: same source colour → same palette colour, white kept', () => {
    const tpl = STARTER_TEMPLATES.find((t) => t.id === 's-no-pain')!;
    const out = recolor(tpl.objects, PALETTES.find((p) => p.id === 'ocean')!.colors);
    const fills = out.map((o) => (o as { fill?: string }).fill);
    expect(fills[0]).toBe('#03045e');
    expect(fills).not.toContain('#ff3b30');
    expect(recolor(tpl.objects, [])).toBe(tpl.objects);
  });
});

describe('QR codes', () => {
  it('produce a square module matrix that changes with the content', () => {
    const a = qrModules('https://example.com');
    const b = qrModules('https://example.com/other');
    expect(a.length).toBe(a[0].length);
    expect(a.length).toBeGreaterThanOrEqual(21);
    expect(JSON.stringify(a)).not.toBe(JSON.stringify(b));
  });
});
