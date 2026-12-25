// Built-in, procedurally generated T-shirt so the plugin works out of the box without third-party
// model licences. It is a stylised garment, not a cloth simulation; merchants who need photographic
// realism can upload their own GLB (see docs/3D-MODELS.md).

import * as THREE from 'three';
import type { Zone } from '../types';

export const BODY_DEPTH = 0.12;
const BEVEL = 0.05;

function outline(): THREE.Shape {
  const s = new THREE.Shape();
  s.moveTo(-0.25, -0.36);
  s.quadraticCurveTo(0, -0.375, 0.25, -0.36);
  s.lineTo(0.255, 0.1);
  s.lineTo(0.42, 0.0);
  s.lineTo(0.5, 0.16);
  s.quadraticCurveTo(0.36, 0.3, 0.2, 0.33);
  s.lineTo(0.095, 0.35);
  s.quadraticCurveTo(0, 0.27, -0.095, 0.35);
  s.lineTo(-0.2, 0.33);
  s.quadraticCurveTo(-0.36, 0.3, -0.5, 0.16);
  s.lineTo(-0.42, 0.0);
  s.lineTo(-0.255, 0.1);
  s.lineTo(-0.25, -0.36);
  return s;
}

/** Fine knit normal map drawn on a canvas, tiled over the garment. */
export function knitNormalMap(): THREE.CanvasTexture {
  const size = 256;
  const canvas = document.createElement('canvas');
  canvas.width = canvas.height = size;
  const ctx = canvas.getContext('2d')!;
  ctx.fillStyle = 'rgb(128,128,255)';
  ctx.fillRect(0, 0, size, size);
  for (let y = 0; y < size; y += 4) {
    for (let x = 0; x < size; x += 4) {
      const n = Math.sin(x * 0.8) * 18 + (Math.random() - 0.5) * 22;
      ctx.fillStyle = `rgb(${128 + n | 0},${128 + (Math.cos(y * 0.8) * 18) | 0},255)`;
      ctx.fillRect(x, y, 3, 3);
    }
  }
  const tex = new THREE.CanvasTexture(canvas);
  tex.wrapS = tex.wrapT = THREE.RepeatWrapping;
  tex.repeat.set(18, 18);
  return tex;
}

export function createTshirt(normalMap: THREE.Texture): THREE.Mesh {
  const geometry = new THREE.ExtrudeGeometry(outline(), {
    depth: BODY_DEPTH,
    bevelEnabled: true,
    bevelThickness: BEVEL,
    bevelSize: 0.035,
    bevelSegments: 8,
    curveSegments: 32,
  });
  geometry.translate(0, 0, -BODY_DEPTH / 2);
  geometry.computeVertexNormals();
  const material = new THREE.MeshPhysicalMaterial({
    color: 0xffffff,
    roughness: 0.92,
    metalness: 0,
    sheen: 1,
    sheenRoughness: 0.8,
    sheenColor: new THREE.Color(0xffffff),
    normalMap,
    normalScale: new THREE.Vector2(0.35, 0.35),
  });
  const mesh = new THREE.Mesh(geometry, material);
  mesh.name = 'podstudio_fabric';
  return mesh;
}

export interface DecalPlacement {
  position: THREE.Vector3;
  rotation: THREE.Euler;
  /** Metres per millimetre of the print area on this model. */
  scale: number;
}

/**
 * Where each standard print area sits on the built-in shirt. The model is ~1:1 scale (1 unit = 1 m),
 * so a 300 mm wide front print covers 0.30 units.
 */
export function placementFor(zone: Zone): DecalPlacement | null {
  const front = BODY_DEPTH / 2 + BEVEL;
  const mm = 0.001;
  switch (zone.placement) {
    case 'front':
      return { position: new THREE.Vector3(0, 0.27 - (zone.height_mm * mm) / 2 - 0.02, front), rotation: new THREE.Euler(0, 0, 0), scale: mm };
    case 'back':
      return { position: new THREE.Vector3(0, 0.29 - (zone.height_mm * mm) / 2 - 0.01, -front), rotation: new THREE.Euler(0, Math.PI, 0), scale: mm };
    case 'left_sleeve':
      // Customer's left = viewer's right when facing the shirt.
      return { position: new THREE.Vector3(0.39, 0.12, front - 0.01), rotation: new THREE.Euler(0, 0, 0.58), scale: mm };
    case 'right_sleeve':
      return { position: new THREE.Vector3(-0.39, 0.12, front - 0.01), rotation: new THREE.Euler(0, 0, -0.58), scale: mm };
    default:
      return null;
  }
}
