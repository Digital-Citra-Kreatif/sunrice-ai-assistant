import assert from 'node:assert/strict';
import { after, before, test } from 'node:test';
import { fileURLToPath } from 'node:url';
import { createElement } from 'react';
import { renderToStaticMarkup } from 'react-dom/server';
import { createServer } from 'vite';

globalThis.location = new URL('https://shop.test/admin/assistant');

let server;
const pages = {};

before(async () => {
    const file = (name) => fileURLToPath(new URL(name, import.meta.url));
    server = await createServer({
        configFile: false,
        logLevel: 'error',
        server: { middlewareMode: true, ws: false },
        optimizeDeps: { noDiscovery: true },
        resolve: { alias: [{ find: /^@imajiner\/admin-sdk(\/ui)?$/, replacement: file('./sdk.tsx') }, { find: /^@inertiajs\/react$/, replacement: file('./inertia.tsx') }] },
        esbuild: { jsx: 'automatic' },
    });
    for (const name of ['Settings', 'Usage', 'Workspaces']) pages[name] = (await server.ssrLoadModule(`/resources/js/pages/Customers/${name}.tsx`)).default;
    globalThis.document = { documentElement: { lang: 'en' } }; // For its language.
});

after(() => server.close());

const html = (name, props) => renderToStaticMarkup(createElement(pages[name], props));

test('the settings have Save in the header, and the server judges what is typed in a number', () => {
    const shown = html('Settings', { values: { enabled: false, tier: null, ceiling: 5, keepDays: 90 }, tiers: [], allowed: true, on: false, settingsNav: [] });
    assert.match(shown, /<header>.*Save.*<\/header>/s);
    assert.equal(shown.split('Save').length, 2);
    // A number field sends nothing for what isn't a number, and nothing here means: keep chats for ever.
    assert.ok(!shown.includes('type="number"'));
});

test('a step that is done is green and one that failed is red', () => {
    const none = { steps: 0, credits: 0, cost: null, unpriced: 0 };
    const step = (id, status) => ({ id, status, at: null, owner: 'Mia', workspace: 'Acme', model: null, credits: 1, cost: null });
    const shown = html('Usage', {
        month: '2026-12', months: ['2026-12'], ceiling: null, currency: null, used: 0, held: 0, totals: { ...none, expired: 0, failed: 0, over: 0 }, owners: [],
        log: { data: [step(1, 'settled'), step(2, 'failed')], current_page: 1, last_page: 1 },
    });
    assert.ok(shown.includes('<b data-badge="success">Done</b>') && shown.includes('<b data-badge="destructive">Failed</b>'));
});

test('the page to choose workspaces has a title of its own', () => {
    assert.ok(html('Workspaces', { workspaces: { data: [], current_page: 1, last_page: 1 }, open: true, included: true, companies: [] }).includes('<h1>Workspaces</h1>'));
});
