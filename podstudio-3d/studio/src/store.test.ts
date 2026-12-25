import { beforeEach, describe, expect, it, vi } from 'vitest';
import { useStudio } from './store';
import type { DesignObject, ShapeObject } from './types';

// Text measuring needs a real canvas (Konva); these tests only use shapes.
vi.mock('./render/nodes', () => ({ measureTextBox: () => ({}) }));

function shape(id: string, x: number, patch: Partial<ShapeObject> = {}): ShapeObject {
  return { id, name: '', type: 'rect', x, y: 50, width: 10, height: 10, rotation: 0, opacity: 1, visible: true, locked: false, flipX: false, flipY: false, fill: '#5e17eb', stroke: '', strokeWidth: 0, ...patch };
}

function load(objects: DesignObject[]) {
  useStudio.setState({ doc: { schemaVersion: 1, zones: { front: { objects } } }, activeZone: 'front', selection: [], styleClipboard: null, past: [], future: [] });
}

const objects = () => useStudio.getState().doc.zones.front.objects;

describe('arrange tools', () => {
  beforeEach(() => load([shape('a', 10), shape('b', 20), shape('c', 90), shape('d', 60)]));

  it('groups the selection and selecting one member selects the whole group', () => {
    const s = useStudio.getState();
    s.select(['a', 'b']);
    s.group();
    const ids = objects().filter((o) => o.groupId).map((o) => o.id);
    expect(ids).toEqual(['a', 'b']);
    useStudio.getState().select(['b']);
    expect(useStudio.getState().selection.sort()).toEqual(['a', 'b']);
    useStudio.getState().ungroup();
    expect(objects().some((o) => o.groupId)).toBe(false);
  });

  it('distributes centres evenly between the outermost objects', () => {
    const s = useStudio.getState();
    s.select(['a', 'b', 'c', 'd']);
    s.distribute('x');
    const xs = Object.fromEntries(objects().map((o) => [o.id, o.x]));
    expect(xs).toEqual({ a: 10, b: 36.67, d: 63.33, c: 90 });
  });

  it('pastes only the style properties the target understands', () => {
    load([shape('a', 10, { fill: '#ff0000', stroke: '#00ff00', strokeWidth: 2, opacity: 0.5 }), { ...shape('t', 40), type: 'qr', data: 'x', fill: '#000000', background: '' } as unknown as DesignObject]);
    const s = useStudio.getState();
    s.select(['a']);
    s.copyStyle();
    useStudio.getState().select(['t']);
    useStudio.getState().pasteStyle();
    const qr = objects().find((o) => o.id === 't') as unknown as Record<string, unknown>;
    expect(qr.fill).toBe('#ff0000');
    expect(qr.opacity).toBe(0.5);
    expect(qr.x).toBe(40);
  });

  it('keeps the twelve most recent distinct colours, newest first', () => {
    useStudio.setState({ recentColors: [] });
    for (let i = 0; i < 14; i++) useStudio.getState().rememberColor('#0000' + (10 + i).toString());
    useStudio.getState().rememberColor('#000015');
    const recent = useStudio.getState().recentColors;
    expect(recent).toHaveLength(12);
    expect(recent[0]).toBe('#000015');
    expect(new Set(recent).size).toBe(12);
  });
});
