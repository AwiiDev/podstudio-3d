import { useRef, useState } from 'react';
import { runAiJob, type AiOp } from '../api';
import { aiErrorMessage, useAiStatus } from './AiPanel';
import { activeZoneConfig, selectedObjects, useStudio } from '../store';
import type { Api } from '../api';
import type { CurveStyle, DesignObject, DrawingObject, EmojiObject, FontStyle, IconObject, ImageFilter, ImageMask, ImageObject, QrObject, ShapeObject, TextEffect, TextObject } from '../types';
import type { StringKey } from '../i18n';
import { bounds, effectiveDpi } from '../geometry';
import { allFonts } from '../fonts';
import { useUpload } from '../hooks/useUpload';
import { emojiDpi } from '../render/emoji';
import { t } from '../i18n';
import { Icon } from './Icon';

function NumberField({ label, value, onChange, step = 1, min, max, unit }: { label: string; value: number; onChange: (v: number) => void; step?: number; min?: number; max?: number; unit?: string }) {
  return (
    <label className="ps-num">
      <span className="ps-num__label">{label}</span>
      <input
        className="ps-input"
        type="number"
        value={Number.isFinite(value) ? Math.round(value * 100) / 100 : 0}
        step={step}
        min={min}
        max={max}
        onChange={(e) => {
          const v = parseFloat(e.target.value);
          if (Number.isFinite(v)) onChange(min !== undefined ? Math.max(min, max !== undefined ? Math.min(max, v) : v) : v);
        }}
      />
      {unit && <span className="ps-num__unit">{unit}</span>}
    </label>
  );
}

type EyeDropperCtor = new () => { open(): Promise<{ sRGBHex: string }> };

function ColorField({ label, value, onChange, allowNone }: { label: string; value: string; onChange: (v: string) => void; allowNone?: boolean }) {
  const recent = useStudio((s) => s.recentColors);
  const rememberColor = useStudio((s) => s.rememberColor);
  const [open, setOpen] = useState(false);
  const EyeDropper = (window as unknown as { EyeDropper?: EyeDropperCtor }).EyeDropper;
  const pick = (v: string) => {
    onChange(v);
    if (v) rememberColor(v);
  };
  return (
    <div className="ps-color-wrap">
      <div className="ps-color">
        <span className="ps-num__label">{label}</span>
        {/* The native picker fires on every drag step; only the final colour goes into the recent list. */}
        <input type="color" value={value || '#000000'} onChange={(e) => onChange(e.target.value)} onBlur={(e) => value && rememberColor(e.target.value)} aria-label={label} />
        <input
          className="ps-input ps-color__hex"
          value={value}
          placeholder={allowNone ? t('none') : '#000000'}
          maxLength={7}
          aria-label={label}
          onChange={(e) => {
            const v = e.target.value.trim();
            if (/^#[0-9a-fA-F]{6}$/.test(v) || (allowNone && v === '')) pick(v.toLowerCase());
          }}
        />
        {(recent.length > 0 || EyeDropper) && (
          <button type="button" className={'ps-icon-btn ps-icon-btn--sm' + (open ? ' is-active' : '')} title={t('recentColors')} aria-expanded={open} onClick={() => setOpen(!open)}>
            <Icon name="more" size={14} />
          </button>
        )}
        {allowNone && value && (
          <button type="button" className="ps-icon-btn ps-icon-btn--sm" title={t('none')} onClick={() => onChange('')}>
            <Icon name="close" size={14} />
          </button>
        )}
      </div>
      {open && (
        <div className="ps-color__recent">
          {EyeDropper && (
            <button
              type="button"
              className="ps-icon-btn ps-icon-btn--sm"
              title={t('eyedropper')}
              onClick={() => {
                new EyeDropper()
                  .open()
                  .then((r) => pick(r.sRGBHex.toLowerCase()))
                  .catch(() => undefined);
              }}
            >
              <Icon name="eyedropper" size={14} />
            </button>
          )}
          {recent.map((c) => (
            <button key={c} type="button" className={'ps-swatch-btn ps-swatch-btn--sm' + (c === value ? ' is-active' : '')} style={{ background: c }} title={c} aria-label={c} onClick={() => pick(c)} />
          ))}
        </div>
      )}
    </div>
  );
}

function Slider({ label, value, min, max, step, onChange, format }: { label: string; value: number; min: number; max: number; step: number; onChange: (v: number) => void; format?: (v: number) => string }) {
  return (
    <label className="ps-slider">
      <span className="ps-num__label">{label}</span>
      <input type="range" min={min} max={max} step={step} value={value} onChange={(e) => onChange(parseFloat(e.target.value))} />
      <span className="ps-slider__value">{format ? format(value) : value}</span>
    </label>
  );
}

export function PropertiesPanel({ api, onError }: { api: Api; onError: (m: string) => void }) {
  const selected = useStudio(selectedObjects);
  const zone = useStudio(activeZoneConfig);
  const updateObject = useStudio((s) => s.updateObject);
  const updateObjects = useStudio((s) => s.updateObjects);
  const removeSelected = useStudio((s) => s.removeSelected);
  const duplicateSelected = useStudio((s) => s.duplicateSelected);
  const moveSelection = useStudio((s) => s.moveSelection);
  const assets = useStudio((s) => s.assets);
  const fileRef = useRef<HTMLInputElement>(null);
  const { upload } = useUpload(api, onError);
  const ai = useAiStatus(api);
  const [aiBusy, setAiBusy] = useState<AiOp | null>(null);
  const addAsset = useStudio((s) => s.addAsset);
  const group = useStudio((s) => s.group);
  const ungroup = useStudio((s) => s.ungroup);
  const distribute = useStudio((s) => s.distribute);
  const copyStyle = useStudio((s) => s.copyStyle);
  const pasteStyle = useStudio((s) => s.pasteStyle);
  const hasStyle = useStudio((s) => !!s.styleClipboard);

  if (!selected.length || !zone) {
    return <p className="ps-hint ps-props__empty">{t('noSelection')}</p>;
  }

  const o = selected[0];
  const single = selected.length === 1;
  const grouped = selected.some((s) => s.groupId);
  const set = (patch: Partial<DesignObject>, key?: string) => updateObject(o.id, patch, key ? `${o.id}:${key}` : undefined);

  function align(where: 'left' | 'centerH' | 'right' | 'top' | 'middle' | 'bottom') {
    if (!zone) return;
    const patches: Record<string, Partial<DesignObject>> = {};
    for (const s of selected) {
      if (s.locked) continue;
      const b = bounds(s);
      const hw = (b.right - b.left) / 2;
      const hh = (b.bottom - b.top) / 2;
      const p: Partial<DesignObject> = {};
      if (where === 'left') p.x = hw;
      if (where === 'centerH') p.x = zone.width_mm / 2;
      if (where === 'right') p.x = zone.width_mm - hw;
      if (where === 'top') p.y = hh;
      if (where === 'middle') p.y = zone.height_mm / 2;
      if (where === 'bottom') p.y = zone.height_mm - hh;
      patches[s.id] = p;
    }
    updateObjects(patches);
  }

  function fitToArea() {
    if (!zone || o.type === 'text') return;
    const ratio = o.width / o.height;
    let w = zone.width_mm;
    let h = w / ratio;
    if (h > zone.height_mm) {
      h = zone.height_mm;
      w = h * ratio;
    }
    set({ width: w, height: h, x: zone.width_mm / 2, y: zone.height_mm / 2, rotation: 0 });
  }

  const imageAsset = o.type === 'image' ? assets[o.fileId] : undefined;
  const lowDpi = o.type === 'image' && !!imageAsset && effectiveDpi(o, imageAsset.width, imageAsset.height) < zone.min_dpi;

  /** Runs an AI operation on the selected image and swaps the result in, keeping position, size and rotation. */
  async function aiImage(op: AiOp) {
    if (o.type !== 'image') return;
    const id = o.id;
    setAiBusy(op);
    try {
      const asset = await runAiJob(api, op, { file: o.fileId });
      addAsset(asset, true);
      useStudio.getState().updateObject(id, { fileId: asset.id } as Partial<ImageObject>);
    } catch (e) {
      onError(aiErrorMessage(e));
    } finally {
      setAiBusy(null);
      ai.refresh();
    }
  }

  async function replaceImage(file: File | undefined) {
    if (!file || o.type !== 'image') return;
    const asset = await upload(file);
    if (asset) set({ fileId: asset.id, crop: null, height: Math.round((o.width / (asset.width / asset.height)) * 100) / 100 } as Partial<ImageObject>);
  }

  return (
    <div className="ps-props">
      {single && (
        <section className="ps-section">
          <h3 className="ps-label">{t('position')} · {t('size')}</h3>
          <div className="ps-grid2">
            <NumberField label="X" unit="mm" value={o.x} onChange={(v) => set({ x: v }, 'x')} />
            <NumberField label="Y" unit="mm" value={o.y} onChange={(v) => set({ y: v }, 'y')} />
            <NumberField label="W" unit="mm" min={1} value={o.width} onChange={(v) => (o.type === 'text' ? set({ width: v }, 'w') : set({ width: v, height: v / (o.width / o.height) }, 'w'))} />
            {o.type !== 'text' && <NumberField label="H" unit="mm" min={1} value={o.height} onChange={(v) => set({ height: v, width: v * (o.width / o.height) }, 'h')} />}
            <NumberField label={t('rotation')} unit="°" value={o.rotation} step={1} onChange={(v) => set({ rotation: ((v % 360) + 360) % 360 }, 'rot')} />
          </div>
          <Slider label={t('opacity')} min={0} max={1} step={0.01} value={o.opacity} format={(v) => Math.round(v * 100) + '%'} onChange={(v) => set({ opacity: v }, 'opacity')} />
        </section>
      )}

      {single && o.type === 'text' && <TextProps o={o} set={set} />}
      {single && ['rect', 'ellipse', 'triangle', 'star'].includes(o.type) && <ShapeProps o={o as ShapeObject} set={set} />}
      {single && (o.type === 'line' || o.type === 'arrow' || o.type === 'drawing') && <StrokeProps o={o} set={set} />}
      {single && o.type === 'icon' && <IconProps o={o} set={set} />}
      {single && o.type === 'emoji' && <EmojiProps o={o} set={set} />}
      {single && o.type === 'qr' && <QrProps o={o} set={set} />}
      {single && o.type === 'image' && <ImageFx o={o} set={set} />}

      {single && o.type === 'image' && (
        <section className="ps-section">
          <h3 className="ps-label">{t('resolution')}</h3>
          {assets[o.fileId] ? (
            (() => {
              const dpi = effectiveDpi(o, assets[o.fileId].width, assets[o.fileId].height);
              const ok = dpi >= zone.min_dpi;
              return (
                <p className={'ps-dpi ' + (ok ? 'is-ok' : 'is-low')}>
                  <Icon name={ok ? 'check' : 'alert'} size={16} /> {dpi} DPI · {ok ? t('dpiOk') : t('dpiLow')}
                </p>
              );
            })()
          ) : null}
          {(ai.status?.ops.includes('remove_bg') || ai.status?.ops.includes('upscale')) && (
            <div className="ps-ai-actions">
              {ai.status?.ops.includes('remove_bg') && (
                <button type="button" className="ps-btn ps-btn--ai" disabled={!!aiBusy} onClick={() => aiImage('remove_bg')}>
                  <Icon name="eraser" size={16} /> {aiBusy === 'remove_bg' ? t('aiWorking') : t('aiRemoveBg')}
                </button>
              )}
              {ai.status?.ops.includes('upscale') && (
                <button type="button" className={'ps-btn ps-btn--ai' + (lowDpi ? ' is-recommended' : '')} disabled={!!aiBusy} onClick={() => aiImage('upscale')}>
                  <Icon name="wand" size={16} /> {aiBusy === 'upscale' ? t('aiWorking') : t('aiUpscale')}
                </button>
              )}
            </div>
          )}
          <h3 className="ps-label">{t('crop')}</h3>
          <CropFields o={o} set={set} />
          <button type="button" className="ps-btn" onClick={() => fileRef.current?.click()}>
            <Icon name="upload" size={16} /> {t('replaceImage')}
          </button>
          <input ref={fileRef} type="file" accept="image/png,image/jpeg,image/webp" hidden onChange={(e) => { replaceImage(e.target.files?.[0]); e.target.value = ''; }} />
        </section>
      )}

      <section className="ps-section">
        <h3 className="ps-label">{t('alignToArea')}</h3>
        <div className="ps-row">
          {(
            [
              ['left', 'alignLeft'],
              ['centerH', 'alignCenterH'],
              ['right', 'alignRight'],
              ['top', 'alignTop'],
              ['middle', 'alignMiddle'],
              ['bottom', 'alignBottom'],
            ] as const
          ).map(([w, icon]) => (
            <button key={w} type="button" className="ps-icon-btn" title={t('alignToArea')} onClick={() => align(w)}>
              <Icon name={icon} size={18} />
            </button>
          ))}
        </div>
        {single && (
          <div className="ps-row">
            <button type="button" className="ps-icon-btn" title={t('flipH')} onClick={() => set({ flipX: !o.flipX })}><Icon name="flipH" size={18} /></button>
            <button type="button" className="ps-icon-btn" title={t('flipV')} onClick={() => set({ flipY: !o.flipY })}><Icon name="flipV" size={18} /></button>
            <button type="button" className="ps-icon-btn" title={t('bringForward')} onClick={() => moveSelection(1)}><Icon name="up" size={18} /></button>
            <button type="button" className="ps-icon-btn" title={t('sendBackward')} onClick={() => moveSelection(-1)}><Icon name="down" size={18} /></button>
            {o.type !== 'text' && (
              <button type="button" className="ps-btn ps-btn--sm" onClick={fitToArea}>{t('fitArea')}</button>
            )}
          </div>
        )}
      </section>

      <section className="ps-section">
        <h3 className="ps-label">{t('arrange')}</h3>
        <div className="ps-row">
          {!single && !grouped && (
            <button type="button" className="ps-btn ps-btn--sm" title="Ctrl+G" onClick={group}><Icon name="group" size={16} /> {t('group')}</button>
          )}
          {grouped && (
            <button type="button" className="ps-btn ps-btn--sm" title="Ctrl+Shift+G" onClick={ungroup}><Icon name="ungroup" size={16} /> {t('ungroup')}</button>
          )}
          {selected.length >= 3 && (
            <>
              <button type="button" className="ps-icon-btn" title={t('distributeH')} onClick={() => distribute('x')}><Icon name="distributeH" size={18} /></button>
              <button type="button" className="ps-icon-btn" title={t('distributeV')} onClick={() => distribute('y')}><Icon name="distributeV" size={18} /></button>
            </>
          )}
          {single && (
            <button type="button" className="ps-icon-btn" title={t('copyStyle') + ' (Ctrl+Alt+C)'} onClick={copyStyle}><Icon name="copyStyle" size={18} /></button>
          )}
          {hasStyle && (
            <button type="button" className="ps-icon-btn" title={t('pasteStyle') + ' (Ctrl+Alt+V)'} onClick={pasteStyle}><Icon name="pasteStyle" size={18} /></button>
          )}
        </div>
      </section>

      <section className="ps-section ps-section--actions">
        <button type="button" className="ps-btn" onClick={duplicateSelected}><Icon name="copy" size={16} /> {t('duplicate')}</button>
        <button type="button" className="ps-btn" onClick={() => set({ locked: !o.locked })}><Icon name={o.locked ? 'unlock' : 'lock'} size={16} /> {o.locked ? t('unlock') : t('lock')}</button>
        <button type="button" className="ps-btn ps-btn--danger" onClick={removeSelected} disabled={selected.every((s) => s.locked)}><Icon name="trash" size={16} /> {t('delete')}</button>
      </section>
    </div>
  );
}

function TextProps({ o, set }: { o: TextObject; set: (p: Partial<TextObject>, key?: string) => void }) {
  const bold = o.fontStyle.includes('bold');
  const italic = o.fontStyle.includes('italic');
  const style = (b: boolean, i: boolean): FontStyle => (b && i ? 'italic bold' : b ? 'bold' : i ? 'italic' : 'normal');
  return (
    <section className="ps-section">
      <h3 className="ps-label">{t('text')}</h3>
      <textarea className="ps-input ps-textarea" value={o.text} rows={3} maxLength={2000} aria-label={t('text')} onChange={(e) => set({ text: e.target.value }, 'text')} />
      <label className="ps-field">
        <span className="ps-num__label">{t('font')}</span>
        <select className="ps-input" value={o.fontFamily} onChange={(e) => set({ fontFamily: e.target.value })} style={{ fontFamily: `"${o.fontFamily}"` }}>
          {allFonts().map((f) => (
            <option key={f} value={f} style={{ fontFamily: `"${f}"` }}>{f}</option>
          ))}
        </select>
      </label>
      <div className="ps-row">
        <NumberField label={t('fontSize')} unit="mm" min={1} max={1000} step={0.5} value={o.fontSize} onChange={(v) => set({ fontSize: v }, 'fs')} />
        <button type="button" className={'ps-icon-btn' + (bold ? ' is-active' : '')} aria-pressed={bold} title={t('bold')} onClick={() => set({ fontStyle: style(!bold, italic) })}><Icon name="bold" size={18} /></button>
        <button type="button" className={'ps-icon-btn' + (italic ? ' is-active' : '')} aria-pressed={italic} title={t('italic')} onClick={() => set({ fontStyle: style(bold, !italic) })}><Icon name="italic" size={18} /></button>
      </div>
      <div className="ps-row" role="radiogroup" aria-label={t('alignCenter')}>
        {(['left', 'center', 'right'] as const).map((a) => (
          <button key={a} type="button" role="radio" aria-checked={o.align === a} className={'ps-icon-btn' + (o.align === a ? ' is-active' : '')} title={t(a === 'left' ? 'alignLeft' : a === 'center' ? 'alignCenter' : 'alignRight')} onClick={() => set({ align: a })}>
            <Icon name={a === 'left' ? 'textLeft' : a === 'center' ? 'textCenter' : 'textRight'} size={18} />
          </button>
        ))}
      </div>
      <Slider label={t('letterSpacing')} min={-5} max={30} step={0.1} value={o.letterSpacing} format={(v) => v.toFixed(1) + ' mm'} onChange={(v) => set({ letterSpacing: v }, 'ls')} />
      <Slider label={t('lineHeight')} min={0.6} max={2.5} step={0.05} value={o.lineHeight} format={(v) => v.toFixed(2)} onChange={(v) => set({ lineHeight: v }, 'lh')} />
      <ColorField label={t('color')} value={o.fill} onChange={(v) => set({ fill: v }, 'fill')} />
      <ColorField label={t('stroke')} value={o.stroke} allowNone onChange={(v) => set({ stroke: v, strokeWidth: v && !o.strokeWidth ? 0.6 : o.strokeWidth }, 'stroke')} />
      {o.stroke && <Slider label={t('strokeWidth')} min={0.1} max={10} step={0.1} value={o.strokeWidth} format={(v) => v.toFixed(1) + ' mm'} onChange={(v) => set({ strokeWidth: v }, 'sw')} />}
      <ColorField label={t('gradient')} value={o.gradientTo ?? ''} allowNone onChange={(v) => set({ gradientTo: v }, 'grad')} />
      {o.gradientTo && <Slider label={t('gradientAngle')} min={0} max={360} step={5} value={o.gradientAngle ?? 90} format={(v) => v + '°'} onChange={(v) => set({ gradientAngle: v }, 'ga')} />}

      <h3 className="ps-label">{t('curve')}</h3>
      <div className="ps-row" role="radiogroup" aria-label={t('curve')}>
        {(['none', 'arc', 'circle', 'wave'] as CurveStyle[]).map((c) => (
          <button key={c} type="button" role="radio" aria-checked={(o.curveStyle ?? 'none') === c} className={'ps-chip' + ((o.curveStyle ?? 'none') === c ? ' is-active' : '')} onClick={() => set({ curveStyle: c, curve: c === 'none' ? 0 : o.curve || 50 })}>
            {t(CURVE_LABELS[c])}
          </button>
        ))}
      </div>
      {o.curveStyle && o.curveStyle !== 'none' && o.curveStyle !== 'circle' && (
        <Slider label={t('curveAmount')} min={-100} max={100} step={1} value={o.curve ?? 0} onChange={(v) => set({ curve: v }, 'curve')} />
      )}

      <h3 className="ps-label">{t('effect')}</h3>
      <div className="ps-effects" role="radiogroup" aria-label={t('effect')}>
        {(Object.keys(EFFECT_LABELS) as TextEffect[]).map((e) => (
          <button key={e} type="button" role="radio" aria-checked={(o.effect ?? 'none') === e} className={'ps-effect ps-effect--' + e + ((o.effect ?? 'none') === e ? ' is-active' : '')} onClick={() => set({ effect: e, effectColor: o.effectColor || EFFECT_DEFAULT_COLOR[e], effectSize: o.effectSize ?? EFFECT_DEFAULT_SIZE[e], effectAngle: o.effectAngle ?? 45 })}>
            <span aria-hidden="true">Aa</span>
            <small>{t(EFFECT_LABELS[e])}</small>
          </button>
        ))}
      </div>
      {o.effect && o.effect !== 'none' && (
        <>
          <ColorField label={t('effectColor')} value={o.effectColor || '#000000'} onChange={(v) => set({ effectColor: v }, 'ec')} />
          <Slider label={t('effectSize')} min={0.5} max={o.effect === 'longShadow' ? 30 : 15} step={0.5} value={o.effectSize ?? 2} format={(v) => v.toFixed(1) + ' mm'} onChange={(v) => set({ effectSize: v }, 'es')} />
          {['shadow', 'extrude', 'longShadow'].includes(o.effect) && (
            <Slider label={t('effectAngle')} min={-180} max={180} step={5} value={o.effectAngle ?? 45} format={(v) => v + '°'} onChange={(v) => set({ effectAngle: v }, 'ea')} />
          )}
        </>
      )}
    </section>
  );
}

const CURVE_LABELS: Record<CurveStyle, 'curveNone' | 'curveArc' | 'curveCircle' | 'curveWave'> = { none: 'curveNone', arc: 'curveArc', circle: 'curveCircle', wave: 'curveWave' };
const EFFECT_LABELS: Record<TextEffect, 'effectNone' | 'effectShadow' | 'effectExtrude' | 'effectLongShadow' | 'effectGlow' | 'effectNeon' | 'effectOutline2'> = {
  none: 'effectNone',
  shadow: 'effectShadow',
  extrude: 'effectExtrude',
  longShadow: 'effectLongShadow',
  glow: 'effectGlow',
  neon: 'effectNeon',
  outline2: 'effectOutline2',
};
const EFFECT_DEFAULT_COLOR: Record<TextEffect, string> = { none: '#000000', shadow: '#000000', extrude: '#3b0f9e', longShadow: '#000000', glow: '#ffd400', neon: '#ff2bd6', outline2: '#ffffff' };
const EFFECT_DEFAULT_SIZE: Record<TextEffect, number> = { none: 0, shadow: 2, extrude: 4, longShadow: 15, glow: 3, neon: 3, outline2: 2 };

function ShapeProps({ o, set }: { o: ShapeObject; set: (p: Partial<ShapeObject>, key?: string) => void }) {
  return (
    <section className="ps-section">
      <ColorField label={t('fill')} value={o.fill} allowNone onChange={(v) => set({ fill: v }, 'fill')} />
      <ColorField label={t('stroke')} value={o.stroke} allowNone onChange={(v) => set({ stroke: v, strokeWidth: v && !o.strokeWidth ? 1 : o.strokeWidth }, 'stroke')} />
      {o.stroke && <Slider label={t('strokeWidth')} min={0.1} max={20} step={0.1} value={o.strokeWidth} format={(v) => v.toFixed(1) + ' mm'} onChange={(v) => set({ strokeWidth: v }, 'sw')} />}
      {o.type === 'rect' && <Slider label={t('cornerRadius')} min={0} max={Math.min(o.width, o.height) / 2} step={0.5} value={o.cornerRadius ?? 0} format={(v) => v.toFixed(1) + ' mm'} onChange={(v) => set({ cornerRadius: v }, 'cr')} />}
      {o.type === 'star' && <Slider label={t('points')} min={3} max={20} step={1} value={o.numPoints ?? 5} onChange={(v) => set({ numPoints: v }, 'np')} />}
    </section>
  );
}

/** Lines, arrows and freehand drawings only have a stroke. */
function StrokeProps({ o, set }: { o: ShapeObject | DrawingObject; set: (p: Partial<ShapeObject | DrawingObject>, key?: string) => void }) {
  return (
    <section className="ps-section">
      <ColorField label={t('color')} value={o.stroke} onChange={(v) => set(o.type === 'drawing' ? { stroke: v } : { stroke: v, fill: v }, 'stroke')} />
      <Slider label={t('strokeWidth')} min={0.2} max={20} step={0.1} value={o.strokeWidth} format={(v) => v.toFixed(1) + ' mm'} onChange={(v) => set({ strokeWidth: v }, 'sw')} />
    </section>
  );
}

function EmojiProps({ o, set }: { o: EmojiObject; set: (p: Partial<EmojiObject>, key?: string) => void }) {
  const dpi = emojiDpi(o);
  return (
    <section className="ps-section">
      <h3 className="ps-label">{t('emojiStyle')}</h3>
      <div className="ps-segmented ps-segmented--sm" role="radiogroup">
        {(['3d', 'flat'] as const).map((st) => (
          <button key={st} type="button" role="radio" aria-checked={o.emojiStyle === st} className={o.emojiStyle === st ? 'is-active' : ''} onClick={() => set({ emojiStyle: st })}>
            {t(st === '3d' ? 'emoji3d' : 'emojiFlat')}
          </button>
        ))}
      </div>
      {o.emojiStyle === '3d' ? (
        <p className={'ps-dpi ' + (dpi >= 150 ? 'is-ok' : 'is-low')}>
          <Icon name={dpi >= 150 ? 'check' : 'alert'} size={16} /> {dpi} DPI · {t(dpi >= 150 ? 'dpiOk' : 'emojiUseFlat')}
        </p>
      ) : (
        <p className="ps-dpi is-ok">
          <Icon name="check" size={16} /> {t('emojiVector')}
        </p>
      )}
    </section>
  );
}

function IconProps({ o, set }:{ o: IconObject; set: (p: Partial<IconObject>, key?: string) => void }) {
  return (
    <section className="ps-section">
      <ColorField label={t('color')} value={o.fill} onChange={(v) => set({ fill: v }, 'fill')} />
      <div className="ps-row" role="radiogroup">
        {(['outline', 'filled'] as const).map((st) => (
          <button key={st} type="button" role="radio" aria-checked={o.iconStyle === st} className={'ps-chip' + (o.iconStyle === st ? ' is-active' : '')} onClick={() => set({ iconStyle: st })}>
            {t(st === 'outline' ? 'iconOutline' : 'iconFilled')}
          </button>
        ))}
      </div>
      {o.iconStyle === 'outline' && <Slider label={t('strokeWidth')} min={0.5} max={4} step={0.25} value={o.strokeWidth} onChange={(v) => set({ strokeWidth: v }, 'sw')} />}
    </section>
  );
}

function QrProps({ o, set }: { o: QrObject; set: (p: Partial<QrObject>, key?: string) => void }) {
  return (
    <section className="ps-section">
      <label className="ps-field">
        <span className="ps-num__label">{t('qrContent')}</span>
        <input className="ps-input" value={o.data} maxLength={500} onChange={(e) => e.target.value.trim() && set({ data: e.target.value }, 'qr')} />
      </label>
      <ColorField label={t('color')} value={o.fill} onChange={(v) => set({ fill: v }, 'fill')} />
      <ColorField label={t('qrBackground')} value={o.background} allowNone onChange={(v) => set({ background: v }, 'bg')} />
      <p className="ps-hint">{t('qrHint')}</p>
    </section>
  );
}

const FILTERS: ImageFilter[] = ['none', 'grayscale', 'sepia', 'invert', 'duotone'];
const MASKS: ImageMask[] = ['none', 'circle', 'rounded', 'heart', 'star', 'hexagon', 'arch'];

function ImageFx({ o, set }: { o: ImageObject; set: (p: Partial<ImageObject>, key?: string) => void }) {
  const filter = o.filter ?? 'none';
  const mask = o.mask ?? 'none';
  return (
    <section className="ps-section">
      <h3 className="ps-label">{t('imgFilter')}</h3>
      <div className="ps-row" role="radiogroup">
        {FILTERS.map((f) => (
          <button key={f} type="button" role="radio" aria-checked={filter === f} className={'ps-chip' + (filter === f ? ' is-active' : '')} onClick={() => set({ filter: f, filterColor1: o.filterColor1 || '#1e0a50', filterColor2: o.filterColor2 || '#ffc83c' })}>
            {t(('filter_' + f) as StringKey)}
          </button>
        ))}
      </div>
      {filter === 'duotone' && (
        <>
          <ColorField label={t('duotoneDark')} value={o.filterColor1 || '#1e0a50'} onChange={(v) => set({ filterColor1: v }, 'd1')} />
          <ColorField label={t('duotoneLight')} value={o.filterColor2 || '#ffc83c'} onChange={(v) => set({ filterColor2: v }, 'd2')} />
        </>
      )}
      <Slider label={t('brightness')} min={-100} max={100} step={1} value={o.brightness ?? 0} onChange={(v) => set({ brightness: v }, 'br')} />
      <Slider label={t('contrast')} min={-100} max={100} step={1} value={o.contrast ?? 0} onChange={(v) => set({ contrast: v }, 'ct')} />
      <h3 className="ps-label">{t('imgMask')}</h3>
      <div className="ps-row" role="radiogroup">
        {MASKS.map((m) => (
          <button key={m} type="button" role="radio" aria-checked={mask === m} className={'ps-chip' + (mask === m ? ' is-active' : '')} onClick={() => set({ mask: m })}>
            {t(('mask_' + m) as StringKey)}
          </button>
        ))}
      </div>
    </section>
  );
}

function CropFields({ o, set }: { o: ImageObject; set: (p: Partial<ImageObject>, key?: string) => void }) {
  const c = o.crop ?? { x: 0, y: 0, width: 1, height: 1 };
  const right = 1 - c.x - c.width;
  const bottom = 1 - c.y - c.height;
  // Cropping keeps the printed scale of the image: the box shrinks with the crop.
  function update(next: { left: number; top: number; right: number; bottom: number }) {
    if (next.left + next.right > 0.95 || next.top + next.bottom > 0.95) return;
    const width = 1 - next.left - next.right;
    const height = 1 - next.top - next.bottom;
    const fullW = o.width / c.width;
    const fullH = o.height / c.height;
    const crop = width === 1 && height === 1 ? null : { x: next.left, y: next.top, width, height };
    set({ crop, width: fullW * width, height: fullH * height }, 'crop');
  }
  const pct = (v: number) => Math.round(v * 100) + '%';
  return (
    <div className="ps-crop">
      <Slider label={t('cropLeft')} min={0} max={0.9} step={0.01} value={c.x} format={pct} onChange={(v) => update({ left: v, top: c.y, right, bottom })} />
      <Slider label={t('cropRight')} min={0} max={0.9} step={0.01} value={right} format={pct} onChange={(v) => update({ left: c.x, top: c.y, right: v, bottom })} />
      <Slider label={t('cropTop')} min={0} max={0.9} step={0.01} value={c.y} format={pct} onChange={(v) => update({ left: c.x, top: v, right, bottom })} />
      <Slider label={t('cropBottom')} min={0} max={0.9} step={0.01} value={bottom} format={pct} onChange={(v) => update({ left: c.x, top: c.y, right, bottom: v })} />
    </div>
  );
}
