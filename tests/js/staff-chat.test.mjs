import assert from 'node:assert/strict';
import { readFileSync, readdirSync } from 'node:fs';
import { after, before, test } from 'node:test';
import { fileURLToPath } from 'node:url';
import { createElement } from 'react';
import { renderToStaticMarkup } from 'react-dom/server';
import { createServer } from 'vite';

globalThis.location = new URL('https://shop.test/admin/ai-assistant');

let server;
let Chat;
let ConfirmationCard;
let ChangeCard;
let Log;
let Logs;

before(async () => {
    const sdk = fileURLToPath(new URL('./sdk.tsx', import.meta.url));
    server = await createServer({
        configFile: false,
        logLevel: 'error',
        server: { middlewareMode: true, ws: false },
        optimizeDeps: { noDiscovery: true },
        resolve: { alias: [{ find: /^@imajiner\/admin-sdk(\/ui)?$/, replacement: sdk }, { find: /^@inertiajs\/react$/, replacement: fileURLToPath(new URL('./inertia.tsx', import.meta.url)) }] },
        esbuild: { jsx: 'automatic' },
    });
    ({ default: Chat } = await server.ssrLoadModule('/resources/js/pages/Chat.tsx'));
    ({ ConfirmationCard } = await server.ssrLoadModule('/resources/js/components/ConfirmationCard.tsx'));
    ({ ChangeCard } = await server.ssrLoadModule('/resources/js/components/ChangeCard.tsx'));
    ({ default: Logs } = await server.ssrLoadModule('/resources/js/pages/Logs.tsx'));
    ({ default: Log } = await server.ssrLoadModule('/resources/js/pages/Log.tsx'));
    globalThis.document = { documentElement: { lang: 'en' } }; // For its language.
});

after(() => server.close());

const html = (component, props) => renderToStaticMarkup(createElement(component, props)).replaceAll('&#x27;', "'");
const said = (role, text) => ({ id: `${role}-${text}`, role, parts: text ? [{ type: 'text', text }] : [] });
const page = (messages, more = {}) => html(Chat, {
    enabled: true, settingsUrl: null, tiers: [], defaultTier: 'general', hasProvider: true, areas: {}, tools: [], showToolCalls: false, canViewLogs: false,
    usage: { today: { tokens: 0, requests: 0 }, month: { tokens: 0, requests: 0 }, limits: { user_daily_tokens: null, monthly_tokens: null, per_minute: 10, max_tokens_per_reply: 4000 } },
    conversations: [{ id: 'a', title: 'Stock of the sofas', updated_at: null }],
    conversation: messages && { id: 'a', title: 'Stock of the sofas', messages, changes: {}, confirmations: {} },
    attachments: { types: {}, maxKb: 1, maxTotalKb: 1, maxFiles: 1 }, urls: { chat: '/chat', attachments: '/attachments', base: '/admin/ai-assistant' }, ...more,
});
const card = { id: 'c', tool: 'commerce_refund_order', what: 'x', title: 'Refund Rp 95.000', status: 'pending' };

test('the header has the buttons for a phone, where the list is hidden', () => {
    const header = page(null).match(/<header>.*?<\/header>/s)[0];
    assert.ok(header.includes('Your chats') && header.includes('New chat'));
});

test('the chat doesn\'t promise that each change can be undone', () => {
    const text = page(null);
    assert.ok(text.includes('with an Undo button where they can be undone'));
    assert.equal(text.split("Some can't be undone").length - 1, 2);
});

test('a card says before the Confirm that a change can\'t be undone, and only then', () => {
    const shown = (more) => html(ConfirmationCard, { confirmation: { ...card, ...more }, onAnswer: () => {} }).includes("This change can't be undone.");
    assert.ok(shown({ undoable: false }));
    assert.ok(!shown({}));
    assert.ok(!shown({ undoable: false, status: 'used' }));
});

test('the last question without an answer has a button to try again', () => {
    const asked = said('user', 'How many sofas?');
    for (const messages of [[asked], [asked, { ...said('assistant', ''), metadata: { ended: 'error' } }]]) {
        assert.match(page(messages), /Ask it again, or in smaller parts\..*Try again/s);
        assert.ok(!page(messages, { enabled: false }).includes('Try again'));
    }
    assert.ok(!page([asked, said('assistant', 'Twelve.')]).includes('Try again'));
});

test('the link to the site names the page it opens', () => {
    const change = { id: 1, area: 'products', kind: 'journal', label: 'Published: product “Sofa Oslo”', subject: 'x', before: null, after: { url: 'https://shop.test/sofa' }, reverted: false, reverted_at: null, created_at: '2026-01-01T00:00:00Z' };
    assert.ok(html(ChangeCard, { change }).includes('aria-label="Open Sofa Oslo on the site"'));
});

test('an open chat can be renamed, and a new one not yet', () => {
    assert.ok(page([said('user', 'Hi')]).includes('<i>Rename this chat</i>'));
    assert.ok(!page(null).includes('Rename this chat'));
});

const row = { user: 'Rina', status: 'ok', reason: null, tokens_in: 1, tokens_out: 1, latency_ms: 1, created_at: '2026-01-01T00:00:00Z' };
const log = (data, filters = {}) => html(Logs, {
    filters, users: [], models: [], keepDays: null, perPageOptions: [50], preferences: { key: 'x', columns: null, perPage: null },
    requests: { data, from: 1, to: data.length, total: data.length, page: 1, pages: 1, prevUrl: null, nextUrl: null, perPage: 50 },
});

test('each request in the log links to its own page', () => {
    const links = [...log([{ ...row, id: 1, prompt: 'How many sofas?' }, { ...row, id: 2, prompt: null }]).matchAll(/<a[^>]*href="([^"]*)"[^>]*>(.*?)<\/a>/gs)].map(([, href, text]) => [href, text]);
    assert.deepEqual(links, [['/admin/ai-assistant/logs/1', 'How many sofas?'], ['/admin/ai-assistant/logs/2', 'Request #2']]);
});

test('an empty log says whether there is nothing yet or nothing that matches', () => {
    assert.ok(log([]).includes('Nothing logged yet.') && !log([]).includes('Clear filters'));
    const none = log([], { search: 'sofa' });
    assert.ok(none.includes('Nothing matches.') && none.includes('Clear filters') && !none.includes('Nothing logged yet.'));
});

test('the page of a request has the reason in words, and the error for developers', () => {
    const shown = html(Log, { changes: [], request: { ...row, id: 7, prompt: 'Hi', status: 'error', reason: 'The AI provider was too busy.', response: null, error: 'RateLimitedException: x', tool_calls: [], ip: null } });
    assert.ok(shown.includes('Request #7') && shown.includes('data-badge="destructive"'));
    assert.ok(shown.indexOf('The AI provider was too busy.') < shown.indexOf('RateLimitedException: x'));
});

test('the button of a card names what it does, and is red only for the trash', () => {
    const shown = (more) => html(ConfirmationCard, { confirmation: { ...card, ...more }, onAnswer: () => {} });
    assert.ok(shown({ action: 'Record refund' }).includes('<b data-variant="default">Record refund</b>'));
    const trash = shown({ action: 'Move to trash', trash: true });
    assert.ok(trash.includes('<b data-variant="destructive">Move to trash</b>') && trash.includes('You can restore it from the trash.'));
    // A card from before this had no name for it.
    assert.ok(shown({}).includes('>Confirm</b>'));
});

test('a change card names its fields and keeps the folder of the backup for developers', () => {
    const change = { id: 1, area: 'layout', kind: 'journal', label: 'Updated', subject: 'x', before: { rows: [{ field: 'Sofa · seo.meta_title', before: 'a', after: 'b' }] }, after: { backup: 'storage/app/ai-backups/2026' }, reverted: false, reverted_at: null, created_at: '2026-01-01T00:00:00Z' };
    const shown = html(ChangeCard, { change });
    assert.ok(shown.includes('Sofa · SEO › Meta title'));
    assert.match(shown, /<details>[^<]*storage\/app\/ai-backups\/2026<\/details>/);
    assert.equal(shown.split('ai-backups').length, 2);
});

test('a chat without an AI provider says who can fix it, and keeps the key for developers', () => {
    const shown = page(null, { hasProvider: false });
    assert.ok(shown.includes('Ask your developer to finish this.'));
    assert.match(shown, /<details>.*OPENROUTER_API_KEY=<\/details>/);
});

test('each class has the prefix first, or it does nothing', () => {
    const folder = new URL('../../resources/js/', import.meta.url);
    for (const file of readdirSync(folder, { recursive: true }).filter((name) => name.endsWith('.tsx'))) {
        assert.doesNotMatch(readFileSync(new URL(file, folder), 'utf8'), /[a-z\]]:aia:/, file);
    }
});
