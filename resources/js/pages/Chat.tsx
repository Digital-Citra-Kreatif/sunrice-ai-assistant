import { Link } from '@inertiajs/react';
import { useChat } from '@ai-sdk/react';
import { DefaultChatTransport, type FileUIPart, type UIMessage } from 'ai';
import { type CSSProperties, type FormEvent, type KeyboardEvent, useEffect, useMemo, useRef, useState } from 'react';
import { Streamdown } from 'streamdown';
import { adminUrl, t } from '@imajiner/admin-sdk';
import {
    Button, PageHeader, Select, SelectContent, SelectItem, SelectTrigger, SelectValue, Tooltip, TooltipContent, TooltipTrigger, toast, useBreadcrumbs,
} from '@imajiner/admin-sdk/ui';
import { ArrowUp, Bot, ImagePlus, MessageSquarePlus, Search, ShieldCheck, Square, X } from 'lucide-react';
import { ChangeCard } from '../components/ChangeCard';
import { ConfirmationCard } from '../components/ConfirmationCard';
import { ToolCard, type ToolPart } from '../components/ToolCard';
import {
    type Area, type Change, type Confirmation, type ConversationSummary, type Tier, type Usage, compact, parseOutput, request, when, xsrfToken,
} from '../lib';

type Metadata = { conversationId?: string | null; requestId?: number; refused?: string; blocked?: boolean };
type Message = UIMessage<Metadata>;

type Props = {
    enabled: boolean;
    tiers: Tier[];
    defaultTier: string;
    hasProvider: boolean;
    areas: Record<Area, boolean>;
    tools: { name: string; area: Area | null }[];
    showToolCalls: boolean;
    usage: Usage;
    canViewLogs: boolean;
    conversations: ConversationSummary[];
    conversation: { id: string; title: string; messages: Message[]; changes: Record<number, Change>; confirmations: Record<string, string> } | null;
    attachments: { types: string[]; maxKb: number };
    urls: { chat: string; base: string };
};

const TIER_KEY = 'sunrice.ai-assistant.tier';

function storedTier(tiers: Tier[], fallback: string): string {
    try {
        const saved = window.localStorage.getItem(TIER_KEY);
        if (saved && tiers.some((tier) => tier.key === saved && tier.available)) return saved;
    } catch {
        // Storage can be blocked; the default tier is fine.
    }
    return fallback;
}

export default function Chat(props: Props) {
    useBreadcrumbs([{ label: t('AI assistant') }]);
    const [conversations, setConversations] = useState(props.conversations);
    const [usage, setUsage] = useState(props.usage);
    const [search, setSearch] = useState('');
    const [tier, setTier] = useState(() => storedTier(props.tiers, props.defaultTier));
    const current = props.conversation;

    const refresh = async (query = search) => {
        try {
            const result = await request<{ conversations: ConversationSummary[]; usage: Usage }>(adminUrl(`ai-assistant/conversations?search=${encodeURIComponent(query)}`));
            setConversations(result.conversations);
            setUsage(result.usage);
        } catch {
            // The list is a convenience; a failed refresh keeps the old one.
        }
    };

    useEffect(() => {
        const timer = window.setTimeout(() => refresh(search), 250);
        return () => window.clearTimeout(timer);
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [search]);

    const chooseTier = (key: string) => {
        setTier(key);
        try {
            window.localStorage.setItem(TIER_KEY, key);
        } catch {
            // Remembering the choice is optional.
        }
    };

    const menu = [
        ...(props.canViewLogs ? [
            { label: t('Assistant log'), href: adminUrl('ai-assistant/logs') },
            { label: t('Usage'), href: adminUrl('ai-assistant/usage') },
        ] : []),
    ];

    return (
        <div>
            <PageHeader title={t('AI assistant')} description={t('Ask about sales, stock and orders, or have it edit products, pages, menus and the theme. Every change shows here with an Undo button.')}
                menu={menu.length ? menu : undefined} />
            <div className="aia-chat aia:flex aia:gap-4">
                <aside className="aia:hidden aia:md:flex aia:w-64 aia:shrink-0 aia:flex-col aia:rounded-xl aia:border aia:border-border aia:bg-card aia:shadow-card aia:overflow-hidden">
                    <div className="aia:p-2 aia:space-y-2 aia:border-b aia:border-border">
                        <Button asChild variant={current ? 'outline' : 'secondary'} className="aia:w-full aia:justify-start">
                            <Link href={props.urls.base}><MessageSquarePlus className="aia:size-4" /> {t('New chat')}</Link>
                        </Button>
                        <label className="aia:relative aia:block">
                            <Search className="aia:absolute aia:left-2.5 aia:top-1/2 aia:-translate-y-1/2 aia:size-3.5 aia:text-muted-foreground" aria-hidden />
                            <input value={search} onChange={(e) => setSearch(e.target.value)} placeholder={t('Search chats')} aria-label={t('Search chats')}
                                className="aia:h-8 aia:w-full aia:rounded-md aia:border aia:border-input aia:bg-background aia:pl-8 aia:pr-2 aia:text-sm aia:outline-none aia:focus-visible:ring-4 aia:focus-visible:ring-ring-glow aia:focus-visible:border-ring" />
                        </label>
                    </div>
                    <nav className="aia:flex-1 aia:overflow-y-auto aia:p-1.5" aria-label={t('Chats')}>
                        {conversations.length === 0 && (
                            <p className="aia:px-2 aia:py-6 aia:text-center aia:text-xs aia:text-muted-foreground">{search ? t('No chats match.') : t('Your chats show here.')}</p>
                        )}
                        {conversations.map((c, index) => (
                            <Link key={c.id} href={`${props.urls.base}/c/${c.id}`} preserveScroll
                                className={`sunrice-row-in aia:flex aia:items-baseline aia:gap-2 aia:rounded-md aia:px-2 aia:py-1.5 aia:text-sm aia:transition-colors ${c.id === current?.id ? 'aia:bg-accent-tint aia:font-medium' : 'aia:hover:bg-muted/60'}`}
                                style={{ '--i': index } as CSSProperties}>
                                <span className="aia:flex-1 aia:truncate">{c.title || t('Untitled')}</span>
                                <span className="aia:shrink-0 aia:text-[11px] aia:text-muted-foreground">{when(c.updated_at)}</span>
                            </Link>
                        ))}
                    </nav>
                    <UsageFooter usage={usage} />
                </aside>
                <ChatPane key={current?.id ?? 'new'} {...props} tier={tier} onTier={chooseTier} onSaved={() => refresh()} />
            </div>
        </div>
    );
}

function UsageFooter({ usage }: { usage: Usage }) {
    const cap = usage.limits.user_daily_tokens;
    const share = cap ? Math.min(1, usage.today.tokens / cap) : null;
    return (
        <div className="aia:border-t aia:border-border aia:px-3 aia:py-2 aia:text-xs aia:text-muted-foreground">
            <div className="aia:flex aia:justify-between">
                <span>{t('Today')}</span>
                <span>{compact(usage.today.tokens)}{cap ? ` / ${compact(cap)}` : ''} {t('tokens')}</span>
            </div>
            {share !== null && (
                <div className="aia:mt-1.5 aia:h-1 aia:rounded-full aia:bg-muted aia:overflow-hidden">
                    <div className={`aia:h-full aia:rounded-full ${share > 0.9 ? 'aia:bg-destructive' : 'aia:bg-primary'}`} style={{ width: `${share * 100}%` }} />
                </div>
            )}
        </div>
    );
}

type PaneProps = Props & { tier: string; onTier: (key: string) => void; onSaved: () => void };

function ChatPane({ conversation, urls, tiers, tier, onTier, onSaved, enabled, hasProvider, attachments, areas, showToolCalls }: PaneProps) {
    const idRef = useRef<string | null>(conversation?.id ?? null);
    const tierRef = useRef(tier);
    tierRef.current = tier;
    const [changes, setChanges] = useState<Record<number, Change>>(conversation?.changes ?? {});
    const [confirmations, setConfirmations] = useState<Record<string, string>>(conversation?.confirmations ?? {});
    const [input, setInput] = useState('');
    const [files, setFiles] = useState<FileUIPart[]>([]);
    const fileInput = useRef<HTMLInputElement>(null);
    const textarea = useRef<HTMLTextAreaElement>(null);
    const bottom = useRef<HTMLDivElement>(null);

    const transport = useMemo(() => new DefaultChatTransport<Message>({
        api: urls.chat,
        credentials: 'same-origin',
        headers: () => ({ 'X-XSRF-TOKEN': xsrfToken(), 'X-Requested-With': 'XMLHttpRequest' }),
        // The server keeps the conversation; only the new message goes up.
        prepareSendMessagesRequest: ({ messages }) => ({
            body: { messages: messages.slice(-1), conversation_id: idRef.current, tier: tierRef.current },
        }),
    }), [urls.chat]);

    const { messages, sendMessage, status, stop, error } = useChat<Message>({
        id: conversation?.id ?? undefined,
        messages: conversation?.messages ?? [],
        transport,
        onFinish: ({ message }) => {
            const id = message.metadata?.conversationId;
            if (id && !idRef.current) {
                idRef.current = id;
                window.history.replaceState(window.history.state, '', `${urls.base}/c/${id}`);
            }
            onSaved();
        },
        onError: (e) => {
            toast.error(e.message || t('The assistant could not answer.'));
            onSaved();
        },
    });

    const busy = status === 'submitted' || status === 'streaming';

    useEffect(() => {
        bottom.current?.scrollIntoView({ block: 'end', behavior: status === 'streaming' ? 'auto' : 'smooth' });
    }, [messages, status]);

    const submit = (e?: FormEvent) => {
        e?.preventDefault();
        const text = input.trim();
        if (!text || busy) return;
        sendMessage({ text, files });
        setInput('');
        setFiles([]);
    };

    const onKeyDown = (e: KeyboardEvent<HTMLTextAreaElement>) => {
        if (e.key === 'Enter' && !e.shiftKey && !e.nativeEvent.isComposing) {
            e.preventDefault();
            submit();
        }
    };

    const addFiles = async (list: FileList | null) => {
        if (!list) return;
        const next: FileUIPart[] = [];
        for (const file of Array.from(list)) {
            if (!attachments.types.includes(file.type)) {
                toast.error(t(':name: only images (PNG, JPEG, WebP or GIF) can be attached.', { name: file.name }));
                continue;
            }
            if (file.size > attachments.maxKb * 1024) {
                toast.error(t(':name is larger than :size KB.', { name: file.name, size: attachments.maxKb }));
                continue;
            }
            const url = await new Promise<string>((resolve, reject) => {
                const reader = new FileReader();
                reader.onload = () => resolve(String(reader.result));
                reader.onerror = () => reject(reader.error);
                reader.readAsDataURL(file);
            });
            next.push({ type: 'file', mediaType: file.type, filename: file.name, url });
        }
        setFiles((current) => [...current, ...next].slice(0, 4));
    };

    const updateChange = (change: Change) => setChanges((current) => ({ ...current, [change.id]: change }));
    const answered = (card: Confirmation, approved: boolean) => {
        setConfirmations((current) => ({ ...current, [card.id]: card.status }));
        if (approved && !busy) sendMessage({ text: t('Confirmed, go ahead.') });
    };
    const selected = tiers.find((option) => option.key === tier);
    const disabled = !enabled || !hasProvider;

    return (
        <section className="aia:flex aia:min-w-0 aia:flex-1 aia:flex-col aia:rounded-xl aia:border aia:border-border aia:bg-card aia:shadow-card aia:overflow-hidden" aria-label={t('Chat')}>
            <div className="aia:flex-1 aia:overflow-y-auto" role="log" aria-live="polite">
                <div className="aia:mx-auto aia:max-w-3xl aia:px-4 aia:py-6 aia:space-y-6">
                    {messages.length === 0 && <Welcome areas={areas} onPick={(text) => { setInput(text); textarea.current?.focus(); }} />}
                    {messages.map((message) => (
                        <MessageView key={message.id} message={message} changes={changes} onChange={updateChange} confirmations={confirmations} onAnswer={answered}
                            showToolCalls={showToolCalls} streaming={busy && message === messages[messages.length - 1]} />
                    ))}
                    {status === 'submitted' && (
                        <div className="aia:flex aia:items-center aia:gap-2 aia:text-sm aia:text-muted-foreground">
                            <Avatar /> <span className="aia:animate-pulse">{t('Thinking…')}</span>
                        </div>
                    )}
                    {error && status === 'error' && (
                        <div className="aia:rounded-lg aia:border aia:border-destructive/40 aia:bg-destructive/5 aia:px-3 aia:py-2 aia:text-sm aia:text-destructive">
                            {error.message || t('The assistant could not answer. Try again.')}
                        </div>
                    )}
                    <div ref={bottom} />
                </div>
            </div>

            <form onSubmit={submit} className="aia:border-t aia:border-border aia:bg-background/60 aia:p-3">
                <div className="aia:mx-auto aia:max-w-3xl">
                    {disabled && (
                        <p className="aia:mb-2 aia:rounded-md aia:bg-muted aia:px-3 aia:py-2 aia:text-sm aia:text-muted-foreground">
                            {!enabled ? t('The assistant is switched off (AI_ASSISTANT_ENABLED).') : t('No AI provider is set up yet: add OPENROUTER_API_KEY (or another provider\'s key) to .env.')}
                        </p>
                    )}
                    <div className="aia:rounded-xl aia:border aia:border-input aia:bg-background aia:shadow-card aia:transition-shadow aia:focus-within:border-ring aia:focus-within:ring-4 aia:focus-within:ring-ring-glow"
                        onDragOver={(e) => e.preventDefault()} onDrop={(e) => { e.preventDefault(); addFiles(e.dataTransfer.files); }}>
                        {files.length > 0 && (
                            <div className="aia:flex aia:flex-wrap aia:gap-2 aia:px-3 aia:pt-3">
                                {files.map((file, index) => (
                                    <div key={index} className="aia:relative aia:size-14 aia:overflow-hidden aia:rounded-md aia:border aia:border-border">
                                        <img src={file.url} alt={file.filename ?? ''} className="aia:size-full aia:object-cover" />
                                        <button type="button" onClick={() => setFiles(files.filter((_, i) => i !== index))} aria-label={t('Remove :name', { name: file.filename ?? '' })}
                                            className="aia:absolute aia:right-0.5 aia:top-0.5 aia:rounded-full aia:bg-background/90 aia:p-0.5 aia:shadow-pop">
                                            <X className="aia:size-3" />
                                        </button>
                                    </div>
                                ))}
                            </div>
                        )}
                        <textarea ref={textarea} value={input} onChange={(e) => setInput(e.target.value)} onKeyDown={onKeyDown}
                            onPaste={(e) => { if (e.clipboardData.files.length) { e.preventDefault(); addFiles(e.clipboardData.files); } }}
                            rows={2} disabled={disabled} aria-label={t('Message')}
                            placeholder={t('Ask about your store, or tell it what to change…')}
                            className="aia:block aia:w-full aia:resize-none aia:bg-transparent aia:px-3 aia:pt-3 aia:pb-1 aia:text-sm aia:outline-none aia:max-h-48 aia:field-sizing-content aia:placeholder:text-muted-foreground" />
                        <div className="aia:flex aia:items-center aia:gap-1.5 aia:px-2 aia:pb-2">
                            <input ref={fileInput} type="file" hidden multiple accept={attachments.types.join(',')} onChange={(e) => { addFiles(e.target.files); e.target.value = ''; }} />
                            <Tooltip>
                                <TooltipTrigger asChild>
                                    <Button type="button" variant="ghost" size="icon" onClick={() => fileInput.current?.click()} disabled={disabled} aria-label={t('Attach an image')}>
                                        <ImagePlus className="aia:size-4" />
                                    </Button>
                                </TooltipTrigger>
                                <TooltipContent>{t('Attach an image')}</TooltipContent>
                            </Tooltip>
                            {tiers.length > 1 && (
                                <Select value={tier} onValueChange={onTier}>
                                    <SelectTrigger className="aia:h-8 aia:w-auto aia:max-w-56 aia:border-transparent aia:bg-transparent aia:shadow-none aia:text-xs" aria-label={t('Assistant mode')}>
                                        <SelectValue>{selected ? t(selected.label) : tier}</SelectValue>
                                    </SelectTrigger>
                                    <SelectContent>
                                        {tiers.map((option) => (
                                            <SelectItem key={option.key} value={option.key} disabled={!option.available}>{t(option.label)}</SelectItem>
                                        ))}
                                    </SelectContent>
                                </Select>
                            )}
                            <span className="aia:ml-auto aia:hidden aia:sm:flex aia:items-center aia:gap-1 aia:text-[11px] aia:text-muted-foreground">
                                <ShieldCheck className="aia:size-3" aria-hidden /> {t('Changes apply at once and can be undone')}
                            </span>
                            {busy ? (
                                <Button type="button" size="icon" variant="secondary" onClick={() => stop()} aria-label={t('Stop')} className="aia:ml-auto aia:sm:ml-2 aia:rounded-full">
                                    <Square className="aia:size-3.5 aia:fill-current" />
                                </Button>
                            ) : (
                                <Button type="submit" size="icon" disabled={disabled || !input.trim()} aria-label={t('Send')} className="aia:ml-auto aia:sm:ml-2 aia:rounded-full">
                                    <ArrowUp className="aia:size-4" />
                                </Button>
                            )}
                        </div>
                    </div>
                </div>
            </form>
        </section>
    );
}

function Avatar() {
    return (
        <span className="aia:flex aia:size-7 aia:shrink-0 aia:items-center aia:justify-center aia:rounded-full aia:bg-accent-tint aia:text-primary">
            <Bot className="aia:size-4" aria-hidden />
        </span>
    );
}

function MessageView({ message, changes, onChange, confirmations, onAnswer, showToolCalls, streaming }: {
    message: Message; changes: Record<number, Change>; onChange: (c: Change) => void;
    confirmations: Record<string, string>; onAnswer: (card: Confirmation, approved: boolean) => void; showToolCalls: boolean; streaming: boolean;
}) {
    if (message.role === 'user') {
        const text = message.parts.filter((p) => p.type === 'text').map((p) => (p as { text: string }).text).join('\n');
        const images = message.parts.filter((p): p is FileUIPart => p.type === 'file' && (p as FileUIPart).mediaType?.startsWith('image/'));
        return (
            <div className="aia-message-in aia:flex aia:flex-col aia:items-end aia:gap-2">
                {images.length > 0 && (
                    <div className="aia:flex aia:gap-2">
                        {images.map((img, i) => <img key={i} src={img.url} alt={img.filename ?? ''} className="aia:size-20 aia:rounded-lg aia:border aia:border-border aia:object-cover" />)}
                    </div>
                )}
                <div className="aia:max-w-[85%] aia:rounded-2xl aia:rounded-br-md aia:bg-secondary aia:px-4 aia:py-2 aia:text-sm aia:whitespace-pre-wrap aia:break-words">{text}</div>
            </div>
        );
    }

    const refused = message.metadata?.refused || message.metadata?.blocked;
    // Tools first, then the reply: the same order live and when a chat is reopened (history keeps text before tools).
    const rendered = [...message.parts].sort((a, b) => Number(a.type === 'text') - Number(b.type === 'text')).map((part, index) => {
        if (part.type === 'text') {
            if (!part.text) return null;
            return (
                <div key={index} className={refused ? 'aia-md aia:rounded-lg aia:border aia:border-border aia:bg-muted/50 aia:px-3 aia:py-2 aia:text-sm' : 'aia-md aia:text-sm'}>
                    <Streamdown prefix="aia" controls={false} isAnimating={streaming} mode={streaming ? 'streaming' : 'static'} linkSafety={{ enabled: false }}>{part.text}</Streamdown>
                </div>
            );
        }
        if (part.type.startsWith('tool-') || part.type === 'dynamic-tool') {
            const tool = part as unknown as ToolPart;
            const output = parseOutput(tool.output);
            const card = output?.change as Change | undefined;
            const ask = output?.confirmation as Confirmation | undefined;
            if (!showToolCalls && !card?.id && !ask?.id) return null;
            return (
                <div key={tool.toolCallId ?? index} className="aia:space-y-2">
                    {showToolCalls && <ToolCard part={tool} output={output} />}
                    {card?.id && <ChangeCard change={changes[card.id] ?? card} onChange={onChange} />}
                    {ask?.id && <ConfirmationCard confirmation={{ ...ask, status: confirmations[ask.id] ?? ask.status }} onAnswer={onAnswer} />}
                </div>
            );
        }
        return null;
    }).filter(Boolean);

    if (rendered.length === 0 && !streaming) return null;

    return (
        <div className="aia-message-in aia:flex aia:gap-3">
            <Avatar />
            <div className="aia:min-w-0 aia:flex-1 aia:space-y-3 aia:pt-0.5">
                {rendered.length > 0 ? rendered : <span className="aia:text-sm aia:text-muted-foreground aia:animate-pulse">{t('Thinking…')}</span>}
            </div>
        </div>
    );
}

const SUGGESTIONS: { text: string; area?: Area }[] = [
    { text: 'How were sales in the last 7 days?' },
    { text: 'Which products are running low on stock?' },
    { text: 'Show the latest orders that still need to be shipped.' },
    { text: 'Which templates render my home page?', area: 'layout' },
    { text: 'Rewrite the description of my best-selling product to be more persuasive.', area: 'products' },
    { text: 'Add a "Sale" link to the main menu.', area: 'layout' },
];

function Welcome({ areas, onPick }: { areas: Record<Area, boolean>; onPick: (text: string) => void }) {
    return (
        <div className="aia:flex aia:flex-col aia:items-center aia:py-10 aia:text-center">
            <span className="aia:flex aia:size-12 aia:items-center aia:justify-center aia:rounded-2xl aia:bg-accent-tint aia:text-primary aia:shadow-card">
                <Bot className="aia:size-6" aria-hidden />
            </span>
            <h2 className="sunrice-page-title aia:mt-4 aia:text-xl">{t('How can I help with the store?')}</h2>
            <p className="aia:mt-1 aia:max-w-md aia:text-sm aia:text-muted-foreground">
                {t('Answers come from your store\'s own data. Changes go live at once, are logged, and each one can be undone.')}
            </p>
            <div className="aia:mt-6 aia:grid aia:w-full aia:max-w-xl aia:gap-2 aia:sm:grid-cols-2">
                {SUGGESTIONS.filter((s) => !s.area || areas[s.area]).map((s, index) => (
                    <button key={s.text} type="button" onClick={() => onPick(t(s.text))} style={{ '--i': index } as CSSProperties}
                        className="sunrice-row-in aia:rounded-lg aia:border aia:border-border aia:bg-card aia:px-3 aia:py-2 aia:text-left aia:text-sm aia:transition-colors aia:hover:bg-muted/50 aia:active:scale-[0.98]">
                        {t(s.text)}
                    </button>
                ))}
            </div>
        </div>
    );
}
