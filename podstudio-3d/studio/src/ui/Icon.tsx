// Small stroke icon set drawn for PODStudio (24×24 grid, 1.75 px stroke).

const PATHS: Record<string, string> = {
  close: 'M6 6l12 12M18 6L6 18',
  undo: 'M9 14L4 9l5-5M4 9h10a6 6 0 010 12h-3',
  redo: 'M15 14l5-5-5-5M20 9H10a6 6 0 000 12h3',
  text: 'M5 6V4h14v2M12 4v16M9 20h6',
  image: 'M4 5h16v14H4zM4 16l5-5 4 4 2-2 5 5M15 9.5a1.5 1.5 0 100-.01',
  shapes: 'M4 14h7v7H4zM17.5 3l4 7h-8zM17.5 14a3.5 3.5 0 110 7 3.5 3.5 0 010-7z',
  layers: 'M12 3l9 5-9 5-9-5 9-5zM3 13l9 5 9-5M3 17.5l9 5 9-5',
  shirt: 'M8 3l-5 3 2 5 3-1v11h8V10l3 1 2-5-5-3a4 4 0 01-8 0z',
  cart: 'M3 4h2l2.4 11h10.2L20 7H6.2M9 20a1 1 0 100-.01M17 20a1 1 0 100-.01',
  grid: 'M4 4h16v16H4zM4 9.3h16M4 14.6h16M9.3 4v16M14.6 4v16',
  plus: 'M12 5v14M5 12h14',
  minus: 'M5 12h14',
  cube: 'M12 3l8 4.5v9L12 21l-8-4.5v-9L12 3zM12 12l8-4.5M12 12v9M12 12L4 7.5',
  reset: 'M4 12a8 8 0 108-8 8.5 8.5 0 00-6 2.5L4 8M4 4v4h4',
  frame: 'M4 8V4h4M16 4h4v4M20 16v4h-4M8 20H4v-4',
  eye: 'M2 12s3.6-7 10-7 10 7 10 7-3.6 7-10 7S2 12 2 12zM12 15a3 3 0 100-6 3 3 0 000 6z',
  eyeOff: 'M3 3l18 18M10.6 5.1A10 10 0 0112 5c6.4 0 10 7 10 7a17 17 0 01-3.2 4M6.6 6.6A17 17 0 002 12s3.6 7 10 7a9.6 9.6 0 005.4-1.6M9.9 9.9a3 3 0 004.2 4.2',
  lock: 'M6 11h12v10H6zM8 11V7a4 4 0 018 0v4',
  unlock: 'M6 11h12v10H6zM8 11V7a4 4 0 017.7-1.5',
  trash: 'M4 7h16M10 11v6M14 11v6M5 7l1 13h12l1-13M9 7V4h6v3',
  copy: 'M8 8h12v12H8zM4 16V4h12',
  up: 'M12 19V5M6 11l6-6 6 6',
  down: 'M12 5v14M18 13l-6 6-6-6',
  alignLeft: 'M4 4v16M8 8h10M8 16h6',
  alignCenterH: 'M12 4v16M6 8h12M8 16h8',
  alignRight: 'M20 4v16M6 8h10M10 16h6',
  alignTop: 'M4 4h16M8 8v10M16 8v6',
  alignMiddle: 'M4 12h16M8 6v12M16 8v8',
  alignBottom: 'M4 20h16M8 6v10M16 10v6',
  flipH: 'M12 3v18M8 7l-5 5 5 5V7zM16 7l5 5-5 5V7z',
  flipV: 'M3 12h18M7 8l5-5 5 5H7zM7 16l5 5 5-5H7z',
  bold: 'M7 4h6a4 4 0 010 8H7zM7 12h7a4 4 0 010 8H7z',
  italic: 'M10 4h8M6 20h8M14 4l-4 16',
  textLeft: 'M4 6h16M4 10h10M4 14h16M4 18h10',
  textCenter: 'M4 6h16M7 10h10M4 14h16M7 18h10',
  textRight: 'M4 6h16M10 10h10M4 14h16M10 18h10',
  upload: 'M12 16V4M7 9l5-5 5 5M4 16v4h16v-4',
  check: 'M5 12l5 5 9-10',
  alert: 'M12 3l10 18H2L12 3zM12 10v5M12 18v.01',
  info: 'M12 8v.01M11 12h1v5h1M12 3a9 9 0 110 18 9 9 0 010-18z',
  drag: 'M9 6h.01M15 6h.01M9 12h.01M15 12h.01M9 18h.01M15 18h.01',
  cloud: 'M7 18a5 5 0 01-.9-9.9A6 6 0 0117.7 9 4.5 4.5 0 0117 18H7z',
  more: 'M5 12h.01M12 12h.01M19 12h.01',
  sparkle: 'M12 3l1.8 5.2L19 10l-5.2 1.8L12 17l-1.8-5.2L5 10l5.2-1.8L12 3zM19 15l.8 2.2L22 18l-2.2.8L19 21l-.8-2.2L16 18l2.2-.8L19 15z',
  wand: 'M4 20L16 8M14 4l1 2 2 1-2 1-1 2-1-2-2-1 2-1 1-2zM19 11l.6 1.4L21 13l-1.4.6L19 15l-.6-1.4L17 13l1.4-.6L19 11z',
  eraser: 'M16 3l5 5-11 11H5l-2-2L16 3zM9 9l6 6M10 20h11',
  magic: 'M5 19l9-9M15 4v3M13.5 5.5h3M19 8v2M18 9h2M17 14v2M16 15h2',
  eyedropper: 'M14 7l3 3M5 19l1-4 9-9a2.1 2.1 0 013 3l-9 9-4 1zM15 4l5 5',
  group: 'M3 3h4v4H3zM17 3h4v4h-4zM3 17h4v4H3zM17 17h4v4h-4zM7 5h10M7 19h10M5 7v10M19 7v10',
  ungroup: 'M3 3h4v4H3zM17 17h4v4h-4zM7 5h4M5 7v4M19 13v4M13 19h4M9 9h6v6H9z',
  distributeH: 'M4 4v16M20 4v16M10 8h4v8h-4z',
  distributeV: 'M4 4h16M4 20h16M8 10h8v4H8z',
  copyStyle: 'M5 4h11v5H5zM16 6h3v6h-7v3M11 15h2v6h-2z',
  pasteStyle: 'M9 4h6v3H9zM7 5H5v16h14V5h-2M9 12h6M9 16h4',
};

export function Icon({ name, size = 20, label }: { name: string; size?: number; label?: string }) {
  return (
    <svg
      width={size}
      height={size}
      viewBox="0 0 24 24"
      fill="none"
      stroke="currentColor"
      strokeWidth={1.75}
      strokeLinecap="round"
      strokeLinejoin="round"
      aria-hidden={label ? undefined : true}
      role={label ? 'img' : undefined}
      aria-label={label}
      focusable="false"
    >
      <path d={PATHS[name] ?? PATHS.more} />
    </svg>
  );
}
