import { create } from 'zustand';
import type { Asset, Boot, DesignDoc, DesignObject, TextObject, Validation, Zone } from './types';
import { uid } from './geometry';
import { measureTextBox } from './render/nodes';

export type SaveState = 'idle' | 'dirty' | 'saving' | 'saved' | 'error' | 'offline' | 'conflict';
export type Panel = 'templates' | 'text' | 'images' | 'shapes' | 'ai' | 'layers' | 'product' | null;

const HISTORY_LIMIT = 100;
const COALESCE_MS = 800;

interface Design {
  id: string;
  revision: number;
}

export interface StudioState {
  boot: Boot;
  design: Design | null;
  doc: DesignDoc;
  activeZone: string;
  selection: string[];
  assets: Record<string, Asset>;
  uploads: string[];
  variationId: number;
  attributes: Record<string, string>;
  quantity: number;
  past: DesignDoc[];
  future: DesignDoc[];
  historyKey: string;
  historyAt: number;
  saveState: SaveState;
  serverValidation: Validation | null;
  view: '2d' | '3d';
  panel: Panel;
  showGrid: boolean;
  showAreas: boolean;
  realism: boolean;
  clipboard: DesignObject[];
  styleClipboard: Record<string, unknown> | null;
  recentColors: string[];
  tool: 'select' | 'draw';
  drawColor: string;
  drawWidth: number;

  setDesign(design: Design, doc: DesignDoc, assets: Asset[]): void;
  setRevision(revision: number): void;
  setSaveState(state: SaveState): void;
  setServerValidation(v: Validation | null): void;
  addAsset(asset: Asset, fromUpload?: boolean): void;
  setActiveZone(id: string): void;
  select(ids: string[]): void;
  addObject(o: DesignObject): void;
  addObjects(list: DesignObject[]): void;
  updateObject(id: string, patch: Partial<DesignObject>, historyKey?: string): void;
  updateObjects(patches: Record<string, Partial<DesignObject>>, historyKey?: string): void;
  removeSelected(): void;
  duplicateSelected(): void;
  copySelected(): void;
  paste(): void;
  reorder(id: string, toIndex: number): void;
  moveSelection(delta: 1 | -1): void;
  undo(): void;
  redo(): void;
  replaceDoc(doc: DesignDoc): void;
  setVariation(id: number, attributes: Record<string, string>): void;
  setQuantity(q: number): void;
  setView(v: '2d' | '3d'): void;
  setPanel(p: Panel): void;
  toggleGrid(): void;
  toggleAreas(): void;
  toggleRealism(): void;
  group(): void;
  ungroup(): void;
  distribute(axis: 'x' | 'y'): void;
  copyStyle(): void;
  pasteStyle(): void;
  rememberColor(color: string): void;
  setTool(tool: 'select' | 'draw'): void;
  /** Decoration technique of a print area (DTF, embroidery…). */
  setTechnique(zoneId: string, technique: string): void;
  setDrawStyle(color: string, width: number): void;
}

/** Style properties copied by "copy style"; only those present on the target are applied. */
const STYLE_KEYS = ['fill', 'stroke', 'strokeWidth', 'opacity', 'fontFamily', 'fontSize', 'fontStyle', 'letterSpacing', 'lineHeight', 'align', 'effect', 'effectColor', 'effectSize', 'effectAngle', 'gradientTo', 'gradientAngle', 'curveStyle', 'curve', 'cornerRadius', 'filter', 'filterColor1', 'filterColor2', 'brightness', 'contrast', 'mask', 'iconStyle', 'background'];

export function emptyDoc(): DesignDoc {
  return { schemaVersion: 1, zones: {} };
}

function zoneObjects(doc: DesignDoc, zoneId: string): DesignObject[] {
  return doc.zones[zoneId]?.objects ?? [];
}

function withZone(doc: DesignDoc, zoneId: string, objects: DesignObject[]): DesignDoc {
  return { ...doc, zones: { ...doc.zones, [zoneId]: { objects } } };
}

/** Copies of grouped objects form a new group of their own instead of joining the originals' group. */
function withFreshGroups(copies: DesignObject[]): DesignObject[] {
  const ids = new Map<string, string>();
  return copies.map((o) => (o.groupId ? { ...o, groupId: ids.get(o.groupId) ?? (ids.set(o.groupId, uid()), ids.get(o.groupId)!) } : o));
}

/** A text box always follows its content and typography (curved text is measured in both directions). */
function normalizeText(o: DesignObject): DesignObject {
  if (o.type !== 'text') return o;
  return { ...o, ...measureTextBox(o as TextObject) };
}

const TEXT_LAYOUT_KEYS = ['text', 'width', 'fontFamily', 'fontSize', 'fontStyle', 'letterSpacing', 'lineHeight', 'strokeWidth', 'stroke', 'curveStyle', 'curve'];

export const useStudio = create<StudioState>()((set, get) => {
  /** Applies a document change and records history (consecutive changes with the same key are merged). */
  function commit(next: DesignDoc, key = '') {
    const s = get();
    const now = Date.now();
    const merge = key !== '' && key === s.historyKey && now - s.historyAt < COALESCE_MS;
    set({
      doc: next,
      past: merge ? s.past : [...s.past, s.doc].slice(-HISTORY_LIMIT),
      future: [],
      historyKey: key,
      historyAt: now,
      saveState: s.saveState === 'conflict' ? 'conflict' : 'dirty',
    });
  }

  return {
    boot: undefined as unknown as Boot,
    design: null,
    doc: emptyDoc(),
    activeZone: '',
    selection: [],
    assets: {},
    uploads: [],
    variationId: 0,
    attributes: {},
    quantity: 1,
    past: [],
    future: [],
    historyKey: '',
    historyAt: 0,
    saveState: 'idle',
    serverValidation: null,
    view: '2d',
    panel: 'text',
    showGrid: false,
    showAreas: true,
    realism: true,
    clipboard: [],
    styleClipboard: null,
    recentColors: [],
    tool: 'select',
    drawColor: '#111111',
    drawWidth: 2,

    setDesign(design, doc, assets) {
      const map: Record<string, Asset> = { ...get().assets };
      for (const a of assets) map[a.id] = a;
      set({ design, doc, assets: map, past: [], future: [], saveState: 'saved', selection: [] });
    },
    setRevision(revision) {
      const d = get().design;
      if (d) set({ design: { ...d, revision } });
    },
    setSaveState(saveState) {
      set({ saveState });
    },
    setServerValidation(serverValidation) {
      set({ serverValidation });
    },
    addAsset(asset, fromUpload = false) {
      const s = get();
      set({
        assets: { ...s.assets, [asset.id]: asset },
        uploads: fromUpload && !s.uploads.includes(asset.id) ? [asset.id, ...s.uploads] : s.uploads,
      });
    },
    setActiveZone(activeZone) {
      set({ activeZone, selection: [] });
    },
    select(selection) {
      // Selecting any member of a group selects the whole group.
      const objects = zoneObjects(get().doc, get().activeZone);
      const groups = new Set(objects.filter((o) => selection.includes(o.id) && o.groupId).map((o) => o.groupId));
      const expanded = groups.size ? objects.filter((o) => selection.includes(o.id) || (o.groupId && groups.has(o.groupId))).map((o) => o.id) : selection;
      set({ selection: expanded });
    },
    addObject(o) {
      const s = get();
      commit(withZone(s.doc, s.activeZone, [...zoneObjects(s.doc, s.activeZone), normalizeText(o)]));
      set({ selection: [o.id] });
    },
    addObjects(list) {
      const s = get();
      commit(withZone(s.doc, s.activeZone, [...zoneObjects(s.doc, s.activeZone), ...list.map(normalizeText)]));
      set({ selection: list.map((o) => o.id) });
    },
    updateObject(id, patch, historyKey) {
      get().updateObjects({ [id]: patch }, historyKey);
    },
    updateObjects(patches, historyKey) {
      const s = get();
      const objects = zoneObjects(s.doc, s.activeZone).map((o) => {
        const patch = patches[o.id];
        if (!patch) return o;
        const next = { ...o, ...patch } as DesignObject;
        return next.type === 'text' && Object.keys(patch).some((k) => TEXT_LAYOUT_KEYS.includes(k)) ? normalizeText(next) : next;
      });
      commit(withZone(s.doc, s.activeZone, objects), historyKey ?? '');
    },
    removeSelected() {
      const s = get();
      const sel = new Set(s.selection);
      const objects = zoneObjects(s.doc, s.activeZone).filter((o) => !sel.has(o.id) || o.locked);
      commit(withZone(s.doc, s.activeZone, objects));
      set({ selection: [] });
    },
    duplicateSelected() {
      const s = get();
      const objects = zoneObjects(s.doc, s.activeZone);
      const copies = withFreshGroups(objects.filter((o) => s.selection.includes(o.id)).map((o) => ({ ...o, id: uid(), x: o.x + 5, y: o.y + 5, locked: false })));
      if (!copies.length) return;
      commit(withZone(s.doc, s.activeZone, [...objects, ...copies]));
      set({ selection: copies.map((c) => c.id) });
    },
    copySelected() {
      const s = get();
      set({ clipboard: zoneObjects(s.doc, s.activeZone).filter((o) => s.selection.includes(o.id)) });
    },
    paste() {
      const s = get();
      if (!s.clipboard.length) return;
      const copies = withFreshGroups(s.clipboard.map((o) => ({ ...o, id: uid(), x: o.x + 5, y: o.y + 5, locked: false })));
      commit(withZone(s.doc, s.activeZone, [...zoneObjects(s.doc, s.activeZone), ...copies]));
      set({ selection: copies.map((c) => c.id), clipboard: copies });
    },
    reorder(id, toIndex) {
      const s = get();
      const objects = [...zoneObjects(s.doc, s.activeZone)];
      const from = objects.findIndex((o) => o.id === id);
      if (from < 0) return;
      const [item] = objects.splice(from, 1);
      objects.splice(Math.max(0, Math.min(objects.length, toIndex)), 0, item);
      commit(withZone(s.doc, s.activeZone, objects));
    },
    moveSelection(delta) {
      const s = get();
      const id = s.selection[0];
      if (!id) return;
      const objects = zoneObjects(s.doc, s.activeZone);
      const idx = objects.findIndex((o) => o.id === id);
      if (idx >= 0) get().reorder(id, idx + delta);
    },
    undo() {
      const s = get();
      const prev = s.past[s.past.length - 1];
      if (!prev) return;
      set({ doc: prev, past: s.past.slice(0, -1), future: [s.doc, ...s.future], historyKey: '', saveState: 'dirty', selection: [] });
    },
    redo() {
      const s = get();
      const next = s.future[0];
      if (!next) return;
      set({ doc: next, future: s.future.slice(1), past: [...s.past, s.doc], historyKey: '', saveState: 'dirty', selection: [] });
    },
    replaceDoc(doc) {
      commit(doc);
    },
    setVariation(variationId, attributes) {
      set({ variationId, attributes, saveState: get().saveState === 'conflict' ? 'conflict' : 'dirty' });
    },
    setQuantity(quantity) {
      set({ quantity: Math.max(1, Math.min(999, Math.round(quantity) || 1)) });
    },
    setView(view) {
      set({ view });
    },
    setPanel(panel) {
      set({ panel });
    },
    toggleGrid() {
      set({ showGrid: !get().showGrid });
    },
    toggleAreas() {
      set({ showAreas: !get().showAreas });
    },
    toggleRealism() {
      set({ realism: !get().realism });
    },
    group() {
      const s = get();
      if (s.selection.length < 2) return;
      const groupId = uid();
      get().updateObjects(Object.fromEntries(s.selection.map((id) => [id, { groupId }])));
    },
    ungroup() {
      const s = get();
      get().updateObjects(Object.fromEntries(s.selection.map((id) => [id, { groupId: undefined }])));
    },
    distribute(axis) {
      const s = get();
      const items = zoneObjects(s.doc, s.activeZone).filter((o) => s.selection.includes(o.id) && !o.locked);
      if (items.length < 3) return;
      const sorted = [...items].sort((a, b) => a[axis] - b[axis]);
      const first = sorted[0][axis];
      const step = (sorted[sorted.length - 1][axis] - first) / (sorted.length - 1);
      get().updateObjects(Object.fromEntries(sorted.map((o, i) => [o.id, { [axis]: Math.round((first + step * i) * 100) / 100 }])));
    },
    copyStyle() {
      const s = get();
      const o = zoneObjects(s.doc, s.activeZone).find((x) => x.id === s.selection[0]) as Record<string, unknown> | undefined;
      if (!o) return;
      set({ styleClipboard: Object.fromEntries(STYLE_KEYS.filter((k) => o[k] !== undefined).map((k) => [k, o[k]])) });
    },
    pasteStyle() {
      const s = get();
      if (!s.styleClipboard) return;
      const patches: Record<string, Partial<DesignObject>> = {};
      for (const o of zoneObjects(s.doc, s.activeZone)) {
        if (!s.selection.includes(o.id) || o.locked) continue;
        const target = o as unknown as Record<string, unknown>;
        // Only properties the target type understands (a text's font is not applied to a shape).
        patches[o.id] = Object.fromEntries(Object.entries(s.styleClipboard).filter(([k]) => k in target || (o.type === 'text' && k.startsWith('effect')))) as Partial<DesignObject>;
      }
      get().updateObjects(patches);
    },
    rememberColor(color) {
      if (!/^#[0-9a-f]{6}$/i.test(color)) return;
      set({ recentColors: [color.toLowerCase(), ...get().recentColors.filter((c) => c !== color.toLowerCase())].slice(0, 12) });
    },
    setTechnique(zoneId, technique) {
      const s = get();
      const zone = s.doc.zones[zoneId] ?? { objects: [] };
      commit({ ...s.doc, zones: { ...s.doc.zones, [zoneId]: { ...zone, technique } } }, 'technique:' + zoneId);
    },
    setTool(tool) {
      set({ tool, selection: tool === 'draw' ? [] : get().selection });
    },
    setDrawStyle(drawColor, drawWidth) {
      set({ drawColor, drawWidth });
    },
  };
});

export function activeZoneConfig(s: StudioState): Zone | undefined {
  return s.boot.config.zones.find((z) => z.id === s.activeZone);
}

export function activeObjects(s: StudioState): DesignObject[] {
  return s.doc.zones[s.activeZone]?.objects ?? [];
}

export function selectedObjects(s: StudioState): DesignObject[] {
  const sel = new Set(s.selection);
  return activeObjects(s).filter((o) => sel.has(o.id));
}

/** Same normalisation as sanitize_title() for the swatch keys saved by the product settings. */
export function colorKey(value: string): string {
  return value
    .normalize('NFD')
    .replace(/[̀-ͯ]/g, '')
    .toLowerCase()
    .trim()
    .replace(/[^a-z0-9_-]+/g, '-')
    .replace(/^-+|-+$/g, '');
}

/** Product colour (hex) for the selected variation, used to tint the 2D board and the 3D model. */
export function garmentColor(s: StudioState): string {
  const { colorAttribute, colors, defaultColor } = s.boot.config;
  const value = s.attributes[colorAttribute];
  return (value && colors[colorKey(value)]) || defaultColor;
}

/**
 * Which 3D model the product has: a real model (merchant GLB or AI-generated), the exact mug geometry,
 * or — only for a T-shirt with neither photos nor model — the stylised built-in shirt. Photographed
 * products without a real model get the photorealistic views instead of a fake 3D.
 */
export function modelKind(boot: Boot): 'model' | 'mug' | 'builtin' | null {
  if (boot.config.modelUrl) return 'model';
  if (boot.config.productType === 'mug') return 'mug';
  if (boot.config.productType === 'tshirt' && !boot.config.zones.some((z) => z.photo)) return 'builtin';
  return null;
}

export function currentPrice(s: StudioState): number {
  const v = s.boot.product.variations.find((x) => x.id === s.variationId);
  return v ? v.price : s.boot.product.price;
}
