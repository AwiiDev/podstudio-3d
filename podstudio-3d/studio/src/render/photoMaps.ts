// Pixel analysis of a product photo (silhouette, fabric shading, fold displacement). Pure computation on
// raw RGBA pixels, so it runs in a worker (photoWorker.ts) and, as a fallback, on the main thread.

export interface PhotoMaps {
  /** Silhouette opacity per pixel. */
  alpha: Uint8ClampedArray;
  /** Shadow and highlight strength per pixel (alpha of the overlay layers). */
  shadow: Uint8ClampedArray;
  highlight: Uint8ClampedArray;
  dispX: Float32Array;
  dispY: Float32Array;
  /** Packed for the GPU: shadow, highlight, displacement x and y (128 + 4 × px). */
  maps: Uint8Array;
  bbox: { x: number; y: number; w: number; h: number };
  median: number;
}

export function computeMaps(px: Uint8ClampedArray, w: number, h: number): PhotoMaps {
  const n = w * h;

  // 1. Silhouette.
  const alpha = new Uint8ClampedArray(n);
  let transparent = 0;
  for (let i = 0; i < n; i++) {
    alpha[i] = px[i * 4 + 3];
    if (alpha[i] < 250) transparent++;
  }
  if (transparent < n * 0.01) {
    floodFillBackground(px, w, h, alpha);
    keepLargestComponent(alpha, w, h);
    erode(alpha, w, h); // Drops the one-pixel fringe of background colour left around the product.
  } else {
    keepLargestComponent(alpha, w, h);
  }

  // 2. Luminance (perceptual) and the product's median luminance.
  const lum = new Float32Array(n);
  const hist = new Uint32Array(256);
  let inside = 0;
  for (let i = 0; i < n; i++) {
    const l = (0.2126 * px[i * 4] + 0.7152 * px[i * 4 + 1] + 0.0722 * px[i * 4 + 2]) / 255;
    lum[i] = l;
    if (alpha[i] > 128) {
      hist[Math.round(l * 255)]++;
      inside++;
    }
  }
  let acc = 0;
  let median = 0.8;
  for (let v = 0; v < 256; v++) {
    acc += hist[v];
    if (acc >= inside / 2) {
      median = v / 255;
      break;
    }
  }
  median = Math.min(0.97, Math.max(0.05, median));

  // 3. Shadow / highlight maps, applied over prints with "source-atop".
  const shadow = new Uint8ClampedArray(n);
  const highlight = new Uint8ClampedArray(n);
  let minX = w, minY = h, maxX = 0, maxY = 0;
  for (let i = 0; i < n; i++) {
    if (alpha[i] < 8) continue;
    const x = i % w;
    const y = (i / w) | 0;
    if (x < minX) minX = x;
    if (x > maxX) maxX = x;
    if (y < minY) minY = y;
    if (y > maxY) maxY = y;
    const d = lum[i] - median;
    // Ink is not lightened much by a fabric highlight: keep that one subtle or prints look washed out.
    if (d < 0) shadow[i] = Math.min(220, (-d / median) * 1.15 * 255);
    else highlight[i] = Math.min(60, (d / (1 - median)) * 0.25 * 255);
  }
  const maps = new Uint8Array(n * 4);

  // 4. Displacement from the gradient of a blurred luminance: prints shift away from fold ridges.
  const blurred = boxBlur(lum, w, h, Math.max(2, Math.round(Math.max(w, h) / 220)));
  const dispX = new Float32Array(n);
  const dispY = new Float32Array(n);
  const strength = Math.max(w, h) / 90;
  for (let y = 1; y < h - 1; y++) {
    for (let x = 1; x < w - 1; x++) {
      const i = y * w + x;
      dispX[i] = (blurred[i + 1] - blurred[i - 1]) * strength;
      dispY[i] = (blurred[i + w] - blurred[i - w]) * strength;
    }
  }
  for (let i = 0; i < n; i++) {
    maps[i * 4] = shadow[i];
    maps[i * 4 + 1] = highlight[i];
    maps[i * 4 + 2] = Math.max(0, Math.min(255, 128 + Math.round(dispX[i] * 4)));
    maps[i * 4 + 3] = Math.max(0, Math.min(255, 128 + Math.round(dispY[i] * 4)));
  }

  return {
    alpha,
    shadow,
    highlight,
    dispX,
    dispY,
    maps,
    bbox: maxX > minX ? { x: minX / w, y: minY / h, w: (maxX - minX + 1) / w, h: (maxY - minY + 1) / h } : { x: 0, y: 0, w: 1, h: 1 },
    median,
  };
}

/** Marks as transparent every pixel connected to the border whose colour is close to the background. */
function floodFillBackground(px: Uint8ClampedArray, w: number, h: number, alpha: Uint8ClampedArray): void {
  // Reference background colour: median of the border pixels.
  const border: number[][] = [];
  for (let x = 0; x < w; x += 2) border.push(rgb(px, x), rgb(px, (h - 1) * w + x));
  for (let y = 0; y < h; y += 2) border.push(rgb(px, y * w), rgb(px, y * w + w - 1));
  const ref = [0, 1, 2].map((c) => border.map((b) => b[c]).sort((a, b) => a - b)[border.length >> 1]);
  const tol = 34;
  const dist = (i: number) => Math.abs(px[i * 4] - ref[0]) + Math.abs(px[i * 4 + 1] - ref[1]) + Math.abs(px[i * 4 + 2] - ref[2]);

  const seen = new Uint8Array(w * h);
  const stack: number[] = [];
  const push = (i: number) => {
    if (!seen[i] && dist(i) < tol) {
      seen[i] = 1;
      stack.push(i);
    }
  };
  for (let x = 0; x < w; x++) {
    push(x);
    push((h - 1) * w + x);
  }
  for (let y = 0; y < h; y++) {
    push(y * w);
    push(y * w + w - 1);
  }
  while (stack.length) {
    const i = stack.pop()!;
    alpha[i] = 0;
    const x = i % w;
    if (x > 0) push(i - 1);
    if (x < w - 1) push(i + 1);
    if (i >= w) push(i - w);
    if (i < w * (h - 1)) push(i + w);
  }
  // Soften the edge by one pixel.
  for (let i = w; i < w * (h - 1); i++) {
    if (alpha[i] && (!alpha[i - 1] || !alpha[i + 1] || !alpha[i - w] || !alpha[i + w])) alpha[i] = 160;
  }
}

/**
 * Keeps only the product: the largest connected opaque region. Removes specks left by textured
 * backgrounds (carpet, wood) and stray objects at the photo's edges.
 */
function keepLargestComponent(alpha: Uint8ClampedArray, w: number, h: number): void {
  const n = w * h;
  const label = new Int32Array(n);
  const sizes: number[] = [0];
  const stack: number[] = [];
  for (let start = 0; start < n; start++) {
    if (alpha[start] < 64 || label[start]) continue;
    const id = sizes.length;
    let size = 0;
    label[start] = id;
    stack.push(start);
    // Neighbours are visited inline: allocating a small array per pixel made this the slowest step.
    const visit = (j: number) => {
      if (!label[j] && alpha[j] >= 64) {
        label[j] = id;
        stack.push(j);
      }
    };
    while (stack.length) {
      const i = stack.pop()!;
      size++;
      const x = i % w;
      if (x > 0) visit(i - 1);
      if (x < w - 1) visit(i + 1);
      if (i >= w) visit(i - w);
      if (i < n - w) visit(i + w);
    }
    sizes.push(size);
  }
  if (sizes.length <= 2) return;
  // A loop, not Math.max(...sizes): a noisy background can produce more components than the call stack allows.
  let keep = 1;
  for (let k = 2; k < sizes.length; k++) if (sizes[k] > sizes[keep]) keep = k;
  for (let i = 0; i < n; i++) {
    if (label[i] !== keep) {
      // Low-alpha edge pixels touching the product are kept (anti-aliasing); everything else goes.
      if (label[i] || alpha[i] >= 64) alpha[i] = 0;
    }
  }
}

function erode(alpha: Uint8ClampedArray, w: number, h: number): void {
  const src = alpha.slice();
  for (let y = 1; y < h - 1; y++) {
    for (let x = 1; x < w - 1; x++) {
      const i = y * w + x;
      alpha[i] = Math.min(src[i], src[i - 1], src[i + 1], src[i - w], src[i + w]);
    }
  }
}

function rgb(px: Uint8ClampedArray, i: number): number[] {
  return [px[i * 4], px[i * 4 + 1], px[i * 4 + 2]];
}

function boxBlur(src: Float32Array, w: number, h: number, r: number): Float32Array {
  const tmp = new Float32Array(src.length);
  const out = new Float32Array(src.length);
  for (let y = 0; y < h; y++) {
    let sum = 0;
    for (let x = -r; x <= r; x++) sum += src[y * w + Math.min(w - 1, Math.max(0, x))];
    for (let x = 0; x < w; x++) {
      tmp[y * w + x] = sum / (2 * r + 1);
      sum += src[y * w + Math.min(w - 1, x + r + 1)] - src[y * w + Math.max(0, x - r)];
    }
  }
  for (let x = 0; x < w; x++) {
    let sum = 0;
    for (let y = -r; y <= r; y++) sum += tmp[Math.min(h - 1, Math.max(0, y)) * w + x];
    for (let y = 0; y < h; y++) {
      out[y * w + x] = sum / (2 * r + 1);
      sum += tmp[Math.min(h - 1, y + r + 1) * w + x] - tmp[Math.max(0, y - r) * w + x];
    }
  }
  return out;
}
