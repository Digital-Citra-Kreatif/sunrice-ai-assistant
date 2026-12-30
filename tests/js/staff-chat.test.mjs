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
let Logs;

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
    ({ default: Chat } = await server.ssrLoadModule('/resources/js/pages/Chat.tsx'));
    ({ ConfirmationCard } = await server.ssrLoadModule('/resources/js/components/ConfirmationCard.tsx'));
    ({ ChangeCard } = await server.ssrLoadModule('/resources/js/components/ChangeCard.tsx'));
    ({ default: Logs } = await server.ssrLoadModule('/resources/js/pages/Logs.tsx'));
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

test('each request in the log opens with a button, in the table and in the list of a phone', () => {
    const row = { user: 'Rina', user_id: 1, ip: null, status: 'ok', provider: null, model: null, requested_model: null, fallback: null, error: null, tokens_in: 1, tokens_out: 1, latency_ms: 1, created_at: '2026-01-01T00:00:00Z' };
    const shown = html(Logs, { filters: {}, users: [], models: [], keepDays: null, requests: { data: [{ ...row, id: 1, prompt: 'How many sofas?' }, { ...row, id: 2, prompt: null }], current_page: 1, last_page: 1, total: 2 } });
    const buttons = [...shown.matchAll(/<button[^>]*>(.*?)<\/button>/gs)].map(([, inside]) => inside.replace(/<[^>]*>/g, ' ').trim());
    assert.equal(buttons.filter((text) => text.startsWith('How many sofas?')).length, 2);
    assert.ok(buttons.includes('Request #2'));
});

test('each class has the prefix first, or it does nothing', () => {
    const folder = new URL('../../resources/js/', import.meta.url);
    for (const file of readdirSync(folder, { recursive: true }).filter((name) => name.endsWith('.tsx'))) {
        assert.doesNotMatch(readFileSync(new URL(file, folder), 'utf8'), /[a-z\]]:aia:/, file);
    }
});
