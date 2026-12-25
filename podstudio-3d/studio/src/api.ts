import type { Asset, Boot, DesignDoc, DesignResponse, Validation } from './types';
import type { Template } from './templates/starter';

export class ApiError extends Error {
  constructor(
    message: string,
    public status: number,
    public code: string,
    public data: Record<string, unknown> = {},
  ) {
    super(message);
  }
}

export interface SaveResult {
  revision: number;
  validation: Validation;
  pricing: { base_fee: number; zones: Record<string, number>; total: number };
}

export interface CartResult {
  designId: string;
  cartUrl: string;
  validation: Validation;
}

/**
 * REST client. Every mutating call sends X-PODStudio-Request (CSRF hardening for the guest cookie)
 * and, for logged-in users, X-WP-Nonce. A stale nonce is refreshed once through admin-ajax.
 */
export function createApi(boot: Boot) {
  let nonce = boot.nonce;

  async function refreshNonce(): Promise<boolean> {
    if (!boot.loggedIn) return false;
    try {
      const res = await fetch(`${boot.ajaxUrl}?action=rest-nonce`, { credentials: 'same-origin' });
      if (!res.ok) return false;
      const text = (await res.text()).trim();
      if (!/^[a-f0-9]{10}$/.test(text)) return false;
      nonce = text;
      return true;
    } catch {
      return false;
    }
  }

  async function request<T>(method: string, path: string, body?: unknown, retry = true): Promise<T> {
    const headers: Record<string, string> = { Accept: 'application/json' };
    if (method !== 'GET') headers['X-PODStudio-Request'] = '1';
    if (nonce) headers['X-WP-Nonce'] = nonce;
    let payload: BodyInit | undefined;
    if (body instanceof FormData) {
      payload = body;
    } else if (body !== undefined) {
      headers['Content-Type'] = 'application/json';
      payload = JSON.stringify(body);
    }

    let res: Response;
    try {
      res = await fetch(boot.restUrl + path, { method, headers, body: payload, credentials: 'same-origin', cache: 'no-store' });
    } catch {
      throw new ApiError('network', 0, 'network');
    }

    const json = (await res.json().catch(() => null)) as Record<string, unknown> | null;
    if (!res.ok) {
      const code = String(json?.code ?? 'error');
      if (code === 'rest_cookie_invalid_nonce' && retry && (await refreshNonce())) {
        return request<T>(method, path, body, false);
      }
      throw new ApiError(String(json?.message ?? res.statusText), res.status, code, (json?.data as Record<string, unknown>) ?? {});
    }
    return json as T;
  }

  return {
    createDesign: (productId: number, variationId: number) =>
      request<DesignResponse>('POST', '/designs', { product_id: productId, variation_id: variationId }),
    getDesign: (id: string) => request<DesignResponse>('GET', `/designs/${id}`),
    saveDesign: (id: string, revision: number, variationId: number, document: DesignDoc) =>
      request<SaveResult>('PUT', `/designs/${id}`, { revision, variation_id: variationId, document }),
    uploadImage: (file: Blob, name: string) => {
      const form = new FormData();
      form.append('file', file, name);
      return request<Asset>('POST', '/uploads', form);
    },
    uploadRender: (id: string, revision: number, kind: 'print' | 'preview', zone: string, png: Blob) => {
      const form = new FormData();
      form.append('revision', String(revision));
      form.append('kind', kind);
      form.append('zone', zone);
      form.append('file', png, `${kind}-${zone || 'mockup'}.png`);
      return request<{ id: string }>('POST', `/designs/${id}/renders`, form);
    },
    addToCart: (id: string, revision: number, variationId: number, quantity: number, attributes: Record<string, string>) =>
      request<CartResult>('POST', `/designs/${id}/cart`, { revision, variation_id: variationId, quantity, attributes }),
    templates: () => request<Template[]>('GET', '/templates'),
    aiStatus: () => request<{ ops: AiOp[]; quota: number }>('GET', '/ai'),
    aiStart: (op: AiOp, params: { file?: string; prompt?: string; transparent?: boolean }) => request<AiJob>('POST', '/ai/jobs', { op, ...params }),
    aiJob: (id: string) => request<AiJob>('GET', `/ai/jobs/${id}`),
  };
}

export type AiOp = 'remove_bg' | 'upscale' | 'generate';

export interface AiJob {
  id: string;
  op: AiOp;
  status: 'queued' | 'running' | 'polling' | 'done' | 'failed';
  error: string;
  progress: number;
  asset?: Asset;
}

/** Starts an AI job and resolves with the resulting image once the server has finished it. */
export async function runAiJob(api: Api, op: AiOp, params: { file?: string; prompt?: string; transparent?: boolean }): Promise<Asset> {
  let job = await api.aiStart(op, params);
  const started = Date.now();
  while (job.status !== 'done') {
    if (job.status === 'failed') throw new ApiError(job.error || 'AI', 502, 'podstudio_ai_failed');
    if (Date.now() - started > 180_000) throw new ApiError('timeout', 504, 'podstudio_ai_timeout');
    await new Promise((r) => setTimeout(r, 1500));
    job = await api.aiJob(job.id);
  }
  if (!job.asset) throw new ApiError('AI', 502, 'podstudio_ai_failed');
  return job.asset;
}

export type Api = ReturnType<typeof createApi>;
