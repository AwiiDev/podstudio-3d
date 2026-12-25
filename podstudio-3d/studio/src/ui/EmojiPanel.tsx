import { useEffect, useMemo, useState } from 'react';
import { activeZoneConfig, useStudio } from '../store';
import { uid } from '../geometry';
import { t, type StringKey } from '../i18n';
import { emoji3dUrl, emojiAvailable, flatCategory, flatDataUrl, loadEmojiImage, loadEmojiManifest, type EmojiManifest, type EmojiStyle } from '../render/emoji';
import type { EmojiObject } from '../types';

const PAGE = 160;
const CATEGORY_KEYS: Record<string, StringKey> = {
  'Smileys & Emotion': 'emojiSmileys',
  'People & Body': 'emojiPeople',
  'Animals & Nature': 'emojiAnimals',
  'Food & Drink': 'emojiFood',
  'Travel & Places': 'emojiTravel',
  Activities: 'emojiActivities',
  Objects: 'emojiObjects',
  Symbols: 'emojiSymbols',
  Flags: 'emojiFlags',
};
const ORDER = Object.keys(CATEGORY_KEYS);

/** Fluent Emoji library: 3D pictures or flat vector drawings, by category or by name. */
export function EmojiPanel() {
  const addObject = useStudio((s) => s.addObject);
  const [manifest, setManifest] = useState<EmojiManifest | null>(null);
  const [failed, setFailed] = useState(false);
  const [style, setStyle] = useState<EmojiStyle>('3d');
  const [category, setCategory] = useState(-1);
  const [query, setQuery] = useState('');
  const [limit, setLimit] = useState(PAGE);
  const [bodies, setBodies] = useState<Record<number, Record<string, string>>>({});

  useEffect(() => {
    if (emojiAvailable()) loadEmojiManifest().then(setManifest, () => setFailed(true));
  }, []);

  const categories = useMemo(() => (manifest ? manifest.categories.map((name, i) => ({ name, i })).sort((a, b) => ORDER.indexOf(a.name) - ORDER.indexOf(b.name)) : []), [manifest]);
  const first = categories[0]?.i ?? 0;
  const current = category < 0 ? first : category;

  const list = useMemo(() => {
    if (!manifest) return [];
    const q = query.trim().toLowerCase().replace(/\s+/g, '-');
    return manifest.emojis.filter((e) => (q ? e[0].includes(q) : e[1] === current) && (style === 'flat' || e[2]));
  }, [manifest, query, current, style]);

  // Flat drawings come per category: load the ones the visible emojis need.
  useEffect(() => {
    if (style !== 'flat') return;
    const needed = [...new Set(list.slice(0, limit).map((e) => e[1]))].filter((i) => !bodies[i]);
    needed.forEach((i) => flatCategory(i).then((b) => setBodies((prev) => ({ ...prev, [i]: b }))));
  }, [style, list, limit, bodies]);

  if (!emojiAvailable() || failed) return <p className="ps-hint">{t('emojiMissing')}</p>;
  if (!manifest) return <div className="ps-skeleton ps-emoji__loading" />;

  function add(name: string) {
    const zone = activeZoneConfig(useStudio.getState());
    if (!zone) return;
    const size = Math.round(Math.min(zone.width_mm, zone.height_mm) * 0.3);
    // Start loading now so the editor can draw it straight away.
    loadEmojiImage(name, style);
    const o: EmojiObject = {
      id: uid(),
      name: '',
      type: 'emoji',
      emoji: name,
      emojiStyle: style,
      x: zone.width_mm / 2,
      y: zone.height_mm / 2,
      width: size,
      height: size,
      rotation: 0,
      opacity: 1,
      visible: true,
      locked: false,
      flipX: false,
      flipY: false,
    };
    addObject(o);
  }

  return (
    <div className="ps-emoji">
      <div className="ps-segmented ps-segmented--sm" role="radiogroup" aria-label={t('emojiStyle')}>
        {(['3d', 'flat'] as const).map((s) => (
          <button key={s} type="button" role="radio" aria-checked={style === s} className={style === s ? 'is-active' : ''} onClick={() => setStyle(s)}>
            {t(s === '3d' ? 'emoji3d' : 'emojiFlat')}
          </button>
        ))}
      </div>
      <input
        className="ps-input"
        type="search"
        value={query}
        placeholder={t('emojiSearch', manifest.emojis.length)}
        aria-label={t('emojiSearch', manifest.emojis.length)}
        onChange={(e) => {
          setQuery(e.target.value);
          setLimit(PAGE);
        }}
      />
      {!query && (
        <div className="ps-row ps-row--scroll" role="tablist">
          {categories.map((c) => (
            <button
              key={c.i}
              type="button"
              role="tab"
              aria-selected={current === c.i}
              className={'ps-chip' + (current === c.i ? ' is-active' : '')}
              onClick={() => {
                setCategory(c.i);
                setLimit(PAGE);
              }}
            >
              {CATEGORY_KEYS[c.name] ? t(CATEGORY_KEYS[c.name]) : c.name}
            </button>
          ))}
        </div>
      )}
      <div className="ps-emoji__grid">
        {list.slice(0, limit).map((e) => {
          const src = style === '3d' ? emoji3dUrl(e[2]) : bodies[e[1]]?.[e[0]] ? flatDataUrl(bodies[e[1]][e[0]], manifest.size) : '';
          const label = e[0].replace(/-/g, ' ');
          return (
            <button key={e[0]} type="button" className="ps-emoji__item" title={label} aria-label={label} onClick={() => add(e[0])} draggable={false}>
              {src ? <img src={src} alt="" loading="lazy" decoding="async" /> : <span className="ps-skeleton" />}
            </button>
          );
        })}
      </div>
      {list.length > limit && (
        <button type="button" className="ps-btn ps-btn--block" onClick={() => setLimit(limit + PAGE)}>
          {t('showMoreCount', list.length - limit)}
        </button>
      )}
      {!list.length && <p className="ps-hint">{t('emojiNone')}</p>}
      <p className="ps-hint ps-emoji__credit">{t(style === '3d' ? 'emoji3dHint' : 'emojiFlatHint')} Fluent Emoji © Microsoft (MIT).</p>
    </div>
  );
}
