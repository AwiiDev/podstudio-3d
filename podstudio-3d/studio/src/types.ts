// Design document schema v1. Mirrors includes/Designs/DesignDocument.php — keep both in sync.
// Units are millimetres in the zone's coordinate space; (x, y) is the CENTRE of the object.

export type ObjectType = 'text' | 'image' | 'rect' | 'ellipse' | 'triangle' | 'star' | 'line' | 'arrow' | 'icon' | 'qr' | 'drawing' | 'emoji';

export interface BaseObject {
  id: string;
  type: ObjectType;
  name: string;
  /** Objects sharing a group id are selected, moved and transformed together. */
  groupId?: string;
  x: number;
  y: number;
  width: number;
  height: number;
  rotation: number;
  opacity: number;
  visible: boolean;
  locked: boolean;
  flipX: boolean;
  flipY: boolean;
}

export type FontStyle = 'normal' | 'bold' | 'italic' | 'italic bold';
export type Align = 'left' | 'center' | 'right';

export type CurveStyle = 'none' | 'arc' | 'circle' | 'wave';
export type TextEffect = 'none' | 'shadow' | 'extrude' | 'longShadow' | 'glow' | 'neon' | 'outline2';

export interface TextObject extends BaseObject {
  type: 'text';
  text: string;
  fontFamily: string;
  fontSize: number;
  fontStyle: FontStyle;
  align: Align;
  letterSpacing: number;
  lineHeight: number;
  fill: string;
  stroke: string;
  strokeWidth: number;
  /** Curved text: style and strength (-100..100; the sign flips the arc/wave). */
  curveStyle?: CurveStyle;
  curve?: number;
  /** Decorative effect drawn under the text; size in mm, angle in degrees. */
  effect?: TextEffect;
  effectColor?: string;
  effectSize?: number;
  effectAngle?: number;
  /** Linear gradient from `fill` to `gradientTo` ('' = solid fill). */
  gradientTo?: string;
  gradientAngle?: number;
}

export interface Crop {
  x: number;
  y: number;
  width: number;
  height: number;
}

export type ImageFilter = 'none' | 'grayscale' | 'sepia' | 'invert' | 'duotone';
export type ImageMask = 'none' | 'circle' | 'rounded' | 'heart' | 'star' | 'hexagon' | 'arch';

export interface ImageObject extends BaseObject {
  type: 'image';
  fileId: string;
  crop: Crop | null;
  filter?: ImageFilter;
  /** Duotone colours: shadows → highlights. */
  filterColor1?: string;
  filterColor2?: string;
  brightness?: number; // -100..100
  contrast?: number; // -100..100
  mask?: ImageMask;
}

/** Vector icon from the bundled Tabler set (MIT), drawn in a 24×24 box scaled to width × height. */
export interface IconObject extends BaseObject {
  type: 'icon';
  icon: string;
  iconStyle: 'outline' | 'filled';
  fill: string;
  strokeWidth: number; // in icon units (24-unit box), outline style only
}

/** Fluent Emoji from the merchant's library: 3D picture or flat vector drawing. */
export interface EmojiObject extends BaseObject {
  type: 'emoji';
  emoji: string;
  emojiStyle: '3d' | 'flat';
}

export interface QrObject extends BaseObject {
  type: 'qr';
  data: string;
  fill: string;
  background: string; // '' = transparent
}

/** Freehand drawing: points in the object's own box, normalised 0..1 (x, y, x, y…). */
export interface DrawingObject extends BaseObject {
  type: 'drawing';
  points: number[];
  stroke: string;
  strokeWidth: number; // mm
}

export interface ShapeObject extends BaseObject {
  type: 'rect' | 'ellipse' | 'triangle' | 'star' | 'line' | 'arrow';
  fill: string;
  stroke: string;
  strokeWidth: number;
  cornerRadius?: number;
  numPoints?: number;
  innerRatio?: number;
}

export type DesignObject = TextObject | ImageObject | ShapeObject | IconObject | QrObject | DrawingObject | EmojiObject;

export interface DesignDoc {
  schemaVersion: 1;
  zones: Record<string, { objects: DesignObject[]; technique?: string }>;
}

/** Decoration technique with its price rules (see includes/Pricing/Techniques.php). */
export interface Technique {
  id: string;
  name: string;
  description: string;
  icon: string;
  enabled: boolean;
  allow_photos: boolean;
  allow_gradients: boolean;
  flat: number;
  per_cm2: number;
  per_color: number;
  per_1000_stitches: number;
  per_text: number;
  per_image: number;
  per_graphic: number;
  setup: number;
  setup_per_color: number;
  min: number;
  max_colors: number;
  max_width_mm: number;
  max_height_mm: number;
  photo_colors: number;
  stitch_density: number;
  tiers: { max_cm2: number; price: number }[];
  discounts: { min_qty: number; percent: number }[];
}

export type Placement = 'front' | 'back' | 'left' | 'right' | 'top' | 'left_sleeve' | 'right_sleeve' | 'wrap' | 'none';

export interface Zone {
  id: string;
  name: string;
  width_mm: number;
  height_mm: number;
  min_dpi: number;
  print_dpi: number;
  fee: number;
  placement: Placement;
  mesh: string;
  /** Real product photo of this view; the print area sits at `area` (fractions of the photo). */
  photo?: { url: string; width: number; height: number } | null;
  area?: { x: number; y: number; w: number; h: number };
}

export interface Asset {
  id: string;
  kind: string;
  width: number;
  height: number;
  mime: string;
  url: string;
}

export interface Issue {
  code: string;
  zone: string;
  objectId: string;
  message: string;
  data?: Record<string, unknown>;
}

export interface Validation {
  valid: boolean;
  errors: Issue[];
  warnings: Issue[];
}

export interface VariationInfo {
  id: number;
  attributes: Record<string, string>;
  price: number;
  inStock: boolean;
  purchasable: boolean;
}

export interface AttributeInfo {
  key: string;
  label: string;
  options: { value: string; label: string }[];
}

export interface Boot {
  version: string;
  restUrl: string;
  nonce: string;
  loggedIn: boolean;
  ajaxUrl: string;
  cartUrl: string;
  shopName: string;
  logo: string | false;
  product: {
    id: number;
    name: string;
    type: string;
    price: number;
    image: string | false;
    attributes: AttributeInfo[];
    variations: VariationInfo[];
  };
  config: {
    baseFee: number;
    productType: string;
    tintPhotos: boolean;
    /** Real 360° photo sequence, in turning order from the front (wearer's left side next). */
    spin?: string[];
    zones: Zone[];
    colorAttribute: string;
    colors: Record<string, string>;
    defaultColor: string;
    modelUrl: string;
    /** Techniques the customer can choose from (empty: print area fees only). */
    techniques?: Technique[];
    defaultTechnique?: string;
  };
  currency: {
    symbol: string;
    position: 'left' | 'right' | 'left_space' | 'right_space';
    decimals: number;
    decimal: string;
    thousand: string;
  };
  settings: {
    theme: 'dark' | 'light';
    accent: string;
    maxUploadMb: number;
    blockLowDpi: boolean;
    devMode: boolean;
  };
  i18n: Record<string, string>;
  /** Merchant fonts (imported from Google Fonts or uploaded), self-hosted. */
  fonts?: { family: string; css: string }[];
  /** Emoji library installed by the merchant (null when not installed). */
  emoji?: { base: string; manifest: string } | null;
}

export interface DesignResponse {
  id: string;
  status: string;
  productId: number;
  variationId: number;
  revision: number;
  document: DesignDoc;
  validation: Validation | null;
  updatedAt: string;
  assets?: Asset[];
}
