// Tiny entry loaded on customizable product pages. The studio (React, Konva, Three.js, fonts) is only
// downloaded when the customer shows intent (hover/focus) or clicks "Customize".

import type { Boot } from './types';

function readBoot(): Boot | null {
  const el = document.getElementById('podstudio-boot');
  if (!el?.textContent) return null;
  try {
    return JSON.parse(el.textContent) as Boot;
  } catch {
    return null;
  }
}

let studio: Promise<typeof import('./mount')> | null = null;
const loadStudio = () => (studio ??= import('./mount'));
let open = false;

function selectedVariation(button: HTMLElement): number {
  const form = button.closest('form') ?? document.querySelector('form.variations_form');
  const value = form?.querySelector<HTMLInputElement>('input[name="variation_id"]')?.value;
  return value ? parseInt(value, 10) || 0 : 0;
}

function init(): void {
  const boot = readBoot();
  if (!boot) return;
  document.querySelectorAll<HTMLButtonElement>('[data-podstudio-open]').forEach((button) => {
    const warm = () => {
      loadStudio().catch(() => {
        studio = null;
      });
    };
    button.addEventListener('pointerenter', warm, { once: true });
    button.addEventListener('focus', warm, { once: true });
    button.addEventListener('click', async (event) => {
      event.preventDefault();
      if (open) return;
      open = true;
      button.disabled = true;
      button.setAttribute('aria-busy', 'true');
      try {
        const { mount } = await loadStudio();
        mount(boot, selectedVariation(button), () => {
          open = false;
          button.focus();
        });
      } catch {
        studio = null;
        open = false;
        window.alert(boot.i18n.loadError || 'The studio could not be loaded. Please refresh the page.');
      } finally {
        button.disabled = false;
        button.removeAttribute('aria-busy');
      }
    });
  });
}

if (document.readyState === 'loading') {
  document.addEventListener('DOMContentLoaded', init);
} else {
  init();
}
