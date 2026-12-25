import type { Boot } from './types';

export function formatPrice(amount: number, c: Boot['currency']): string {
  const fixed = Math.abs(amount).toFixed(c.decimals);
  const [int, dec] = fixed.split('.');
  const grouped = int.replace(/\B(?=(\d{3})+(?!\d))/g, c.thousand);
  const num = (amount < 0 ? '-' : '') + grouped + (dec ? c.decimal + dec : '');
  switch (c.position) {
    case 'right':
      return num + c.symbol;
    case 'left_space':
      return c.symbol + ' ' + num;
    case 'right_space':
      return num + ' ' + c.symbol;
    default:
      return c.symbol + num;
  }
}
