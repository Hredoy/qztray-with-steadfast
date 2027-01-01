// Where a link leads: an app screen, the browser, or nowhere.
export type Target =
  | { screen: 'Home' }
  | { screen: 'List'; category?: number; q?: string }
  | { screen: 'Product'; id: number }
  | { screen: 'Order' | 'Delivery'; token: string }
  | { screen: 'Page'; kind: 'page' | 'policy'; slug: string }
  | { url: string };

const hostOf = (url: string) => (/^https?:\/\/([^/?#]+)/i.exec(url)?.[1] ?? '').toLowerCase().replace(/^www\./, '');

export function parseLink(link: string, base: string): Target | null {
  const text = link.trim();
  const absolute = /^https?:\/\//i.test(text);
  if (!absolute && (!text.startsWith('/') || /^\/[/\\]/.test(text))) return null;
  // Every domain that serves this shop; anything else is a stranger's link and goes to the browser.
  const ours = !absolute || [hostOf(base), 'kawaicart.com', 'vamiro.shop'].includes(hostOf(text));
  if (!ours) return text.startsWith('https://') ? { url: text } : null;
  const rest = text.replace(/^https?:\/\/[^/?#]+/i, '') || '/';
  const [path, query = ''] = rest.split('#')[0].split('?');
  let m: RegExpExecArray | null;
  if ((m = /^\/(o|d)\/([A-Za-z0-9]+)\/?$/.exec(path))) return { screen: m[1] === 'o' ? 'Order' : 'Delivery', token: m[2] };
  if ((m = /^\/shop\/p\/(\d+)\/?$/.exec(path))) return { screen: 'Product', id: Number(m[1]) };
  if ((m = /^\/(pages|policy)\/([a-z0-9-]+)\/?$/.exec(path))) return { screen: 'Page', kind: m[1] === 'pages' ? 'page' : 'policy', slug: m[2] };
  if (path === '/') {
    const param = (name: string) => new RegExp(`(?:^|&)${name}=([^&]*)`).exec(query)?.[1];
    const category = Number(param('category')) || undefined;
    const q = param('q') ? decodeURIComponent(param('q')!.replace(/\+/g, ' ')) : undefined;
    return category || q || param('page') ? { screen: 'List', category, q } : { screen: 'Home' };
  }
  // Invoice PDFs and anything else the website serves open as they are.
  return { url: absolute ? text : base + text };
}
