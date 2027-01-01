import { Link, router } from '@inertiajs/react';
import { useChat } from '@ai-sdk/react';
import { DefaultChatTransport, type UIMessage } from 'ai';
import { type CSSProperties, type FormEvent, Fragment, type KeyboardEvent, useEffect, useMemo, useRef, useState } from 'react';
import { adminUrl, t } from '@imajiner/admin-sdk';
import { Button, Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle, PageHeader, useBreadcrumbs } from '@imajiner/admin-sdk/ui';
import { ArrowUp, MessageSquarePlus, MessagesSquare, Square, Trash2 } from 'lucide-react';
import { AnswerEnd, AnswerRow, AnswerText, type Ended, FIELD, OwnText, PANE, Start, TEXT, Waiting, chatRow } from '../../components/chat';
import { Warning } from '../../components/form';
import { type Card, CustomerCard } from '../../components/customer-card';
import { type Choice, type Scope, ScopeBar, ScopeDialog } from '../../components/scope';
import { isOver, number, request, when, xsrfToken } from '../../lib';

type Row = { id: string; title: string; workspace: string; at: string | null };
type Stopped = { why: string; message: string };
type Message = UIMessage<{ ended?: Ended | null }, { stopped: Stopped; looking: boolean; alive: boolean; card: Card }>;
type Props = {
    me: number;
    chats: Row[];
    /** `closed` says why no new message can be sent, when that is so. */
    chat: { id: string; title: string; scope: Scope; messages: { id: string; role: 'user' | 'assistant'; text: string; cards: Card[]; ended: Ended | null }[]; closed: string | null } | null;
    /** Where they can start a chat now. */
    workspaces: { id: number; name: string }[];
    on: boolean;
    owns: boolean;
    companies: string[];
    /** Whether a free model can get what they write. */
    free: boolean;
    /** Only for who pays. */
    credits: { used: number; limit: number | null } | null;
};

export default function Chat(props: Props) {
    useBreadcrumbs([{ label: t('AI assistant') }]);
    const [open, setOpen] = useState(props.chat?.id);
    const [listing, setListing] = useDialog<true>();
    const list = <Chats {...props} open={open} />;

    return (
        <div className="aia:flex aia:flex-col aia:gap-4">
            <PageHeader title={t('AI assistant')} menu={props.owns ? [{ label: t('Choose where it may be used'), href: adminUrl('assistant/workspaces') }] : undefined}
                actions={<Button variant="outline" className="aia:md:hidden" onClick={() => setListing(true)}><MessagesSquare className="aia:size-4" /> {t('Your chats')}</Button>} />
            <div className="aia-chat aia-chat-customers aia:flex aia:gap-4">
                <aside className="aia:hidden aia:md:flex aia:w-64 aia:shrink-0 aia:flex-col aia:rounded-xl aia:border aia:border-border aia:bg-card aia:shadow-card aia:overflow-hidden">{list}</aside>
                <Pane {...props} onStarted={setOpen} />
            </div>
            <Dialog open={listing ?? false} onOpenChange={() => setListing(undefined)}>
                <DialogContent aria-describedby={undefined}>
                    <DialogHeader><DialogTitle>{t('Your chats')}</DialogTitle></DialogHeader>
                    <div className="aia:flex aia:max-h-[60dvh] aia:min-w-0 aia:flex-col">{list}</div>
                </DialogContent>
            </Dialog>
        </div>
    );
}

function Chats({ chats, open, credits, workspaces }: Props & { open?: string }) {
    return (
        <>
            {workspaces.length > 0 && (
                <div className="aia:border-b aia:border-border aia:p-2">
                    <Button asChild variant={open ? 'outline' : 'secondary'} className="aia:w-full aia:justify-start">
                        <Link href={adminUrl('assistant')}><MessageSquarePlus className="aia:size-4" /> {t('Start a new chat')}</Link>
                    </Button>
                </div>
            )}
            <nav className="aia:min-h-0 aia:flex-1 aia:overflow-y-auto aia:p-1.5" aria-label={t('Your chats')}>
                {chats.length === 0 && <p className="aia:px-2 aia:py-6 aia:text-center aia:text-xs aia:text-muted-foreground">{t('You have no chats yet.')}</p>}
                {chats.map((chat, index) => (
                    <Link key={chat.id} href={adminUrl(`assistant/chats/${chat.id}`)} aria-current={chat.id === open ? 'page' : undefined} className={chatRow(chat.id === open)} style={{ '--i': index } as CSSProperties}>
                        <span className="aia:min-w-0 aia:flex-1">
                            <span className="aia:block aia:truncate">{chat.title || t('Chat without a title')}</span>
                            <span className="aia:block aia:truncate aia:text-xs aia:font-normal aia:text-muted-foreground">{chat.workspace}</span>
                        </span>
                        <span className="aia:shrink-0 aia:text-xs aia:text-muted-foreground">{when(chat.at)}</span>
                    </Link>
                ))}
            </nav>
            {credits && (
                <p className="aia:border-t aia:border-border aia:px-3 aia:py-2 aia:text-xs aia:text-muted-foreground">
                    {credits.limit === null ? t(':used credits used', { used: number(credits.used) }) : t(':used of :limit credits used', { used: number(credits.used), limit: number(credits.limit) })}
                </p>
            )}
        </>
    );
}

function Pane({ me, chat, workspaces, on, owns, companies, free, onStarted }: Props & { onStarted: (id: string) => void }) {
    const id = useRef(chat?.id);
    const [scope, setScope] = useState<Scope | null>(chat?.scope ?? null);
    const [choice, setChoice] = useState<Choice>({ workspace: workspaces[0], things: null });
    const [dialog, setDialog] = useDialog<'scope' | 'delete'>();
    const [input, setInput] = useState('');
    const [starting, setStarting] = useState(false);
    const [looking, setLooking] = useState(false);
    const [halted, setHalted] = useState(false);
    const [arrived, setArrived] = useState<string>();
    const [problem, setProblem] = useState<string>();
    const [told, setTold] = useTold(me);
    const online = useOnline();
    const field = useRef<HTMLTextAreaElement>(null);
    const bottom = useRef<HTMLDivElement>(null);
    const waited = useRef(false);
    const sending = useRef('');
    const over = useRef(false);
    const tell = useRef(told);
    tell.current = told;

    // The server keeps the chat and what it is about: only the new message goes up.
    const transport = useMemo(() => new DefaultChatTransport<Message>({
        credentials: 'same-origin',
        headers: () => ({ 'X-XSRF-TOKEN': xsrfToken(), 'X-Requested-With': 'XMLHttpRequest', Accept: 'application/json' }),
        prepareSendMessagesRequest: () => ({ api: adminUrl(`assistant/chats/${id.current}/messages`), body: { message: sending.current, companies: tell.current } }),
    }), []);

    const { messages, setMessages, sendMessage, status, stop } = useChat<Message>({
        messages: chat?.messages.map(({ id: key, role, text, cards, ended }) => ({ id: key, role, metadata: { ended }, parts: [{ type: 'text', text }, ...cards.map((card) => ({ type: 'data-card' as const, id: card.id, data: card }))] })),
        transport,
        onData: (part) => {
            if (part.type === 'data-looking') setLooking(true);
            if (part.type === 'data-stopped') {
                over.current = part.data.why === 'gone';
                setProblem(part.data.message);
            }
        },
        onError: (error) => {
            over.current = isOver(error);
            setProblem(said(error));
        },
    });
    const answering = status === 'submitted' || status === 'streaming';
    const busy = starting || answering;
    const last = messages[messages.length - 1];
    const written = last?.role === 'assistant' && (textOf(last) !== '' || cardsOf(last).length > 0);
    const newest = messages.flatMap(cardsOf).at(-1)?.id;

    // However an answer ended.
    useEffect(() => {
        if (answering) {
            waited.current = true;
            return;
        }
        if (!waited.current) return;
        waited.current = false;
        setLooking(false);
        if (!written) { // Nothing came: their words go back into the field.
            setMessages((all) => all.slice(0, all.map(({ role }) => role).lastIndexOf('user')));
            setInput((now) => now || sending.current);
            if (!halted) setProblem((now) => now ?? t('No answer came. Try again, or ask it in smaller parts.'));
        } else if (halted) {
            setMessages((all) => all.map((message) => (message === all.at(-1) ? { ...message, metadata: { ended: 'stopped' } } : message)));
        }
        const card = last && cardsOf(last).at(-1);
        if (card) setArrived(card.id); // It takes the focus.
        else field.current?.focus();
        // The page of a chat that is over isn't there any more: it would take what this one says away.
        if (!over.current) router.reload({ only: ['chats', 'credits', 'companies', 'free'] });
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [answering]);

    useEffect(() => {
        bottom.current?.scrollIntoView({ block: 'nearest', behavior: status === 'streaming' ? 'auto' : 'smooth' });
    }, [messages, status, problem]);

    const unread = companies.filter((company) => !told.includes(company));
    const mayWrite = chat ? chat.closed === null : workspaces.length > 0;
    const submit = async (event?: FormEvent) => {
        event?.preventDefault();
        const text = input.trim();
        if (!text || busy || !online || !mayWrite || unread.length > 0) return;
        setProblem(undefined);
        setHalted(false);
        sending.current = text;
        over.current = false;
        if (!id.current) {
            setStarting(true);
            try {
                const made = await request<{ id: string; scope: Scope }>(adminUrl('assistant/chats'), { method: 'POST', body: JSON.stringify({ workspace: choice.workspace.id, things: ids(choice) }) });
                id.current = made.id;
                setScope(made.scope);
                onStarted(made.id);
                router.replace({ url: adminUrl(`assistant/chats/${made.id}`), preserveState: true, preserveScroll: true });
            } catch (error) {
                setProblem(said(error));
                return;
            } finally {
                setStarting(false);
            }
        }
        setInput('');
        sendMessage({ text });
    };
    const onKeyDown = (event: KeyboardEvent<HTMLTextAreaElement>) => {
        if (event.key !== 'Enter' || event.shiftKey || event.nativeEvent.isComposing) return;
        event.preventDefault();
        submit();
    };
    const change = (card: Card) => setMessages((all) => all.map((message) => ({ ...message, parts: message.parts.map((part) => (part.type === 'data-card' && part.data.id === card.id ? { ...part, data: card } : part)) })));
    const remove = async () => {
        setDialog(undefined);
        try {
            await request(adminUrl(`assistant/chats/${id.current}`), { method: 'DELETE' });
            router.visit(adminUrl('assistant'));
        } catch (error) {
            setProblem(said(error));
        }
    };

    if (!chat && !scope && workspaces.length === 0) {
        return (
            <section className={PANE}>
                <div className="aia:mx-auto aia:max-w-3xl aia:px-4 aia:py-6">
                    <Start title={t('You can\'t start a chat yet')} text={!on ? t('The assistant is off for now.') : owns ? t('Turn the assistant on for one of your workspaces first.') : t('The owner of your workspace has to turn the assistant on first.')}>
                        {on && owns && <Button asChild className="aia:mt-6"><Link href={adminUrl('assistant/workspaces')}>{t('Choose a workspace')}</Link></Button>}
                    </Start>
                </div>
            </section>
        );
    }

    return (
        <section className={PANE} aria-label={t('Chat with the assistant')}>
            <ScopeBar scope={scope ?? { workspace: choice.workspace.name, things: choice.things?.map(({ label, items }) => ({ label, names: items.map(({ name }) => name) })) ?? null }}
                onChange={scope ? undefined : () => setDialog('scope')} disabled={busy}>
                {scope && messages.length > 0 && (
                    <Button variant="ghost" size="icon" aria-label={t('Delete this chat')} disabled={busy} onClick={() => setDialog('delete')}><Trash2 className="aia:size-4" /></Button>
                )}
            </ScopeBar>
            <div className="aia:flex-1 aia:overflow-y-auto" role="log" aria-live="polite" aria-busy={busy}>
                <div className="aia:mx-auto aia:max-w-3xl aia:space-y-6 aia:px-4 aia:py-6">
                    {messages.length === 0 && <Start title={t('What would you like to know?')} text={t('The assistant looks things up for you. It changes nothing until you confirm it. Only you can read this chat.')} />}
                    {messages.map((message, index) => message.role === 'user'
                        ? (
                            <Fragment key={message.id}>
                                <div className="aia-message-in aia:flex aia:flex-col aia:items-end"><OwnText>{textOf(message)}</OwnText></div>
                                {messages[index + 1]?.role !== 'assistant' && !(busy && message === last) && <AnswerEnd />}
                            </Fragment>
                        )
                        : (textOf(message) !== '' || cardsOf(message).length > 0) && (
                            <AnswerRow key={message.id}>
                                {textOf(message) !== '' && <AnswerText text={textOf(message)} streaming={busy && message === last} />}
                                {cardsOf(message).map((card) => (
                                    // On a phone it is as wide as the screen, so below the icon.
                                    <div key={card.id} className={`aia:max-sm:-ml-10 ${textOf(message) === '' ? 'aia:max-sm:pt-10' : ''}`}>
                                        <CustomerCard card={replaced(card, newest)} onChange={change} arrived={card.id === arrived} />
                                    </div>
                                ))}
                                {/* What went wrong just now is said below. */}
                                {!(message === last && (busy || problem)) && <AnswerEnd empty={false} ended={message.metadata?.ended} />}
                            </AnswerRow>
                        ))}
                    {busy && !starting && !written && <AnswerRow><Waiting>{looking ? t('Looking it up…') : t('Thinking about it…')}</Waiting></AnswerRow>}
                    <div ref={bottom} />
                </div>
            </div>
            <form onSubmit={submit} className="aia:border-t aia:border-border aia:bg-background/60 aia:p-3">
                <div className="aia:mx-auto aia:grid aia:max-w-3xl aia:gap-2">
                    {chat?.closed ? <Warning>{chat.closed}</Warning> : !online ? <Warning>{t('You are offline. What you write stays here until you send it.')}</Warning> : problem && <Warning>{problem}</Warning>}
                    {!chat?.closed && (unread.length > 0 ? (
                        <div className="aia:grid aia:gap-3 aia:rounded-lg aia:bg-muted aia:p-3 aia:text-sm">
                            <p>{t('Your messages and the data needed to answer go to :companies. Don\'t share passwords.', { companies: companies.join(', ') })}{free && <> {t('They may keep what you write and train AI on it.')}</>}</p>
                            <Button type="button" className="aia:justify-self-start" onClick={() => { setTold(companies); setProblem(undefined); window.setTimeout(() => field.current?.focus()); }}>{t('Got it')}</Button>
                        </div>
                    ) : (
                        <>
                            <div className={`${FIELD} aia:flex aia:items-end`}>
                                <textarea ref={field} value={input} onChange={(event) => setInput(event.target.value)} onKeyDown={onKeyDown} rows={1} maxLength={8000}
                                    aria-label={t('Your message')} placeholder={t('Ask a question…')} className={`${TEXT} aia:min-w-0 aia:flex-1 aia:self-center aia:pb-3`} />
                                <div className="aia:p-1.5">
                                    {busy ? (
                                        <Button type="button" size="icon" variant="secondary" className="aia:rounded-full" disabled={starting} onClick={() => { setHalted(true); stop(); }} aria-label={t('Stop the answer')}><Square className="aia:size-3.5 aia:fill-current" /></Button>
                                    ) : (
                                        <Button type="submit" size="icon" className="aia:rounded-full" disabled={!online || !input.trim()} aria-label={t('Send message')}><ArrowUp className="aia:size-4" /></Button>
                                    )}
                                </div>
                            </div>
                            <p className="aia:text-center aia:text-xs aia:text-muted-foreground">{t('Answers can be wrong. Check what matters.')}</p>
                        </>
                    ))}
                </div>
            </form>
            {dialog === 'scope' && <ScopeDialog workspaces={workspaces} choice={choice} onClose={() => setDialog(undefined)} onChoose={(chosen) => { setChoice(chosen); setDialog(undefined); }} />}
            <Dialog open={dialog === 'delete'} onOpenChange={() => setDialog(undefined)}>
                <DialogContent>
                    <DialogHeader>
                        <DialogTitle>{t('Delete this chat?')}</DialogTitle>
                        <DialogDescription>{t('You can\'t get it back.')}</DialogDescription>
                    </DialogHeader>
                    <DialogFooter>
                        <Button variant="ghost" onClick={() => setDialog(undefined)}>{t('Cancel')}</Button>
                        <Button variant="destructive" onClick={remove}>{t('Delete chat')}</Button>
                    </DialogFooter>
                </DialogContent>
            </Dialog>
        </section>
    );
}

const textOf = (message: Message) => message.parts.map((part) => (part.type === 'text' ? part.text : '')).join('');

const cardsOf = (message: Message) => message.parts.flatMap((part) => (part.type === 'data-card' ? [part.data] : []));

/** A newer card in this chat has cancelled it. */
const replaced = (card: Card, newest?: string): Card => (card.status === 'waiting' && card.id !== newest ? { ...card, status: 'cancelled' } : card);

/** What the server chose, by type; null for all of the workspace. */
const ids = ({ things }: Choice) => things && Object.fromEntries(things.map(({ type, items }) => [type, items.map((item) => item.id)]));

/** An error as the person reads it: the server's own words, or that nothing arrived. */
function said(error: unknown): string {
    if (error instanceof TypeError) return t('The connection was lost. Check your internet and try again.');
    const text = error instanceof Error ? error.message : '';
    try {
        const { why, message } = JSON.parse(text) as Partial<Stopped>;
        return why && message ? message : t('The assistant could not answer just now. Try again.');
    } catch {
        return text && !text.includes('<') ? text : t('The assistant could not answer just now. Try again.');
    }
}

/** The companies this person was told of, in this browser. The server refuses a message when one is missing. */
function useTold(me: number): [string[], (companies: string[]) => void] {
    const key = `sunrice.ai-customers.told.${me}`;
    const [told, setTold] = useState<string[]>(() => {
        try {
            const kept: unknown = JSON.parse(window.localStorage.getItem(key) ?? '[]');
            return Array.isArray(kept) ? kept.filter((company) => typeof company === 'string') : [];
        } catch {
            return [];
        }
    });

    return [told, (companies) => {
        setTold(companies);
        try {
            window.localStorage.setItem(key, JSON.stringify(companies));
        } catch {
            // Without storage they are told again next time.
        }
    }];
}

/** Which dialog is open. Closed, the keyboard is back on what opened it. */
function useDialog<T>(): [T | undefined, (dialog: T | undefined) => void] {
    const [dialog, setDialog] = useState<T>();
    const opener = useRef<Element | null>(null);

    return [dialog, (next) => {
        if (next !== undefined) opener.current = document.activeElement;
        else window.setTimeout(() => opener.current instanceof HTMLElement && opener.current.focus());
        setDialog(() => next);
    }];
}

function useOnline(): boolean {
    const [online, setOnline] = useState(() => navigator.onLine);
    useEffect(() => {
        const update = () => setOnline(navigator.onLine);
        window.addEventListener('online', update);
        window.addEventListener('offline', update);
        return () => { window.removeEventListener('online', update); window.removeEventListener('offline', update); };
    }, []);

    return online;
}
