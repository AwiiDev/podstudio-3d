import { useEffect, useRef } from 'react';
import { useStudio } from '../store';
import { ApiError, type Api } from '../api';
import type { DesignDoc } from '../types';

const DEBOUNCE_MS = 1200;
const RETRY_MS = 5000;

export interface LocalBackup {
  designId: string;
  baseRevision: number;
  doc: DesignDoc;
  savedAt: number;
}

export function backupKey(productId: number): string {
  return `podstudio:backup:${productId}`;
}

export function readBackup(productId: number): LocalBackup | null {
  try {
    const raw = localStorage.getItem(backupKey(productId));
    return raw ? (JSON.parse(raw) as LocalBackup) : null;
  } catch {
    return null;
  }
}

export function clearBackup(productId: number): void {
  try {
    localStorage.removeItem(backupKey(productId));
  } catch {
    // Storage unavailable (private mode, blocked): nothing to clear.
  }
}

/**
 * Debounced server autosave with optimistic concurrency, plus a local backup that is only used to
 * offer recovery after a crash — the server copy is always the reference.
 * Returns flush(), which saves immediately and resolves when the server has the latest document.
 */
export function useAutosave(api: Api) {
  const timer = useRef<number>();
  const inFlight = useRef<Promise<boolean> | null>(null);

  async function saveNow(): Promise<boolean> {
    if (inFlight.current) {
      await inFlight.current;
    }
    const s = useStudio.getState();
    if (!s.design || s.saveState === 'conflict') return false;
    if (s.saveState !== 'dirty' && s.saveState !== 'error' && s.saveState !== 'offline') return true;

    const doc = s.doc;
    const run = (async () => {
      useStudio.getState().setSaveState('saving');
      try {
        const res = await api.saveDesign(s.design!.id, s.design!.revision, s.variationId, doc);
        const now = useStudio.getState();
        now.setRevision(res.revision);
        now.setServerValidation(res.validation);
        // Changed again while the request was in flight: stay dirty so the next round saves it.
        now.setSaveState(now.doc === doc ? 'saved' : 'dirty');
        if (now.doc === doc) clearBackup(now.boot.product.id);
        return true;
      } catch (e) {
        const st = useStudio.getState();
        if (e instanceof ApiError && e.status === 409 && e.code === 'podstudio_conflict') {
          st.setSaveState('conflict');
        } else {
          st.setSaveState(e instanceof ApiError && e.code === 'network' ? 'offline' : 'error');
          window.clearTimeout(timer.current);
          timer.current = window.setTimeout(saveNow, RETRY_MS);
        }
        return false;
      }
    })();
    inFlight.current = run;
    const ok = await run;
    inFlight.current = null;
    if (ok && useStudio.getState().saveState === 'dirty') return saveNow();
    return ok;
  }

  useEffect(() => {
    return useStudio.subscribe((state, prev) => {
      if (state.doc === prev.doc && state.variationId === prev.variationId) return;
      if (!state.design || state.saveState === 'conflict') return;
      try {
        const backup: LocalBackup = { designId: state.design.id, baseRevision: state.design.revision, doc: state.doc, savedAt: Date.now() };
        localStorage.setItem(backupKey(state.boot.product.id), JSON.stringify(backup));
      } catch {
        // Quota or privacy mode: the server autosave still runs.
      }
      window.clearTimeout(timer.current);
      timer.current = window.setTimeout(saveNow, DEBOUNCE_MS);
    });
    // saveNow only reads from the store; binding it once is intended.
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, []);

  useEffect(() => {
    const onUnload = (e: BeforeUnloadEvent) => {
      const st = useStudio.getState().saveState;
      if (st === 'dirty' || st === 'saving' || st === 'error' || st === 'offline') {
        e.preventDefault();
        e.returnValue = '';
      }
    };
    window.addEventListener('beforeunload', onUnload);
    return () => {
      window.removeEventListener('beforeunload', onUnload);
      window.clearTimeout(timer.current);
    };
  }, []);

  return { flush: saveNow };
}
