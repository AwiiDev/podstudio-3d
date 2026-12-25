// GPU renderer of the photographic turntable (WebGL 2).
//
// Every pixel is a point on the body model (body.ts). Its colour is a blend of the real photos that see
// that point, weighted by how squarely each camera faces it, so the product really turns instead of
// cross-fading. The design of each view is laid on the same surface and wrapped past the silhouette by
// arc length, then shaded with the folds of the photos. One shared context serves the 360° view, the
// thumbnails and the "other sides" overlay of the 2D editor.

import type { ProductPhoto } from '../render/photo';
import { LOBES, type Profile } from './body';

export const MAX_VIEWS = 4;

export interface TurntableView {
  photo: ProductPhoto;
  angle: number;
  /** Recolour this photo with the variant colour (light products only). */
  tint: boolean;
}

export interface Frame {
  /** Lateral position (product heights) at the left edge and per canvas width. */
  l0: number;
  dl: number;
  /** Height position (0 top of the product, 1 bottom) at the top edge and per canvas height. */
  v0: number;
  dv: number;
}

const VERT = `#version 300 es
in vec2 aPos;
out vec2 vUv;
void main() {
  vUv = vec2(aPos.x * 0.5 + 0.5, 0.5 - aPos.y * 0.5);
  gl_Position = vec4(aPos, 0.0, 1.0);
}`;

function viewBlock(k: number): string {
  return `
  if (uPresent[${k}] > 0.5) {
    float angK = uAng[${k}];
    float cK = cos(angK);
    float sK = sin(angK);
    float facing = N.x * sK + N.y * cK;
    float lat = surf.x * cK - surf.y * sK;
    vec4 box = uBox[${k}];
    float uc = box.x + box.z * 0.5;
    float vy = box.y + v * box.w;
    float kx = box.w * uAsp[${k}];
    vec2 uvk = vec2(uc + lat * kx, vy);
    vec2 disp = vec2(0.0);
    if (facing > 0.0) {
      vec4 mp = texture(uMaps${k}, uvk);
      disp = (mp.ba * 255.0 - 128.0) * 0.25 * uTexel[${k}];
      if (uMode == 0) {
        vec4 ph = texture(uPhoto${k}, uvk);
        vec3 col = ph.rgb;
        if (uTintOn[${k}] > 0.5) col = mix(col * uTint, vec3(ph.a), 0.35 * mp.g);
        float w = pow(facing, 8.0) + 1e-4;
        if (torso && sleeveRow && abs(sK) > 0.7) w *= 0.02;
        accCol += col * w;
        accA += ph.a * w;
        accW += w;
        accSh += mp.r * w;
        accHl += mp.g * w;
      }
    }
    if (uInkOn[${k}] > 0.5 && (torso || facing > 0.0)) {
      float s = torso ? wrapCoord(P, angK, t) : lat;
      vec2 iuv = vec2(uc + s * kx, vy) - disp;
      if (iuv.x >= 0.0 && iuv.x <= 1.0 && iuv.y >= 0.0 && iuv.y <= 1.0) {
        vec4 ink = texture(uInk${k}, iuv);
        inkAcc = ink + inkAcc * (1.0 - ink.a);
      }
    }
  }`;
}

const FRAG = `#version 300 es
precision highp float;
in vec2 vUv;
out vec4 outColor;
uniform sampler2D uProfile;
uniform int uRows;
uniform vec4 uFrame;
uniform float uTheta;
uniform int uMode;
uniform vec3 uTint;
uniform vec4 uBox[${MAX_VIEWS}];
uniform float uAsp[${MAX_VIEWS}];
uniform float uAng[${MAX_VIEWS}];
uniform float uTintOn[${MAX_VIEWS}];
uniform float uInkOn[${MAX_VIEWS}];
uniform float uPresent[${MAX_VIEWS}];
uniform vec2 uTexel[${MAX_VIEWS}];
${Array.from({ length: MAX_VIEWS }, (_, k) => `uniform sampler2D uPhoto${k};\nuniform sampler2D uMaps${k};\nuniform sampler2D uInk${k};`).join('\n')}
const float PI = 3.14159265;

vec4 profileAt(int lobe, float v) {
  float f = v * float(uRows) - 0.5;
  int i0 = clamp(int(floor(f)), 0, uRows - 1);
  int i1 = clamp(i0 + 1, 0, uRows - 1);
  vec4 p0 = texelFetch(uProfile, ivec2(i0, lobe), 0);
  vec4 p1 = texelFetch(uProfile, ivec2(i1, lobe), 0);
  if (p0.y <= 0.0) return p1;
  if (p1.y <= 0.0) return p0;
  return mix(p0, p1, clamp(f - floor(f), 0.0, 1.0));
}

float arcLen(vec4 P, float t1, float t2) {
  float d = (t2 - t1) / 12.0;
  float s = 0.0;
  for (int i = 0; i < 12; i++) {
    float tm = t1 + (float(i) + 0.5) * d;
    s += sqrt(P.y * P.y * sin(tm) * sin(tm) + P.w * P.w * cos(tm) * cos(tm));
  }
  return s * d;
}

// atan(y, x) on an axis is mishandled by some GPUs (atan(-0.0, 1.0) returned PI, which mirrored the
// design at exactly 0°), so axis-aligned cases are answered here.
float atan2s(float y, float x) {
  if (abs(x) <= 1e-7) return y >= 0.0 ? PI * 0.5 : -PI * 0.5;
  if (abs(y) <= 1e-9) return x > 0.0 ? 0.0 : PI;
  return atan(y, x);
}

float wrapA(float x) {
  return x - 2.0 * PI * floor((x + PI) / (2.0 * PI));
}

float lateralAt(vec4 P, float ang, float t) {
  return (P.x + P.y * cos(t)) * cos(ang) - (P.z + P.w * sin(t)) * sin(ang);
}

// Flat print laid on the fabric: lateral position of the point facing the camera plus the distance along
// the surface (see wrapCoord in body.ts).
float wrapCoord(vec4 P, float ang, float t) {
  float tc = atan2s(P.w * cos(ang), P.y * sin(ang));
  float dir = (-P.y * cos(ang) * sin(tc) - P.w * sin(ang) * cos(tc)) >= 0.0 ? 1.0 : -1.0;
  return lateralAt(P, ang, tc) + dir * arcLen(P, tc, tc + wrapA(t - tc));
}

// Front-most point of one cross-section seen at lateral l; returns depth (or -1e9 when missed) and t.
// hemi = 1 keeps only the front half (z above the centre), -1 the back half, 0 the whole ellipse.
vec2 hitLobe(vec4 P, float l, float ca, float sa, float hemi) {
  if (P.y <= 1e-4) return vec2(-1e9, 0.0);
  float l0 = P.x * ca - P.z * sa;
  float A = P.y * ca;
  float B = -P.w * sa;
  float R = sqrt(A * A + B * B);
  float q = (l - l0) / R;
  if (abs(q) > 1.0) return vec2(-1e9, 0.0);
  float phi = atan2s(B, A);
  float ac = acos(q);
  float t1 = phi + ac;
  float t2 = phi - ac;
  float d1 = (P.x + P.y * cos(t1)) * sa + (P.z + P.w * sin(t1)) * ca;
  float d2 = (P.x + P.y * cos(t2)) * sa + (P.z + P.w * sin(t2)) * ca;
  if (hemi * sin(t1) < 0.0) d1 = -1e9;
  if (hemi * sin(t2) < 0.0) d2 = -1e9;
  return d1 >= d2 ? vec2(d1, t1) : vec2(d2, t2);
}

void main() {
  float l = uFrame.x + vUv.x * uFrame.z;
  float v = uFrame.y + vUv.y * uFrame.w;
  if (v < 0.0 || v > 1.0) discard;
  float ca = cos(uTheta);
  float sa = sin(uTheta);
  vec4 P = vec4(0.0);
  vec2 best = vec2(-1e9, 0.0);
  int hitLobeIndex = 0;
  for (int lobe = 0; lobe < ${LOBES}; lobe++) {
    vec4 Q = profileAt(lobe, v);
    Q.w = max(Q.w, 1e-4);
    vec2 h = hitLobe(Q, l, ca, sa, lobe == 0 ? 0.0 : (lobe <= 2 ? 1.0 : -1.0));
    if (h.x > best.x) {
      best = h;
      P = Q;
      hitLobeIndex = lobe;
    }
  }
  // A print laid on the torso does not continue onto the sleeves: they only take what faces each camera.
  bool torso = hitLobeIndex == 0;
  // On rows with sleeves, the side photos show the sleeve where the torso is: the torso takes its colour
  // from the front and back photos there (the side ones only as a last resort), so no second sleeve appears.
  bool sleeveRow = false;
  for (int lobe = 1; lobe < ${LOBES}; lobe++) {
    if (profileAt(lobe, v).y > 1e-4) sleeveRow = true;
  }
  if (best.x < -1e8) discard;
  float t = best.y;
  vec2 surf = vec2(P.x + P.y * cos(t), P.z + P.w * sin(t));
  vec2 N = normalize(vec2(cos(t) / P.y, sin(t) / P.w));

  vec3 accCol = vec3(0.0);
  float accA = 0.0;
  float accW = 0.0;
  float accSh = 0.0;
  float accHl = 0.0;
  vec4 inkAcc = vec4(0.0);
${Array.from({ length: MAX_VIEWS }, (_, k) => viewBlock(k)).join('\n')}

  if (uMode == 1) {
    outColor = inkAcc;
    return;
  }
  if (accA <= 1e-4) discard;
  float alpha = accA / accW;
  vec3 base = accCol / accA;
  float sh = accSh / accW;
  float hl = accHl / accW;
  vec3 ink = inkAcc.a > 0.0 ? inkAcc.rgb / inkAcc.a : vec3(0.0);
  ink = mix(ink * (1.0 - sh), vec3(1.0), hl);
  vec3 rgb = mix(base, ink, inkAcc.a);
  outColor = vec4(rgb * alpha, alpha);
}`;

interface PhotoTextures {
  photo: WebGLTexture;
  maps: WebGLTexture;
}

class TurntableGL {
  readonly canvas: HTMLCanvasElement;
  private gl: WebGL2RenderingContext;
  private program: WebGLProgram;
  private loc = new Map<string, WebGLUniformLocation | null>();
  private profileTex: WebGLTexture;
  private emptyTex: WebGLTexture;
  private photoTex = new WeakMap<ProductPhoto, PhotoTextures>();
  private inkTex = new WeakMap<HTMLCanvasElement, WebGLTexture>();
  private profile: Profile | null = null;
  private views: TurntableView[] = [];

  constructor() {
    this.canvas = document.createElement('canvas');
    const gl = this.canvas.getContext('webgl2', { premultipliedAlpha: true, alpha: true, antialias: false, preserveDrawingBuffer: true });
    if (!gl) throw new Error('webgl2');
    this.gl = gl;
    this.program = this.link();
    const buf = gl.createBuffer();
    gl.bindBuffer(gl.ARRAY_BUFFER, buf);
    gl.bufferData(gl.ARRAY_BUFFER, new Float32Array([-1, -1, 3, -1, -1, 3]), gl.STATIC_DRAW);
    const pos = gl.getAttribLocation(this.program, 'aPos');
    gl.enableVertexAttribArray(pos);
    gl.vertexAttribPointer(pos, 2, gl.FLOAT, false, 0, 0);
    this.profileTex = gl.createTexture()!;
    this.emptyTex = this.texture(new Uint8Array(4), 1, 1);
  }

  private link(): WebGLProgram {
    const gl = this.gl;
    const compile = (type: number, src: string) => {
      const sh = gl.createShader(type)!;
      gl.shaderSource(sh, src);
      gl.compileShader(sh);
      if (!gl.getShaderParameter(sh, gl.COMPILE_STATUS)) throw new Error(gl.getShaderInfoLog(sh) || 'shader');
      return sh;
    };
    const p = gl.createProgram()!;
    gl.attachShader(p, compile(gl.VERTEX_SHADER, VERT));
    gl.attachShader(p, compile(gl.FRAGMENT_SHADER, FRAG));
    gl.linkProgram(p);
    if (!gl.getProgramParameter(p, gl.LINK_STATUS)) throw new Error(gl.getProgramInfoLog(p) || 'link');
    gl.useProgram(p);
    // Texture units: 0 profile, then photo/maps/ink per view.
    gl.uniform1i(this.u('uProfile', p), 0);
    for (let k = 0; k < MAX_VIEWS; k++) {
      gl.uniform1i(this.u('uPhoto' + k, p), 1 + k * 3);
      gl.uniform1i(this.u('uMaps' + k, p), 2 + k * 3);
      gl.uniform1i(this.u('uInk' + k, p), 3 + k * 3);
    }
    return p;
  }

  private u(name: string, program = this.program): WebGLUniformLocation | null {
    if (!this.loc.has(name)) this.loc.set(name, this.gl.getUniformLocation(program, name));
    return this.loc.get(name)!;
  }

  private texture(source: TexImageSource | Uint8Array, w = 0, h = 0, premultiply = false): WebGLTexture {
    const gl = this.gl;
    const tex = gl.createTexture()!;
    gl.bindTexture(gl.TEXTURE_2D, tex);
    gl.pixelStorei(gl.UNPACK_PREMULTIPLY_ALPHA_WEBGL, premultiply);
    if (source instanceof Uint8Array) gl.texImage2D(gl.TEXTURE_2D, 0, gl.RGBA, w, h, 0, gl.RGBA, gl.UNSIGNED_BYTE, source);
    else gl.texImage2D(gl.TEXTURE_2D, 0, gl.RGBA, gl.RGBA, gl.UNSIGNED_BYTE, source);
    gl.texParameteri(gl.TEXTURE_2D, gl.TEXTURE_MIN_FILTER, gl.LINEAR);
    gl.texParameteri(gl.TEXTURE_2D, gl.TEXTURE_MAG_FILTER, gl.LINEAR);
    gl.texParameteri(gl.TEXTURE_2D, gl.TEXTURE_WRAP_S, gl.CLAMP_TO_EDGE);
    gl.texParameteri(gl.TEXTURE_2D, gl.TEXTURE_WRAP_T, gl.CLAMP_TO_EDGE);
    return tex;
  }

  setScene(views: TurntableView[], profile: Profile): void {
    const gl = this.gl;
    this.views = views.slice(0, MAX_VIEWS);
    if (this.profile !== profile) {
      this.profile = profile;
      gl.bindTexture(gl.TEXTURE_2D, this.profileTex);
      gl.texImage2D(gl.TEXTURE_2D, 0, gl.RGBA32F, profile.rows, LOBES, 0, gl.RGBA, gl.FLOAT, profile.data);
      gl.texParameteri(gl.TEXTURE_2D, gl.TEXTURE_MIN_FILTER, gl.NEAREST);
      gl.texParameteri(gl.TEXTURE_2D, gl.TEXTURE_MAG_FILTER, gl.NEAREST);
    }
    for (const v of this.views) {
      if (!this.photoTex.has(v.photo)) {
        this.photoTex.set(v.photo, {
          photo: this.texture(v.photo.source, 0, 0, true),
          maps: this.texture(v.photo.maps, v.photo.width, v.photo.height),
        });
      }
    }
  }

  private ink(canvas: HTMLCanvasElement | null): WebGLTexture {
    if (!canvas) return this.emptyTex;
    let tex = this.inkTex.get(canvas);
    if (!tex) {
      tex = this.texture(canvas, 0, 0, true);
      this.inkTex.set(canvas, tex);
    }
    return tex;
  }

  /** Draws the product (mode "full") or only the designs (mode "ink") into this.canvas. */
  render(width: number, height: number, theta: number, frame: Frame, inks: (HTMLCanvasElement | null)[], mode: 'full' | 'ink', tint: string | null): HTMLCanvasElement {
    const gl = this.gl;
    if (this.canvas.width !== width || this.canvas.height !== height) {
      this.canvas.width = width;
      this.canvas.height = height;
    }
    gl.viewport(0, 0, width, height);
    gl.clearColor(0, 0, 0, 0);
    gl.clear(gl.COLOR_BUFFER_BIT);
    if (!this.profile || !this.views.length) return this.canvas;
    gl.useProgram(this.program);
    gl.activeTexture(gl.TEXTURE0);
    gl.bindTexture(gl.TEXTURE_2D, this.profileTex);
    gl.uniform1i(this.u('uRows'), this.profile.rows);
    // uFrame is (l0, v0, dl, dv) in the shader.
    gl.uniform4f(this.u('uFrame'), frame.l0, frame.v0, frame.dl, frame.dv);
    gl.uniform1f(this.u('uTheta'), theta);
    gl.uniform1i(this.u('uMode'), mode === 'full' ? 0 : 1);
    const rgb = tint ? [1, 3, 5].map((i) => parseInt(tint.slice(i, i + 2), 16) / 255) : [1, 1, 1];
    gl.uniform3f(this.u('uTint'), rgb[0], rgb[1], rgb[2]);
    const box: number[] = [];
    const asp: number[] = [];
    const ang: number[] = [];
    const tintOn: number[] = [];
    const inkOn: number[] = [];
    const present: number[] = [];
    const texel: number[] = [];
    for (let k = 0; k < MAX_VIEWS; k++) {
      const v = this.views[k];
      const tx = v ? this.photoTex.get(v.photo)! : null;
      gl.activeTexture(gl.TEXTURE1 + k * 3);
      gl.bindTexture(gl.TEXTURE_2D, tx ? tx.photo : this.emptyTex);
      gl.activeTexture(gl.TEXTURE2 + k * 3);
      gl.bindTexture(gl.TEXTURE_2D, tx ? tx.maps : this.emptyTex);
      gl.activeTexture(gl.TEXTURE3 + k * 3);
      gl.bindTexture(gl.TEXTURE_2D, this.ink(inks[k] ?? null));
      const b = v?.photo.bbox ?? { x: 0, y: 0, w: 1, h: 1 };
      box.push(b.x, b.y, b.w, b.h);
      asp.push(v ? v.photo.height / v.photo.width : 1);
      ang.push(v?.angle ?? 0);
      tintOn.push(v && v.tint && tint && v.photo.baseLuminance >= 0.45 ? 1 : 0);
      inkOn.push(v && inks[k] ? 1 : 0);
      present.push(v ? 1 : 0);
      texel.push(v ? 1 / v.photo.width : 0, v ? 1 / v.photo.height : 0);
    }
    gl.uniform4fv(this.u('uBox[0]'), box);
    gl.uniform1fv(this.u('uAsp[0]'), asp);
    gl.uniform1fv(this.u('uAng[0]'), ang);
    gl.uniform1fv(this.u('uTintOn[0]'), tintOn);
    gl.uniform1fv(this.u('uInkOn[0]'), inkOn);
    gl.uniform1fv(this.u('uPresent[0]'), present);
    gl.uniform2fv(this.u('uTexel[0]'), texel);
    gl.drawArrays(gl.TRIANGLES, 0, 3);
    return this.canvas;
  }

  /** Releases the texture of an ink layer that will not be shown again. */
  dropInk(canvas: HTMLCanvasElement | null): void {
    if (!canvas) return;
    const tex = this.inkTex.get(canvas);
    if (tex) {
      this.gl.deleteTexture(tex);
      this.inkTex.delete(canvas);
    }
  }
}

let shared: TurntableGL | null | undefined;

/** The shared renderer, or null when WebGL 2 is unavailable. */
export function turntable(): TurntableGL | null {
  if (shared === undefined) {
    try {
      shared = new TurntableGL();
    } catch (e) {
      // Falls back to the photo gallery; the reason is useful when a GPU rejects the shader.
      console.warn('PODStudio 360°:', e);
      shared = null;
    }
  }
  return shared;
}

/** Frame showing the whole product centred in a canvas, with margins for the floor shadow. */
export function stageFrame(width: number, height: number, zoom = 1): Frame {
  const productH = height * 0.84 * zoom;
  const top = (height - productH) * 0.45;
  return { l0: -width / 2 / productH, dl: width / productH, v0: -top / productH, dv: height / productH };
}

/** Frame mapping a canvas onto a photo's own pixels (to overlay other sides' designs on that photo). */
export function photoFrame(photo: ProductPhoto): Frame {
  const b = photo.bbox;
  const kx = b.h * (photo.height / photo.width);
  return { l0: -(b.x + b.w / 2) / kx, dl: 1 / kx, v0: -b.y / b.h, dv: 1 / b.h };
}
