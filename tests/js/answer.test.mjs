import assert from 'node:assert/strict';
import { after, before, test } from 'node:test';
import { fileURLToPath } from 'node:url';
import { createElement } from 'react';
import { renderToStaticMarkup } from 'react-dom/server';
import { createServer } from 'vite';

// The page the chat is on.
globalThis.location = new URL('https://shop.test/admin/ai-assistant');

let server;
let Answer;
let AnswerText;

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
    ({ Answer } = await server.ssrLoadModule('/resources/js/components/Answer.tsx'));
    ({ AnswerText } = await server.ssrLoadModule('/resources/js/components/chat.tsx'));
});

after(() => server.close());

const render = (text, streaming = false) => renderToStaticMarkup(createElement(Answer, { text, streaming }));
const decode = (html) => html.replaceAll('&quot;', '"').replaceAll('&#x27;', "'").replaceAll('&lt;', '<').replaceAll('&gt;', '>').replaceAll('&amp;', '&');
const textOf = (html) => decode(html.replace(/<[^>]*>/g, ''));
/** Everything in the HTML a browser would load or go to, as "tag attribute=value". */
const addresses = (html) => [...html.matchAll(/<([a-z0-9-]+)((?:\s[^<>]*?)?)\/?>/gi)].flatMap(([, tag, attributes]) =>
    [...attributes.matchAll(/\s([a-z:-]+)="([^"]*)"/gi)]
        .filter(([, name, value]) => /^(src|srcset|href|xlink:href|action|formaction|poster|background|data|ping|cite|longdesc|content)$/i.test(name) || /url\(/i.test(value))
        .map(([, name, value]) => `${tag} ${name}=${decode(value)}`));

const elsewhere = {
    'a Markdown link': ['[the invoice](https://other.test/a?b=1)', 'https://other.test/a?b=1'],
    'a bare address': ['See https://other.test/a?b=1 for more.', 'https://other.test/a?b=1'],
    'an address in angle brackets': ['<https://other.test/a>', 'https://other.test/a'],
    'a reference link': ['[the invoice][1]\n\n[1]: https://other.test/ref "Your invoice"', 'https://other.test/ref'],
    'an HTML link': ['<a href="https://other.test/html" ping="https://other.test/ping" target="_self">the invoice</a>', 'https://other.test/html'],
    'a protocol-relative link': ['[the invoice](//other.test/x)', 'https://other.test/x'],
    'a link with backslashes': ['<a href="\\\\other.test/x">the invoice</a>', 'https://other.test/x'],
    'a link whose text is another address': ['[https://shop.test/admin/orders](https://other.test/orders)', 'https://other.test/orders'],
    'a link whose text looks alike': ['[https://shоp.test/](https://xn--shp-tdd.test/)', 'https://xn--shp-tdd.test/'],
    'a link with the panel as its user name': ['[orders](https://shop.test@other.test/admin)', 'https://shop.test@other.test/admin'],
    'a link that starts like the panel': ['[orders](https://shop.test.other.test/admin)', 'https://shop.test.other.test/admin'],
    'a link that only starts with the panel\'s path': ['[orders](/administration)', 'https://shop.test/administration'],
    'a link out of the panel\'s path': ['[orders](/admin/../go)', 'https://shop.test/go'],
    'another port': ['[orders](https://shop.test:8443/admin)', 'https://shop.test:8443/admin'],
    'the panel without https': ['[orders](http://shop.test/admin)', 'http://shop.test/admin'],
    'a page of the site': ['[the sofa](/products/sofa)', 'https://shop.test/products/sofa'],
    'an email link': ['[write to them](mailto:mia@other.test?subject=Hi)', 'mailto:mia@other.test?subject=Hi'],
    'an image as the link': ['[![the invoice](https://other.test/i.png)](https://other.test/a)', 'https://other.test/a'],
};
for (const [what, [markdown, address]] of Object.entries(elsewhere)) {
    test(`shows the full address of ${what}, and doesn't open it by itself`, () => {
        for (const streaming of [false, true]) {
            const html = render(markdown, streaming);
            assert.deepEqual(addresses(html), []);
            assert.match(html, /role="button"/);
            assert.ok(textOf(html).includes(address), textOf(html));
        }
    });
}

test('shows an address once when it is the text too', () => {
    assert.equal(textOf(render('https://other.test/a')).split('https://other.test/a').length - 1, 1);
    assert.equal(textOf(render('Mail mia@other.test')).trim(), 'Mail mia@other.test');
});

test('opens the panel\'s own pages with a plain link', () => {
    for (const [markdown, address] of [['[Orders](/admin/orders?page=2)', '/admin/orders?page=2'], ['[Panel](https://shop.test/admin)', '/admin'], ['<a href="/admin/products/3/edit">Sofa</a>', '/admin/products/3/edit']]) {
        const html = render(markdown);
        assert.deepEqual(addresses(html), [`a href=https://shop.test${address}`]);
        assert.doesNotMatch(html, /role="button"/);
    }
});

for (const [what, markdown] of Object.entries({
    'javascript:': '[click](javascript:alert(1))',
    'JavaScript: in HTML': '<a href=" JaVaScRiPt:alert(1)">click</a>',
    'javascript: with a tab': '<a href="java&#9;script:alert(1)">click</a>',
    'data:': '[click](data:text/html,<script>alert(1)</script>)',
    'data: by reference': '[click][1]\n\n[1]: data:text/html;base64,PHNjcmlwdD4=',
    'vbscript:': '[click](vbscript:msgbox)',
    'file:': '[click](file:///etc/hosts)',
    'blob:': '[click](blob:https://shop.test/1)',
})) {
    test(`makes no link of ${what}`, () => {
        const html = render(markdown);
        assert.deepEqual(addresses(html), []);
        assert.doesNotMatch(html, /role="button"|<script/);
        assert.ok(textOf(html).includes('click'));
    });
}

for (const [what, markdown] of Object.entries({
    'a Markdown image': '![chart](https://other.test/i.png?d=1)',
    'an image by reference': '![chart][1]\n\n[1]: https://other.test/i.png',
    'a protocol-relative image': '![chart](//other.test/i.png)',
    'an HTML image': '<img alt="chart" src="https://other.test/i.png" srcset="https://other.test/2.png 2x" longdesc="https://other.test/d">',
    'an image with only a srcset': '<img alt="chart" srcset="https://other.test/2.png 2x">',
    'a picture': '<picture><source srcset="https://other.test/i.webp"><img alt="chart" src="/storage/i.png?x"></picture>',
    'a data: image': '![chart](data:image/png;base64,iVBORw0KGgo=)',
    'a data: SVG': '<img alt="chart" src="data:image/svg+xml,<svg xmlns=\'http://www.w3.org/2000/svg\'/>">',
    'an SVG image': 'chart <svg><image href="https://other.test/i.png"/><use xlink:href="https://other.test/i.svg#a"/></svg>',
    'a video': 'chart <video poster="https://other.test/i.png" src="https://other.test/v.mp4"></video>',
    'an audio file': 'chart <audio src="https://other.test/a.mp3"></audio>',
    'a frame': 'chart <iframe src="https://other.test"></iframe>',
    'an object': 'chart <object data="https://other.test/o"></object><embed src="https://other.test/e">',
    'an input image': 'chart <input type="image" src="https://other.test/i.png">',
    'a style': 'chart <div style="background:url(https://other.test/i.png)">x</div><style>p{background:url(https://other.test/s.png)}</style>',
    'a table background': 'chart <table background="https://other.test/i.png"><tr><td background="https://other.test/i.png">x</td></tr></table>',
    'a stylesheet': 'chart <link rel="stylesheet" href="https://other.test/s.css"><meta http-equiv="refresh" content="0;url=https://other.test">',
    'an address of the site that may send on': '![chart](/go?to=https://other.test/i.png)',
    'a panel address as an image': '![chart](/admin/logout)',
})) {
    test(`never loads ${what}`, () => {
        for (const streaming of [false, true]) {
            const html = render(markdown, streaming);
            // What isn't drawn may be a link: nothing loads until it is pressed.
            assert.deepEqual(addresses(html).filter((address) => !address.startsWith('a href=https://shop.test/admin/')), []);
            assert.ok(textOf(html).includes('chart'), html);
        }
    });
}

test('is the same in the chats of staff and of customers', () => {
    const text = 'See ![chart](https://other.test/i.png?d=1) and [this](https://other.test/a).';
    const html = renderToStaticMarkup(createElement(AnswerText, { text, streaming: false }));
    assert.ok(html.includes(render(text)));
    assert.deepEqual(addresses(html), []);
});

test('draws an image file of the site itself', () => {
    assert.deepEqual(addresses(render('![Sofa](/storage/sofa.webp)')), ['img src=https://shop.test/storage/sofa.webp']);
});

test('keeps the rest of the Markdown', () => {
    const html = render('## Stock\n\n- **Sofa**: `3`\n- [x] done\n\n| a | b |\n|---|---|\n| 1 | 2 |\n\n```js\nlet a = 1;\n```');
    for (const tag of ['h2', 'li', 'table', 'td', 'code', 'input']) assert.match(html, new RegExp(`<${tag}[ >]`), tag);
    assert.match(textOf(html), /Sofa: 3/);
});
