const rgb = (hex: string) => [1, 3, 5].map((i) => parseInt(hex.slice(i, i + 2), 16));

export function luminance(hex: string): number {
  const [r, g, b] = rgb(hex).map((v) => {
    const c = v / 255;
    return c <= 0.03928 ? c / 12.92 : ((c + 0.055) / 1.055) ** 2.4;
  });
  return 0.2126 * r + 0.7152 * g + 0.0722 * b;
}

export const contrast = (a: string, b: string) => {
  const [hi, lo] = [luminance(a), luminance(b)].sort((x, y) => y - x);
  return (hi + 0.05) / (lo + 0.05);
};

export const mix = (hex: string, other: string, share: number) =>
  '#' + rgb(hex).map((v, i) => Math.round(v * (1 - share) + rgb(other)[i] * share).toString(16).padStart(2, '0')).join('');

/** Brand as the editor chose it, made readable on the screen background; white or dark text on it, whichever reads better. */
export function brandColors(brand: string, dark: boolean, bg: string) {
  let primary = /^#[0-9a-f]{6}$/i.test(brand) ? brand : '#c2246b';
  if (dark) primary = mix(primary, '#ffffff', 0.45);
  for (let i = 0; i < 8 && contrast(primary, bg) < 4.5; i++) primary = mix(primary, dark ? '#ffffff' : '#000000', 0.12);
  return { primary, onPrimary: contrast(primary, '#ffffff') >= contrast(primary, '#2a0f18') ? '#ffffff' : '#2a0f18' };
}
