import assert from 'node:assert/strict';
import { after, before, test } from 'node:test';
import { fileURLToPath } from 'node:url';
import { createServer } from 'vite';

let server;
let lib;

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
    lib = await server.ssrLoadModule('/resources/js/lib.ts');
    globalThis.document ??= { cookie: '' };
});

after(() => server.close());

test('a chat that is over is told apart from a lost connection, in what a button and an answer get', async (t) => {
    const refusal = (why) => JSON.stringify({ why, message: 'Start a new one.' });
    const pressed = async (why) => {
        t.mock.method(globalThis, 'fetch', async () => new Response(refusal(why), { status: 404 }));
        return lib.request('/confirm', { method: 'POST' }).catch((error) => error);
    };
    const error = await pressed('gone');
    assert.equal(error.message, 'Start a new one.');
    assert.equal(lib.isOver(error), true);
    assert.equal(lib.isOver(await pressed('off')), false);
    assert.equal(lib.isOver(new Error(refusal('gone'))), true); // As useChat gives it.
    for (const other of [new TypeError('Failed to fetch'), new Error('<html>'), new Error('null')]) assert.equal(lib.isOver(other), false);
});
