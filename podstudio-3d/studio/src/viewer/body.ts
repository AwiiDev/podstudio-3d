// Image-based body model for the photographic turntable.
//
// The product is sliced into horizontal rows. Each row holds up to three elliptical cross-sections: the
// torso (width from the front photo, depth from the side photos) and, for garments, the two sleeves as
// tubes. At 0°, 90°, 180° and 270° the outline is the photographed one, and in between the product
// turns continuously. Colours always come from the real photos (see turntable.ts); this file only holds
// the geometry and the way a flat print lies on it.
//
// Object space: x to the viewer's right in the front photo, z towards the front camera, lengths in
// "product heights" (1 = height of the product's bounding box in each photo). A camera at angle θ sits
// in direction (sin θ, cos θ) in the (x, z) plane: 0 front, 90° wearer's left, 180° back, 270° right.

export const ROWS = 384;
/**
 * Cross-sections per row: the torso, then the sleeves as half-tubes (front halves shaped by the front
 * photo, back halves by the back photo, since sleeves hang differently seen from each side).
 */
export const LOBES = 5;
export const LOBE_TORSO = 0;
export const LOBE_FRONT_LEFT = 1;
export const LOBE_FRONT_RIGHT = 2;
export const LOBE_BACK_LEFT = 3;
export const LOBE_BACK_RIGHT = 4;
/** Depth/width ratio assumed for rows no side photo covers. */
const DEFAULT_DEPTH_RATIO = 0.45;

export interface Box {
  x: number;
  y: number;
  w: number;
  h: number;
}

/** Opaque runs of one row, as [left, right] pairs relative to the box centre, in product heights. */
export type RowRuns = number[][][];

export interface Extents {
  /** Per row, silhouette left and right edges relative to the box centre, in product heights (NaN: empty row). */
  left: Float32Array;
  right: Float32Array;
}

export interface Profile {
  rows: number;
  /** rows × LOBES × (centre x, half-width a, centre z, half-depth b); a = 0 when absent. Lobe-major. */
  data: Float32Array;
}

export interface Ellipse {
  cx: number;
  a: number;
  cz: number;
  b: number;
}

/** Opaque runs of each row of a silhouette (gaps of a pixel or two are bridged). */
export function rowRuns(alpha: ArrayLike<number>, width: number, height: number, bbox: Box, rows = ROWS): RowRuns {
  const out: RowRuns = [];
  const bx = bbox.x * width;
  const bw = bbox.w * width;
  const by = bbox.y * height;
  const bh = bbox.h * height;
  const cx = bx + bw / 2;
  const x0 = Math.max(0, Math.floor(bx));
  const x1 = Math.min(width - 1, Math.ceil(bx + bw));
  const bridge = Math.max(2, Math.round(width / 400));
  for (let r = 0; r < rows; r++) {
    const y = Math.min(height - 1, Math.floor(by + ((r + 0.5) / rows) * bh));
    const row = y * width;
    const runs: number[][] = [];
    let start = -1;
    let lastOn = -10;
    for (let x = x0; x <= x1 + 1; x++) {
      const on = x <= x1 && alpha[row + x] > 127;
      if (on) {
        if (start < 0) start = x;
        else if (x - lastOn > bridge) {
          runs.push([start, lastOn + 1]);
          start = x;
        }
        lastOn = x;
      }
    }
    if (start >= 0) runs.push([start, lastOn + 1]);
    out.push(runs.map(([a, b]) => [(a - cx) / bh, (b - cx) / bh]));
  }
  return out;
}

/** Outermost edges of each row. */
export function rowExtents(alpha: ArrayLike<number>, width: number, height: number, bbox: Box, rows = ROWS): Extents {
  return extentsOf(rowRuns(alpha, width, height, bbox, rows));
}

function extentsOf(runs: RowRuns): Extents {
  const left = new Float32Array(runs.length).fill(NaN);
  const right = new Float32Array(runs.length).fill(NaN);
  runs.forEach((row, r) => {
    if (!row.length) return;
    left[r] = row[0][0];
    right[r] = row[row.length - 1][1];
  });
  return { left, right };
}

interface Split {
  torso: [number, number] | null;
  left: [number, number] | null;
  right: [number, number] | null;
}

/**
 * Separates the torso from the sleeves in the front silhouette. Below the armpits the sleeves are
 * separate runs; above, they merge with the shoulders, so there the torso keeps the width it has at
 * the armpits and whatever sticks out is sleeve.
 */
export function splitSleeves(runs: RowRuns): Split[] {
  const n = runs.length;
  const torsoRun = runs.map((row) => {
    if (!row.length) return null;
    // The run under the centre line, or the widest one.
    const centre = row.find(([a, b]) => a <= 0 && b >= 0);
    return centre ?? row.reduce((p, q) => (q[1] - q[0] > p[1] - p[0] ? q : p));
  });
  const separated = (r: number) => {
    const t = torsoRun[r];
    if (!t) return false;
    return runs[r].some(([, b]) => b < t[0]) && runs[r].some(([a]) => a > t[1]);
  };
  let armpit = -1;
  for (let r = 0; r < n; r++) {
    // Several consecutive rows, so a stray speck is not taken for a sleeve.
    if (separated(r) && separated(Math.min(n - 1, r + 1)) && separated(Math.min(n - 1, r + 2))) {
      armpit = r;
      break;
    }
  }
  return runs.map((row, r) => {
    const t = torsoRun[r];
    if (!t) return { torso: null, left: null, right: null };
    const outerL = row[0][0];
    const outerR = row[row.length - 1][1];
    if (armpit < 0) return { torso: [outerL, outerR], left: null, right: null };
    if (r < armpit) {
      const ref = torsoRun[armpit]!;
      const tl = Math.max(t[0], ref[0]);
      const tr = Math.min(t[1], ref[1]);
      const min = (tr - tl) * 0.04;
      return { torso: [tl, tr], left: tl - outerL > min ? [outerL, tl] : null, right: outerR - tr > min ? [tr, outerR] : null };
    }
    const leftRuns = row.filter(([, b]) => b < t[0]);
    const rightRuns = row.filter(([a]) => a > t[1]);
    return {
      torso: [t[0], t[1]],
      left: leftRuns.length ? [leftRuns[0][0], leftRuns[leftRuns.length - 1][1]] : null,
      right: rightRuns.length ? [rightRuns[0][0], rightRuns[rightRuns.length - 1][1]] : null,
    };
  });
}

function mean(values: number[]): number {
  return values.reduce((a, b) => a + b, 0) / values.length;
}

/**
 * Builds the cross-sections. The left camera (wearer's left, +x) sees -z to its right, the right camera
 * sees +z; the back photo only matters when there is no front one.
 */
export function buildProfile(views: { front?: RowRuns; back?: RowRuns; left?: Extents; right?: Extents }, rows = ROWS): Profile {
  const mirrored = (runs: RowRuns): RowRuns => runs.map((row) => row.map(([a, b]) => [-b, -a]).reverse());
  const backRuns = views.back ? mirrored(views.back) : null;
  const widthRuns = views.front ?? backRuns;
  const data = new Float32Array(rows * LOBES * 4);
  if (!widthRuns) return { rows, data };
  const split = splitSleeves(widthRuns);
  const backSplit = backRuns ? splitSleeves(backRuns) : split;
  const lobes = Array.from({ length: LOBES }, () => new Float32Array(rows * 4));
  const torso = lobes[LOBE_TORSO];
  const depthAt = (r: number): [number, number] | null => {
    const zMin: number[] = [];
    const zMax: number[] = [];
    if (views.left && !Number.isNaN(views.left.left[r])) {
      zMin.push(-views.left.right[r]);
      zMax.push(-views.left.left[r]);
    }
    if (views.right && !Number.isNaN(views.right.left[r])) {
      zMin.push(views.right.left[r]);
      zMax.push(views.right.right[r]);
    }
    return zMin.length ? [mean(zMin), mean(zMax)] : null;
  };
  // In the side photos the sleeves add to the body's depth. The chest, measured below the sleeves,
  // bounds it: shoulders are not deeper than the chest.
  const chest: [number, number][] = [];
  for (let r = 0; r < rows; r++) {
    const d = depthAt(r);
    if (d && split[r].torso && !split[r].left && !split[r].right && !backSplit[r].left && !backSplit[r].right) chest.push(d);
  }
  const median = (v: number[]) => v.sort((p, q) => p - q)[v.length >> 1];
  const chestBack = chest.length ? median(chest.map((d) => d[0])) : -Infinity;
  const chestFront = chest.length ? median(chest.map((d) => d[1])) : Infinity;
  const slack = chest.length ? (chestFront - chestBack) * 0.08 : 0;
  for (let r = 0; r < rows; r++) {
    const s = split[r];
    if (!s.torso) continue;
    const d = depthAt(r);
    const zMin: number[] = d ? [Math.max(d[0], chestBack - slack)] : [];
    const zMax: number[] = d ? [Math.min(d[1], chestFront + slack)] : [];
    const a = (s.torso[1] - s.torso[0]) / 2;
    let cz = 0;
    let b = a * DEFAULT_DEPTH_RATIO;
    if (zMin.length) {
      const z0 = mean(zMin);
      const z1 = mean(zMax);
      cz = (z0 + z1) / 2;
      b = (z1 - z0) / 2;
    }
    b = Math.max(b, a * 0.05);
    torso.set([(s.torso[0] + s.torso[1]) / 2, a, cz, b], r * 4);
    // Sleeves: round tubes, never deeper than the body.
    const bs = backSplit[r];
    const sleeves: [[number, number] | null, Float32Array][] = [
      [s.left, lobes[LOBE_FRONT_LEFT]],
      [s.right, lobes[LOBE_FRONT_RIGHT]],
      [bs.left, lobes[LOBE_BACK_LEFT]],
      [bs.right, lobes[LOBE_BACK_RIGHT]],
    ];
    for (const [lobe, out] of sleeves) {
      if (!lobe) continue;
      const la = (lobe[1] - lobe[0]) / 2;
      out.set([(lobe[0] + lobe[1]) / 2, la, cz, Math.min(b, Math.max(la * 0.9, a * 0.05))], r * 4);
    }
  }
  lobes.forEach((l, i) => data.set(smooth(l, rows), rows * 4 * i));
  return { rows, data };
}

/** Median of 5 then a 3-row average per channel: removes single-row spikes (tags, stray pixels). */
function smooth(src: Float32Array, rows: number): Float32Array {
  const med = new Float32Array(src.length);
  for (let r = 0; r < rows; r++) {
    if (src[r * 4 + 1] <= 0) continue;
    for (let c = 0; c < 4; c++) {
      const win: number[] = [];
      for (let k = -2; k <= 2; k++) {
        const j = r + k;
        if (j >= 0 && j < rows && src[j * 4 + 1] > 0) win.push(src[j * 4 + c]);
      }
      win.sort((p, q) => p - q);
      med[r * 4 + c] = win[win.length >> 1];
    }
  }
  const out = new Float32Array(src.length);
  for (let r = 0; r < rows; r++) {
    if (med[r * 4 + 1] <= 0) continue;
    for (let c = 0; c < 4; c++) {
      let sum = 0;
      let count = 0;
      for (let k = -1; k <= 1; k++) {
        const j = r + k;
        if (j >= 0 && j < rows && med[j * 4 + 1] > 0) {
          sum += med[j * 4 + c];
          count++;
        }
      }
      out[r * 4 + c] = sum / count;
    }
  }
  return out;
}

/** Depth towards a camera at angle θ of the ellipse point t. */
export function depth(e: Ellipse, theta: number, t: number): number {
  return (e.cx + e.a * Math.cos(t)) * Math.sin(theta) + (e.cz + e.b * Math.sin(t)) * Math.cos(theta);
}

/** Ellipse parameter of the surface point seen at lateral position `l` by a camera at angle θ (null: outside). */
export function surfaceParam(e: Ellipse, theta: number, l: number): number | null {
  const ca = Math.cos(theta);
  const sa = Math.sin(theta);
  const l0 = e.cx * ca - e.cz * sa;
  const A = e.a * ca;
  const B = -e.b * sa;
  const R = Math.hypot(A, B);
  const q = (l - l0) / R;
  if (!(Math.abs(q) <= 1)) return null;
  const phi = Math.atan2(B, A);
  const ac = Math.acos(q);
  const t1 = phi + ac;
  const t2 = phi - ac;
  return depth(e, theta, t1) >= depth(e, theta, t2) ? t1 : t2;
}

export function lateral(e: Ellipse, theta: number, t: number): number {
  const x = e.cx + e.a * Math.cos(t);
  const z = e.cz + e.b * Math.sin(t);
  return x * Math.cos(theta) - z * Math.sin(theta);
}

function arcLength(e: Ellipse, t1: number, t2: number, steps = 12): number {
  const d = (t2 - t1) / steps;
  let s = 0;
  for (let i = 0; i < steps; i++) {
    const t = t1 + (i + 0.5) * d;
    s += Math.hypot(e.a * Math.sin(t), e.b * Math.cos(t));
  }
  return s * d;
}

function wrapAngle(x: number): number {
  return x - 2 * Math.PI * Math.floor((x + Math.PI) / (2 * Math.PI));
}

/** Ellipse parameter of the point squarely facing a camera at angle θ (its normal points at the camera). */
export function facingParam(e: Ellipse, theta: number): number {
  return Math.atan2(e.b * Math.cos(theta), e.a * Math.sin(theta));
}

/**
 * Where a surface point lies, horizontally, in the design of the camera at angle θ: the lateral position
 * of the point facing that camera plus the distance along the fabric. A print is a flat sheet in
 * millimetres laid on the body, so it follows the curve and continues round to the next side.
 * Mirrored in the shader (turntable.ts).
 */
export function wrapCoord(e: Ellipse, theta: number, t: number): number {
  const tc = facingParam(e, theta);
  // Lateral position grows with t on the camera's side when this derivative is positive.
  const dir = -e.a * Math.cos(theta) * Math.sin(tc) - e.b * Math.sin(theta) * Math.cos(tc) >= 0 ? 1 : -1;
  const dt = wrapAngle(t - tc);
  return lateral(e, theta, tc) + dir * arcLength(e, tc, tc + dt);
}

/** Turntable angle of a print area's placement, or null when it is not a view around the product. */
export function placementAngle(placement: string): number | null {
  switch (placement) {
    case 'front':
      return 0;
    case 'left':
    case 'left_sleeve':
      return Math.PI / 2;
    case 'back':
      return Math.PI;
    case 'right':
    case 'right_sleeve':
      return (3 * Math.PI) / 2;
    default:
      return null;
  }
}
