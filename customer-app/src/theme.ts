import { brandColors } from './color';

const light = {
  bg: '#fffaf8', card: '#ffffff', fg: '#351b1b', muted: '#fff0f5', mutedFg: '#765e60', line: '#f0dce2', field: '#a8868f',
  success: '#166534', successBg: '#dcfce7', warning: '#854d0e', warningBg: '#fef3c7', error: '#c42b1c', errorBg: '#fde8e6',
};
const dark: typeof light = {
  bg: '#180d11', card: '#25151b', fg: '#fdeef3', muted: '#33202a', mutedFg: '#cbaab5', line: '#48303a', field: '#8d6874',
  success: '#bbf7d0', successBg: '#052e16', warning: '#fde68a', warningBg: '#451a03', error: '#ff8a80', errorBg: '#3d1614',
};

export type Colors = typeof light & { primary: string; onPrimary: string; dark: boolean };

export function palette(brand: string, isDark: boolean): Colors {
  const base = isDark ? dark : light;
  return { ...base, ...brandColors(brand, isDark, base.bg), dark: isDark };
}
