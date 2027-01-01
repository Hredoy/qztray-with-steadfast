// Self-check of the pure rules: cart limits, image URLs, links and brand colours. Needs Node 22.18+ (runs .ts).
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { addToCart, loadCart, setQty } from '../src/cart.ts';
import { brandColors, contrast } from '../src/color.ts';
import { photo, sized } from '../src/img.ts';
import { parseLink } from '../src/links.ts';

let cart = [];
for (let i = 0; i < 12; i++) cart = addToCart(cart, 1, 'A').cart;
assert.deepEqual([cart.length, cart[0].qty], [1, 10]);
assert.equal(addToCart(cart, 2, 'B', true).result, 'mixed');
for (let id = 2; id <= 20; id++) cart = addToCart(cart, id, 'x').cart;
assert.equal(addToCart(cart, 21, 'x').result, 'full');
assert.equal(addToCart(cart, 20, 'x').result, 'added');
assert.equal(setQty(cart, 1, 0)[0].qty, 1);
assert.equal(setQty(cart, 1, 99)[0].qty, 10);
assert.deepEqual(loadCart('nonsense'), []);
assert.equal(loadCart('[{"variant_id":1,"qty":2},{"qty":0}]').length, 1);

const base = 'http://127.0.0.1:8000';
assert.equal(sized(base, 'https://kawaicart.com/storage/products/a.webp', 300), `${base}/img/384/products/a.webp`);
assert.equal(sized(base, '/banners/x-1.png', 5000), `${base}/img/2400/banners/x-1.png`);
assert.equal(sized(base, '/logo/kawaiicart-192.png', 96), `${base}/img/96/logo/kawaiicart-192.png`);
assert.equal(sized(base, '/storage/v.mp4', 96), `${base}/storage/v.mp4`);
assert.equal(photo(base, 7, 100), `${base}/photo/128?variant=7`);

const live = 'https://kawaicart.com';
assert.deepEqual(parseLink('https://www.kawaicart.com/o/abc123?placed=1', live), { screen: 'Order', token: 'abc123' });
assert.deepEqual(parseLink('https://vamiro.shop/d/XyZ', live), { screen: 'Delivery', token: 'XyZ' });
assert.deepEqual(parseLink('/?category=3', live), { screen: 'List', category: 3, q: undefined });
assert.deepEqual(parseLink('/?q=lip+balm', live), { screen: 'List', category: undefined, q: 'lip balm' });
assert.deepEqual(parseLink('/', live), { screen: 'Home' });
assert.deepEqual(parseLink('/shop/p/9', live), { screen: 'Product', id: 9 });
assert.deepEqual(parseLink('/policy/terms', live), { screen: 'Page', kind: 'policy', slug: 'terms' });
assert.deepEqual(parseLink('/i/4/pdf?signature=x', live), { url: `${live}/i/4/pdf?signature=x` });
assert.deepEqual(parseLink('https://evil.example/o/abc', live), { url: 'https://evil.example/o/abc' });
assert.equal(parseLink('//evil.example', live), null);
assert.equal(parseLink('javascript:alert(1)', live), null);

for (const [dark, bg] of [[false, '#fffaf8'], [true, '#180d11']]) {
  for (const brand of ['#c2246b', '#000000', '#1d4ed8']) {
    const c = brandColors(brand, dark, bg);
    assert.ok(contrast(c.primary, bg) >= 4.5 && contrast(c.primary, c.onPrimary) >= 4.5, `${brand} ${dark}`);
  }
}

// Both languages carry the same strings.
const keys = (o, p = '') => Object.entries(o).flatMap(([k, v]) => (typeof v === 'object' ? keys(v, `${p}${k}.`) : [p + k]));
const read = (l) => keys(JSON.parse(readFileSync(new URL(`../src/locales/${l}.json`, import.meta.url)))).sort();
assert.deepEqual(read('bn'), read('en'));
const { progress } = await import('../src/progress.ts');
assert.deepEqual(progress({ type: 'normal', status: 'pending', stage: null }), { steps: ['placed', 'confirmed', 'shipped', 'delivered'], done: 0 });
assert.equal(progress({ type: 'normal', status: 'approved', stage: 'shipped' }).done, 2);
assert.equal(progress({ type: 'preorder', status: 'approved', stage: 'in_procurement' }).done, 1);
assert.equal(progress({ type: 'preorder', status: 'approved', stage: 'ready' }).done, 2);
assert.equal(progress({ type: 'preorder', status: 'approved', stage: 'delivered' }).done, 4);

console.log('ok');
