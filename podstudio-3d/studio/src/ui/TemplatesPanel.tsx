import { useEffect, useMemo, useState } from 'react';
import { activeZoneConfig, useStudio } from '../store';
import type { Api } from '../api';
import type { DesignObject, Zone } from '../types';
import { uid } from '../geometry';
import { renderZone } from '../render/zoneRenderer';
import { PALETTES, STARTER_TEMPLATES, TEMPLATE_CATEGORIES, recolor, type Template } from '../templates/starter';
import { t, type StringKey } from '../i18n';

const BOX: Zone = { id: 'tpl', name: '', width_mm: 100, height_mm: 100, min_dpi: 0, print_dpi: 0, fee: 0, placement: 'none', mesh: '' };
const previews = new Map<string, string>();

function Preview({ tpl, palette }: { tpl: Template; palette: string[] }) {
  const key = tpl.id + '|' + palette.join(',');
  const [src, setSrc] = useState(previews.get(key) ?? '');
  useEffect(() => {
    if (src) return;
    let alive = true;
    renderZone(BOX, recolor(tpl.objects, palette), {}, { width: 220, background: '#f4f2fa' }).then((c) => {
      const url = c.toDataURL('image/png');
      previews.set(key, url);
      if (alive) setSrc(url);
    }, () => undefined);
    return () => {
      alive = false;
    };
  }, [key, src, tpl, palette]);
  return src ? <img src={src} alt="" loading="lazy" /> : <span className="ps-skeleton" />;
}

/** Scales a template from its 100 mm box to 80 % of the print area, centred, with fresh ids. */
function instantiate(objects: DesignObject[], zone: Zone): DesignObject[] {
  const k = (Math.min(zone.width_mm, zone.height_mm) * 0.8) / 100;
  const ox = zone.width_mm / 2 - 50 * k;
  const oy = zone.height_mm / 2 - 50 * k;
  return objects.map((o) => {
    const c = { ...o, id: uid(), x: ox + o.x * k, y: oy + o.y * k, width: o.width * k, height: o.height * k } as DesignObject & Record<string, unknown>;
    for (const f of ['fontSize', 'letterSpacing', 'effectSize', 'cornerRadius']) if (typeof c[f] === 'number') c[f] = (c[f] as number) * k;
    if (c.type !== 'icon' && typeof c.strokeWidth === 'number') c.strokeWidth = (c.strokeWidth as number) * k;
    return c as DesignObject;
  });
}

export function TemplatesPanel({ api }: { api: Api }) {
  const [shop, setShop] = useState<Template[]>([]);
  const [category, setCategory] = useState('');
  const [query, setQuery] = useState('');
  const [palette, setPalette] = useState('original');
  const addObjects = useStudio((s) => s.addObjects);

  useEffect(() => {
    api.templates().then(setShop, () => undefined);
  }, [api]);

  const all = useMemo(() => [...shop, ...STARTER_TEMPLATES], [shop]);
  const colors = PALETTES.find((p) => p.id === palette)?.colors ?? [];
  const list = all.filter((tpl) => {
    const q = query.trim().toLowerCase();
    return (!category || tpl.category === category) && (!q || tpl.name.toLowerCase().includes(q) || tpl.tags.some((tag) => tag.toLowerCase().includes(q)));
  });

  function use(tpl: Template) {
    const zone = activeZoneConfig(useStudio.getState());
    if (zone) addObjects(instantiate(recolor(tpl.objects, colors), zone));
  }

  const categories = [...(shop.length ? ['shop'] : []), ...TEMPLATE_CATEGORIES];
  return (
    <div className="ps-panel-body">
      <input className="ps-input" type="search" value={query} placeholder={t('tplSearch')} aria-label={t('tplSearch')} onChange={(e) => setQuery(e.target.value)} />
      <div className="ps-row ps-row--scroll" role="radiogroup" aria-label={t('iconCategory')}>
        <button type="button" className={'ps-chip' + (!category ? ' is-active' : '')} onClick={() => setCategory('')}>{t('iconAllCategories')}</button>
        {categories.map((c) => (
          <button key={c} type="button" className={'ps-chip' + (category === c ? ' is-active' : '')} onClick={() => setCategory(c)}>{t(('tplCat_' + c) as StringKey)}</button>
        ))}
      </div>
      <div className="ps-palettes" role="radiogroup" aria-label={t('tplPalette')}>
        {PALETTES.map((p) => (
          <button key={p.id} type="button" role="radio" aria-checked={palette === p.id} title={p.id} className={'ps-palette' + (palette === p.id ? ' is-active' : '')} onClick={() => setPalette(p.id)}>
            {p.colors.length ? p.colors.map((c) => <span key={c} style={{ background: c }} />) : <span className="ps-palette__orig">Aa</span>}
          </button>
        ))}
      </div>
      <p className="ps-hint">{t('tplCount', list.length, list.length * PALETTES.length)}</p>
      <div className="ps-tpl-grid">
        {list.map((tpl) => (
          <button key={tpl.id} type="button" className="ps-tpl" onClick={() => use(tpl)} title={tpl.name}>
            <Preview tpl={tpl} palette={colors} />
            <small>{tpl.name}</small>
          </button>
        ))}
      </div>
    </div>
  );
}
