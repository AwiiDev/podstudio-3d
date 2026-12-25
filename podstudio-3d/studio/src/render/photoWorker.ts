// Worker running the photo analysis off the main thread (see photoMaps.ts).

import { computeMaps } from './photoMaps';

self.onmessage = (e: MessageEvent<{ id: number; px: Uint8ClampedArray; w: number; h: number }>) => {
  const { id, px, w, h } = e.data;
  const maps = computeMaps(px, w, h);
  (self as unknown as Worker).postMessage({ id, maps }, [maps.alpha.buffer, maps.shadow.buffer, maps.highlight.buffer, maps.dispX.buffer, maps.dispY.buffer, maps.maps.buffer]);
};
