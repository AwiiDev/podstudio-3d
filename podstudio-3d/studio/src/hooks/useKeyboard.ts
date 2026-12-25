import { useEffect } from 'react';
import { selectedObjects, useStudio } from '../store';

function isTyping(e: KeyboardEvent): boolean {
  // Events from inside the shadow root are retargeted; the real target is the first composed path entry.
  const el = e.composedPath()[0] as HTMLElement | undefined;
  if (!el || !el.tagName) return false;
  return el.isContentEditable || ['INPUT', 'TEXTAREA', 'SELECT'].includes(el.tagName);
}

export function useKeyboard(enabled: boolean) {
  useEffect(() => {
    if (!enabled) return;
    const onKey = (e: KeyboardEvent) => {
      if (isTyping(e)) return;
      const s = useStudio.getState();
      const mod = e.ctrlKey || e.metaKey;
      const key = e.key.toLowerCase();

      if (mod && key === 'z' && !e.shiftKey) {
        e.preventDefault();
        s.undo();
      } else if (mod && (key === 'y' || (key === 'z' && e.shiftKey))) {
        e.preventDefault();
        s.redo();
      } else if (mod && key === 'g') {
        e.preventDefault();
        if (e.shiftKey) s.ungroup();
        else s.group();
      } else if (mod && e.altKey && key === 'c') {
        e.preventDefault();
        s.copyStyle();
      } else if (mod && e.altKey && key === 'v') {
        e.preventDefault();
        s.pasteStyle();
      } else if (mod && key === 'd') {
        e.preventDefault();
        s.duplicateSelected();
      } else if (mod && key === 'c') {
        s.copySelected();
      } else if (mod && key === 'v') {
        s.paste();
      } else if (mod && key === 'a') {
        e.preventDefault();
        s.select((s.doc.zones[s.activeZone]?.objects ?? []).filter((o) => !o.locked).map((o) => o.id));
      } else if (key === 'delete' || key === 'backspace') {
        if (s.selection.length) {
          e.preventDefault();
          s.removeSelected();
        }
      } else if (key === 'escape') {
        s.select([]);
        s.setTool('select');
      } else if (key.startsWith('arrow') && s.selection.length) {
        e.preventDefault();
        const step = e.shiftKey ? 10 : 1;
        const dx = key === 'arrowleft' ? -step : key === 'arrowright' ? step : 0;
        const dy = key === 'arrowup' ? -step : key === 'arrowdown' ? step : 0;
        const patches: Record<string, { x: number; y: number }> = {};
        for (const o of selectedObjects(s)) if (!o.locked) patches[o.id] = { x: o.x + dx, y: o.y + dy };
        s.updateObjects(patches, 'nudge');
      }
    };
    window.addEventListener('keydown', onKey);
    return () => window.removeEventListener('keydown', onKey);
  }, [enabled]);
}
