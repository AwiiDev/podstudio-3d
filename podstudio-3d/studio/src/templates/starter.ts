// Starter template pack: ready-made compositions built only from text, icons and shapes, so they are
// free of third-party licences. Each template is laid out in a 100 × 100 mm box and scaled to the print area.
// Every template can be recoloured with any palette (see recolor()).

import type { DesignObject, IconObject, ShapeObject, TextObject } from '../types';

export interface Template {
  id: string;
  name: string;
  category: string;
  tags: string[];
  objects: DesignObject[];
}

const base = { name: '', rotation: 0, opacity: 1, visible: true, locked: false, flipX: false, flipY: false };
let n = 0;
const id = () => 't' + (n++).toString(36);

function txt(text: string, x: number, y: number, size: number, opts: Partial<TextObject> = {}): TextObject {
  return {
    ...base,
    id: id(),
    type: 'text',
    text,
    x,
    y,
    width: opts.width ?? 90,
    height: size * 1.3,
    fontFamily: 'Oswald',
    fontSize: size,
    fontStyle: 'bold',
    align: 'center',
    letterSpacing: 0,
    lineHeight: 1.1,
    fill: '#111111',
    stroke: '',
    strokeWidth: 0,
    ...opts,
  };
}

function ic(icon: string, x: number, y: number, size: number, fill: string, iconStyle: 'outline' | 'filled' = 'outline'): IconObject {
  return { ...base, id: id(), type: 'icon', icon, iconStyle, fill, strokeWidth: 1.75, x, y, width: size, height: size };
}

function shp(type: ShapeObject['type'], x: number, y: number, w: number, h: number, fill: string, extra: Partial<ShapeObject> = {}): ShapeObject {
  return { ...base, id: id(), type, x, y, width: w, height: h, fill, stroke: '', strokeWidth: 0, ...extra };
}

export const TEMPLATE_CATEGORIES = ['birthday', 'sport', 'vintage', 'quotes', 'family', 'business', 'party', 'nature', 'gaming', 'music', 'travel', 'animals'] as const;

export const STARTER_TEMPLATES: Template[] = [
  { id: 's-birthday-squad', name: 'Birthday Squad', category: 'birthday', tags: ['birthday', 'anniversaire', 'party'], objects: [
    txt('BIRTHDAY SQUAD', 50, 22, 9, { curveStyle: 'arc', curve: 38, fill: '#5e17eb', letterSpacing: 1 }),
    txt('30', 50, 55, 34, { fontFamily: 'Bebas Neue', fontStyle: 'normal', fill: '#ffcc00', stroke: '#1a1033', strokeWidth: 0.6, effect: 'extrude', effectColor: '#ff2b8a', effectSize: 3.5, effectAngle: 45 }),
    ic('confetti', 82, 38, 14, '#ff2b8a'),
    txt('EST. 1996', 50, 84, 6, { letterSpacing: 2, fill: '#1a1033' }),
  ] },
  { id: 's-cake-day', name: 'Cake Day', category: 'birthday', tags: ['birthday', 'cake', 'gâteau'], objects: [
    ic('cake', 50, 34, 34, '#ff2b8a'),
    txt('Make a wish', 50, 70, 11, { fontFamily: 'Pacifico', fontStyle: 'normal', fill: '#5e17eb' }),
  ] },
  { id: 's-varsity', name: 'Varsity 23', category: 'sport', tags: ['sport', 'college', 'varsity', 'number'], objects: [
    txt('ATHLETICS', 50, 20, 10, { curveStyle: 'arc', curve: 30, fill: '#0b3d91', letterSpacing: 1.5 }),
    txt('23', 50, 56, 40, { fontFamily: 'Bebas Neue', fontStyle: 'normal', fill: '#0b3d91', effect: 'outline2', effectColor: '#ffffff', effectSize: 1.5, stroke: '#d6202f', strokeWidth: 1.2 }),
    txt('DEPT.', 50, 88, 6, { fill: '#d6202f', letterSpacing: 3 }),
  ] },
  { id: 's-football-club', name: 'Football Club', category: 'sport', tags: ['football', 'foot', 'club', 'badge'], objects: [
    txt('★ FOOTBALL CLUB ★ SINCE 2026 ', 50, 50, 7, { curveStyle: 'circle', curve: 100, fill: '#0f5132', letterSpacing: 0.8 }),
    ic('ball-football', 50, 50, 30, '#0f5132'),
  ] },
  { id: 's-no-pain', name: 'No Pain No Gain', category: 'sport', tags: ['fitness', 'gym', 'motivation'], objects: [
    ic('barbell', 50, 20, 22, '#111111', 'filled'),
    txt('NO PAIN', 50, 46, 18, { fontFamily: 'Bebas Neue', fontStyle: 'normal', fill: '#111111', effect: 'extrude', effectColor: '#ff3b30', effectSize: 2.5 }),
    txt('NO GAIN', 50, 70, 18, { fontFamily: 'Bebas Neue', fontStyle: 'normal', fill: '#ff3b30', effect: 'extrude', effectColor: '#111111', effectSize: 2.5 }),
  ] },
  { id: 's-retro-sunset', name: 'Retro Sunset', category: 'vintage', tags: ['retro', 'sunset', 'vintage', '80s'], objects: [
    shp('ellipse', 50, 40, 56, 56, '#ff7a00'),
    shp('rect', 50, 46, 60, 3, '#2b1055'),
    shp('rect', 50, 53, 60, 4, '#2b1055'),
    shp('rect', 50, 61, 60, 5, '#2b1055'),
    txt('Stay Golden', 50, 80, 13, { fontFamily: 'Lobster', fontStyle: 'normal', fill: '#2b1055', effect: 'shadow', effectColor: '#ff7a00', effectSize: 1 }),
  ] },
  { id: 's-surf-club', name: 'Surf Club', category: 'vintage', tags: ['surf', 'beach', 'plage', 'summer'], objects: [
    ic('ripple', 50, 28, 26, '#0077b6'),
    txt('SURF CLUB', 50, 56, 17, { fontFamily: 'Bebas Neue', fontStyle: 'normal', fill: '#ffffff', effect: 'longShadow', effectColor: '#0077b6', effectSize: 8 }),
    txt('CALIFORNIA', 50, 76, 6, { letterSpacing: 4, fill: '#0077b6' }),
  ] },
  { id: 's-less-is-more', name: 'Less is more', category: 'quotes', tags: ['quote', 'citation', 'minimal'], objects: [
    txt('Less is more.', 50, 46, 11, { fontFamily: 'Playfair Display', fontStyle: 'italic', fill: '#111111' }),
    shp('rect', 50, 58, 26, 0.8, '#111111'),
  ] },
  { id: 's-stay-humble', name: 'Stay Humble', category: 'quotes', tags: ['motivation', 'hustle', 'quote'], objects: [
    txt('STAY HUMBLE', 50, 40, 15, { fontFamily: 'Bebas Neue', fontStyle: 'normal', fill: '#ffffff', stroke: '#111111', strokeWidth: 0.8 }),
    txt('HUSTLE HARD', 50, 60, 15, { fontFamily: 'Bebas Neue', fontStyle: 'normal', fill: '#111111' }),
  ] },
  { id: 's-good-vibes', name: 'Good Vibes Only', category: 'quotes', tags: ['vibes', 'summer', 'positive'], objects: [
    ic('sun', 50, 26, 22, '#ffb703', 'filled'),
    txt('Good vibes only', 50, 60, 12, { fontFamily: 'Lobster', fontStyle: 'normal', fill: '#fb5607', curveStyle: 'wave', curve: 35 }),
  ] },
  { id: 's-super-dad', name: 'Super Dad', category: 'family', tags: ['dad', 'papa', 'fête des pères'], objects: [
    ic('heart', 50, 22, 16, '#e63946', 'filled'),
    txt('SUPER DAD', 50, 50, 18, { fontFamily: 'Bebas Neue', fontStyle: 'normal', fill: '#1d3557', gradientTo: '#457b9d', gradientAngle: 90 }),
    txt('EST. 2026', 50, 72, 6, { letterSpacing: 3, fill: '#1d3557' }),
  ] },
  { id: 's-little-monster', name: 'Little Monster', category: 'family', tags: ['kids', 'enfant', 'baby'], objects: [
    ic('mood-happy', 50, 32, 26, '#06d6a0', 'filled'),
    txt('Little Monster', 50, 66, 12, { fontFamily: 'Pacifico', fontStyle: 'normal', fill: '#118ab2' }),
  ] },
  { id: 's-mr-mrs', name: 'Mr & Mrs', category: 'family', tags: ['wedding', 'mariage', 'love'], objects: [
    txt('Mr & Mrs', 50, 44, 14, { fontFamily: 'Playfair Display', fontStyle: 'italic', fill: '#b5838d' }),
    ic('hearts', 50, 64, 12, '#b5838d'),
  ] },
  { id: 's-your-brand', name: 'Your Brand', category: 'business', tags: ['logo', 'brand', 'entreprise'], objects: [
    shp('rect', 50, 42, 40, 40, '#5e17eb', { cornerRadius: 8 }),
    ic('sparkles', 50, 42, 22, '#ffffff'),
    txt('YOUR BRAND', 50, 74, 9, { letterSpacing: 2, fill: '#111111' }),
    txt('creative studio', 50, 84, 5, { fontFamily: 'Inter', fontStyle: 'normal', fill: '#555555', letterSpacing: 1 }),
  ] },
  { id: 's-team-staff', name: 'Staff', category: 'business', tags: ['staff', 'team', 'événement'], objects: [
    txt('STAFF', 50, 48, 26, { fontFamily: 'Bebas Neue', fontStyle: 'normal', fill: '#111111', letterSpacing: 2 }),
    shp('rect', 50, 66, 50, 2, '#ffcc00'),
  ] },
  { id: 's-team-bride', name: 'Team Bride', category: 'party', tags: ['evjf', 'bride', 'mariage'], objects: [
    txt('Team', 50, 34, 14, { fontFamily: 'Pacifico', fontStyle: 'normal', fill: '#ff6f91' }),
    txt('BRIDE', 50, 56, 18, { letterSpacing: 4, fill: '#111111' }),
    ic('diamond', 50, 78, 10, '#ff6f91'),
  ] },
  { id: 's-neon-night', name: 'Neon Night', category: 'party', tags: ['neon', 'night', 'club'], objects: [
    ic('moon-stars', 50, 28, 20, '#00f5d4'),
    txt('NIGHT CITY', 50, 58, 15, { fontFamily: 'Bebas Neue', fontStyle: 'normal', fill: '#f0fffe', effect: 'neon', effectColor: '#00f5d4', effectSize: 2.5 }),
  ] },
  { id: 's-halloween', name: 'Boo!', category: 'party', tags: ['halloween', 'ghost', 'fantôme'], objects: [
    ic('ghost', 50, 36, 30, '#ff7b00', 'filled'),
    txt('BOO!', 50, 74, 16, { fontFamily: 'Permanent Marker', fontStyle: 'normal', fill: '#ff7b00' }),
  ] },
  { id: 's-christmas', name: 'Merry Christmas', category: 'party', tags: ['noël', 'christmas', 'hiver'], objects: [
    txt('MERRY CHRISTMAS', 50, 24, 8, { curveStyle: 'arc', curve: 35, fill: '#c1121f', letterSpacing: 1 }),
    ic('christmas-tree', 50, 58, 34, '#2d6a4f', 'filled'),
  ] },
  { id: 's-adventure', name: 'Adventure Awaits', category: 'nature', tags: ['montagne', 'hiking', 'outdoor'], objects: [
    txt('ADVENTURE AWAITS • EXPLORE • ', 50, 50, 6.5, { curveStyle: 'circle', curve: 100, fill: '#344e41', letterSpacing: 0.8 }),
    ic('mountain', 50, 50, 28, '#344e41', 'filled'),
  ] },
  { id: 's-plant-mom', name: 'Plant Lover', category: 'nature', tags: ['plante', 'nature', 'green'], objects: [
    ic('leaf', 50, 30, 22, '#40916c'),
    txt('PLANT LOVER', 50, 58, 13, { fontFamily: 'Roboto Slab', fill: '#1b4332' }),
  ] },
  { id: 's-game-over', name: 'Game Over', category: 'gaming', tags: ['gamer', 'jeu', 'video game'], objects: [
    ic('device-gamepad-2', 50, 26, 24, '#7209b7'),
    txt('GAME OVER', 50, 54, 16, { fontFamily: 'Bebas Neue', fontStyle: 'normal', fill: '#4cc9f0', effect: 'extrude', effectColor: '#7209b7', effectSize: 3 }),
    txt('PRESS START TO CONTINUE', 50, 72, 4.5, { fontFamily: 'Inter', letterSpacing: 1.5, fill: '#7209b7' }),
  ] },
  { id: 's-music', name: 'Music Lover', category: 'music', tags: ['musique', 'music', 'concert'], objects: [
    ic('music', 50, 28, 24, '#ef476f'),
    txt('MUSIC IS LIFE', 50, 60, 13, { fill: '#073b4c', letterSpacing: 1 }),
  ] },
  { id: 's-wanderlust', name: 'Wanderlust', category: 'travel', tags: ['voyage', 'travel', 'avion'], objects: [
    txt('WANDERLUST', 50, 26, 11, { curveStyle: 'arc', curve: 30, fill: '#023047', letterSpacing: 1.5 }),
    ic('plane', 50, 52, 26, '#fb8500'),
    txt('see the world', 50, 78, 8, { fontFamily: 'Pacifico', fontStyle: 'normal', fill: '#219ebc' }),
  ] },
  { id: 's-to-the-moon', name: 'To The Moon', category: 'travel', tags: ['espace', 'rocket', 'space'], objects: [
    ic('rocket', 50, 40, 32, '#5e17eb'),
    shp('star', 22, 20, 6, 6, '#ffcc00'),
    shp('star', 80, 28, 4, 4, '#ffcc00'),
    txt('TO THE MOON', 50, 76, 11, { letterSpacing: 2, fill: '#1a1033' }),
  ] },
  { id: 's-dog-mom', name: 'Dog Mom', category: 'animals', tags: ['chien', 'dog', 'pet'], objects: [
    ic('paw', 50, 28, 22, '#9d4edd', 'filled'),
    txt('DOG MOM', 50, 56, 18, { fontFamily: 'Bebas Neue', fontStyle: 'normal', fill: '#3c096c' }),
    txt('100% fur love', 50, 74, 6, { fontFamily: 'Pacifico', fontStyle: 'normal', fill: '#9d4edd' }),
  ] },
  { id: 's-cat-person', name: 'Cat Person', category: 'animals', tags: ['chat', 'cat', 'pet'], objects: [
    ic('cat', 50, 34, 28, '#111111'),
    txt('CAT PERSON', 50, 68, 13, { fontFamily: 'Oswald', fill: '#111111', letterSpacing: 2 }),
  ] },
];

/** Colour palettes: a template's colours are mapped onto a palette, in order of appearance. */
export const PALETTES: { id: string; colors: string[] }[] = [
  { id: 'original', colors: [] },
  { id: 'midnight', colors: ['#0b132b', '#3a506b', '#5bc0be', '#ffffff'] },
  { id: 'sunset', colors: ['#ff6b35', '#f7c59f', '#2e294e', '#efefd0'] },
  { id: 'forest', colors: ['#2d6a4f', '#95d5b2', '#081c15', '#d8f3dc'] },
  { id: 'candy', colors: ['#ff70a6', '#ff9770', '#ffd670', '#70d6ff'] },
  { id: 'mono', colors: ['#111111', '#555555', '#999999', '#ffffff'] },
  { id: 'royal', colors: ['#5e17eb', '#ffcc00', '#1a1033', '#ffffff'] },
  { id: 'ocean', colors: ['#03045e', '#0077b6', '#00b4d8', '#caf0f8'] },
  { id: 'fire', colors: ['#d00000', '#ffba08', '#370617', '#faa307'] },
  { id: 'pastel', colors: ['#cdb4db', '#ffc8dd', '#a2d2ff', '#bde0fe'] },
];

const COLOR_KEYS = ['fill', 'stroke', 'effectColor', 'gradientTo', 'background'] as const;

/** Returns copies of the objects with their colours mapped to the palette (white and near-white kept as contrast). */
export function recolor(objects: DesignObject[], palette: string[]): DesignObject[] {
  if (!palette.length) return objects;
  const seen: string[] = [];
  const map = (c: string) => {
    if (!c || /^#f[0-9a-f]f[0-9a-f]f[0-9a-f]$/i.test(c)) return c;
    let i = seen.indexOf(c);
    if (i < 0) i = seen.push(c) - 1;
    return palette[i % palette.length];
  };
  return objects.map((o) => {
    const copy = { ...o } as Record<string, unknown>;
    for (const k of COLOR_KEYS) if (typeof copy[k] === 'string') copy[k] = map(copy[k] as string);
    return copy as unknown as DesignObject;
  });
}
