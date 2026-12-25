// Mounts the studio in a Shadow DOM so theme CSS cannot break it and its CSS cannot leak into the shop.

import { createRoot } from 'react-dom/client';
import css from './studio.css?inline';
import { registerCustomFonts } from './fonts';
import { configureEmoji } from './render/emoji';
import { App } from './App';
import { setStrings } from './i18n';
import type { Boot } from './types';

export function mount(boot: Boot, initialVariation: number, onClosed: () => void): void {
  setStrings(boot.i18n);
  registerCustomFonts(boot.fonts);
  configureEmoji(boot.emoji);

  const host = document.createElement('div');
  host.className = 'podstudio-host';
  host.style.cssText = 'position:fixed;inset:0;z-index:2147483000;';
  document.body.appendChild(host);

  const shadow = host.attachShadow({ mode: 'open' });
  const style = document.createElement('style');
  style.textContent = css;
  shadow.appendChild(style);

  const container = document.createElement('div');
  container.className = `ps-root ps-theme-${boot.settings.theme}`;
  if (/^#[0-9a-fA-F]{6}$/.test(boot.settings.accent)) container.style.setProperty('--ps-accent', boot.settings.accent);
  shadow.appendChild(container);

  const html = document.documentElement;
  const previousOverflow = html.style.overflow;
  html.style.overflow = 'hidden';
  const previousFocus = document.activeElement as HTMLElement | null;

  const root = createRoot(container);
  const close = () => {
    root.unmount();
    host.remove();
    html.style.overflow = previousOverflow;
    previousFocus?.focus?.();
    onClosed();
  };
  root.render(<App boot={boot} initialVariation={initialVariation} onClose={close} />);
}
