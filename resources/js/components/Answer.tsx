import { type KeyboardEvent, type ReactNode, createContext, isValidElement, useContext, useState } from 'react';
import { adminUrl, t } from '@imajiner/admin-sdk';
import { Button, Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@imajiner/admin-sdk/ui';
import { type Components, Streamdown, defaultRehypePlugins } from 'streamdown';

/** What an answer may be made of. Anything else keeps its text only. */
const ELEMENTS = [
    'p', 'br', 'hr', 'h1', 'h2', 'h3', 'h4', 'h5', 'h6', 'strong', 'b', 'em', 'i', 'del', 's', 'ins', 'sup', 'sub', 'kbd', 'code', 'pre', 'blockquote',
    'ul', 'ol', 'li', 'input', 'table', 'thead', 'tbody', 'tfoot', 'tr', 'th', 'td', 'div', 'span', 'section', 'details', 'summary', 'a', 'img',
];
const OPENS = ['http:', 'https:', 'mailto:', 'tel:'];
const IMAGE_FILE = /\.(png|jpe?g|gif|webp|avif|svg)$/i;

/** An address in an answer as the browser would read it, or null when it isn't one to open. */
function read(address: unknown): URL | null {
    if (typeof address !== 'string' || address.trim() === '') return null;
    try {
        const url = new URL(address, location.href);
        return OPENS.includes(url.protocol) ? url : null;
    } catch {
        return null;
    }
}

const onThisSite = (url: URL) => url.origin === location.origin && !url.username && !url.password;

function inPanel(url: URL): boolean {
    const panel = new URL(adminUrl(''), location.href).pathname.replace(/\/+$/, '');
    return onThisSite(url) && (url.pathname === panel || url.pathname.startsWith(`${panel}/`));
}

function textOf(node: ReactNode): string {
    if (Array.isArray(node)) return node.map(textOf).join('');
    if (isValidElement<{ children?: ReactNode }>(node)) return textOf(node.props.children);
    return typeof node === 'string' || typeof node === 'number' ? String(node) : '';
}

/** Whether the text already is the whole address ("https://example.com" for "https://example.com/"). */
const saysAddress = (text: string, url: URL) => [url.href, url.href.replace(/\/$/, ''), url.href.replace(/^(mailto|tel):/, '')].includes(text.trim());

const InLink = createContext(false);

/** A page of the panel opens directly. Any other address is written out, and opens only after a question. */
function AnswerLink({ href, children }: { href?: string; children?: ReactNode }) {
    const [asking, setAsking] = useState(false);
    const url = read(href);
    const content = <InLink.Provider value>{children}</InLink.Provider>;
    if (!url) return content;
    if (inPanel(url)) return <a href={url.href} target="_blank" rel="noopener noreferrer">{content}</a>;

    const open = () => {
        setAsking(false);
        if (url.protocol.startsWith('http')) window.open(url.href, '_blank', 'noopener,noreferrer');
        else location.href = url.href;
    };
    const onKey = (event: KeyboardEvent) => {
        if (event.key !== 'Enter' && event.key !== ' ') return;
        event.preventDefault();
        setAsking(true);
    };

    return (
        <>
            {/* Not a <button>, which never wraps with the sentence around it, and not an <a>, which would open in a new tab without the question. */}
            <span role="button" tabIndex={0} aria-haspopup="dialog" className="aia-link" onClick={() => setAsking(true)} onKeyDown={onKey}>
                <bdi>{content}</bdi>
                {!saysAddress(textOf(children), url) && <> <bdi className="aia-address" dir="ltr">{url.href}</bdi></>}
            </span>
            {asking && (
                <Dialog open onOpenChange={setAsking}>
                    <DialogContent>
                        <DialogHeader>
                            <DialogTitle>{t('Open this link?')}</DialogTitle>
                            <DialogDescription>{t('It leaves the panel. Only open it if you know this address.')}</DialogDescription>
                        </DialogHeader>
                        <div className="aia:max-h-48 aia:overflow-y-auto aia:rounded-md aia:bg-muted aia:px-3 aia:py-2 aia:text-sm" dir="ltr">
                            {url.host && <div className="aia:font-medium aia:break-all">{url.host}</div>}
                            <div className="aia:text-xs aia:break-all aia:text-muted-foreground">{url.href}</div>
                        </div>
                        <DialogFooter>
                            <Button variant="ghost" onClick={() => setAsking(false)}>{t('Cancel')}</Button>
                            <Button onClick={open}>{t('Open link')}</Button>
                        </DialogFooter>
                    </DialogContent>
                </Dialog>
            )}
        </>
    );
}

/** Only an image file of this site is drawn. Any other one would tell its server that the answer was read, so it is a link. */
function AnswerImage({ src, alt }: { src?: unknown; alt?: string }) {
    const inLink = useContext(InLink);
    const url = read(src);
    if (url && onThisSite(url) && !url.search && IMAGE_FILE.test(url.pathname)) return <img src={url.href} alt={alt ?? ''} loading="lazy" />;
    if (inLink || !url) return <>{alt}</>;

    return <AnswerLink href={url.href}>{alt || t('Image')}</AnswerLink>;
}

const components = { a: AnswerLink, img: AnswerImage } as Components;
// Streamdown's own link and image rules come last in its defaults; AnswerLink and AnswerImage take their place.
const rehypePlugins = [defaultRehypePlugins.raw, defaultRehypePlugins.sanitize];

/** The assistant's Markdown. Its words can come from anywhere (a file, an order note), so nothing in it loads or opens by itself. */
export function Answer({ text, streaming = false }: { text: string; streaming?: boolean }) {
    return (
        <Streamdown prefix="aia" controls={false} isAnimating={streaming} mode={streaming ? 'streaming' : 'static'}
            components={components} rehypePlugins={rehypePlugins} allowedElements={ELEMENTS} unwrapDisallowed>{text}</Streamdown>
    );
}
