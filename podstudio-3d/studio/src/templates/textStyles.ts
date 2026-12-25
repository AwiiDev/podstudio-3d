// Text style library: hand-made recipes (neon, 3D, varsity, graffiti, luxury…) crossed with modern colour
// palettes and font alternatives. Every style only uses properties the server accepts, with sizes
// proportional to the font size so a style looks the same on a pocket logo and on a full back.

import type { CurveStyle, FontStyle, TextEffect, TextObject } from '../types';

export type StyleCategory = 'neon' | '3d' | 'retro' | 'sport' | 'street' | 'luxury' | 'script' | 'gradient' | 'outline' | 'shadow' | 'minimal' | 'badge' | 'fun' | 'y2k';

export const STYLE_CATEGORIES: StyleCategory[] = ['neon', '3d', 'retro', 'sport', 'street', 'luxury', 'script', 'gradient', 'outline', 'shadow', 'minimal', 'badge', 'fun', 'y2k'];

/** [main, secondary, accent] */
export type Palette = [string, string, string];

export const PALETTES: { id: string; colors: Palette }[] = [
  { id: 'classic', colors: ['#111111', '#ffffff', '#e11d48'] },
  { id: 'royal', colors: ['#5e17eb', '#ff2b8a', '#ffcc00'] },
  { id: 'sunset', colors: ['#ff6b35', '#ffd23f', '#2e294e'] },
  { id: 'ocean', colors: ['#0077b6', '#00b4d8', '#03045e'] },
  { id: 'mint', colors: ['#06d6a0', '#118ab2', '#073b4c'] },
  { id: 'candy', colors: ['#ff70a6', '#ff9770', '#3d0b37'] },
  { id: 'lime', colors: ['#a3e635', '#facc15', '#1a2e05'] },
  { id: 'gold', colors: ['#d4a017', '#fff3b0', '#3d2b00'] },
  { id: 'silver', colors: ['#9ca3af', '#f9fafb', '#1f2937'] },
  { id: 'fire', colors: ['#ff3c00', '#ffd000', '#3b0a00'] },
  { id: 'ice', colors: ['#38bdf8', '#e0f2fe', '#0b3c5d'] },
  { id: 'forest', colors: ['#2d6a4f', '#95d5b2', '#081c15'] },
  { id: 'seventies', colors: ['#e76f51', '#f4a261', '#264653'] },
  { id: 'vapor', colors: ['#ff71ce', '#01cdfe', '#3b0a6b'] },
  { id: 'cyber', colors: ['#00ff9f', '#00b8ff', '#120458'] },
  { id: 'coffee', colors: ['#6f4e37', '#d2b48c', '#2b1a10'] },
  { id: 'wine', colors: ['#9d174d', '#fbcfe8', '#3b0718'] },
  { id: 'navy', colors: ['#1d3557', '#e63946', '#a8dadc'] },
  { id: 'pastel', colors: ['#a78bfa', '#f9a8d4', '#4c1d95'] },
  { id: 'white', colors: ['#ffffff', '#111111', '#6b7280'] },
  { id: 'lemon', colors: ['#ffe600', '#ff5a00', '#111111'] },
  { id: 'cherry', colors: ['#d00000', '#ffba08', '#370617'] },
  { id: 'teal', colors: ['#2ec4b6', '#ff9f1c', '#011627'] },
  { id: 'lavender', colors: ['#8e7dbe', '#f1e3f3', '#2e1f47'] },
  { id: 'coral', colors: ['#ff7f50', '#ffe5d9', '#5c2018'] },
  { id: 'electric', colors: ['#4361ee', '#4cc9f0', '#f72585'] },
  { id: 'earth', colors: ['#bc6c25', '#fefae0', '#283618'] },
  { id: 'sakura', colors: ['#ff8fab', '#ffe5ec', '#7a2142'] },
  { id: 'matrix', colors: ['#00ff41', '#b6ffb0', '#002b00'] },
  { id: 'bloodorange', colors: ['#ff4d00', '#ffd6c2', '#2b2b2b'] },
];

/** Look of a recipe for one palette. Sizes are fractions of the font size. */
interface Paint {
  fill: string;
  gradientTo?: string;
  gradientAngle?: number;
  stroke?: string;
  stroke_k?: number;
  effect?: TextEffect;
  effectColor?: string;
  effect_k?: number;
  effectAngle?: number;
}

interface Recipe {
  id: string;
  cat: StyleCategory;
  /** Fonts in order of preference; each available one gives a variant. */
  fonts: string[];
  style?: FontStyle;
  upper?: boolean;
  /** Letter spacing as a fraction of the font size. */
  spacing_k?: number;
  curve?: [CurveStyle, number];
  paint: (p: Palette) => Paint;
}

const DISPLAY = ['Bebas Neue', 'Oswald'];
const SCRIPT = ['Pacifico', 'Lobster'];
const SERIF = ['Playfair Display', 'Roboto Slab'];

const RECIPES: Recipe[] = [
  // Neon
  { id: 'neon-script', cat: 'neon', fonts: SCRIPT, paint: ([a]) => ({ fill: '#ffffff', effect: 'neon', effectColor: a, effect_k: 0.12 }) },
  { id: 'neon-tube', cat: 'neon', fonts: ['Inter', 'Oswald'], style: 'bold', upper: true, spacing_k: 0.06, paint: ([a]) => ({ fill: '#fffaf0', effect: 'neon', effectColor: a, effect_k: 0.1 }) },
  { id: 'neon-outline', cat: 'neon', fonts: DISPLAY, upper: true, paint: ([a, b]) => ({ fill: b, stroke: a, stroke_k: 0.03, effect: 'glow', effectColor: a, effect_k: 0.1 }) },
  { id: 'neon-duo', cat: 'neon', fonts: SCRIPT, paint: ([a, b]) => ({ fill: '#ffffff', stroke: b, stroke_k: 0.015, effect: 'neon', effectColor: a, effect_k: 0.14 }) },
  // 3D
  { id: 'block-3d', cat: '3d', fonts: DISPLAY, upper: true, paint: ([a, b, c]) => ({ fill: a, stroke: c, stroke_k: 0.025, effect: 'extrude', effectColor: b, effect_k: 0.09, effectAngle: 45 }) },
  { id: 'deep-3d', cat: '3d', fonts: ['Oswald', 'Bebas Neue'], style: 'bold', upper: true, paint: ([a, b]) => ({ fill: b, effect: 'extrude', effectColor: a, effect_k: 0.14, effectAngle: 60 }) },
  { id: 'iso-3d', cat: '3d', fonts: ['Inter', 'Oswald'], style: 'bold', upper: true, paint: ([a, , c]) => ({ fill: a, effect: 'extrude', effectColor: c, effect_k: 0.1, effectAngle: 30 }) },
  { id: 'bubble-3d', cat: '3d', fonts: SCRIPT, paint: ([a, b, c]) => ({ fill: a, stroke: b, stroke_k: 0.04, effect: 'extrude', effectColor: c, effect_k: 0.07, effectAngle: 50 }) },
  { id: 'long-3d', cat: '3d', fonts: DISPLAY, upper: true, paint: ([a, , c]) => ({ fill: a, effect: 'longShadow', effectColor: c, effect_k: 0.55, effectAngle: 45 }) },
  { id: 'long-soft', cat: '3d', fonts: ['Oswald', 'Inter'], style: 'bold', upper: true, paint: ([a, b]) => ({ fill: b, effect: 'longShadow', effectColor: a, effect_k: 0.4, effectAngle: 35 }) },
  { id: 'slab-3d', cat: '3d', fonts: ['Roboto Slab'], style: 'bold', upper: true, paint: ([a, b, c]) => ({ fill: a, stroke: b, stroke_k: 0.02, effect: 'extrude', effectColor: c, effect_k: 0.08, effectAngle: 135 }) },
  // Retro & vintage
  { id: 'seventies', cat: 'retro', fonts: ['Lobster', 'Pacifico'], paint: ([a, b, c]) => ({ fill: a, gradientTo: b, gradientAngle: 90, effect: 'outline2', effectColor: c, effect_k: 0.05 }) },
  { id: 'retro-arch', cat: 'retro', fonts: DISPLAY, upper: true, curve: ['arc', 40], paint: ([a, b, c]) => ({ fill: a, stroke: c, stroke_k: 0.02, effect: 'extrude', effectColor: b, effect_k: 0.06 }) },
  { id: 'diner', cat: 'retro', fonts: SCRIPT, paint: ([a, , c]) => ({ fill: a, stroke: '#ffffff', stroke_k: 0.03, effect: 'shadow', effectColor: c, effect_k: 0.06, effectAngle: 60 }) },
  { id: 'vintage-badge', cat: 'retro', fonts: SERIF, style: 'bold', upper: true, spacing_k: 0.15, curve: ['circle', 100], paint: ([a]) => ({ fill: a }) },
  { id: 'retro-sunset', cat: 'retro', fonts: DISPLAY, upper: true, paint: ([a, b, c]) => ({ fill: b, gradientTo: a, gradientAngle: 90, effect: 'extrude', effectColor: c, effect_k: 0.06 }) },
  // Sport & college
  { id: 'varsity', cat: 'sport', fonts: ['Roboto Slab'], style: 'bold', upper: true, paint: ([a, b, c]) => ({ fill: a, stroke: b, stroke_k: 0.05, effect: 'outline2', effectColor: c, effect_k: 0.04 }) },
  { id: 'jersey', cat: 'sport', fonts: ['Oswald', 'Bebas Neue'], style: 'bold', upper: true, paint: ([a, b]) => ({ fill: a, stroke: '#ffffff', stroke_k: 0.04, effect: 'outline2', effectColor: b, effect_k: 0.035 }) },
  { id: 'team-arch', cat: 'sport', fonts: ['Oswald', 'Roboto Slab'], style: 'bold', upper: true, curve: ['arc', 45], paint: ([a, b]) => ({ fill: a, stroke: b, stroke_k: 0.03 }) },
  { id: 'athletic', cat: 'sport', fonts: DISPLAY, upper: true, spacing_k: 0.05, paint: ([a, , c]) => ({ fill: a, effect: 'shadow', effectColor: c, effect_k: 0.05, effectAngle: 135 }) },
  { id: 'league', cat: 'sport', fonts: SERIF, style: 'bold', upper: true, curve: ['arc', 30], paint: ([a, b]) => ({ fill: b, stroke: a, stroke_k: 0.04 }) },
  // Street & graffiti
  { id: 'graffiti', cat: 'street', fonts: ['Permanent Marker'], paint: ([a, b, c]) => ({ fill: a, gradientTo: b, gradientAngle: 90, stroke: c, stroke_k: 0.04, effect: 'shadow', effectColor: '#000000', effect_k: 0.05 }) },
  { id: 'tag', cat: 'street', fonts: ['Permanent Marker'], paint: ([a, , c]) => ({ fill: a, effect: 'outline2', effectColor: c, effect_k: 0.05 }) },
  { id: 'marker', cat: 'street', fonts: ['Permanent Marker'], paint: ([a]) => ({ fill: a }) },
  { id: 'street-bold', cat: 'street', fonts: DISPLAY, upper: true, paint: ([a, , c]) => ({ fill: c, stroke: a, stroke_k: 0.035, effect: 'longShadow', effectColor: a, effect_k: 0.3 }) },
  // Luxury
  { id: 'serif-lux', cat: 'luxury', fonts: ['Playfair Display'], style: 'bold', upper: true, spacing_k: 0.2, paint: ([a]) => ({ fill: a }) },
  { id: 'serif-italic', cat: 'luxury', fonts: ['Playfair Display'], style: 'italic', paint: ([a]) => ({ fill: a }) },
  { id: 'foil', cat: 'luxury', fonts: ['Playfair Display'], style: 'bold', upper: true, spacing_k: 0.1, paint: ([a, b, c]) => ({ fill: a, gradientTo: b, gradientAngle: 90, stroke: c, stroke_k: 0.008 }) },
  { id: 'monogram', cat: 'luxury', fonts: ['Playfair Display'], style: 'bold', paint: ([a, b]) => ({ fill: a, effect: 'outline2', effectColor: b, effect_k: 0.03 }) },
  { id: 'wide-minimal', cat: 'luxury', fonts: ['Inter'], upper: true, spacing_k: 0.45, paint: ([a]) => ({ fill: a }) },
  // Script
  { id: 'signature', cat: 'script', fonts: SCRIPT, paint: ([a]) => ({ fill: a }) },
  { id: 'script-shadow', cat: 'script', fonts: ['Lobster', 'Pacifico'], paint: ([a, , c]) => ({ fill: a, effect: 'shadow', effectColor: c, effect_k: 0.05 }) },
  { id: 'script-wave', cat: 'script', fonts: SCRIPT, curve: ['wave', 35], paint: ([a]) => ({ fill: a }) },
  { id: 'brush-glow', cat: 'script', fonts: ['Permanent Marker', 'Pacifico'], paint: ([a, b]) => ({ fill: a, effect: 'glow', effectColor: b, effect_k: 0.06 }) },
  // Gradients
  { id: 'gradient-bold', cat: 'gradient', fonts: ['Inter', 'Oswald'], style: 'bold', upper: true, paint: ([a, b]) => ({ fill: a, gradientTo: b, gradientAngle: 0 }) },
  { id: 'gradient-diag', cat: 'gradient', fonts: ['Oswald', 'Bebas Neue'], style: 'bold', upper: true, paint: ([a, , c]) => ({ fill: a, gradientTo: c, gradientAngle: 45 }) },
  { id: 'gradient-vertical', cat: 'gradient', fonts: DISPLAY, upper: true, paint: ([a, b]) => ({ fill: b, gradientTo: a, gradientAngle: 90 }) },
  { id: 'gradient-glow', cat: 'gradient', fonts: ['Inter', 'Lobster'], style: 'bold', paint: ([a, b]) => ({ fill: a, gradientTo: b, gradientAngle: 0, effect: 'glow', effectColor: a, effect_k: 0.07 }) },
  { id: 'gradient-outline', cat: 'gradient', fonts: DISPLAY, upper: true, paint: ([a, b, c]) => ({ fill: a, gradientTo: b, gradientAngle: 0, stroke: c, stroke_k: 0.03 }) },
  // Outlines
  { id: 'outline-thin', cat: 'outline', fonts: DISPLAY, upper: true, paint: ([a, b]) => ({ fill: b, stroke: a, stroke_k: 0.03 }) },
  { id: 'outline-double', cat: 'outline', fonts: ['Oswald', 'Bebas Neue'], style: 'bold', upper: true, paint: ([a, b, c]) => ({ fill: b, stroke: a, stroke_k: 0.03, effect: 'outline2', effectColor: c, effect_k: 0.06 }) },
  { id: 'outline-offset', cat: 'outline', fonts: DISPLAY, upper: true, paint: ([a, b, c]) => ({ fill: a, stroke: c, stroke_k: 0.02, effect: 'shadow', effectColor: b, effect_k: 0.08, effectAngle: 45 }) },
  { id: 'sticker', cat: 'outline', fonts: ['Lobster', 'Bebas Neue'], paint: ([a, , c]) => ({ fill: a, stroke: c, stroke_k: 0.02, effect: 'outline2', effectColor: '#ffffff', effect_k: 0.08 }) },
  // Shadows
  { id: 'drop-soft', cat: 'shadow', fonts: ['Inter', 'Playfair Display'], style: 'bold', paint: ([a]) => ({ fill: a, effect: 'shadow', effectColor: '#000000', effect_k: 0.04, effectAngle: 90 }) },
  { id: 'hard-shadow', cat: 'shadow', fonts: ['Oswald', 'Roboto Slab'], style: 'bold', upper: true, paint: ([a, , c]) => ({ fill: a, effect: 'shadow', effectColor: c, effect_k: 0.08, effectAngle: 45 }) },
  { id: 'pop-shadow', cat: 'shadow', fonts: DISPLAY, upper: true, paint: ([a, b, c]) => ({ fill: b, stroke: c, stroke_k: 0.03, effect: 'shadow', effectColor: a, effect_k: 0.1, effectAngle: 45 }) },
  // Minimal
  { id: 'clean', cat: 'minimal', fonts: ['Inter'], style: 'bold', paint: ([a]) => ({ fill: a }) },
  { id: 'light', cat: 'minimal', fonts: ['Inter', 'Playfair Display'], spacing_k: 0.1, paint: ([a]) => ({ fill: a }) },
  { id: 'condensed', cat: 'minimal', fonts: ['Oswald', 'Bebas Neue'], upper: true, spacing_k: 0.05, paint: ([a]) => ({ fill: a }) },
  { id: 'slab', cat: 'minimal', fonts: ['Roboto Slab'], style: 'bold', paint: ([a]) => ({ fill: a }) },
  // Badges & arcs
  { id: 'circle-badge', cat: 'badge', fonts: ['Oswald', 'Roboto Slab'], style: 'bold', upper: true, spacing_k: 0.1, curve: ['circle', 100], paint: ([a]) => ({ fill: a }) },
  { id: 'arc-down', cat: 'badge', fonts: DISPLAY, upper: true, curve: ['arc', -45], paint: ([a, b]) => ({ fill: a, stroke: b, stroke_k: 0.02 }) },
  { id: 'arc-3d', cat: 'badge', fonts: DISPLAY, upper: true, curve: ['arc', 50], paint: ([a, , c]) => ({ fill: a, effect: 'extrude', effectColor: c, effect_k: 0.06 }) },
  // Fun
  { id: 'cartoon', cat: 'fun', fonts: ['Lobster', 'Pacifico'], paint: ([a, , c]) => ({ fill: a, stroke: c, stroke_k: 0.06, effect: 'extrude', effectColor: c, effect_k: 0.05 }) },
  { id: 'bubbly', cat: 'fun', fonts: ['Pacifico', 'Lobster'], paint: ([a, b]) => ({ fill: b, stroke: a, stroke_k: 0.05, effect: 'glow', effectColor: a, effect_k: 0.05 }) },
  { id: 'wavy', cat: 'fun', fonts: DISPLAY, upper: true, curve: ['wave', 40], paint: ([a, , c]) => ({ fill: a, stroke: c, stroke_k: 0.03 }) },
  { id: 'comic', cat: 'fun', fonts: DISPLAY, upper: true, paint: ([a, , c]) => ({ fill: a, stroke: c, stroke_k: 0.05, effect: 'shadow', effectColor: c, effect_k: 0.08, effectAngle: 45 }) },
  // Y2K & chrome
  { id: 'chrome', cat: 'y2k', fonts: ['Inter', 'Oswald'], style: 'bold', upper: true, paint: ([, b, c]) => ({ fill: '#f8fafc', gradientTo: '#64748b', gradientAngle: 90, stroke: c, stroke_k: 0.02, effect: 'glow', effectColor: b, effect_k: 0.05 }) },
  { id: 'y2k-glow', cat: 'y2k', fonts: SCRIPT, paint: ([a, b, c]) => ({ fill: b, gradientTo: a, gradientAngle: 0, effect: 'neon', effectColor: c, effect_k: 0.08 }) },
  { id: 'y2k-bubble', cat: 'y2k', fonts: ['Lobster', 'Bebas Neue'], paint: ([a, b]) => ({ fill: a, gradientTo: b, gradientAngle: 90, effect: 'outline2', effectColor: '#ffffff', effect_k: 0.05 }) },
];

export interface TextStyle {
  id: string;
  cat: StyleCategory;
  font: string;
  recipe: Recipe;
  colors: Palette;
}

let cache: { key: string; list: TextStyle[] } | null = null;

/** Every style for the fonts available in this shop (recipes × palettes × font alternatives). */
export function textStyles(available: string[]): TextStyle[] {
  const key = available.join('|');
  if (cache?.key === key) return cache.list;
  const list: TextStyle[] = [];
  for (const recipe of RECIPES) {
    const fonts = recipe.fonts.filter((f) => available.includes(f));
    if (!fonts.length) continue;
    for (const palette of PALETTES) {
      for (const font of fonts) {
        list.push({ id: `${recipe.id}.${palette.id}.${font.replace(/\s+/g, '')}`, cat: recipe.cat, font, recipe, colors: palette.colors });
      }
    }
  }
  cache = { key, list };
  return list;
}

export const RECIPE_COUNT = RECIPES.length;

const clamp = (v: number, min: number, max: number) => Math.min(max, Math.max(min, v));
const round2 = (v: number) => Math.round(v * 100) / 100;

/** Text properties of a style for a given font size (mm), within the server's limits. */
export function styleProps(style: TextStyle, fontSize: number): Partial<TextObject> {
  const r = style.recipe;
  const p = r.paint(style.colors);
  return {
    fontFamily: style.font,
    fontStyle: r.style ?? 'normal',
    letterSpacing: round2(clamp((r.spacing_k ?? 0) * fontSize, -20, 50)),
    fill: p.fill,
    gradientTo: p.gradientTo ?? '',
    gradientAngle: p.gradientAngle ?? 90,
    stroke: p.stroke ?? '',
    strokeWidth: p.stroke ? round2(clamp((p.stroke_k ?? 0.03) * fontSize, 0.1, 20)) : 0,
    effect: p.effect ?? 'none',
    effectColor: p.effectColor ?? '',
    effectSize: p.effect ? round2(clamp((p.effect_k ?? 0.05) * fontSize, 0.2, 30)) : 0,
    effectAngle: p.effectAngle ?? 45,
    curveStyle: r.curve?.[0] ?? 'none',
    curve: r.curve?.[1] ?? 0,
  };
}

export function styleText(style: TextStyle, text: string): string {
  return style.recipe.upper ? text.toUpperCase() : text;
}

/** CSS look-alike of a style for the gallery tiles (font size in px). */
export function styleCss(style: TextStyle, px: number): React.CSSProperties {
  const props = styleProps(style, px);
  const css: React.CSSProperties = {
    fontFamily: `"${style.font}"`,
    fontWeight: props.fontStyle?.includes('bold') ? 700 : 400,
    fontStyle: props.fontStyle?.includes('italic') ? 'italic' : 'normal',
    letterSpacing: props.letterSpacing + 'px',
    fontSize: px + 'px',
    lineHeight: 1.1,
    color: props.fill,
  };
  if (props.gradientTo) {
    css.backgroundImage = `linear-gradient(${(props.gradientAngle ?? 90) + 90}deg, ${props.fill}, ${props.gradientTo})`;
    css.WebkitBackgroundClip = 'text';
    css.backgroundClip = 'text';
    css.color = 'transparent';
  }
  if (props.stroke) {
    css.WebkitTextStroke = `${Math.max(0.6, props.strokeWidth ?? 1)}px ${props.stroke}`;
    css.paintOrder = 'stroke fill';
  }
  const c = props.effectColor || '#000000';
  const k = props.effectSize ?? 0;
  const a = ((props.effectAngle ?? 45) * Math.PI) / 180;
  const dx = Math.cos(a);
  const dy = Math.sin(a);
  switch (props.effect) {
    case 'shadow':
      css.textShadow = `${dx * k}px ${dy * k}px ${k * 0.8}px ${c}`;
      break;
    case 'glow':
      css.textShadow = `0 0 ${k * 2}px ${c}, 0 0 ${k}px ${c}`;
      break;
    case 'neon':
      css.textShadow = `0 0 ${k * 0.6}px ${c}, 0 0 ${k * 1.5}px ${c}, 0 0 ${k * 3}px ${c}`;
      break;
    case 'extrude':
    case 'longShadow': {
      const steps = Math.min(24, Math.max(2, Math.round(k)));
      css.textShadow = Array.from({ length: steps }, (_, i) => `${(dx * k * (i + 1)) / steps}px ${(dy * k * (i + 1)) / steps}px 0 ${props.effect === 'longShadow' ? c + '59' : c}`).join(', ');
      break;
    }
    case 'outline2': {
      const d = k + (props.strokeWidth ?? 0);
      css.textShadow = Array.from({ length: 12 }, (_, i) => `${Math.cos((i / 12) * Math.PI * 2) * d}px ${Math.sin((i / 12) * Math.PI * 2) * d}px 0 ${c}`).join(', ');
      break;
    }
  }
  return css;
}

/** Light text needs a dark tile and the other way round. */
export function tileIsDark(style: TextStyle): boolean {
  const fill = style.recipe.paint(style.colors).fill;
  const m = /^#([0-9a-f]{2})([0-9a-f]{2})([0-9a-f]{2})$/i.exec(fill);
  if (!m) return false;
  const [r, g, b] = [1, 2, 3].map((i) => parseInt(m[i], 16) / 255);
  return 0.2126 * r + 0.7152 * g + 0.0722 * b > 0.72;
}
