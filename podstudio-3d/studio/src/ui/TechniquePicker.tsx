import { activeZoneConfig, currentPrice, useStudio } from '../store';
import { formatPrice } from '../format';
import { t } from '../i18n';
import { colorCount, measure, quote, resolveTechnique, zoneLine } from '../pricing';
import type { Technique } from '../types';
import { Icon } from './Icon';

const ICONS: Record<string, string> = { layers: 'layers', shirt: 'shirt', grid: 'grid', sparkle: 'sparkle', text: 'text', wand: 'wand', shapes: 'shapes', magic: 'magic', cube: 'cube' };

/**
 * Decoration technique of the current print area: one card per technique the product offers, with the
 * price of this very design in that technique and what the technique cannot do.
 */
export function TechniquePicker() {
  const boot = useStudio((s) => s.boot);
  const doc = useStudio((s) => s.doc);
  const zone = useStudio(activeZoneConfig);
  const quantity = useStudio((s) => s.quantity);
  const setTechnique = useStudio((s) => s.setTechnique);
  const offered = boot.config.techniques ?? [];
  if (!zone || !offered.length) return null;

  const objects = doc.zones[zone.id]?.objects ?? [];
  const current = resolveTechnique(offered, doc.zones[zone.id]?.technique, boot.config.defaultTechnique);
  const hasDesign = objects.some((o) => o.visible);

  return (
    <section className="ps-tech" aria-label={t('technique')}>
      <h3 className="ps-label">
        {t('technique')} · {zone.name}
      </h3>
      <div className="ps-tech__list" role="radiogroup">
        {offered.map((tech) => {
          const line = zoneLine(zone, objects, tech, quantity);
          const m = measure(objects, zone, tech.stitch_density);
          const blocked = limits(tech, m.photos > 0, m.gradients, colorCount(m, tech), m.width_mm, m.height_mm);
          const active = current?.id === tech.id;
          return (
            <button
              key={tech.id}
              type="button"
              role="radio"
              aria-checked={active}
              className={'ps-tech__card' + (active ? ' is-active' : '') + (blocked.length ? ' is-blocked' : '')}
              onClick={() => setTechnique(zone.id, tech.id)}
            >
              <span className="ps-tech__icon" aria-hidden="true">
                <Icon name={ICONS[tech.icon] ?? 'layers'} size={20} />
              </span>
              <span className="ps-tech__name">{tech.name}</span>
              <span className="ps-tech__body">
                <span className="ps-tech__desc">{tech.description}</span>
                {hasDesign && line.setup > 0 && <span className="ps-tech__setup">{t('techSetupShared', formatPrice(line.setup, boot.currency))}</span>}
                <span className="ps-tech__tags">
                  {!tech.allow_photos && <span className="ps-tag">{t('techNoPhotos')}</span>}
                  {!tech.allow_gradients && <span className="ps-tag">{t('techSolid')}</span>}
                  {tech.max_colors > 0 && <span className="ps-tag">{t('techMaxColors', tech.max_colors)}</span>}
                  {tech.max_width_mm > 0 && <span className="ps-tag">{t('techMaxSize', tech.max_width_mm, tech.max_height_mm || tech.max_width_mm)}</span>}
                  {tech.per_1000_stitches > 0 && hasDesign && <span className="ps-tag ps-tag--info">{t('techStitches', m.stitches.toLocaleString())}</span>}
                </span>
                {blocked.map((b) => (
                  <span key={b} className="ps-tech__warn">
                    <Icon name="alert" size={12} /> {b}
                  </span>
                ))}
              </span>
              <span className="ps-tech__price">
                {hasDesign ? (
                  <>
                    <strong>+{formatPrice(line.total - line.fee, boot.currency)}</strong>
                    {line.discount > 0 && <small className="is-good">−{line.discount}%</small>}
                  </>
                ) : (
                  <small>{t('techFrom', formatPrice(Math.max(tech.min, tech.flat), boot.currency))}</small>
                )}
              </span>
            </button>
          );
        })}
      </div>
    </section>
  );
}

function limits(tech: Technique, photos: boolean, gradients: boolean, colors: number, w: number, h: number): string[] {
  const out: string[] = [];
  if (!tech.allow_photos && photos) out.push(t('techPhotosShort'));
  if (!tech.allow_gradients && gradients) out.push(t('techGradientsShort'));
  if (tech.max_colors > 0 && colors > tech.max_colors) out.push(t('techColorsShort', colors, tech.max_colors));
  if ((tech.max_width_mm > 0 && w > tech.max_width_mm + 0.5) || (tech.max_height_mm > 0 && h > tech.max_height_mm + 0.5)) out.push(t('techSizeShort'));
  return out;
}

/** Price breakdown of the whole design for the current quantity. */
export function PriceBreakdown() {
  const boot = useStudio((s) => s.boot);
  const doc = useStudio((s) => s.doc);
  const quantity = useStudio((s) => s.quantity);
  const base = useStudio(currentPrice);
  const q = quote(boot.config, doc, quantity);
  const name = (id: string) => boot.config.techniques?.find((x) => x.id === id)?.name ?? '';
  const lines = Object.entries(q.lines);
  return (
    <div className="ps-breakdown">
      <div className="ps-breakdown__row">
        <span>{t('productPrice')}</span>
        <span>{formatPrice(base, boot.currency)}</span>
      </div>
      {q.base_fee > 0 && lines.length > 0 && (
        <div className="ps-breakdown__row">
          <span>{t('personalisation')}</span>
          <span>{formatPrice(q.base_fee, boot.currency)}</span>
        </div>
      )}
      {lines.map(([zoneId, line]) => {
        const zone = boot.config.zones.find((z) => z.id === zoneId);
        return (
          <div key={zoneId} className="ps-breakdown__zone">
            <div className="ps-breakdown__row">
              <span>
                <strong>{zone?.name}</strong>
                {line.technique && <> · {name(line.technique)}</>}
              </span>
              <span>{formatPrice(line.total, boot.currency)}</span>
            </div>
            {line.metrics && (
              <small className="ps-breakdown__meta">
                {Math.round(line.metrics.width_mm)} × {Math.round(line.metrics.height_mm)} mm · {line.metrics.area_cm2} cm²
                {line.metrics.colors > 0 && <> · {t('colorsCount', line.metrics.colors)}</>}
                {line.metrics.stitches > 0 && name(line.technique) && line.technique && boot.config.techniques?.find((x) => x.id === line.technique)?.per_1000_stitches ? <> · {t('techStitches', line.metrics.stitches.toLocaleString())}</> : null}
                {line.setup > 0 && <> · {t('setupFee', formatPrice(line.setup, boot.currency))}</>}
                {line.discount > 0 && <> · −{line.discount}%</>}
              </small>
            )}
          </div>
        );
      })}
      <div className="ps-breakdown__row ps-breakdown__total">
        <span>
          {t('totalFor', quantity)}
        </span>
        <span>{formatPrice((base + (lines.length ? q.total : 0)) * quantity, boot.currency)}</span>
      </div>
    </div>
  );
}
