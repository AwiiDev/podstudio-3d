import { describe, expect, it } from 'vitest';
import * as THREE from 'three';
import { projectionFor } from './engine';
import type { Zone } from '../types';

const bounds = new THREE.Box3(new THREE.Vector3(-0.5, -0.5, -0.1), new THREE.Vector3(0.5, 0.5, 0.1));
const zone = (placement: Zone['placement'], area = { x: 0.25, y: 0.25, w: 0.5, h: 0.5 }): Zone => ({
  id: 'z', name: 'z', width_mm: 300, height_mm: 300, min_dpi: 150, print_dpi: 300, fee: 0, placement, mesh: '', area,
});

describe('projection of a print area onto any 3D model', () => {
  it('maps a centred front area to the centre of the front half', () => {
    const p = projectionFor(zone('front'), bounds, { x: 0, y: 0, w: 1, h: 1 })!;
    expect(p.position.x).toBeCloseTo(0);
    expect(p.position.y).toBeCloseTo(0);
    expect(p.position.z).toBeGreaterThan(0);
    expect(p.size.x).toBeCloseTo(0.5);
    expect(p.size.z).toBeCloseTo(0.1); // only the half facing the view
  });

  it('uses the product silhouette on the photo, not the whole photo', () => {
    // Product occupies the middle half of the photo; the print area is its left half.
    const p = projectionFor(zone('front', { x: 0.25, y: 0.25, w: 0.25, h: 0.25 }), bounds, { x: 0.25, y: 0.25, w: 0.5, h: 0.5 })!;
    expect(p.position.x).toBeCloseTo(-0.25);
    expect(p.size.x).toBeCloseTo(0.5);
  });

  it('mirrors the back view (photo left = model right)', () => {
    const p = projectionFor(zone('back', { x: 0, y: 0.25, w: 0.2, h: 0.5 }), bounds, { x: 0, y: 0, w: 1, h: 1 })!;
    expect(p.position.x).toBeCloseTo(0.4);
    expect(p.position.z).toBeLessThan(0);
    expect(p.rotation.y).toBeCloseTo(Math.PI);
  });

  it('projects side views along the x axis', () => {
    const left = projectionFor(zone('left'), bounds, undefined)!;
    const right = projectionFor(zone('right'), bounds, undefined)!;
    expect(left.position.x).toBeGreaterThan(0);
    expect(right.position.x).toBeLessThan(0);
  });

  it('keeps the print aspect ratio of the zone', () => {
    const z = { ...zone('front'), width_mm: 300, height_mm: 400 };
    const p = projectionFor(z, bounds, undefined)!;
    expect(p.size.y / p.size.x).toBeCloseTo(400 / 300);
  });

  it('does not project zones that are not shown in 3D', () => {
    expect(projectionFor(zone('none'), bounds, undefined)).toBeNull();
  });
});
