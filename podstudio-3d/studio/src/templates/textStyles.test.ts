import { describe, expect, it } from 'vitest';
import { FONTS } from '../fonts';
import { STYLE_CATEGORIES, styleProps, textStyles } from './textStyles';
import { PHRASE_CATEGORIES, phrases } from './phrases';

// Same lists as DesignDocument.php.
const EFFECTS = ['none', 'shadow', 'extrude', 'longShadow', 'glow', 'neon', 'outline2'];
const CURVES = ['none', 'arc', 'circle', 'wave'];
const HEX = /^#[0-9a-f]{6}$/i;

describe('text style library', () => {
  const all = textStyles([...FONTS]);

  it('offers thousands of distinct styles in every category with the bundled fonts', () => {
    expect(all.length).toBeGreaterThan(2000);
    expect(new Set(all.map((s) => s.id)).size).toBe(all.length);
    for (const c of STYLE_CATEGORIES) expect(all.some((s) => s.cat === c), c).toBe(true);
  });

  it('only produces values the server accepts, at small and large sizes', () => {
    for (const size of [3, 40, 400]) {
      for (const s of all) {
        const p = styleProps(s, size);
        expect(FONTS).toContain(p.fontFamily);
        expect(EFFECTS).toContain(p.effect);
        expect(CURVES).toContain(p.curveStyle);
        expect(p.fill).toMatch(HEX);
        for (const c of [p.stroke, p.effectColor, p.gradientTo]) if (c) expect(c).toMatch(HEX);
        expect(p.strokeWidth).toBeGreaterThanOrEqual(0);
        expect(p.strokeWidth).toBeLessThanOrEqual(20);
        expect(p.effectSize).toBeLessThanOrEqual(30);
        expect(p.letterSpacing).toBeLessThanOrEqual(50);
      }
    }
  });

  it('skips fonts the shop does not have', () => {
    expect(textStyles(['Inter']).every((s) => s.font === 'Inter')).toBe(true);
  });

  it('has phrases for every occasion in French and English', () => {
    for (const lang of ['fr-FR', 'en-US']) for (const c of PHRASE_CATEGORIES) expect(phrases(lang)[c].length).toBeGreaterThanOrEqual(10);
  });
});
