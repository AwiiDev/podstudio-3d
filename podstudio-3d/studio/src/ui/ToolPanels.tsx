import { useEffect, useRef, useState } from 'react';
import { activeObjects, activeZoneConfig, colorKey, useStudio } from '../store';
import type { Api } from '../api';
import type { DesignObject, ShapeObject, TextObject } from '../types';
import { uid } from '../geometry';
import { measureTextWidth } from '../render/nodes';
import { allFonts } from '../fonts';
import { placeImage, useUpload } from '../hooks/useUpload';
import { formatPrice } from '../format';
import { t } from '../i18n';
import { Icon } from './Icon';
import { IconLibrary, QrPanel } from './IconLibrary';
import { PriceBreakdown, TechniquePicker } from './TechniquePicker';
import { EmojiPanel } from './EmojiPanel';
import { PhraseGallery, TextStyleGallery } from './TextStyleGallery';
import { emojiAvailable } from '../render/emoji';

function newText(preset: 'heading' | 'subheading' | 'body', fontFamily = 'Inter'): TextObject | null {
  const zone = activeZoneConfig(useStudio.getState());
  if (!zone) return null;
  const size = { heading: zone.width_mm / 6, subheading: zone.width_mm / 10, body: zone.width_mm / 16 }[preset];
  const o: TextObject = {
    id: uid(),
    type: 'text',
    name: '',
    x: zone.width_mm / 2,
    y: zone.height_mm / 2,
    width: 10,
    height: 10,
    rotation: 0,
    opacity: 1,
    visible: true,
    locked: false,
    flipX: false,
    flipY: false,
    text: preset === 'body' ? t('defaultBody') : t('defaultHeading'),
    fontFamily,
    fontSize: Math.round(size * 10) / 10,
    fontStyle: preset === 'heading' ? 'bold' : 'normal',
    align: 'center',
    letterSpacing: 0,
    lineHeight: 1.15,
    fill: '#111111',
    stroke: '',
    strokeWidth: 0,
  };
  o.width = Math.min(zone.width_mm * 0.95, measureTextWidth(o));
  return o;
}

type StyleKey = 'styleRetro3d' | 'styleNeon' | 'styleArch' | 'styleBadge' | 'styleWave' | 'styleGradient' | 'styleLongShadow' | 'styleSticker';

/** Ready-made text styles: one click gives a finished look, every property stays editable. */
const TEXT_STYLES: { key: StyleKey; text: string; props: Partial<TextObject>; css: React.CSSProperties }[] = [
  { key: 'styleRetro3d', text: 'RETRO', props: { fontFamily: 'Bebas Neue', fontStyle: 'normal', fill: '#ffcc00', stroke: '#1a1033', strokeWidth: 0.8, effect: 'extrude', effectColor: '#e0247d', effectSize: 4, effectAngle: 45 }, css: { fontFamily: '"Bebas Neue"', color: '#ffcc00', textShadow: '1px 1px #e0247d, 2px 2px #e0247d, 3px 3px #e0247d' } },
  { key: 'styleNeon', text: 'Neon', props: { fontFamily: 'Pacifico', fill: '#fff5fd', effect: 'neon', effectColor: '#ff2bd6', effectSize: 3 }, css: { fontFamily: '"Pacifico"', color: '#fff', textShadow: '0 0 6px #ff2bd6, 0 0 12px #ff2bd6' } },
  { key: 'styleArch', text: 'ARCH TEXT', props: { fontFamily: 'Oswald', fontStyle: 'bold', fill: '#111111', curveStyle: 'arc', curve: 45 }, css: { fontFamily: '"Oswald"', fontWeight: 700 } },
  { key: 'styleBadge', text: '★ YOUR BRAND ★ SINCE 2026 ', props: { fontFamily: 'Oswald', fontStyle: 'bold', fill: '#5e17eb', curveStyle: 'circle', curve: 100, letterSpacing: 1 }, css: { fontFamily: '"Oswald"', fontWeight: 700, color: '#8b5cf6' } },
  { key: 'styleWave', text: 'Good vibes', props: { fontFamily: 'Lobster', fill: '#ff6a00', curveStyle: 'wave', curve: 40 }, css: { fontFamily: '"Lobster"', color: '#ff6a00' } },
  { key: 'styleGradient', text: 'GRADIENT', props: { fontFamily: 'Inter', fontStyle: 'bold', fill: '#5e17eb', gradientTo: '#ff2b8a', gradientAngle: 0 }, css: { fontFamily: '"Inter"', fontWeight: 800, background: 'linear-gradient(90deg,#8b5cf6,#ff2b8a)', WebkitBackgroundClip: 'text', color: 'transparent' } },
  { key: 'styleLongShadow', text: 'BOLD', props: { fontFamily: 'Bebas Neue', fill: '#ffffff', effect: 'longShadow', effectColor: '#000000', effectSize: 18, effectAngle: 45 }, css: { fontFamily: '"Bebas Neue"', color: '#fff', textShadow: '2px 2px #0006, 4px 4px #0004, 6px 6px #0003' } },
  { key: 'styleSticker', text: 'Sticker', props: { fontFamily: 'Permanent Marker', fill: '#111111', effect: 'outline2', effectColor: '#ffffff', effectSize: 2.5 }, css: { fontFamily: '"Permanent Marker"', color: '#111', WebkitTextStroke: '0' } },
];

export function TextPanel() {
  const addObject = useStudio((s) => s.addObject);
  const add = (preset: 'heading' | 'subheading' | 'body', font?: string) => {
    const o = newText(preset, font);
    if (o) addObject(o);
  };
  const addStyled = (style: (typeof TEXT_STYLES)[number]) => {
    const o = newText('heading', style.props.fontFamily);
    if (!o) return;
    const styled = { ...o, ...style.props, text: style.text } as TextObject;
    styled.width = Math.min(o.width * 3, measureTextWidth(styled));
    addObject(styled);
  };
  const [tab, setTab] = useState<'add' | 'styles' | 'phrases'>('add');
  const tabs = (
    <div className="ps-tabs" role="tablist">
      {(['add', 'styles', 'phrases'] as const).map((k) => (
        <button key={k} type="button" role="tab" aria-selected={tab === k} className={'ps-tab' + (tab === k ? ' is-active' : '')} onClick={() => setTab(k)}>
          {t(k === 'add' ? 'tabAddText' : k === 'styles' ? 'tabTextStyles' : 'tabPhrases')}
        </button>
      ))}
    </div>
  );
  if (tab !== 'add') {
    const make = () => newText('heading');
    return (
      <div className="ps-panel-body">
        {tabs}
        {tab === 'styles' ? <TextStyleGallery newText={make} /> : <PhraseGallery newText={make} />}
      </div>
    );
  }
  return (
    <div className="ps-panel-body">
      {tabs}
      <button type="button" className="ps-preset ps-preset--h1" onClick={() => add('heading')}>{t('addHeading')}</button>
      <button type="button" className="ps-preset ps-preset--h2" onClick={() => add('subheading')}>{t('addSubheading')}</button>
      <button type="button" className="ps-preset ps-preset--body" onClick={() => add('body')}>{t('addBody')}</button>
      <h3 className="ps-label">{t('textStyles')}</h3>
      <div className="ps-style-grid">
        {TEXT_STYLES.map((st) => (
          <button key={st.key} type="button" className="ps-style-tile" onClick={() => addStyled(st)} title={t(st.key)}>
            <span style={st.css}>{st.key === 'styleBadge' ? '◎' : st.text.split(' ')[0]}</span>
            <small>{t(st.key)}</small>
          </button>
        ))}
      </div>
      <h3 className="ps-label">{t('fonts')}</h3>
      <div className="ps-font-grid">
        {allFonts().map((f) => (
          <button key={f} type="button" className="ps-font-tile" style={{ fontFamily: `"${f}", sans-serif` }} onClick={() => add('subheading', f)}>
            {f}
          </button>
        ))}
      </div>
    </div>
  );
}

export function ImagesPanel({ api, onError }: { api: Api; onError: (m: string) => void }) {
  const inputRef = useRef<HTMLInputElement>(null);
  const [over, setOver] = useState(false);
  const { upload, busy } = useUpload(api, onError);
  const uploads = useStudio((s) => s.uploads);
  const assets = useStudio((s) => s.assets);
  const maxMb = useStudio((s) => s.boot.settings.maxUploadMb);

  async function handle(files: FileList | null) {
    const file = files?.[0];
    if (!file) return;
    const asset = await upload(file);
    if (asset) placeImage(asset);
  }

  return (
    <div className="ps-panel-body">
      <div
        className={'ps-dropzone' + (over ? ' is-over' : '')}
        onDragOver={(e) => {
          e.preventDefault();
          setOver(true);
        }}
        onDragLeave={() => setOver(false)}
        onDrop={(e) => {
          e.preventDefault();
          setOver(false);
          handle(e.dataTransfer.files);
        }}
      >
        <Icon name="upload" size={28} />
        <button type="button" className="ps-btn ps-btn--primary" onClick={() => inputRef.current?.click()} disabled={busy}>
          {busy ? t('uploading') : t('uploadImage')}
        </button>
        <p className="ps-hint">{t('uploadHint', maxMb)}</p>
        <input
          ref={inputRef}
          type="file"
          accept="image/png,image/jpeg,image/webp"
          hidden
          onChange={(e) => {
            handle(e.target.files);
            e.target.value = '';
          }}
        />
      </div>
      {uploads.length > 0 && (
        <>
          <h3 className="ps-label">{t('yourUploads')}</h3>
          <div className="ps-thumbs">
            {uploads.map((id) =>
              assets[id] ? (
                <button key={id} type="button" className="ps-thumb" onClick={() => placeImage(assets[id])}>
                  <img src={assets[id].url} alt="" loading="lazy" />
                </button>
              ) : null,
            )}
          </div>
        </>
      )}
    </div>
  );
}

const stroke = (w: number) => Math.max(0.8, Math.round(w * 0.02 * 10) / 10);
const SHAPES: { key: string; label: () => string; make: (w: number) => Partial<ShapeObject> }[] = [
  { key: 'rect', label: () => t('shapeRect'), make: (w) => ({ type: 'rect', width: w, height: w * 0.7, cornerRadius: 0 }) },
  { key: 'rounded', label: () => t('shapeRounded'), make: (w) => ({ type: 'rect', width: w, height: w * 0.7, cornerRadius: w * 0.12 }) },
  { key: 'ellipse', label: () => t('shapeEllipse'), make: (w) => ({ type: 'ellipse', width: w, height: w }) },
  { key: 'triangle', label: () => t('shapeTriangle'), make: (w) => ({ type: 'triangle', width: w, height: w * 0.87 }) },
  { key: 'star', label: () => t('shapeStar'), make: (w) => ({ type: 'star', width: w, height: w, numPoints: 5, innerRatio: 0.45 }) },
  // Stroke and arrow head scale with the print area so they read the same on a pocket logo and an all-over print.
  { key: 'line', label: () => t('shapeLine'), make: (w) => ({ type: 'line', width: w, height: stroke(w) * 2, fill: '#111111', stroke: '#111111', strokeWidth: stroke(w) }) },
  { key: 'arrow', label: () => t('shapeArrow'), make: (w) => ({ type: 'arrow', width: w, height: stroke(w) * 5, fill: '#111111', stroke: '#111111', strokeWidth: stroke(w) }) },
];

/** Elements: geometric shapes, the icon library and QR codes. */
export function ShapesPanel() {
  const [tab, setTab] = useState<'shapes' | 'icons' | 'emoji' | 'draw' | 'qr'>(emojiAvailable() ? 'emoji' : 'icons');
  const setTool = useStudio((s) => s.setTool);
  // Leaving the drawing tab puts the pointer back in selection mode.
  useEffect(() => () => setTool('select'), [setTool]);
  return (
    <div className="ps-panel-body">
      <div className="ps-tabs" role="tablist">
        {(emojiAvailable() ? (['emoji', 'icons', 'shapes', 'draw', 'qr'] as const) : (['icons', 'shapes', 'draw', 'qr'] as const)).map((k) => (
          <button
            key={k}
            type="button"
            role="tab"
            aria-selected={tab === k}
            className={'ps-tab' + (tab === k ? ' is-active' : '')}
            onClick={() => {
              setTab(k);
              setTool(k === 'draw' ? 'draw' : 'select');
            }}
          >
            {t(k === 'emoji' ? 'tabEmoji' : k === 'icons' ? 'tabIcons' : k === 'shapes' ? 'toolShapes' : k === 'draw' ? 'tabDraw' : 'tabQr')}
          </button>
        ))}
      </div>
      {tab === 'emoji' && <EmojiPanel />}
      {tab === 'icons' && <IconLibrary />}
      {tab === 'shapes' && <BasicShapes />}
      {tab === 'draw' && <DrawPanel />}
      {tab === 'qr' && <QrPanel />}
    </div>
  );
}

function DrawPanel() {
  const color = useStudio((s) => s.drawColor);
  const width = useStudio((s) => s.drawWidth);
  const setDrawStyle = useStudio((s) => s.setDrawStyle);
  const PENS = [0.8, 2, 4, 8];
  const COLORS = ['#111111', '#ffffff', '#5e17eb', '#ff2b8a', '#ff7a00', '#ffcc00', '#06d6a0', '#118ab2'];
  return (
    <div className="ps-draw">
      <p className="ps-hint">{t('drawHint')}</p>
      <div className="ps-row">
        {PENS.map((p) => (
          <button key={p} type="button" className={'ps-pen' + (width === p ? ' is-active' : '')} onClick={() => setDrawStyle(color, p)} title={p + ' mm'} aria-pressed={width === p}>
            <span style={{ width: 4 + p * 2, height: 4 + p * 2, background: color }} />
          </button>
        ))}
      </div>
      <div className="ps-row">
        {COLORS.map((c) => (
          <button key={c} type="button" className={'ps-swatch-btn' + (color === c ? ' is-active' : '')} style={{ background: c }} onClick={() => setDrawStyle(c, width)} aria-label={c} />
        ))}
        <input type="color" value={color} onChange={(e) => setDrawStyle(e.target.value, width)} aria-label={t('color')} />
      </div>
    </div>
  );
}

function BasicShapes() {
  const addObject = useStudio((s) => s.addObject);
  function add(make: (w: number) => Partial<ShapeObject>) {
    const zone = activeZoneConfig(useStudio.getState());
    if (!zone) return;
    const w = Math.round(Math.min(zone.width_mm, zone.height_mm) * 0.4);
    addObject({
      id: uid(),
      name: '',
      x: zone.width_mm / 2,
      y: zone.height_mm / 2,
      rotation: 0,
      opacity: 1,
      visible: true,
      locked: false,
      flipX: false,
      flipY: false,
      fill: '#5e17eb',
      stroke: '',
      strokeWidth: 0,
      ...make(w),
    } as ShapeObject);
  }
  return (
    <div className="ps-shape-grid">
      {SHAPES.map((sh) => (
        <button key={sh.key} type="button" className="ps-shape-tile" onClick={() => add(sh.make)}>
          <svg viewBox="0 0 40 40" aria-hidden="true">
            {sh.key === 'rect' && <rect x="5" y="9" width="30" height="22" />}
            {sh.key === 'rounded' && <rect x="5" y="9" width="30" height="22" rx="6" />}
            {sh.key === 'ellipse' && <circle cx="20" cy="20" r="14" />}
            {sh.key === 'triangle' && <polygon points="20,6 35,33 5,33" />}
            {sh.key === 'star' && <polygon points="20,5 24,15 35,16 26.5,23 29,34 20,28 11,34 13.5,23 5,16 16,15" />}
            {sh.key === 'line' && <line x1="5" y1="20" x2="35" y2="20" stroke="currentColor" strokeWidth="3" strokeLinecap="round" />}
            {sh.key === 'arrow' && <path d="M5 20h24M22 12l9 8-9 8" fill="none" stroke="currentColor" strokeWidth="3" strokeLinecap="round" strokeLinejoin="round" />}
          </svg>
          <span>{sh.label()}</span>
        </button>
      ))}
    </div>
  );
}

function objectLabel(o: DesignObject): string {
  if (o.name) return o.name;
  if (o.type === 'text') return o.text.split('\n')[0].slice(0, 28) || t('text');
  if (o.type === 'image') return t('toolImages');
  if (o.type === 'icon') return o.icon;
  if (o.type === 'qr') return 'QR · ' + o.data.slice(0, 20);
  if (o.type === 'drawing') return t('drawing');
  if (o.type === 'emoji') return o.emoji.replace(/-/g, ' ');
  const shapeNames = { rect: 'shapeRect', ellipse: 'shapeEllipse', triangle: 'shapeTriangle', star: 'shapeStar', line: 'shapeLine', arrow: 'shapeArrow' } as const;
  return t(shapeNames[o.type]);
}

export function LayersPanel() {
  const objects = useStudio(activeObjects);
  const selection = useStudio((s) => s.selection);
  const select = useStudio((s) => s.select);
  const updateObject = useStudio((s) => s.updateObject);
  const reorder = useStudio((s) => s.reorder);
  const [dragId, setDragId] = useState<string | null>(null);
  const [renaming, setRenaming] = useState<string | null>(null);

  // Top of the list = front-most object.
  const list = [...objects].reverse();
  if (!list.length) return <p className="ps-panel-body ps-hint">{t('layersEmpty')}</p>;

  return (
    <ul className="ps-panel-body ps-layers" role="listbox" aria-label={t('toolLayers')}>
      {list.map((o, i) => (
        <li
          key={o.id}
          role="option"
          aria-selected={selection.includes(o.id)}
          className={'ps-layer' + (selection.includes(o.id) ? ' is-selected' : '') + (dragId === o.id ? ' is-dragging' : '')}
          draggable={renaming !== o.id}
          onDragStart={() => setDragId(o.id)}
          onDragEnd={() => setDragId(null)}
          onDragOver={(e) => e.preventDefault()}
          onDrop={(e) => {
            e.preventDefault();
            if (dragId && dragId !== o.id) reorder(dragId, objects.length - 1 - i);
            setDragId(null);
          }}
          onClick={(e) => select(e.shiftKey ? [...new Set([...selection, o.id])] : [o.id])}
        >
          <span className="ps-layer__grip" aria-hidden="true"><Icon name="drag" size={16} /></span>
          <span className={'ps-layer__type ps-layer__type--' + o.type} aria-hidden="true">
            <Icon name={o.type === 'text' ? 'text' : o.type === 'image' ? 'image' : 'shapes'} size={16} />
          </span>
          {renaming === o.id ? (
            <input
              className="ps-input ps-layer__name"
              defaultValue={o.name}
              aria-label={t('layerName')}
              autoFocus
              maxLength={100}
              onClick={(e) => e.stopPropagation()}
              onKeyDown={(e) => {
                e.stopPropagation();
                if (e.key === 'Enter') (e.target as HTMLInputElement).blur();
                if (e.key === 'Escape') setRenaming(null);
              }}
              onBlur={(e) => {
                updateObject(o.id, { name: e.target.value.trim() });
                setRenaming(null);
              }}
            />
          ) : (
            <span className="ps-layer__name" onDoubleClick={() => setRenaming(o.id)} title={t('rename')}>
              {objectLabel(o)}
            </span>
          )}
          <button type="button" className="ps-icon-btn ps-icon-btn--sm" title={o.visible ? t('hide') : t('show')} onClick={(e) => { e.stopPropagation(); updateObject(o.id, { visible: !o.visible }); }}>
            <Icon name={o.visible ? 'eye' : 'eyeOff'} size={16} />
          </button>
          <button type="button" className="ps-icon-btn ps-icon-btn--sm" title={o.locked ? t('unlock') : t('lock')} onClick={(e) => { e.stopPropagation(); updateObject(o.id, { locked: !o.locked }); }}>
            <Icon name={o.locked ? 'lock' : 'unlock'} size={16} />
          </button>
        </li>
      ))}
    </ul>
  );
}

export function ProductPanel() {
  const boot = useStudio((s) => s.boot);
  const attributes = useStudio((s) => s.attributes);
  const setVariation = useStudio((s) => s.setVariation);
  const quantity = useStudio((s) => s.quantity);
  const setQuantity = useStudio((s) => s.setQuantity);
  const { product, config } = boot;

  function choose(key: string, value: string) {
    const next = { ...attributes, [key]: value };
    const match = product.variations.find((v) =>
      Object.entries(v.attributes).every(([k, val]) => val === '' || next[k] === val),
    );
    setVariation(match ? match.id : 0, next);
  }

  return (
    <div className="ps-panel-body">
      <TechniquePicker />
      {product.attributes.map((attr) => (
        <div key={attr.key} className="ps-field">
          <span className="ps-label">{attr.label}</span>
          <div className="ps-options" role="radiogroup" aria-label={attr.label}>
            {attr.options.map((opt) => {
              const swatch = attr.key === config.colorAttribute ? config.colors[colorKey(opt.value)] : undefined;
              const active = attributes[attr.key] === opt.value;
              return (
                <button
                  key={opt.value}
                  type="button"
                  role="radio"
                  aria-checked={active}
                  className={'ps-option' + (active ? ' is-active' : '') + (swatch ? ' ps-option--swatch' : '')}
                  onClick={() => choose(attr.key, opt.value)}
                  title={opt.label}
                >
                  {swatch ? <span className="ps-swatch" style={{ background: swatch }} /> : null}
                  <span>{opt.label}</span>
                </button>
              );
            })}
          </div>
        </div>
      ))}
      <label className="ps-field">
        <span className="ps-label">{t('quantity')}</span>
        <input className="ps-input" type="number" min={1} max={999} value={quantity} onChange={(e) => setQuantity(Number(e.target.value))} />
      </label>
      {config.techniques?.length ? (
        <PriceBreakdown />
      ) : (
        <div className="ps-fees">
          {config.zones.map((z) => (
            <div key={z.id} className="ps-fee-row">
              <span>{z.name}</span>
              <span>{z.fee > 0 ? '+' + formatPrice(z.fee, boot.currency) : '—'}</span>
            </div>
          ))}
        </div>
      )}
      <p className="ps-hint">{t('colorNote')}</p>
    </div>
  );
}
