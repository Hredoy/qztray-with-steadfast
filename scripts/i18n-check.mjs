// Compares flattened key sets of en vs bn locale files, and compiles every message
// with the vue-i18n message compiler. Exit 1 on missing keys or compile errors.
import { existsSync, readdirSync, readFileSync } from 'node:fs';
import { dirname, join } from 'node:path';
import { fileURLToPath } from 'node:url';
import { baseCompile } from '@intlify/message-compiler';

const root = join(dirname(fileURLToPath(import.meta.url)), '..', 'resources', 'js', 'i18n', 'locales');

function flatten(obj, prefix = '') {
    return Object.entries(obj).flatMap(([k, v]) =>
        v && typeof v === 'object' ? flatten(v, `${prefix}${k}.`) : [`${prefix}${k}`],
    );
}

function keysFor(locale) {
    const dir = join(root, locale);
    const keys = new Set();
    if (!existsSync(dir)) return keys;
    for (const f of readdirSync(dir).filter((f) => f.endsWith('.json'))) {
        const ns = f.replace(/\.json$/, '');
        for (const k of flatten(JSON.parse(readFileSync(join(dir, f), 'utf8')))) keys.add(`${ns}.${k}`);
    }
    return keys;
}

function compileErrors() {
    const errors = [];
    const walk = (obj, file, prefix) => {
        for (const [k, v] of Object.entries(obj)) {
            if (v && typeof v === 'object') walk(v, file, `${prefix}${k}.`);
            else if (typeof v === 'string') {
                try {
                    baseCompile(v, { onError: (e) => { throw e; } });
                } catch (e) {
                    errors.push(`${file}:${prefix}${k} compile error code ${e.code ?? '?'} (${e.message})`);
                }
            }
        }
    };
    for (const locale of ['en', 'bn']) {
        const dir = join(root, locale);
        if (!existsSync(dir)) continue;
        for (const f of readdirSync(dir).filter((f) => f.endsWith('.json'))) {
            walk(JSON.parse(readFileSync(join(dir, f), 'utf8')), `${locale}/${f}`, '');
        }
    }
    return errors;
}

const compileFailures = compileErrors();
for (const e of compileFailures) console.error(e);
if (compileFailures.length) {
    console.error(`i18n:check failed (${compileFailures.length} message(s) do not compile)`);
    process.exit(1);
}

const en = keysFor('en');
const bn = keysFor('bn');
const missingInBn = [...en].filter((k) => !bn.has(k));
const missingInEn = [...bn].filter((k) => !en.has(k));

for (const k of missingInBn) console.error(`missing in bn: ${k}`);
for (const k of missingInEn) console.error(`missing in en: ${k}`);

if (missingInBn.length || missingInEn.length) {
    console.error(`i18n:check failed (${missingInBn.length} missing in bn, ${missingInEn.length} missing in en)`);
    process.exit(1);
}
console.log(`i18n:check ok (${en.size} keys in en and bn)`);
