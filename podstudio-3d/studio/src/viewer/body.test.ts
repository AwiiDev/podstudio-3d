import { describe, expect, it } from 'vitest';
import { buildProfile, lateral, rowExtents, splitSleeves, surfaceParam, wrapCoord, type Ellipse } from './body';

const circle: Ellipse = { cx: 0, a: 0.2, cz: 0, b: 0.2 };

describe('body model', () => {
  it('finds row extents of a silhouette in product heights', () => {
    // 10×10 image, product = columns 2..7 on every row.
    const alpha = new Uint8ClampedArray(100);
    for (let y = 0; y < 10; y++) for (let x = 2; x < 8; x++) alpha[y * 10 + x] = 255;
    const e = rowExtents(alpha, 10, 10, { x: 0.2, y: 0, w: 0.6, h: 1 }, 5);
    expect(e.left[0]).toBeCloseTo(-0.3);
    expect(e.right[4]).toBeCloseTo(0.3);
  });

  it('takes width from the front and depth from the sides', () => {
    const rows = 8;
    const make = (l: number, r: number) => ({ left: new Float32Array(rows).fill(l), right: new Float32Array(rows).fill(r) });
    const front = Array.from({ length: rows }, () => [[-0.3, 0.3]]);
    const p = buildProfile({ front, left: make(-0.1, 0.15) }, rows);
    expect(p.data[1]).toBeCloseTo(0.3); // a
    expect(p.data[3]).toBeCloseTo(0.125); // b
    // The left camera sees -z on its right: its silhouette [-0.1, 0.15] is z in [-0.15, 0.1].
    expect(p.data[2]).toBeCloseTo(-0.025);
  });

  it('sees exactly the photographed silhouette from the front', () => {
    const t = surfaceParam(circle, 0, 0.1)!;
    expect(lateral(circle, 0, t)).toBeCloseTo(0.1);
    expect(Math.sin(t)).toBeGreaterThan(0); // the side facing the camera
    expect(surfaceParam(circle, 0, 0.25)).toBeNull();
  });

  it('turns: the front centre moves sideways and away when the camera goes round', () => {
    const front = Math.PI / 2; // point facing the front camera
    expect(lateral(circle, 0, front)).toBeCloseTo(0);
    // Seen from the wearer's left, the front of the body is on the image's left.
    expect(lateral(circle, Math.PI / 2, front)).toBeCloseTo(-0.2);
  });

  it('lays a flat print on the curve by arc length, continuing round to the back', () => {
    const facing = Math.PI / 2;
    expect(wrapCoord(circle, 0, facing)).toBeCloseTo(0);
    // A quarter of the circumference to the right of the front centre is the right edge.
    expect(wrapCoord(circle, 0, 0)).toBeCloseTo((Math.PI * 0.2) / 2, 3);
    // Past the edge the coordinate keeps growing: the print continues onto the back.
    expect(wrapCoord(circle, 0, -0.5)).toBeGreaterThan((Math.PI * 0.2) / 2);
    // Seen from the wearer's left, the front centre is a quarter turn to the left of the side's centre.
    expect(wrapCoord(circle, Math.PI / 2, facing)).toBeCloseTo(-(Math.PI * 0.2) / 2, 3);
  });

  it('separates the sleeves from the torso, also where they join the shoulders', () => {
    const runs = [
      [[-0.4, 0.4]], // shoulders: one run
      [[-0.4, 0.4]],
      [[-0.4, -0.3], [-0.2, 0.2], [0.3, 0.4]], // armpits: three runs
      [[-0.4, -0.3], [-0.2, 0.2], [0.3, 0.4]],
      [[-0.4, -0.3], [-0.2, 0.2], [0.3, 0.4]],
      [[-0.2, 0.2]], // below the sleeves
    ];
    const s = splitSleeves(runs);
    expect(s[0].torso).toEqual([-0.2, 0.2]);
    expect(s[0].left).toEqual([-0.4, -0.2]);
    expect(s[3].right).toEqual([0.3, 0.4]);
    expect(s[5].left).toBeNull();
  });
});
