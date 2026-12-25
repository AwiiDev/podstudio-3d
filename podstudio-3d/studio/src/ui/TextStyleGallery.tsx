import { useMemo, useState } from 'react';
import { activeZoneConfig, selectedObjects, useStudio } from '../store';
import { measureTextWidth } from '../render/nodes';
import { allFonts } from '../fonts';
import { t, type StringKey } from '../i18n';
import { STYLE_CATEGORIES, styleCss, styleProps, styleText, textStyles, tileIsDark, type StyleCategory, type TextStyle } from '../templates/textStyles';
import { PHRASE_CATEGORIES, phrases, type PhraseCategory } from '../templates/phrases';
import type { TextObject } from '../types';

const PAGE = 36;

const STYLE_LABELS: Record<StyleCategory, StringKey> = {
  neon: 'tsNeon',
  '3d': 'ts3d',
  retro: 'tsRetro',
  sport: 'tsSport',
  street: 'tsStreet',
  luxury: 'tsLuxury',
  script: 'tsScript',
  gradient: 'tsGradient',
  outline: 'tsOutline',
  shadow: 'tsShadow',
  minimal: 'tsMinimal',
  badge: 'tsBadge',
  fun: 'tsFun',
  y2k: 'tsY2k',
};

const PHRASE_LABELS: Record<PhraseCategory, StringKey> = {
  birthday: 'phBirthday',
  family: 'phFamily',
  wedding: 'phWedding',
  love: 'phLove',
  sport: 'phSport',
  humour: 'phHumour',
  motivation: 'phMotivation',
  party: 'phParty',
  holidays: 'phHolidays',
  team: 'phTeam',
  travel: 'phTravel',
  music: 'phMusic',
  gaming: 'phGaming',
  animals: 'phAnimals',
  food: 'phFood',
  school: 'phSchool',
};

/** Preview font size so the words fit their tile (px). */
function tileSize(text: string, max: number, room: number): number {
  return Math.max(11, Math.min(max, room / Math.max(4, text.length)));
}

function lang(): string {
  return document.documentElement.lang || navigator.language || 'en';
}

/** Applies a style to the selected texts, or adds a new text with it. */
function useApplyStyle() {
  const addObject = useStudio((s) => s.addObject);
  const updateObjects = useStudio((s) => s.updateObjects);
  return (style: TextStyle, text: string, newText: () => TextObject | null) => {
    const texts = selectedObjects(useStudio.getState()).filter((o): o is TextObject => o.type === 'text' && !o.locked);
    if (texts.length) {
      const patches: Record<string, Partial<TextObject>> = {};
      for (const o of texts) {
        const next = { ...o, ...styleProps(style, o.fontSize), text: style.recipe.upper ? o.text.toUpperCase() : o.text };
        patches[o.id] = { ...styleProps(style, o.fontSize), text: next.text, width: measureTextWidth(next) };
      }
      updateObjects(patches);
      return;
    }
    const base = newText();
    if (!base) return;
    const o = { ...base, ...styleProps(style, base.fontSize), text: styleText(style, text) } as TextObject;
    const zone = activeZoneConfig(useStudio.getState());
    o.width = Math.min((zone?.width_mm ?? 300) * 0.95, measureTextWidth(o));
    addObject(o);
  };
}

/** Thousands of ready-made text styles, previewed with the customer's own words. */
export function TextStyleGallery({ newText }: { newText: () => TextObject | null }) {
  const selectedText = useStudio((s) => selectedObjects(s).find((o) => o.type === 'text') as TextObject | undefined);
  const [category, setCategory] = useState<StyleCategory | 'all'>('all');
  const [sample, setSample] = useState('');
  const [limit, setLimit] = useState(PAGE);
  const apply = useApplyStyle();
  const all = textStyles(allFonts());
  const list = useMemo(() => {
    const filtered = category === 'all' ? all : all.filter((s) => s.cat === category);
    // "All" interleaves the categories so the first screen shows the whole range.
    if (category !== 'all') return filtered;
    const byCat = STYLE_CATEGORIES.map((c) => filtered.filter((s) => s.cat === c));
    const out: TextStyle[] = [];
    for (let i = 0; out.length < filtered.length; i++) for (const group of byCat) if (group[i]) out.push(group[i]);
    return out;
  }, [all, category]);
  const text = sample.trim() || selectedText?.text.split('\n')[0].slice(0, 24) || t('tsSample');

  return (
    <div className="ps-tsg">
      <input className="ps-input" value={sample} maxLength={40} placeholder={t('tsYourText')} aria-label={t('tsYourText')} onChange={(e) => setSample(e.target.value)} />
      <p className="ps-hint">{selectedText ? t('tsApplyHint') : t('tsCount', all.length.toLocaleString())}</p>
      <div className="ps-row ps-row--scroll" role="tablist">
        {(['all', ...STYLE_CATEGORIES] as const).map((c) => (
          <button
            key={c}
            type="button"
            role="tab"
            aria-selected={category === c}
            className={'ps-chip' + (category === c ? ' is-active' : '')}
            onClick={() => {
              setCategory(c);
              setLimit(PAGE);
            }}
          >
            {c === 'all' ? t('tsAll') : t(STYLE_LABELS[c])}
          </button>
        ))}
      </div>
      <div className="ps-tsg__grid">
        {list.slice(0, limit).map((s) => (
          <button key={s.id} type="button" className={'ps-tsg__tile' + (tileIsDark(s) ? ' is-dark' : '')} onClick={() => apply(s, text, newText)} title={t(STYLE_LABELS[s.cat]) + ' · ' + s.font}>
            <span style={styleCss(s, tileSize(text, 26, 140))}>{styleText(s, text)}</span>
          </button>
        ))}
      </div>
      {list.length > limit && (
        <button type="button" className="ps-btn ps-btn--block" onClick={() => setLimit(limit + PAGE * 2)}>
          {t('showMoreCount', (list.length - limit).toLocaleString())}
        </button>
      )}
    </div>
  );
}

/** Phrases by occasion; each comes with a matching style (the customer can restyle it). */
export function PhraseGallery({ newText }: { newText: () => TextObject | null }) {
  const [category, setCategory] = useState<PhraseCategory>('birthday');
  const apply = useApplyStyle();
  const book = phrases(lang());
  const styles = textStyles(allFonts());
  const total = PHRASE_CATEGORIES.reduce((n, c) => n + book[c].length, 0);
  // A different, stable style for each phrase so the list looks designed.
  const styleFor = (i: number) => styles[(i * 97 + category.length * 31) % styles.length];

  return (
    <div className="ps-tsg">
      <p className="ps-hint">{t('phCount', total)}</p>
      <div className="ps-row ps-row--scroll" role="tablist">
        {PHRASE_CATEGORIES.map((c) => (
          <button key={c} type="button" role="tab" aria-selected={category === c} className={'ps-chip' + (category === c ? ' is-active' : '')} onClick={() => setCategory(c)}>
            {t(PHRASE_LABELS[c])}
          </button>
        ))}
      </div>
      <div className="ps-tsg__grid ps-tsg__grid--phrases">
        {book[category].map((phrase, i) => {
          const s = styleFor(i);
          return (
            <button key={phrase} type="button" className={'ps-tsg__tile' + (tileIsDark(s) ? ' is-dark' : '')} onClick={() => apply(s, phrase, newText)}>
              <span style={styleCss(s, tileSize(phrase, 24, 320))}>{styleText(s, phrase)}</span>
            </button>
          );
        })}
      </div>
    </div>
  );
}
