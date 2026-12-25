import { useEffect, useMemo, useState } from 'react';
import { activeZoneConfig, useStudio } from '../store';
import type { IconObject, QrObject } from '../types';
import { uid } from '../geometry';
import { iconPath, loadIcons } from '../render/library';
import { t } from '../i18n';

type IndexRow = [name: string, category: string, tags: string[], outline: 0 | 1, filled: 0 | 1];
let indexPromise: Promise<IndexRow[]> | null = null;
const loadIndex = () => (indexPromise ??= import('../generated/icons-index.json').then((m) => (m.default ?? m) as unknown as IndexRow[]));

const PAGE = 96;

function centred(width: number, height: number) {
  const zone = activeZoneConfig(useStudio.getState())!;
  return { x: zone.width_mm / 2, y: zone.height_mm / 2, width, height, rotation: 0, opacity: 1, visible: true, locked: false, flipX: false, flipY: false, name: '' };
}

/** 5,000+ vector icons (Tabler, MIT): searchable by name, tag and category, outline or filled. */
export function IconLibrary() {
  const [index, setIndex] = useState<IndexRow[] | null>(null);
  const [ready, setReady] = useState(false);
  const [query, setQuery] = useState('');
  const [category, setCategory] = useState('');
  const [style, setStyle] = useState<'outline' | 'filled'>('outline');
  const [limit, setLimit] = useState(PAGE);
  const addObject = useStudio((s) => s.addObject);

  useEffect(() => {
    let alive = true;
    Promise.all([loadIndex(), loadIcons()]).then(([i]) => {
      if (!alive) return;
      setIndex(i);
      setReady(true);
    });
    return () => {
      alive = false;
    };
  }, []);

  const categories = useMemo(() => [...new Set((index ?? []).map((r) => r[1]).filter(Boolean))].sort(), [index]);
  const results = useMemo(() => {
    if (!index) return [];
    const q = query.trim().toLowerCase();
    return index.filter((r) => (style === 'filled' ? r[4] : r[3]) && (!category || r[1] === category) && (!q || r[0].includes(q) || r[2].some((tag) => tag.toLowerCase().includes(q))));
  }, [index, query, category, style]);

  useEffect(() => setLimit(PAGE), [query, category, style]);

  function add(name: string) {
    const zone = activeZoneConfig(useStudio.getState());
    if (!zone) return;
    const size = Math.round(Math.min(zone.width_mm, zone.height_mm) * 0.35);
    const icon: IconObject = { id: uid(), type: 'icon', icon: name, iconStyle: style, fill: '#111111', strokeWidth: 2, ...centred(size, size) };
    addObject(icon);
  }

  if (!ready || !index) return <div className="ps-skeleton" style={{ height: 240, borderRadius: 10 }} />;

  return (
    <div className="ps-icons">
      <input className="ps-input" type="search" placeholder={t('iconSearch', index.length)} value={query} onChange={(e) => setQuery(e.target.value)} aria-label={t('iconSearch', index.length)} />
      <div className="ps-row">
        <select className="ps-input ps-icons__cat" value={category} onChange={(e) => setCategory(e.target.value)} aria-label={t('iconCategory')}>
          <option value="">{t('iconAllCategories')}</option>
          {categories.map((c) => (
            <option key={c} value={c}>{c}</option>
          ))}
        </select>
        <div className="ps-segmented ps-segmented--sm" role="radiogroup">
          <button type="button" role="radio" aria-checked={style === 'outline'} className={style === 'outline' ? 'is-active' : ''} onClick={() => setStyle('outline')}>{t('iconOutline')}</button>
          <button type="button" role="radio" aria-checked={style === 'filled'} className={style === 'filled' ? 'is-active' : ''} onClick={() => setStyle('filled')}>{t('iconFilled')}</button>
        </div>
      </div>
      <p className="ps-hint">{t('iconCount', results.length)}</p>
      <div className="ps-icon-grid">
        {results.slice(0, limit).map(([name]) => {
          const d = iconPath(style, name);
          return (
            <button key={name} type="button" className="ps-icon-tile" title={name} onClick={() => add(name)}>
              <svg viewBox="0 0 24 24" aria-hidden="true" fill={style === 'filled' ? 'currentColor' : 'none'} stroke={style === 'filled' ? 'none' : 'currentColor'} strokeWidth={2} strokeLinecap="round" strokeLinejoin="round">
                {d && <path d={d} />}
              </svg>
            </button>
          );
        })}
      </div>
      {results.length > limit && (
        <button type="button" className="ps-btn" onClick={() => setLimit((l) => l + PAGE * 2)}>{t('showMore')}</button>
      )}
      <p className="ps-hint ps-hint--tiny">Tabler Icons — MIT</p>
    </div>
  );
}

export function QrPanel() {
  const [data, setData] = useState('https://');
  const addObject = useStudio((s) => s.addObject);
  function add() {
    const zone = activeZoneConfig(useStudio.getState());
    if (!zone || data.trim().length < 1) return;
    const size = Math.round(Math.min(zone.width_mm, zone.height_mm) * 0.3);
    const qr: QrObject = { id: uid(), type: 'qr', data: data.trim().slice(0, 500), fill: '#000000', background: '#ffffff', ...centred(size, size) };
    addObject(qr);
  }
  return (
    <div className="ps-qr">
      <label className="ps-field">
        <span className="ps-label">{t('qrContent')}</span>
        <input className="ps-input" value={data} maxLength={500} onChange={(e) => setData(e.target.value)} />
      </label>
      <button type="button" className="ps-btn ps-btn--primary" onClick={add}>{t('qrAdd')}</button>
      <p className="ps-hint">{t('qrHint')}</p>
    </div>
  );
}
