import assert from 'node:assert/strict';
import { after, before, test } from 'node:test';
import { fileURLToPath } from 'node:url';
import { createElement } from 'react';
import { renderToStaticMarkup } from 'react-dom/server';
import { createServer } from 'vite';

let server;
let CustomerCard;

before(async () => {
    const sdk = fileURLToPath(new URL('./sdk.tsx', import.meta.url));
    server = await createServer({
        configFile: false,
        logLevel: 'error',
        server: { middlewareMode: true, ws: false },
        optimizeDeps: { noDiscovery: true },
        resolve: { alias: [{ find: /^@imajiner\/admin-sdk(\/ui)?$/, replacement: sdk }] },
        esbuild: { jsx: 'automatic' },
    });
    ({ CustomerCard } = await server.ssrLoadModule('/resources/js/components/customer-card.tsx'));
});

after(() => server.close());

const line = (text, full = null) => ({ text, full });
const card = { id: 'a', status: 'waiting', question: line('Rename this site?'), workspace: line('Acme'), record: line('Shop'), values: [{ label: 'Name', old: line('Shop'), new: line('Store') }], isNew: false, said: null, seconds: 1800 };
const shown = (more) => renderToStaticMarkup(createElement(CustomerCard, { card: { ...card, ...more }, onChange: () => {} }));

test('a card that waits has the workspace, the record, both values and two buttons', () => {
    const html = shown();
    for (const text of ['Acme', 'Shop', 'Store', 'Rename this site?', 'Nothing has changed yet.', 'Confirm change', 'Cancel']) assert.ok(html.includes(text), text);
});

const ends = {
    running: 'One moment…',
    done: 'Done. Your change is saved.',
    cancelled: 'Cancelled. Nothing has changed.',
    changed: 'This was changed in the meantime.',
    refused: 'You may not do this. Nothing has changed.',
    expired: 'This took too long to confirm.',
    unknown: 'We can&#x27;t tell whether this was saved.',
};
for (const [status, text] of Object.entries(ends)) {
    test(`a card that is ${status} says so, and has nothing to press`, () => {
        const html = shown({ status, said: status === 'refused' ? 'You may not do this.' : null });
        assert.ok(html.includes(text));
        assert.ok(!html.includes('Confirm change') && !html.includes('Nothing has changed yet.'));
        if (status !== 'done') assert.ok(!html.includes('is saved'));
    });
}

test('names are text, and what is clipped can be read in full', () => {
    const html = shown({ record: line('<img src=x onerror=alert(1)> **bold**'), values: [{ label: 'Text', old: null, new: line('Long…', 'Long and all of it') }] });
    assert.ok(!html.includes('<img') && html.includes('**bold**'));
    assert.ok(html.includes('Not filled in') && html.includes('Long…') && html.includes('Read all of it'));
});
