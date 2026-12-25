// Imperative Three.js engine behind <Viewer3D>. Renders on demand (only when something changed),
// adapts quality to the device, and releases every GPU resource on dispose().

import * as THREE from 'three';
import { OrbitControls } from 'three/examples/jsm/controls/OrbitControls.js';
import { RoomEnvironment } from 'three/examples/jsm/environments/RoomEnvironment.js';
import { GLTFLoader } from 'three/examples/jsm/loaders/GLTFLoader.js';
import { DecalGeometry } from 'three/examples/jsm/geometries/DecalGeometry.js';
import type { Zone } from '../types';
import { createTshirt, knitNormalMap, placementFor } from './tshirt';

export type ViewName = 'front' | 'back' | 'left' | 'right';

const RADIUS = 1.9;
const TARGET = new THREE.Vector3(0, 0, 0);
const VIEWS: Record<ViewName, THREE.Vector3> = {
  front: new THREE.Vector3(0, 0.05, RADIUS),
  back: new THREE.Vector3(0, 0.05, -RADIUS),
  left: new THREE.Vector3(RADIUS * 0.82, 0.08, RADIUS * 0.58),
  right: new THREE.Vector3(-RADIUS * 0.82, 0.08, RADIUS * 0.58),
};

export function webglAvailable(): boolean {
  try {
    const c = document.createElement('canvas');
    return Boolean(c.getContext('webgl2') || c.getContext('webgl'));
  } catch {
    return false;
  }
}

export function isLowPowerDevice(): boolean {
  const nav = navigator as Navigator & { deviceMemory?: number };
  return (nav.deviceMemory ?? 8) < 4 || (navigator.hardwareConcurrency ?? 8) <= 4;
}

interface ZoneSurface {
  material: THREE.MeshStandardMaterial;
  mesh: THREE.Mesh;
}

export class ViewerEngine {
  private renderer: THREE.WebGLRenderer;
  private scene = new THREE.Scene();
  private camera = new THREE.PerspectiveCamera(30, 1, 0.05, 50);
  private controls: OrbitControls;
  private pmrem: THREE.PMREMGenerator;
  private normalMap = knitNormalMap();
  private root = new THREE.Group();
  private fabric: THREE.Mesh[] = [];
  private surfaces = new Map<string, ZoneSurface>();
  private needsRender = true;
  private tween: { from: THREE.Vector3; to: THREE.Vector3; start: number } | null = null;
  private color = '#ffffff';
  private raycaster = new THREE.Raycaster();
  private disposed = false;

  constructor(private host: HTMLElement, lowPower: boolean, private onContextLost: () => void) {
    this.renderer = new THREE.WebGLRenderer({ antialias: !lowPower, alpha: true, powerPreference: lowPower ? 'low-power' : 'high-performance' });
    this.renderer.setPixelRatio(Math.min(window.devicePixelRatio || 1, lowPower ? 1 : 2));
    this.renderer.outputColorSpace = THREE.SRGBColorSpace;
    // Khronos PBR Neutral keeps base colours (the customer's print) close to sRGB, unlike ACES which shifts hues.
    this.renderer.toneMapping = THREE.NeutralToneMapping;
    this.renderer.toneMappingExposure = 1;
    host.appendChild(this.renderer.domElement);
    this.renderer.domElement.addEventListener('webglcontextlost', this.handleContextLost);

    this.pmrem = new THREE.PMREMGenerator(this.renderer);
    this.scene.environment = this.pmrem.fromScene(new RoomEnvironment(), 0.04).texture;
    const key = new THREE.DirectionalLight(0xffffff, 1.1);
    key.position.set(1.5, 2, 2.5);
    const rim = new THREE.DirectionalLight(0xb9a6ff, 0.5);
    rim.position.set(-2, 1, -2);
    this.scene.add(key, rim, new THREE.AmbientLight(0xffffff, 0.25), this.root);

    this.camera.position.copy(VIEWS.front);
    this.controls = new OrbitControls(this.camera, this.renderer.domElement);
    this.controls.target.copy(TARGET);
    this.controls.enableDamping = true;
    this.controls.dampingFactor = 0.08;
    this.controls.enablePan = false;
    this.controls.minDistance = 0.9;
    this.controls.maxDistance = 3.5;
    this.controls.addEventListener('change', this.invalidate);

    this.renderer.setAnimationLoop(this.loop);
    this.resize();
  }

  invalidate = (): void => {
    this.needsRender = true;
  };

  private handleContextLost = (e: Event): void => {
    e.preventDefault();
    this.renderer.setAnimationLoop(null);
    this.onContextLost();
  };

  private loop = (time: number): void => {
    if (this.tween) {
      const k = Math.min(1, (time - this.tween.start) / 450);
      const ease = 1 - Math.pow(1 - k, 3);
      // Interpolate on the sphere so the camera orbits instead of cutting through the model.
      const from = this.tween.from.clone().normalize();
      const to = this.tween.to.clone().normalize();
      const dir = from.lerp(to, ease).normalize();
      if (dir.lengthSq() < 1e-6) dir.set(1, 0, 0);
      const r = THREE.MathUtils.lerp(this.tween.from.length(), this.tween.to.length(), ease);
      this.camera.position.copy(dir.multiplyScalar(r));
      if (k >= 1) this.tween = null;
      this.needsRender = true;
    }
    const moved = this.controls.update();
    if (this.needsRender || moved) {
      this.needsRender = false;
      this.renderer.render(this.scene, this.camera);
    }
  };

  resize(): void {
    const w = Math.max(1, this.host.clientWidth);
    const h = Math.max(1, this.host.clientHeight);
    this.renderer.setSize(w, h);
    this.camera.aspect = w / h;
    this.camera.updateProjectionMatrix();
    this.invalidate();
  }

  /**
   * Mug: exact cylindrical geometry, so the wrap print is placed precisely. 11 oz mug: Ø 82 mm, 95 mm high;
   * the print area is centred opposite the handle.
   */
  useMug(zones: Zone[]): void {
    this.clearModel();
    const r = 0.041;
    const height = 0.095;
    const ceramic = new THREE.MeshPhysicalMaterial({ color: 0xffffff, roughness: 0.18, clearcoat: 1, clearcoatRoughness: 0.08 });
    const body = new THREE.Mesh(new THREE.CylinderGeometry(r, r * 0.97, height, 96, 1, true), ceramic);
    const inner = new THREE.Mesh(new THREE.CylinderGeometry(r * 0.94, r * 0.91, height * 0.98, 96, 1, true), new THREE.MeshPhysicalMaterial({ color: 0xffffff, roughness: 0.2, side: THREE.BackSide }));
    const bottom = new THREE.Mesh(new THREE.CircleGeometry(r * 0.97, 96), ceramic);
    bottom.rotation.x = Math.PI / 2;
    bottom.position.y = -height / 2;
    const rim = new THREE.Mesh(new THREE.TorusGeometry(r * 0.97, r * 0.03, 12, 96), ceramic);
    rim.rotation.x = Math.PI / 2;
    rim.position.y = height / 2;
    const handle = new THREE.Mesh(new THREE.TorusGeometry(0.026, 0.0065, 24, 64, Math.PI * 1.15), ceramic);
    handle.rotation.z = -Math.PI * 0.575;
    handle.position.set(-r - 0.006, 0.002, 0);
    const mug = new THREE.Group();
    mug.add(body, inner, bottom, rim, handle);
    mug.scale.setScalar(7); // Same on-screen size as the garments.
    this.root.add(mug);
    this.fabric = [body, bottom, rim, handle];

    const circumference = 2 * Math.PI * r * 1000;
    for (const zone of zones.filter((z) => z.placement === 'wrap')) {
      const arc = Math.min(0.98, zone.width_mm / circumference) * Math.PI * 2;
      const printHeight = Math.min(height, zone.height_mm / 1000);
      // three.js cylinders start at +z (theta 0) and turn towards +x: centring the arc on theta 0 puts the
      // print on the front with its left edge on the left, as on the flat print file.
      const geometry = new THREE.CylinderGeometry(r * 1.002, r * 0.972, printHeight, 96, 1, true, -arc / 2, arc);
      this.addSurface(zone.id, geometry, body);
    }
    this.applyColor();
  }

  setAutoRotate(on: boolean): void {
    this.controls.autoRotate = on;
    this.controls.autoRotateSpeed = 3;
    this.invalidate();
  }

  /** Stylised shirt used only when a T-shirt has neither product photos nor a real 3D model. */
  useBuiltInShirt(zones: Zone[]): void {
    this.clearModel();
    const shirt = createTshirt(this.normalMap);
    this.root.add(shirt);
    this.fabric = [shirt];
    shirt.updateMatrixWorld(true);
    for (const zone of zones) {
      const p = placementFor(zone);
      if (!p) continue;
      const size = new THREE.Vector3(zone.width_mm * p.scale, zone.height_mm * p.scale, 0.35);
      const geometry = new DecalGeometry(shirt, p.position, p.rotation, size);
      this.addSurface(zone.id, geometry, null);
    }
    this.applyColor();
  }

  /**
   * Real product model (merchant GLB or generated by AI from the product photos).
   * A zone with a mesh named after it uses that mesh's UVs; any other zone is projected onto the model
   * from its view direction, aligned with the product silhouette detected on that view's photo.
   * `photoBoxes`: product bounding box in each zone's photo, and the print area on it (fractions).
   */
  async loadModel(url: string, zones: Zone[], photoBoxes: Record<string, { x: number; y: number; w: number; h: number }> = {}): Promise<boolean> {
    let gltf;
    try {
      gltf = await new GLTFLoader().loadAsync(url);
    } catch {
      return false;
    }
    if (this.disposed) return false;
    this.clearModel();
    const model = gltf.scene;
    const box = new THREE.Box3().setFromObject(model);
    const sizeV = box.getSize(new THREE.Vector3());
    const scale = 0.8 / Math.max(sizeV.y, sizeV.x, 1e-3);
    model.scale.setScalar(scale);
    model.position.copy(box.getCenter(new THREE.Vector3()).multiplyScalar(-scale));
    this.root.add(model);
    model.updateMatrixWorld(true);

    const meshes: THREE.Mesh[] = [];
    model.traverse((obj) => {
      if ((obj as THREE.Mesh).isMesh) meshes.push(obj as THREE.Mesh);
    });
    const named = meshes.filter((m) => m.name.toLowerCase().startsWith('podstudio_fabric'));
    // AI-generated models have no naming convention: the whole model is the product and gets the colour.
    this.fabric = named.length ? named : meshes;
    const projectionTarget = largestMesh(this.fabric.length ? this.fabric : meshes);
    const bounds = new THREE.Box3().setFromObject(model);

    for (const zone of zones) {
      const target = model.getObjectByName(zone.mesh || `podstudio_zone_${zone.id}`) as THREE.Mesh | undefined;
      if (target?.isMesh) {
        this.addSurface(zone.id, target.geometry, target);
      } else if (projectionTarget) {
        const decal = projectionFor(zone, bounds, photoBoxes[zone.id]);
        if (decal) this.addSurface(zone.id, new DecalGeometry(projectionTarget, decal.position, decal.rotation, decal.size), null);
      }
    }
    this.applyColor();
    return true;
  }

  private addSurface(zoneId: string, geometry: THREE.BufferGeometry, parent: THREE.Mesh | null): void {
    const material = new THREE.MeshStandardMaterial({
      transparent: true,
      depthWrite: false,
      polygonOffset: true,
      polygonOffsetFactor: -4,
      roughness: 0.88,
      normalMap: this.normalMap,
      normalScale: new THREE.Vector2(0.2, 0.2),
      // Kept visible (opacity 0 when empty) so the surface can be picked for direct 3D editing.
      opacity: 0,
    });
    const mesh = new THREE.Mesh(geometry, material);
    mesh.renderOrder = 2;
    mesh.userData.zoneId = zoneId;
    (parent ?? this.root).add(mesh);
    this.surfaces.set(zoneId, { material, mesh });
  }

  /**
   * What is under the pointer: the print area and the position on it (0..1 from the top-left), read from
   * the surface's UVs. Used to select and drag elements directly on the 3D model.
   */
  hitTest(clientX: number, clientY: number, onlyZone?: string): { zoneId: string; u: number; v: number } | null {
    const rect = this.renderer.domElement.getBoundingClientRect();
    const ndc = new THREE.Vector2(((clientX - rect.left) / rect.width) * 2 - 1, -((clientY - rect.top) / rect.height) * 2 + 1);
    this.raycaster.setFromCamera(ndc, this.camera);
    const meshes = [...this.surfaces.entries()].filter(([id]) => !onlyZone || id === onlyZone).map(([, s]) => s.mesh);
    const hit = this.raycaster.intersectObjects(meshes, false)[0];
    if (!hit?.uv) return null;
    return { zoneId: hit.object.userData.zoneId as string, u: hit.uv.x, v: 1 - hit.uv.y };
  }

  setControlsEnabled(enabled: boolean): void {
    this.controls.enabled = enabled;
  }

  updateTexture(zoneId: string, canvas: HTMLCanvasElement | null): void {
    const surface = this.surfaces.get(zoneId);
    if (!surface) return;
    surface.material.map?.dispose();
    if (canvas) {
      const tex = new THREE.CanvasTexture(canvas);
      tex.colorSpace = THREE.SRGBColorSpace;
      tex.anisotropy = Math.min(8, this.renderer.capabilities.getMaxAnisotropy());
      surface.material.map = tex;
      surface.material.opacity = 1;
    } else {
      surface.material.map = null;
      surface.material.opacity = 0;
    }
    surface.material.needsUpdate = true;
    this.invalidate();
  }

  hasSurface(zoneId: string): boolean {
    return this.surfaces.has(zoneId);
  }

  setColor(hex: string): void {
    this.color = hex;
    this.applyColor();
  }

  private applyColor(): void {
    for (const mesh of this.fabric) {
      const mats = Array.isArray(mesh.material) ? mesh.material : [mesh.material];
      for (const m of mats) (m as THREE.MeshStandardMaterial).color?.set(this.color);
    }
    this.invalidate();
  }

  setView(view: ViewName | 'reset'): void {
    const to = (view === 'reset' ? VIEWS.front : VIEWS[view]).clone();
    this.controls.target.copy(TARGET);
    this.tween = { from: this.camera.position.clone(), to, start: performance.now() };
  }

  /** Square PNG of the front view for the cart, order and admin previews. */
  async capture(size: number, view: ViewName = 'front'): Promise<Blob | null> {
    const prevSize = this.renderer.getSize(new THREE.Vector2());
    const prevRatio = this.renderer.getPixelRatio();
    const prevPos = this.camera.position.clone();
    const prevAspect = this.camera.aspect;
    const prevBg = this.scene.background;

    this.renderer.setPixelRatio(1);
    this.renderer.setSize(size, size, false);
    this.camera.aspect = 1;
    this.camera.position.copy(VIEWS[view]);
    this.camera.lookAt(TARGET);
    this.camera.updateProjectionMatrix();
    this.scene.background = new THREE.Color('#f3f2f7');
    this.renderer.render(this.scene, this.camera);
    // Read synchronously, before the browser may clear the drawing buffer.
    const dataUrl = this.renderer.domElement.toDataURL('image/png');

    this.scene.background = prevBg;
    this.renderer.setPixelRatio(prevRatio);
    this.renderer.setSize(prevSize.x, prevSize.y, true);
    this.camera.aspect = prevAspect;
    this.camera.position.copy(prevPos);
    this.camera.updateProjectionMatrix();
    this.invalidate();

    try {
      return await (await fetch(dataUrl)).blob();
    } catch {
      return null;
    }
  }

  private clearModel(): void {
    for (const s of this.surfaces.values()) {
      s.material.map?.dispose();
      s.material.dispose();
      s.mesh.removeFromParent();
    }
    this.surfaces.clear();
    disposeTree(this.root, this.normalMap);
    this.root.clear();
    this.fabric = [];
  }

  dispose(): void {
    this.disposed = true;
    this.renderer.setAnimationLoop(null);
    this.renderer.domElement.removeEventListener('webglcontextlost', this.handleContextLost);
    this.controls.removeEventListener('change', this.invalidate);
    this.controls.dispose();
    this.clearModel();
    this.normalMap.dispose();
    this.scene.environment?.dispose();
    this.pmrem.dispose();
    this.renderer.dispose();
    this.renderer.domElement.remove();
  }
}

function largestMesh(meshes: THREE.Mesh[]): THREE.Mesh | null {
  let best: THREE.Mesh | null = null;
  let bestVolume = -1;
  for (const m of meshes) {
    const s = new THREE.Box3().setFromObject(m).getSize(new THREE.Vector3());
    const v = s.x * s.y * s.z;
    if (v > bestVolume) {
      bestVolume = v;
      best = m;
    }
  }
  return best;
}

/**
 * Projector box for a zone on an arbitrary model. The print area's position inside the product
 * silhouette on the photo is mapped to the same relative position on the model's bounding box,
 * seen from the zone's view direction. The box only spans the half of the model facing that view,
 * so the print never bleeds through to the opposite side.
 */
export function projectionFor(
  zone: Zone,
  bounds: THREE.Box3,
  productBox: { x: number; y: number; w: number; h: number } | undefined,
): { position: THREE.Vector3; rotation: THREE.Euler; size: THREE.Vector3 } | null {
  const area = zone.area ?? { x: 0.25, y: 0.2, w: 0.5, h: 0.6 };
  const pb = productBox ?? { x: 0, y: 0, w: 1, h: 1 };
  const min = bounds.min;
  const max = bounds.max;
  const size = bounds.getSize(new THREE.Vector3());
  const center = bounds.getCenter(new THREE.Vector3());
  // Print area centre relative to the product silhouette (0..1, left→right, top→bottom on the photo).
  const u = (area.x + area.w / 2 - pb.x) / pb.w;
  const v = (area.y + area.h / 2 - pb.y) / pb.h;
  const fw = area.w / pb.w; // print width as a fraction of the product width on the photo
  const aspect = zone.height_mm / zone.width_mm;
  const y = max.y - v * size.y;

  // On a real model, a sleeve view is a side photo: project it from that side.
  const placement = zone.placement === 'left_sleeve' ? 'left' : zone.placement === 'right_sleeve' ? 'right' : zone.placement;
  switch (placement) {
    case 'front': {
      const w = fw * size.x;
      return { position: new THREE.Vector3(min.x + u * size.x, y, center.z + size.z / 4), rotation: new THREE.Euler(0, 0, 0), size: new THREE.Vector3(w, w * aspect, size.z / 2) };
    }
    case 'back': {
      const w = fw * size.x;
      return { position: new THREE.Vector3(max.x - u * size.x, y, center.z - size.z / 4), rotation: new THREE.Euler(0, Math.PI, 0), size: new THREE.Vector3(w, w * aspect, size.z / 2) };
    }
    case 'left': {
      const w = fw * size.z;
      return { position: new THREE.Vector3(center.x + size.x / 4, y, max.z - u * size.z), rotation: new THREE.Euler(0, Math.PI / 2, 0), size: new THREE.Vector3(w, w * aspect, size.x / 2) };
    }
    case 'right': {
      const w = fw * size.z;
      return { position: new THREE.Vector3(center.x - size.x / 4, y, min.z + u * size.z), rotation: new THREE.Euler(0, -Math.PI / 2, 0), size: new THREE.Vector3(w, w * aspect, size.x / 2) };
    }
    case 'top': {
      const w = fw * size.x;
      return { position: new THREE.Vector3(min.x + u * size.x, center.y + size.y / 4, min.z + v * size.z), rotation: new THREE.Euler(-Math.PI / 2, 0, 0), size: new THREE.Vector3(w, w * aspect, size.y / 2) };
    }
    default:
      return null;
  }
}

function disposeTree(obj: THREE.Object3D, keep: THREE.Texture): void {
  obj.traverse((o) => {
    const mesh = o as THREE.Mesh;
    if (!mesh.isMesh) return;
    mesh.geometry?.dispose();
    const mats = Array.isArray(mesh.material) ? mesh.material : [mesh.material];
    for (const m of mats) {
      for (const value of Object.values(m)) {
        if (value instanceof THREE.Texture && value !== keep) value.dispose();
      }
      m.dispose();
    }
  });
}
