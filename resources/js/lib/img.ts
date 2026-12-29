// Pictures are fetched at the size they are shown, from /img/{width}/{path}. Widths match App\Support\Images::WIDTHS.
const WIDTHS = [64, 96, 128, 192, 256, 384, 512, 640, 768, 960, 1200, 1280, 1600, 1920, 2400];

export function sized(url: string, width: number): string {
    const path = new URL(url, 'http://local').pathname;
    const file = /^\/(?:storage\/|(?=banners\/|logo\/))(.+\.(?:jpe?g|png|webp))$/i.exec(path);
    if (!file) return url;
    return `/img/${WIDTHS.find((w) => w >= width) ?? WIDTHS[WIDTHS.length - 1]}/${file[1]}`;
}

/** For a box of a fixed size: a sharp copy for normal and for high-density screens. */
export const fixed = (url: string, px: number) => ({ src: sized(url, px), srcset: `${sized(url, px)} 1x, ${sized(url, px * 2)} 2x` });

/** For a box whose size follows the screen: the browser picks from these using `sizes`. */
export const fluid = (url: string, sizes: string, widths: number[]) => ({
    src: sized(url, widths[widths.length - 1]),
    srcset: widths.map((w) => `${sized(url, w)} ${w}w`).join(', '),
    sizes,
});
