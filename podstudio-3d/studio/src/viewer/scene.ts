// Assembles the turntable scene of a product from its photographed views, and the design layers laid on
// each photo.

import type { Asset, DesignDoc, Zone } from '../types';
import { loadProductPhoto, type ProductPhoto } from '../render/photo';
import { renderZone } from '../render/zoneRenderer';
import { buildProfile, placementAngle, rowExtents, rowRuns, type Profile } from './body';
import type { TurntableView } from './turntable';

export interface SceneView extends TurntableView {
  url: string;
  /** Print areas drawn on this photo (empty for a stand-in view). */
  zones: Zone[];
}

export interface Scene {
  views: SceneView[];
  profile: Profile;
}

const profiles = new Map<string, Profile>();

/** Photographed views around the product, or null when there is no front photo plus another side. */
export function turntableZones(zones: Zone[]): Zone[] {
  return zones.filter((z) => z.photo && placementAngle(z.placement) !== null);
}

export function canTurn(zones: Zone[]): boolean {
  const z = turntableZones(zones);
  return z.some((x) => x.placement === 'front') && new Set(z.map((x) => x.photo!.url)).size > 1;
}

export async function loadScene(zones: Zone[], tint: boolean): Promise<Scene | null> {
  if (!canTurn(zones)) return null;
  const byAngle = new Map<number, SceneView>();
  for (const z of turntableZones(zones)) {
    const angle = placementAngle(z.placement)!;
    const existing = byAngle.get(angle);
    if (existing) {
      if (existing.url === z.photo!.url) existing.zones.push(z);
      continue;
    }
    byAngle.set(angle, { url: z.photo!.url, angle, tint, zones: [z], photo: null as unknown as ProductPhoto });
  }
  const views = [...byAngle.values()].sort((a, b) => a.angle - b.angle);
  await Promise.all(views.map(async (v) => (v.photo = await loadProductPhoto(v.url))));
  // Zones of other placements drawn on one of these photos (e.g. a pocket area on the front photo).
  for (const z of zones) {
    if (!z.photo || placementAngle(z.placement) !== null) continue;
    const v = views.find((x) => x.url === z.photo!.url);
    if (v) v.zones.push(z);
  }
  // No back photo: the mirrored front stands in for it (plain garments look the same from behind).
  if (!byAngle.has(Math.PI)) {
    const front = views.find((v) => v.angle === 0)!;
    views.push({ ...front, angle: Math.PI, zones: [] });
  }

  const key = views.map((v) => v.url + '@' + v.angle).join('|');
  let profile = profiles.get(key);
  if (!profile) {
    const at = (angle: number) => views.find((x) => Math.abs(x.angle - angle) < 1e-6)?.photo;
    const runs = (angle: number) => {
      const p = at(angle);
      return p ? rowRuns(p.alpha, p.width, p.height, p.bbox) : undefined;
    };
    const ext = (angle: number) => {
      const p = at(angle);
      return p ? rowExtents(p.alpha, p.width, p.height, p.bbox) : undefined;
    };
    profile = buildProfile({ front: runs(0), back: runs(Math.PI), left: ext(Math.PI / 2), right: ext((3 * Math.PI) / 2) });
    profiles.set(key, profile);
  }
  return { views: views.slice(0, 4), profile };
}

/**
 * The designs of a photo's print areas in that photo's pixel space (transparent elsewhere), or null when
 * there is nothing to draw. `exclude` leaves out one area (the one being edited in the 2D editor).
 */
export async function inkLayer(view: SceneView, doc: DesignDoc, assets: Record<string, Asset>, exclude?: string): Promise<HTMLCanvasElement | null> {
  const zones = view.zones.filter((z) => z.id !== exclude && z.area && (doc.zones[z.id]?.objects ?? []).some((o) => o.visible));
  if (!zones.length) return null;
  const photo = view.photo;
  const out = document.createElement('canvas');
  out.width = photo.width;
  out.height = photo.height;
  const ctx = out.getContext('2d')!;
  for (const zone of zones) {
    const area = zone.area!;
    const pxPerMm = (area.w * photo.width) / zone.width_mm;
    const printW = Math.max(1, Math.round(zone.width_mm * pxPerMm));
    const canvas = await renderZone(zone, doc.zones[zone.id].objects, assets, { width: printW });
    ctx.drawImage(canvas, area.x * photo.width, area.y * photo.height, printW, zone.height_mm * pxPerMm);
  }
  return out;
}
