// Port of resources/js/lib/img.ts. Only the path of a server URL is used, so pictures always come from the app's own server.
export const WIDTHS = [64, 96, 128, 192, 256, 384, 512, 640, 768, 960, 1200, 1280, 1600, 1920, 2400];

export const widthFor = (px: number) => WIDTHS.find((w) => w >= px) ?? WIDTHS[WIDTHS.length - 1];

export const pathOf = (url: string) => url.replace(/^[a-z]+:\/\/[^/]+/i, '').split(/[?#]/)[0].replace(/^(?!\/)/, '/');

export function sized(base: string, url: string, px: number): string {
  const path = pathOf(url);
  const file = /^\/(?:storage\/|(?=banners\/|logo\/))(.+\.(?:jpe?g|png|webp))$/i.exec(path);
  return base + (file ? `/img/${widthFor(px)}/${file[1].replace(/^\//, '')}` : path);
}

export const photo = (base: string, variantId: number, px: number) => `${base}/photo/${widthFor(px)}?variant=${variantId}`;
