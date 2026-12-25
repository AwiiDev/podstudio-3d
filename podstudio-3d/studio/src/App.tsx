import { useCallback, useEffect, useMemo, useRef, useState } from 'react';
import { activeZoneConfig, currentPrice, modelKind, useStudio, emptyDoc, type Panel } from './store';
import { MockupGallery } from './viewer/MockupGallery';
import { MIN_SPIN_FRAMES, Turntable360 } from './viewer/Turntable360';
import { canTurn, loadScene } from './viewer/scene';
import { turntable } from './viewer/turntable';
import { ApiError, createApi } from './api';
import type { Boot, DesignDoc, DesignResponse, Issue, Validation } from './types';
import { usedZones, validate } from './geometry';
import { quote, resolveTechnique, techniqueIssues } from './pricing';
import { PriceBreakdown } from './ui/TechniquePicker';
import { formatPrice } from './format';
import { t } from './i18n';
import { Canvas2D } from './editor/Canvas2D';
import { Viewer3D, type ViewerHandle } from './viewer/Viewer3D';
import { ImagesPanel, LayersPanel, ProductPanel, ShapesPanel, TextPanel } from './ui/ToolPanels';
import { PropertiesPanel } from './ui/PropertiesPanel';
import { AiPanel } from './ui/AiPanel';
import { TemplatesPanel } from './ui/TemplatesPanel';
import { Icon } from './ui/Icon';
import { clearBackup, readBackup, useAutosave } from './hooks/useAutosave';
import { useKeyboard } from './hooks/useKeyboard';
import { runCheckout } from './checkout';

const DESIGN_KEY = (productId: number) => `podstudio:design:${productId}`;

type Dialog =
  | { kind: 'recover'; doc: DesignDoc }
  | { kind: 'conflict' }
  | { kind: 'issues'; errors: Issue[]; warnings: Issue[] }
  | { kind: 'busy'; label: string }
  | null;

function useMediaQuery(query: string): boolean {
  const [matches, setMatches] = useState(() => window.matchMedia(query).matches);
  useEffect(() => {
    const mq = window.matchMedia(query);
    const onChange = () => setMatches(mq.matches);
    mq.addEventListener('change', onChange);
    return () => mq.removeEventListener('change', onChange);
  }, [query]);
  return matches;
}

function storageGet(key: string): string | null {
  try {
    return localStorage.getItem(key);
  } catch {
    return null;
  }
}

function storageSet(key: string, value: string): void {
  try {
    localStorage.setItem(key, value);
  } catch {
    // Without storage the customer simply starts a new draft next time.
  }
}

export function App({ boot, initialVariation, onClose }: { boot: Boot; initialVariation: number; onClose: () => void }) {
  const api = useMemo(() => createApi(boot), [boot]);
  const [phase, setPhase] = useState<'loading' | 'ready' | 'error'>('loading');
  const [dialog, setDialog] = useState<Dialog>(null);
  const [toast, setToast] = useState('');
  const viewerRef = useRef<ViewerHandle>(null);
  const { flush } = useAutosave(api);

  const view = useStudio((s) => s.view);
  const setView = useStudio((s) => s.setView);
  const panel = useStudio((s) => s.panel);
  const setPanel = useStudio((s) => s.setPanel);
  const selection = useStudio((s) => s.selection);
  const saveState = useStudio((s) => s.saveState);
  const canUndo = useStudio((s) => s.past.length > 0);
  const canRedo = useStudio((s) => s.future.length > 0);
  const undo = useStudio((s) => s.undo);
  const redo = useStudio((s) => s.redo);

  useKeyboard(phase === 'ready' && !dialog);
  const wide = useMediaQuery('(min-width: 861px)');
  const has3D = modelKind(boot) !== null;
  const turns = !has3D && (canTurn(boot.config.zones) || (boot.config.spin?.length ?? 0) >= MIN_SPIN_FRAMES) && !!turntable();
  // Analyse the other photos in the background once the editor is up, so the 360° view opens instantly.
  useEffect(() => {
    if (!turns) return;
    const timer = window.setTimeout(() => void loadScene(boot.config.zones, boot.config.tintPhotos), 2000);
    return () => window.clearTimeout(timer);
  }, [turns, boot]);

  const notify = useCallback((message: string) => {
    setToast(message);
    window.setTimeout(() => setToast((m) => (m === message ? '' : m)), 5000);
  }, []);

  // Load the customer's draft for this product (or create one), then offer local recovery if relevant.
  const load = useCallback(async () => {
    setPhase('loading');
    const store = useStudio.getState();
    try {
      let design: DesignResponse | null = null;
      const saved = storageGet(DESIGN_KEY(boot.product.id));
      if (saved && /^[0-9a-f-]{36}$/.test(saved)) {
        try {
          design = await api.getDesign(saved);
          if (design.status !== 'draft') design = null;
        } catch (e) {
          if (!(e instanceof ApiError) || e.status !== 404) throw e;
        }
      }
      if (!design) {
        design = await api.createDesign(boot.product.id, initialVariation);
        storageSet(DESIGN_KEY(boot.product.id), design.id);
      }
      const doc: DesignDoc = design.document?.zones && !Array.isArray(design.document.zones) ? design.document : emptyDoc();
      store.setDesign({ id: design.id, revision: design.revision }, doc, design.assets ?? []);
      store.setServerValidation(design.validation);

      const variationId = initialVariation || design.variationId;
      const variation = boot.product.variations.find((v) => v.id === variationId);
      useStudio.setState({ variationId: variation ? variation.id : 0, attributes: variation ? { ...variation.attributes } : {}, saveState: 'saved' });

      const backup = readBackup(boot.product.id);
      if (backup && backup.designId === design.id && backup.baseRevision === design.revision && JSON.stringify(backup.doc) !== JSON.stringify(doc)) {
        setDialog({ kind: 'recover', doc: backup.doc });
      } else if (backup) {
        clearBackup(boot.product.id);
      }
      setPhase('ready');
    } catch {
      setPhase('error');
    }
  }, [api, boot, initialVariation]);

  useEffect(() => {
    // Whole-product views give total freedom: no print frame is drawn by default (it stays one click away).
    const allOver = boot.config.zones.every((z) => z.area && z.area.w >= 0.98 && z.area.h >= 0.98);
    useStudio.setState({ boot, activeZone: boot.config.zones[0]?.id ?? '', showAreas: !allOver });
    load();
  }, [boot, load]);

  useEffect(() => {
    if (saveState === 'conflict') setDialog({ kind: 'conflict' });
  }, [saveState]);

  async function resolveConflict(keepMine: boolean) {
    const s = useStudio.getState();
    if (!s.design) return;
    setDialog(null);
    try {
      const latest = await api.getDesign(s.design.id);
      if (keepMine) {
        s.setRevision(latest.revision);
        s.setSaveState('dirty');
        await flush();
      } else {
        s.setDesign({ id: latest.id, revision: latest.revision }, latest.document, latest.assets ?? []);
      }
    } catch {
      notify(t('errorGeneric'));
    }
  }

  async function close() {
    if (['dirty', 'error', 'offline'].includes(useStudio.getState().saveState)) await flush();
    onClose();
  }

  async function addToCart(force = false) {
    const s = useStudio.getState();
    if (boot.product.type === 'variable' && !s.variationId) {
      setPanel('product');
      notify(t('chooseVariation'));
      return;
    }
    const local = validate(s.doc, boot.config.zones, s.assets, boot.settings.blockLowDpi);
    if (local.errors.length || (!force && local.warnings.length)) {
      setDialog({ kind: 'issues', errors: local.errors, warnings: local.warnings });
      return;
    }
    setDialog({ kind: 'busy', label: t('stepSaving') });
    const result = await runCheckout(api, flush, viewerRef.current, (label) => setDialog({ kind: 'busy', label }));
    if (result.ok) {
      clearBackup(boot.product.id);
      window.location.assign(result.cartUrl);
      return;
    }
    if (result.validation) {
      setDialog({ kind: 'issues', errors: result.validation.errors, warnings: [] });
    } else if (result.conflict) {
      setDialog({ kind: 'conflict' });
    } else {
      setDialog(null);
      notify(result.message);
    }
  }

  if (phase !== 'ready') {
    return (
      <div className="ps-app ps-app--state" role="dialog" aria-modal="true" aria-label={boot.product.name}>
        <button type="button" className="ps-icon-btn ps-close" onClick={onClose} title={t('close')}>
          <Icon name="close" />
        </button>
        {phase === 'loading' ? (
          <div className="ps-loading">
            <div className="ps-spinner" aria-hidden="true" />
            <p>{t('loading')}</p>
          </div>
        ) : (
          <div className="ps-loading">
            <Icon name="alert" size={32} />
            <p>{t('loadError')}</p>
            <button type="button" className="ps-btn ps-btn--primary" onClick={load}>{t('retry')}</button>
          </div>
        )}
      </div>
    );
  }

  const tools: { id: Exclude<Panel, null>; icon: string; label: string }[] = [
    { id: 'templates', icon: 'grid', label: t('toolTemplates') },
    { id: 'text', icon: 'text', label: t('toolText') },
    { id: 'images', icon: 'image', label: t('toolImages') },
    { id: 'shapes', icon: 'shapes', label: t('toolElements') },
    { id: 'ai', icon: 'sparkle', label: t('toolAi') },
    { id: 'layers', icon: 'layers', label: t('toolLayers') },
    { id: 'product', icon: 'shirt', label: t('toolProduct') },
  ];

  return (
    <div className={`ps-app ps-view-${view}${selection.length ? ' has-selection' : ''}${panel ? ' has-panel' : ''}`} role="dialog" aria-modal="true" aria-label={boot.product.name}>
      <header className="ps-topbar">
        <div className="ps-brand">
          {boot.logo ? <img src={boot.logo} alt={boot.shopName} className="ps-logo" /> : <span className="ps-shop">{boot.shopName}</span>}
          <span className="ps-product-name">{boot.product.name}</span>
        </div>
        <div className="ps-topbar__center">
          <button type="button" className="ps-icon-btn" onClick={undo} disabled={!canUndo} title={t('undo') + ' (Ctrl+Z)'}><Icon name="undo" /></button>
          <button type="button" className="ps-icon-btn" onClick={redo} disabled={!canRedo} title={t('redo') + ' (Ctrl+Shift+Z)'}><Icon name="redo" /></button>
          <div className="ps-segmented" role="tablist">
            <button type="button" role="tab" aria-selected={view === '2d'} className={view === '2d' ? 'is-active' : ''} onClick={() => setView('2d')}>{t('view2d')}</button>
            <button type="button" role="tab" aria-selected={view === '3d'} className={view === '3d' ? 'is-active' : ''} onClick={() => setView('3d')}>{has3D ? t('view3d') : turns ? t('view360') : t('viewRealistic')}</button>
          </div>
          <SaveIndicator />
        </div>
        <div className="ps-topbar__right">
          <PriceTag />
          <button type="button" className="ps-btn ps-btn--primary ps-btn--cta" onClick={() => addToCart()}>
            <Icon name="cart" /> <span>{t('addToCart')}</span>
          </button>
          <button type="button" className="ps-icon-btn ps-close" onClick={close} title={t('close')}><Icon name="close" /></button>
        </div>
      </header>

      <nav className="ps-rail" aria-label={t('more')}>
        {tools.map((tool) => (
          <button key={tool.id} type="button" className={'ps-rail__btn' + (panel === tool.id ? ' is-active' : '')} aria-pressed={panel === tool.id} onClick={() => setPanel(panel === tool.id ? null : tool.id)}>
            <Icon name={tool.icon} />
            <span>{tool.label}</span>
          </button>
        ))}
      </nav>

      {panel && (
        <aside className="ps-drawer" aria-label={tools.find((x) => x.id === panel)?.label}>
          <div className="ps-drawer__head">
            <h2>{tools.find((x) => x.id === panel)?.label}</h2>
            <button type="button" className="ps-icon-btn ps-icon-btn--sm" onClick={() => setPanel(null)} title={t('close')}><Icon name="close" size={16} /></button>
          </div>
          {panel === 'templates' && <TemplatesPanel api={api} />}
          {panel === 'text' && <TextPanel />}
          {panel === 'images' && <ImagesPanel api={api} onError={notify} />}
          {panel === 'shapes' && <ShapesPanel />}
          {panel === 'ai' && <AiPanel api={api} onError={notify} />}
          {panel === 'layers' && <LayersPanel />}
          {panel === 'product' && <ProductPanel />}
        </aside>
      )}

      <main className="ps-stage">
        <Canvas2D reserveRight={has3D && view === '2d' && wide ? 232 : 0} />
        {has3D ? (
          <Viewer3D ref={viewerRef} mode={view === '3d' ? 'full' : 'mini'} onExpand={() => setView('3d')} />
        ) : (
          view === '3d' && (turns ? <Turntable360 /> : <MockupGallery />)
        )}
        {boot.settings.devMode && <div className="ps-devmode">{t('devMode')}</div>}
      </main>

      <aside className="ps-inspector" aria-label={t('properties')}>
        <h2 className="ps-inspector__title">{t('properties')}</h2>
        <PropertiesPanel api={api} onError={notify} />
      </aside>

      <BottomBar />

      {toast && <div className="ps-toast" role="status">{toast}</div>}

      {dialog?.kind === 'recover' && (
        <Modal title={t('recoverTitle')} body={t('recoverBody')}>
          <div className="ps-modal__actions">
            <button type="button" className="ps-btn" onClick={() => { clearBackup(boot.product.id); setDialog(null); }}>{t('discard')}</button>
            <button type="button" className="ps-btn ps-btn--primary" onClick={() => { useStudio.getState().replaceDoc(dialog.doc); setDialog(null); }}>{t('restore')}</button>
          </div>
        </Modal>
      )}
      {dialog?.kind === 'conflict' && (
        <Modal title={t('conflictTitle')} body={t('conflictBody')}>
          <div className="ps-modal__actions">
            <button type="button" className="ps-btn" onClick={() => resolveConflict(false)}>{t('loadTheirs')}</button>
            <button type="button" className="ps-btn ps-btn--primary" onClick={() => resolveConflict(true)}>{t('keepMine')}</button>
          </div>
        </Modal>
      )}
      {dialog?.kind === 'issues' && (
        <Modal title={dialog.errors.length ? t('fixIssues') : t('reviewWarnings')}>
          <ul className="ps-issues">
            {dialog.errors.map((i, n) => <IssueItem key={'e' + n} issue={i} level="error" onPick={() => setDialog(null)} />)}
            {dialog.warnings.map((i, n) => <IssueItem key={'w' + n} issue={i} level="warning" onPick={() => setDialog(null)} />)}
          </ul>
          <div className="ps-modal__actions">
            <button type="button" className="ps-btn" onClick={() => setDialog(null)}>{t('goBack')}</button>
            {!dialog.errors.length && (
              <button type="button" className="ps-btn ps-btn--primary" onClick={() => { setDialog(null); addToCart(true); }}>{t('continueAnyway')}</button>
            )}
          </div>
        </Modal>
      )}
      {dialog?.kind === 'busy' && (
        <Modal title={t('checkoutTitle')}>
          <div className="ps-busy" role="status" aria-live="polite">
            <div className="ps-spinner" aria-hidden="true" />
            <span>{dialog.label}</span>
          </div>
        </Modal>
      )}
    </div>
  );
}

function IssueItem({ issue, level, onPick }: { issue: Issue; level: 'error' | 'warning'; onPick: () => void }) {
  const setActiveZone = useStudio((s) => s.setActiveZone);
  const select = useStudio((s) => s.select);
  const setView = useStudio((s) => s.setView);
  return (
    <li className={'ps-issue is-' + level}>
      <Icon name={level === 'error' ? 'alert' : 'info'} size={16} />
      <button
        type="button"
        className="ps-link"
        onClick={() => {
          if (issue.zone) setActiveZone(issue.zone);
          if (issue.objectId) select([issue.objectId]);
          setView('2d');
          onPick();
        }}
      >
        {issue.message}
      </button>
    </li>
  );
}

function Modal({ title, body, children }: { title: string; body?: string; children: React.ReactNode }) {
  const ref = useRef<HTMLDivElement>(null);
  useEffect(() => {
    ref.current?.querySelector<HTMLElement>('button')?.focus();
  }, []);
  return (
    <div className="ps-modal-backdrop">
      <div className="ps-modal" role="alertdialog" aria-modal="true" aria-label={title} ref={ref}>
        <h2>{title}</h2>
        {body && <p>{body}</p>}
        {children}
      </div>
    </div>
  );
}

function SaveIndicator() {
  const state = useStudio((s) => s.saveState);
  const labels: Record<string, string> = {
    idle: '',
    dirty: t('unsaved'),
    saving: t('saving'),
    saved: t('saved'),
    error: t('saveError'),
    offline: t('offline'),
    conflict: t('conflict'),
  };
  return (
    <span className={'ps-save is-' + state} role="status" aria-live="polite">
      <Icon name={state === 'saved' ? 'check' : state === 'error' || state === 'offline' || state === 'conflict' ? 'alert' : 'cloud'} size={16} />
      <span>{labels[state]}</span>
    </span>
  );
}

function PriceTag() {
  const boot = useStudio((s) => s.boot);
  const doc = useStudio((s) => s.doc);
  const base = useStudio(currentPrice);
  const quantity = useStudio((s) => s.quantity);
  const [open, setOpen] = useState(false);
  // Same rules as the server (techniques, sizes, colours, setup shared over the quantity, discounts).
  const extra = usedZones(doc).length ? quote(boot.config, doc, quantity).total : 0;
  return (
    <div className="ps-price-wrap">
      <button type="button" className="ps-price" aria-expanded={open} onClick={() => setOpen(!open)} title={t('priceDetails')}>
        <span className="ps-price__value">{formatPrice((base + extra) * quantity, boot.currency)}</span>
        {extra > 0 && <span className="ps-price__extra">+{formatPrice(extra, boot.currency)} {t('personalisation').toLowerCase()}{quantity > 1 ? ' / ' + t('unit') : ''}</span>}
      </button>
      {open && (
        <div className="ps-popover ps-price__popover" role="dialog" aria-label={t('priceDetails')}>
          <PriceBreakdown />
        </div>
      )}
    </div>
  );
}

function BottomBar() {
  const boot = useStudio((s) => s.boot);
  const doc = useStudio((s) => s.doc);
  const assets = useStudio((s) => s.assets);
  const activeZone = useStudio((s) => s.activeZone);
  const setActiveZone = useStudio((s) => s.setActiveZone);
  const zone = useStudio(activeZoneConfig);
  const result: Validation | null = useMemo(() => {
    const r = validate(doc, boot.config.zones, assets, boot.settings.blockLowDpi);
    r.errors.push(...techniqueIssues(boot.config, doc));
    return { valid: !r.errors.length, ...r };
  }, [doc, assets, boot]);
  const realErrors = result.errors.filter((e) => e.code !== 'empty_design');

  return (
    <footer className="ps-bottombar">
      <div className="ps-zones" role="tablist" aria-label={t('printAreas')}>
        {boot.config.zones.map((z) => {
          const count = doc.zones[z.id]?.objects.filter((o) => o.visible).length ?? 0;
          return (
            <button key={z.id} type="button" role="tab" aria-selected={activeZone === z.id} className={'ps-zone-tab' + (activeZone === z.id ? ' is-active' : '')} onClick={() => setActiveZone(z.id)}>
              <span>{z.name}</span>
              <small>
                {count ? count : t('areaEmpty')}
                {count > 0 && boot.config.techniques?.length ? ' · ' + (resolveTechnique(boot.config.techniques, doc.zones[z.id]?.technique, boot.config.defaultTechnique)?.name ?? '') : ''}
              </small>
            </button>
          );
        })}
      </div>
      <div className="ps-status">
        {zone && <span className="ps-status__dims">{zone.width_mm} × {zone.height_mm} mm · {zone.print_dpi} DPI</span>}
        {realErrors.length > 0 ? (
          <span className="ps-status__badge is-error"><Icon name="alert" size={16} /> {t('issues', realErrors.length)}</span>
        ) : result.warnings.length > 0 ? (
          <span className="ps-status__badge is-warning"><Icon name="info" size={16} /> {t('warnings', result.warnings.length)}</span>
        ) : usedZones(doc).length ? (
          <span className="ps-status__badge is-ok"><Icon name="check" size={16} /> {t('ready')}</span>
        ) : null}
      </div>
    </footer>
  );
}
