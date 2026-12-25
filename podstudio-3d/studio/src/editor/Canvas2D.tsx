import { useEffect, useMemo, useRef, useState } from 'react';
import Konva from 'konva';
import { Arrow, Ellipse, Group, Image as KImage, Layer, Line, Path, Rect, Shape, Stage, Text, TextPath, Transformer } from 'react-konva';
import { filteredImage, iconPath, iconsLoaded, loadIcons } from '../render/library';
import { activeObjects, activeZoneConfig, garmentColor, useStudio } from '../store';
import type { DesignObject, DrawingObject, EmojiObject, IconObject, ImageObject, TextObject } from '../types';
import { uid } from '../geometry';
import { baseConfig, drawingConfig, iconConfig, imageCrop, isCurved, lineConfig, maskClip, qrScene, shapeStyle, starPoints, textLayers, trianglePoints } from '../render/nodes';
import { cachedImage, loadImage } from '../render/assets';
import { loadProductPhoto, tintedPhoto, type ProductPhoto } from '../render/photo';
import { useOtherSides } from '../viewer/useOtherSides';
import { emojiImage, loadEmojiImage } from '../render/emoji';
import { t } from '../i18n';
import { Icon } from '../ui/Icon';

const PADDING = 56;
const SNAP_PX = 6;

function useContainerSize(ref: React.RefObject<HTMLDivElement>) {
  const [size, setSize] = useState({ width: 0, height: 0 });
  useEffect(() => {
    const el = ref.current;
    if (!el) return;
    const ro = new ResizeObserver(([entry]) => {
      setSize({ width: Math.floor(entry.contentRect.width), height: Math.floor(entry.contentRect.height) });
    });
    ro.observe(el);
    return () => ro.disconnect();
  }, [ref]);
  return size;
}

function useProductPhoto(url: string | undefined): ProductPhoto | null {
  const [photo, setPhoto] = useState<ProductPhoto | null>(null);
  useEffect(() => {
    setPhoto(null);
    if (!url) return;
    let alive = true;
    loadProductPhoto(url).then((p) => alive && setPhoto(p), () => undefined);
    return () => {
      alive = false;
    };
  }, [url]);
  return photo;
}

function DesignImage({ o, s, common }: { o: ImageObject; s: number; common: Record<string, unknown> }) {
  const assets = useStudio((st) => st.assets);
  const [img, setImg] = useState<HTMLImageElement | undefined>(() => cachedImage(o.fileId));
  useEffect(() => {
    const asset = assets[o.fileId];
    if (!asset) return;
    let alive = true;
    loadImage(asset).then((i) => alive && setImg(i), () => undefined);
    return () => {
      alive = false;
    };
  }, [o.fileId, assets]);
  if (!img) return <Rect {...common} width={o.width * s} height={o.height * s} fill="rgba(127,127,127,0.25)" />;
  return (
    <Group {...common} clipFunc={maskClip(o, s)}>
      <KImage image={filteredImage(img, o)} width={o.width * s} height={o.height * s} crop={imageCrop(o, { width: img.naturalWidth, height: img.naturalHeight })} />
    </Group>
  );
}

function DesignIcon({ o, s, common }: { o: IconObject; s: number; common: Record<string, unknown> }) {
  const [ready, setReady] = useState(iconsLoaded());
  useEffect(() => {
    if (!ready) loadIcons().then(() => setReady(true), () => undefined);
  }, [ready]);
  const data = ready ? iconPath(o.iconStyle, o.icon) : null;
  return (
    <Group {...common}>
      <Rect width={o.width * s} height={o.height * s} fill="transparent" />
      {data && <Path {...iconConfig(o, s, data)} listening={false} />}
    </Group>
  );
}

function DesignEmoji({ o, s, common }: { o: EmojiObject; s: number; common: Record<string, unknown> }) {
  const [img, setImg] = useState<HTMLImageElement | null>(() => emojiImage(o.emoji, o.emojiStyle));
  useEffect(() => {
    let alive = true;
    loadEmojiImage(o.emoji, o.emojiStyle).then((i) => alive && setImg(i));
    return () => {
      alive = false;
    };
  }, [o.emoji, o.emojiStyle]);
  return (
    <Group {...common}>
      <Rect width={o.width * s} height={o.height * s} fill="transparent" />
      {img && <KImage image={img} width={o.width * s} height={o.height * s} listening={false} />}
    </Group>
  );
}

/** `reserveRight`: width (px) kept free on the right for the floating 3D preview. */
export function Canvas2D({ reserveRight = 0 }: { reserveRight?: number }) {
  const wrapRef = useRef<HTMLDivElement>(null);
  const stageRef = useRef<Konva.Stage>(null);
  const contentRef = useRef<Konva.Group>(null);
  const trRef = useRef<Konva.Transformer>(null);
  const size = useContainerSize(wrapRef);

  const zone = useStudio(activeZoneConfig);
  const objects = useStudio(activeObjects);
  const selection = useStudio((s) => s.selection);
  const select = useStudio((s) => s.select);
  const updateObjects = useStudio((s) => s.updateObjects);
  const color = useStudio(garmentColor);
  const showGrid = useStudio((s) => s.showGrid);
  const toggleGrid = useStudio((s) => s.toggleGrid);
  const toggleAreas = useStudio((s) => s.toggleAreas);
  const toggleRealism = useStudio((s) => s.toggleRealism);
  const tool = useStudio((s) => s.tool);
  const drawColor = useStudio((s) => s.drawColor);
  const drawWidth = useStudio((s) => s.drawWidth);

  const [zoom, setZoom] = useState(1);
  const [guides, setGuides] = useState<{ v: number[]; h: number[] }>({ v: [], h: [] });
  const [editing, setEditing] = useState<string | null>(null);

  const showAreas = useStudio((s) => s.showAreas);
  const realism = useStudio((s) => s.realism);
  const tintPhotos = useStudio((s) => s.boot.config.tintPhotos);
  const photo = useProductPhoto(zone?.photo?.url);
  const tinted = useMemo(() => (photo ? tintedPhoto(photo, tintPhotos ? color : null) : null), [photo, color, tintPhotos]);
  const otherSides = useOtherSides(zone, photo);

  const zw = zone?.width_mm ?? 100;
  const zh = zone?.height_mm ?? 100;
  const usableWidth = size.width - reserveRight;

  // Photo mode: the customer works on the real product photo; the print area is placed on it.
  // Fallback (no photo configured): a board the size of the print area.
  let s: number;
  let ox: number;
  let oy: number;
  let photoRect: { x: number; y: number; w: number; h: number } | null = null;
  if (photo && zone?.area) {
    // Frame the product itself (its silhouette's bounding box), not the whole photo with its background.
    const b = photo.bbox;
    const k = Math.max(0.05, Math.min((usableWidth - PADDING * 2) / (photo.width * b.w), (size.height - PADDING * 1.2) / (photo.height * b.h))) * zoom;
    const cx = (b.x + b.w / 2) * photo.width * k;
    const cy = (b.y + b.h / 2) * photo.height * k;
    photoRect = { x: usableWidth / 2 - cx, y: size.height / 2 - cy, w: photo.width * k, h: photo.height * k };
    s = (zone.area.w * photoRect.w) / zw;
    ox = photoRect.x + zone.area.x * photoRect.w;
    oy = photoRect.y + zone.area.y * photoRect.h;
  } else {
    const fit = Math.max(0.1, Math.min((usableWidth - PADDING * 2) / zw, (size.height - PADDING * 2) / zh));
    s = fit * zoom;
    ox = (usableWidth - zw * s) / 2;
    oy = (size.height - zh * s) / 2;
  }

  useEffect(() => setZoom(1), [zone?.id]);

  // Attach the transformer to the selected, unlocked nodes.
  useEffect(() => {
    const tr = trRef.current;
    const group = contentRef.current;
    if (!tr || !group) return;
    const locked = new Set(objects.filter((o) => o.locked).map((o) => o.id));
    const nodes = selection
      .filter((id) => !locked.has(id) && id !== editing)
      .map((id) => group.findOne<Konva.Node>('#' + id))
      .filter((n): n is Konva.Node => Boolean(n));
    tr.nodes(nodes);
    tr.getLayer()?.batchDraw();
  }, [selection, objects, editing, s]);

  const selectedTypes = useMemo(() => new Set(objects.filter((o) => selection.includes(o.id)).map((o) => o.type)), [objects, selection]);
  const onlyText = selectedTypes.size === 1 && selectedTypes.has('text');

  function onSelect(e: Konva.KonvaEventObject<MouseEvent | TouchEvent>, id: string) {
    e.cancelBubble = true;
    const shift = 'shiftKey' in e.evt && (e.evt.shiftKey || e.evt.metaKey || e.evt.ctrlKey);
    if (shift) {
      select(selection.includes(id) ? selection.filter((x) => x !== id) : [...selection, id]);
    } else if (!selection.includes(id)) {
      select([id]);
    }
  }

  function onDragMove(e: Konva.KonvaEventObject<DragEvent>) {
    if (selection.length > 1) return;
    const node = e.target;
    const group = contentRef.current;
    if (!group) return;
    const box = node.getClientRect({ relativeTo: group });
    const v: number[] = [];
    const h: number[] = [];
    // Snap to the print area and to the edges and centres of every other element (smart guides).
    const targetsX = [0, (zw * s) / 2, zw * s];
    const targetsY = [0, (zh * s) / 2, zh * s];
    for (const other of group.find('.design-object')) {
      if (other === node || selection.includes(other.id())) continue;
      const r = other.getClientRect({ relativeTo: group });
      targetsX.push(r.x, r.x + r.width / 2, r.x + r.width);
      targetsY.push(r.y, r.y + r.height / 2, r.y + r.height);
    }
    const edgesX = [box.x, box.x + box.width / 2, box.x + box.width];
    const edgesY = [box.y, box.y + box.height / 2, box.y + box.height];
    let dx = 0;
    let dy = 0;
    for (const tx of targetsX) for (const ex of edgesX) if (!dx && Math.abs(tx - ex) < SNAP_PX) { dx = tx - ex; v.push(tx); }
    for (const ty of targetsY) for (const ey of edgesY) if (!dy && Math.abs(ty - ey) < SNAP_PX) { dy = ty - ey; h.push(ty); }
    if (dx || dy) node.position({ x: node.x() + dx, y: node.y() + dy });
    setGuides({ v, h });
  }

  function onDragEnd() {
    setGuides({ v: [], h: [] });
    const group = contentRef.current;
    if (!group) return;
    const patches: Record<string, Partial<DesignObject>> = {};
    for (const id of selection) {
      const n = group.findOne<Konva.Node>('#' + id);
      if (n) patches[id] = { x: round(n.x() / s), y: round(n.y() / s) };
    }
    updateObjects(patches, 'drag');
  }

  function onTransformEnd(e: Konva.KonvaEventObject<Event>, o: DesignObject) {
    const node = e.target;
    const sx = Math.abs(node.scaleX());
    const sy = Math.abs(node.scaleY());
    const patch: Partial<DesignObject> = { x: round(node.x() / s), y: round(node.y() / s), rotation: round(node.rotation()) };
    if (o.type === 'text') {
      const uniform = Math.abs(sx - sy) < 0.01;
      (patch as Partial<TextObject>).width = round(Math.max(2, o.width * sx));
      if (uniform) (patch as Partial<TextObject>).fontSize = round(Math.max(1, o.fontSize * sy));
    } else {
      patch.width = round(Math.max(0.5, o.width * sx));
      patch.height = round(Math.max(0.5, o.height * sy));
    }
    node.scale({ x: o.flipX ? -1 : 1, y: o.flipY ? -1 : 1 });
    updateObjects({ [o.id]: patch }, 'transform');
  }

  function onStageDown(e: Konva.KonvaEventObject<MouseEvent | TouchEvent>) {
    const target = e.target;
    if (target === target.getStage() || target.hasName('board')) select([]);
  }

  function onWheel(e: Konva.KonvaEventObject<WheelEvent>) {
    if (!e.evt.ctrlKey && !e.evt.metaKey) return;
    e.evt.preventDefault();
    setZoom((z) => clampZoom(z * (e.evt.deltaY > 0 ? 0.9 : 1.1)));
  }

  const editingObj = editing ? (objects.find((o) => o.id === editing) as TextObject | undefined) : undefined;

  // Freehand drawing: points collected in zone millimetres, turned into a "drawing" object on release.
  const [stroke, setStroke] = useState<number[] | null>(null);
  const toMm = (e: Konva.KonvaEventObject<MouseEvent | TouchEvent>) => {
    const p = e.target.getStage()!.getPointerPosition()!;
    return [(p.x - ox) / s, (p.y - oy) / s];
  };
  const drawStart = (e: Konva.KonvaEventObject<MouseEvent | TouchEvent>) => setStroke(toMm(e));
  const drawMove = (e: Konva.KonvaEventObject<MouseEvent | TouchEvent>) => {
    if (!stroke) return;
    const [x, y] = toMm(e);
    const lx = stroke[stroke.length - 2];
    const ly = stroke[stroke.length - 1];
    if (Math.hypot(x - lx, y - ly) > 0.6 / Math.max(0.3, s / 3)) setStroke([...stroke, x, y]);
  };
  const drawEnd = () => {
    if (stroke && stroke.length >= 4) {
      const xs = stroke.filter((_, i) => i % 2 === 0);
      const ys = stroke.filter((_, i) => i % 2 === 1);
      const pad = drawWidth / 2;
      const x0 = Math.min(...xs) - pad;
      const y0 = Math.min(...ys) - pad;
      const w = Math.max(1, Math.max(...xs) + pad - x0);
      const h = Math.max(1, Math.max(...ys) + pad - y0);
      const points = stroke.slice(0, 8000).map((v, i) => Math.round(((i % 2 === 0 ? v - x0 : v - y0) / (i % 2 === 0 ? w : h)) * 10000) / 10000);
      useStudio.getState().addObject({ id: uid(), type: 'drawing', name: '', x: x0 + w / 2, y: y0 + h / 2, width: w, height: h, rotation: 0, opacity: 1, visible: true, locked: false, flipX: false, flipY: false, points, stroke: drawColor, strokeWidth: drawWidth } as DrawingObject);
      useStudio.getState().select([]);
    }
    setStroke(null);
  };

  return (
    <div className="ps-canvas" ref={wrapRef}>
      {size.width > 0 && zone && (
        <Stage ref={stageRef} width={size.width} height={size.height} onMouseDown={onStageDown} onTouchStart={onStageDown} onWheel={onWheel}>
          <Layer listening={true}>
            <Rect name="board" x={0} y={0} width={size.width} height={size.height} fill="transparent" />
            {photoRect && tinted ? (
              <KImage name="board" image={tinted} x={photoRect.x} y={photoRect.y} width={photoRect.w} height={photoRect.h} />
            ) : (
              <Rect name="board" x={ox} y={oy} width={zw * s} height={zh * s} fill={color} shadowColor="#000" shadowOpacity={0.25} shadowBlur={24} cornerRadius={2} />
            )}
            {showGrid && <Grid ox={ox} oy={oy} w={zw} h={zh} s={s} />}
          </Layer>
          <Layer>
            {/* Designs of the other sides that wrap onto this photo (not editable here). */}
            {photoRect && otherSides && <KImage image={otherSides} {...photoRect} width={photoRect.w} height={photoRect.h} listening={false} />}
            <Group ref={contentRef} x={ox} y={oy}>
              {objects.map((o) => {
                const draggable = !o.locked && editing !== o.id;
                const common = {
                  ...baseConfig(o, s),
                  draggable,
                  onMouseDown: (e: Konva.KonvaEventObject<MouseEvent>) => onSelect(e, o.id),
                  onTap: (e: Konva.KonvaEventObject<TouchEvent>) => onSelect(e, o.id),
                  onDragMove,
                  onDragEnd,
                  onTransformEnd: (e: Konva.KonvaEventObject<Event>) => onTransformEnd(e, o),
                };
                switch (o.type) {
                  case 'text':
                    return (
                      <Group
                        key={o.id}
                        {...common}
                        opacity={editing === o.id ? 0 : o.opacity}
                        onDblClick={() => !o.locked && !isCurved(o) && setEditing(o.id)}
                        onDblTap={() => !o.locked && !isCurved(o) && setEditing(o.id)}
                      >
                        {/* Invisible hit area so thin letters are easy to grab. */}
                        <Rect width={o.width * s} height={o.height * s} fill="transparent" />
                        {textLayers(o, s).map((layer, i) =>
                          layer.kind === 'path' ? <TextPath key={i} {...layer.props} listening={false} /> : <Text key={i} {...layer.props} listening={false} />,
                        )}
                      </Group>
                    );
                  case 'image':
                    return <DesignImage key={o.id} o={o} s={s} common={common} />;
                  case 'emoji':
                    return <DesignEmoji key={o.id} o={o} s={s} common={common} />;
                  case 'icon':
                    return <DesignIcon key={o.id} o={o} s={s} common={common} />;
                  case 'line':
                  case 'arrow':
                  case 'drawing': {
                    const props = o.type === 'drawing' ? drawingConfig(o, s) : lineConfig(o, s);
                    const Node = o.type === 'arrow' ? Arrow : Line;
                    return (
                      <Group key={o.id} {...common}>
                        {/* Generous hit area: thin strokes are otherwise hard to grab. */}
                        <Rect width={o.width * s} height={o.height * s} fill="transparent" />
                        <Node {...props} listening={false} />
                      </Group>
                    );
                  }
                  case 'qr':
                    return <Shape key={o.id} {...common} width={o.width * s} height={o.height * s} sceneFunc={qrScene(o, s)} hitFunc={(ctx, shape) => { ctx.beginPath(); ctx.rect(0, 0, o.width * s, o.height * s); ctx.fillStrokeShape(shape); }} />;
                  case 'rect':
                    return <Rect key={o.id} {...common} {...shapeStyle(o, s)} width={o.width * s} height={o.height * s} cornerRadius={(o.cornerRadius ?? 0) * s} />;
                  case 'ellipse':
                    return <Ellipse key={o.id} {...common} {...shapeStyle(o, s)} radiusX={(o.width * s) / 2} radiusY={(o.height * s) / 2} />;
                  case 'triangle':
                    return <Line key={o.id} {...common} {...shapeStyle(o, s)} points={trianglePoints(o.width * s, o.height * s)} closed />;
                  case 'star':
                    return <Line key={o.id} {...common} {...shapeStyle(o, s)} points={starPoints(o.width * s, o.height * s, o.numPoints ?? 5, o.innerRatio ?? 0.5)} closed />;
                }
              })}
            </Group>
            {photoRect && photo && realism && (
              <>
                {/* Fabric folds shade the print (only where ink is), then the print is clipped to the product. */}
                <KImage image={photo.shadow} {...photoRect} width={photoRect.w} height={photoRect.h} listening={false} globalCompositeOperation="source-atop" />
                <KImage image={photo.highlight} {...photoRect} width={photoRect.w} height={photoRect.h} listening={false} globalCompositeOperation="source-atop" />
                <KImage image={photo.mask} {...photoRect} width={photoRect.w} height={photoRect.h} listening={false} globalCompositeOperation="destination-in" />
              </>
            )}
            <Transformer
              ref={trRef}
              rotationSnaps={[0, 45, 90, 135, 180, 225, 270, 315]}
              rotationSnapTolerance={4}
              keepRatio={!onlyText}
              enabledAnchors={onlyText ? ['top-left', 'top-right', 'bottom-left', 'bottom-right', 'middle-left', 'middle-right'] : undefined}
              flipEnabled={false}
              anchorSize={10}
              anchorCornerRadius={5}
              anchorStroke="#5E17EB"
              borderStroke="#5E17EB"
              anchorFill="#ffffff"
              boundBoxFunc={(oldBox, newBox) => (Math.abs(newBox.width) < 8 || Math.abs(newBox.height) < 8 ? oldBox : newBox)}
            />
          </Layer>
          <Layer listening={false}>
            {!photoRect && <Overlay ox={ox} oy={oy} w={zw * s} h={zh * s} W={size.width} H={size.height} />}
            {(showAreas || !photoRect) && <Rect x={ox} y={oy} width={zw * s} height={zh * s} stroke="#5E17EB" strokeWidth={1} dash={[6, 4]} opacity={photoRect ? 0.7 : 1} />}
            {stroke && <Line points={stroke.map((v, i) => (i % 2 === 0 ? ox + v * s : oy + v * s))} stroke={drawColor} strokeWidth={drawWidth * s} tension={0.45} lineCap="round" lineJoin="round" />}
            {guides.v.map((x) => (
              <Line key={'v' + x} points={[ox + x, 0, ox + x, size.height]} stroke="#ff2d87" strokeWidth={1} />
            ))}
            {guides.h.map((y) => (
              <Line key={'h' + y} points={[0, oy + y, size.width, oy + y]} stroke="#ff2d87" strokeWidth={1} />
            ))}
          </Layer>
          {tool === 'draw' && (
            <Layer>
              {/* Captures the pointer while drawing so elements are not dragged by mistake. */}
              <Rect x={0} y={0} width={size.width} height={size.height} fill="transparent" onMouseDown={drawStart} onTouchStart={drawStart} onMouseMove={drawMove} onTouchMove={drawMove} onMouseUp={drawEnd} onTouchEnd={drawEnd} onMouseLeave={drawEnd} />
            </Layer>
          )}
        </Stage>
      )}

      {editingObj && zone && (
        <InlineTextEditor
          o={editingObj}
          left={ox + (editingObj.x - editingObj.width / 2) * s}
          top={oy + (editingObj.y - editingObj.height / 2) * s}
          s={s}
          onDone={(text) => {
            if (text !== editingObj.text) updateObjects({ [editingObj.id]: { text } });
            setEditing(null);
          }}
        />
      )}

      <div className="ps-canvas__tools" role="toolbar">
        <button type="button" className={'ps-icon-btn' + (showGrid ? ' is-active' : '')} onClick={toggleGrid} title={t('grid')} aria-pressed={showGrid}>
          <Icon name="grid" />
        </button>
        <button type="button" className={'ps-icon-btn' + (showAreas ? ' is-active' : '')} onClick={toggleAreas} title={t('showAreas')} aria-pressed={showAreas}>
          <Icon name="frame" />
        </button>
        {photo && (
          <button type="button" className={'ps-icon-btn' + (realism ? ' is-active' : '')} onClick={toggleRealism} title={t('realism')} aria-pressed={realism}>
            <Icon name="sparkle" />
          </button>
        )}
        <button type="button" className="ps-icon-btn" onClick={() => setZoom((z) => clampZoom(z / 1.25))} title={t('zoomOut')}>
          <Icon name="minus" />
        </button>
        <button type="button" className="ps-chip" onClick={() => setZoom(1)} title={t('zoomFit')}>
          {Math.round(zoom * 100)}%
        </button>
        <button type="button" className="ps-icon-btn" onClick={() => setZoom((z) => clampZoom(z * 1.25))} title={t('zoomIn')}>
          <Icon name="plus" />
        </button>
      </div>
    </div>
  );
}

function InlineTextEditor({ o, left, top, s, onDone }: { o: TextObject; left: number; top: number; s: number; onDone: (text: string) => void }) {
  const ref = useRef<HTMLTextAreaElement>(null);
  const [value, setValue] = useState(o.text);
  useEffect(() => {
    ref.current?.focus();
    ref.current?.select();
  }, []);
  return (
    <textarea
      ref={ref}
      className="ps-inline-text"
      value={value}
      aria-label={t('text')}
      style={{
        left,
        top,
        width: o.width * s,
        minHeight: o.height * s,
        fontFamily: `"${o.fontFamily}", sans-serif`,
        fontSize: o.fontSize * s,
        fontWeight: o.fontStyle.includes('bold') ? 700 : 400,
        fontStyle: o.fontStyle.includes('italic') ? 'italic' : 'normal',
        textAlign: o.align,
        lineHeight: o.lineHeight,
        letterSpacing: o.letterSpacing * s,
        color: o.fill,
        transform: `rotate(${o.rotation}deg)`,
      }}
      onChange={(e) => setValue(e.target.value)}
      onBlur={() => onDone(value)}
      onKeyDown={(e) => {
        e.stopPropagation();
        if (e.key === 'Escape') onDone(o.text);
        if (e.key === 'Enter' && (e.ctrlKey || e.metaKey)) onDone(value);
      }}
    />
  );
}

function Grid({ ox, oy, w, h, s }: { ox: number; oy: number; w: number; h: number; s: number }) {
  const step = 10;
  const lines: JSX.Element[] = [];
  for (let x = step; x < w; x += step) lines.push(<Line key={'gx' + x} points={[ox + x * s, oy, ox + x * s, oy + h * s]} stroke="rgba(127,127,127,0.35)" strokeWidth={x % 50 === 0 ? 1 : 0.5} listening={false} />);
  for (let y = step; y < h; y += step) lines.push(<Line key={'gy' + y} points={[ox, oy + y * s, ox + w * s, oy + y * s]} stroke="rgba(127,127,127,0.35)" strokeWidth={y % 50 === 0 ? 1 : 0.5} listening={false} />);
  return <>{lines}</>;
}

/** Dims everything outside the printable area so cropped parts are obvious. */
function Overlay({ ox, oy, w, h, W, H }: { ox: number; oy: number; w: number; h: number; W: number; H: number }) {
  const fill = 'rgba(12, 10, 20, 0.55)';
  return (
    <>
      <Rect x={0} y={0} width={W} height={oy} fill={fill} />
      <Rect x={0} y={oy + h} width={W} height={H - oy - h} fill={fill} />
      <Rect x={0} y={oy} width={ox} height={h} fill={fill} />
      <Rect x={ox + w} y={oy} width={W - ox - w} height={h} fill={fill} />
    </>
  );
}

function round(n: number): number {
  return Math.round(n * 100) / 100;
}

function clampZoom(z: number): number {
  return Math.max(0.25, Math.min(6, z));
}
