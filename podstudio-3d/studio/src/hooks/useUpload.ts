import { useCallback, useState } from 'react';
import { useStudio, activeZoneConfig } from '../store';
import type { Api } from '../api';
import { ApiError } from '../api';
import type { Asset, ImageObject } from '../types';
import { uid } from '../geometry';
import { t } from '../i18n';

const ACCEPTED = ['image/png', 'image/jpeg', 'image/webp'];

/** Places an image centred in the active print area, fitted to 70% of it. */
export function placeImage(asset: Asset): void {
  const s = useStudio.getState();
  const zone = activeZoneConfig(s);
  if (!zone) return;
  const ratio = asset.width / asset.height;
  let w = zone.width_mm * 0.7;
  let h = w / ratio;
  if (h > zone.height_mm * 0.7) {
    h = zone.height_mm * 0.7;
    w = h * ratio;
  }
  const obj: ImageObject = {
    id: uid(),
    type: 'image',
    name: '',
    x: zone.width_mm / 2,
    y: zone.height_mm / 2,
    width: Math.round(w * 100) / 100,
    height: Math.round(h * 100) / 100,
    rotation: 0,
    opacity: 1,
    visible: true,
    locked: false,
    flipX: false,
    flipY: false,
    fileId: asset.id,
    crop: null,
  };
  s.addObject(obj);
}

export function useUpload(api: Api, onError: (message: string) => void) {
  const [busy, setBusy] = useState(false);
  const maxMb = useStudio((s) => s.boot.settings.maxUploadMb);

  const upload = useCallback(
    async (file: File): Promise<Asset | null> => {
      if (!ACCEPTED.includes(file.type)) {
        onError(t('imageType'));
        return null;
      }
      if (file.size > maxMb * 1024 * 1024) {
        onError(t('imageTooLarge', maxMb));
        return null;
      }
      setBusy(true);
      try {
        const asset = await api.uploadImage(file, file.name);
        useStudio.getState().addAsset(asset, true);
        return asset;
      } catch (e) {
        onError(e instanceof ApiError && e.message && e.code !== 'network' ? e.message : t('errorGeneric'));
        return null;
      } finally {
        setBusy(false);
      }
    },
    [api, maxMb, onError],
  );

  return { upload, busy };
}
