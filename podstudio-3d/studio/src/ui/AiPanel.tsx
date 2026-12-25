import { useEffect, useState } from 'react';
import { ApiError, runAiJob, type AiOp, type Api } from '../api';
import { useStudio } from '../store';
import { placeImage } from '../hooks/useUpload';
import { t } from '../i18n';
import { Icon } from './Icon';

const STYLES: { key: 'aiStyleIllustration' | 'aiStylePhoto' | 'aiStyleLogo' | 'aiStyleWatercolor' | 'aiStyleRetro' | 'aiStyleAnime'; prompt: string }[] = [
  { key: 'aiStyleIllustration', prompt: 'bold vector illustration, flat colours' },
  { key: 'aiStylePhoto', prompt: 'photorealistic, studio lighting' },
  { key: 'aiStyleLogo', prompt: 'minimal logo, emblem, simple shapes' },
  { key: 'aiStyleWatercolor', prompt: 'watercolor painting, soft edges' },
  { key: 'aiStyleRetro', prompt: 'retro 80s style, vintage print' },
  { key: 'aiStyleAnime', prompt: 'anime style, cel shading' },
];

type AiStatus = { ops: AiOp[]; quota: number };
let shared: Promise<AiStatus> | null = null;

/** AI availability for this visitor, shared by the panel and the image properties (one request). */
export function useAiStatus(api: Api) {
  const [status, setStatus] = useState<AiStatus | null>(null);
  useEffect(() => {
    let alive = true;
    shared ??= api.aiStatus().catch(() => ({ ops: [], quota: 0 }));
    shared.then((s) => alive && setStatus(s));
    return () => {
      alive = false;
    };
  }, [api]);
  const refresh = () => {
    shared = api.aiStatus().catch(() => ({ ops: [], quota: 0 }));
    return shared.then(setStatus);
  };
  return { status, refresh };
}

export function aiErrorMessage(e: unknown): string {
  if (e instanceof ApiError && e.code !== 'network' && e.message && e.message !== 'timeout') return e.message;
  return t('aiError');
}

export function AiPanel({ api, onError }: { api: Api; onError: (m: string) => void }) {
  const { status, refresh } = useAiStatus(api);
  const [prompt, setPrompt] = useState('');
  const [style, setStyle] = useState(STYLES[0].key);
  const [transparent, setTransparent] = useState(true);
  const [busy, setBusy] = useState(false);
  const [results, setResults] = useState<string[]>([]);
  const assets = useStudio((s) => s.assets);
  const addAsset = useStudio((s) => s.addAsset);

  if (!status) return <div className="ps-panel-body"><div className="ps-skeleton" style={{ height: 120, borderRadius: 10 }} /></div>;
  if (!status.ops.includes('generate')) return <p className="ps-panel-body ps-hint">{t('aiUnavailable')}</p>;

  async function generate() {
    if (prompt.trim().length < 3) return;
    setBusy(true);
    try {
      const styleText = STYLES.find((s) => s.key === style)?.prompt ?? '';
      const asset = await runAiJob(api, 'generate', { prompt: `${prompt.trim()}, ${styleText}`, transparent });
      addAsset(asset, true);
      setResults((r) => [asset.id, ...r]);
      placeImage(asset);
    } catch (e) {
      onError(aiErrorMessage(e));
    } finally {
      setBusy(false);
      refresh();
    }
  }

  return (
    <div className="ps-panel-body">
      <label className="ps-field">
        <span className="ps-label">{t('aiPrompt')}</span>
        <textarea className="ps-input ps-textarea" rows={4} maxLength={400} value={prompt} placeholder={t('aiPromptPlaceholder')} onChange={(e) => setPrompt(e.target.value)} />
      </label>
      <div className="ps-row" role="radiogroup" aria-label={t('aiStyle')}>
        {STYLES.map((s) => (
          <button key={s.key} type="button" role="radio" aria-checked={style === s.key} className={'ps-chip' + (style === s.key ? ' is-active' : '')} onClick={() => setStyle(s.key)}>
            {t(s.key)}
          </button>
        ))}
      </div>
      <label className="ps-check">
        <input type="checkbox" checked={transparent} onChange={(e) => setTransparent(e.target.checked)} /> {t('aiTransparent')}
      </label>
      <button type="button" className="ps-btn ps-btn--primary" onClick={generate} disabled={busy || prompt.trim().length < 3 || status.quota <= 0}>
        <Icon name="sparkle" size={16} /> {busy ? t('aiWorking') : t('aiGenerate')}
      </button>
      <p className="ps-hint">{t('aiQuota', status.quota)}</p>
      {results.length > 0 && (
        <div className="ps-thumbs">
          {results.map((id) =>
            assets[id] ? (
              <button key={id} type="button" className="ps-thumb" onClick={() => placeImage(assets[id])}>
                <img src={assets[id].url} alt="" />
              </button>
            ) : null,
          )}
        </div>
      )}
      <p className="ps-hint">{t('aiNotice')}</p>
    </div>
  );
}
