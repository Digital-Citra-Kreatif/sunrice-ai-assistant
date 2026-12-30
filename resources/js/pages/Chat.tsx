import { Link } from '@inertiajs/react';
import { useChat } from '@ai-sdk/react';
import { DefaultChatTransport, type FileUIPart, type UIMessage } from 'ai';
import { type CSSProperties, type FormEvent, type KeyboardEvent, useEffect, useMemo, useRef, useState } from 'react';
import { adminUrl, t } from '@imajiner/admin-sdk';
import {
    Button, DeveloperHelp, Dialog, DialogContent, DialogFooter, DialogHeader, DialogTitle, Input, Label, PageHeader, Select, SelectContent, SelectItem, SelectTrigger, SelectValue, Tooltip, TooltipContent, TooltipTrigger, toast, useBreadcrumbs,
} from '@imajiner/admin-sdk/ui';
import { ArrowUp, Bot, File as FileIcon, FileJson, FileSpreadsheet, FileText, LoaderCircle, MessageSquarePlus, MessagesSquare, Paperclip, RotateCcw, Search, ShieldCheck, Square, X } from 'lucide-react';
import { ChangeCard } from '../components/ChangeCard';
import { Answer } from '../components/Answer';
import { ConfirmationCard } from '../components/ConfirmationCard';
import { ToolCard, type ToolPart } from '../components/ToolCard';
import {
    type Area, type Change, type Confirmation, type ConversationSummary, type Tier, type Usage, compact, parseOutput, request, when, xsrfToken,
} from '../lib';

type Metadata = { conversationId?: string | null; requestId?: number; refused?: string; blocked?: boolean; ended?: Ended | null };
/** Why an answer isn't whole. */
type Ended = 'stopped' | 'error' | 'length';
type Message = UIMessage<Metadata>;

type Props = {
    enabled: boolean;
    settingsUrl: string | null;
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
    attachments: { types: Record<string, string>; maxKb: number; maxTotalKb: number; maxFiles: number };
    urls: { chat: string; base: string; attachments: string };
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
    const [listing, setListing] = useState(false);
    const [tier, setTier] = useState(() => storedTier(props.tiers, props.defaultTier));
    // A chat that starts here gets its id with the first answer.
    const [open, setOpen] = useState(props.conversation?.id);
    const [renaming, setRenaming] = useState(false);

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
        ...(open ? [{ label: t('Rename this chat'), onSelect: () => setRenaming(true) }] : []),
        ...(props.canViewLogs ? [
            { label: t('Assistant log'), href: adminUrl('ai-assistant/logs') },
            { label: t('Usage'), href: adminUrl('ai-assistant/usage') },
        ] : []),
    ];

    const list = (
        <>
            <div className="aia:p-2 aia:space-y-2 aia:border-b aia:border-border">
                <Button asChild variant={open ? 'outline' : 'secondary'} className="aia:w-full aia:justify-start">
                    <Link href={props.urls.base}><MessageSquarePlus className="aia:size-4" /> {t('New chat')}</Link>
                </Button>
                <label className="aia:relative aia:block">
                    <Search className="aia:absolute aia:left-2.5 aia:top-1/2 aia:-translate-y-1/2 aia:size-3.5 aia:text-muted-foreground" aria-hidden />
                    <input value={search} onChange={(e) => setSearch(e.target.value)} placeholder={t('Search chats')} aria-label={t('Search chats')}
                        className="aia:h-8 aia:w-full aia:rounded-md aia:border aia:border-input aia:bg-background aia:pl-8 aia:pr-2 aia:text-sm aia:outline-none aia:focus-visible:ring-4 aia:focus-visible:ring-ring-glow aia:focus-visible:border-ring" />
                </label>
            </div>
            <nav className="aia:min-h-0 aia:flex-1 aia:overflow-y-auto aia:p-1.5" aria-label={t('Chats')}>
                {conversations.length === 0 && (
                    <p className="aia:px-2 aia:py-6 aia:text-center aia:text-xs aia:text-muted-foreground">{search ? t('No chats match.') : t('Your chats show here.')}</p>
                )}
                {conversations.map((c, index) => (
                    <Link key={c.id} href={`${props.urls.base}/c/${c.id}`} preserveScroll
                        className={`sunrice-row-in aia:flex aia:items-baseline aia:gap-2 aia:rounded-md aia:px-2 aia:py-1.5 aia:text-sm aia:transition-colors ${c.id === open ? 'aia:bg-accent-tint aia:font-medium' : 'aia:hover:bg-muted/60'}`}
                        style={{ '--i': index } as CSSProperties}>
                        <span className="aia:flex-1 aia:truncate">{c.title || t('Untitled')}</span>
                        <span className="aia:shrink-0 aia:text-xs aia:text-muted-foreground">{when(c.updated_at)}</span>
                    </Link>
                ))}
            </nav>
            <UsageFooter usage={usage} />
        </>
    );

    return (
        <div className="aia:flex aia:flex-col aia:gap-6">
            <PageHeader title={t('AI assistant')} description={t('Ask about sales, stock and orders, or have it edit products, pages, menus and the theme. Changes show here, with an Undo button where they can be undone.')}
                menu={menu.length ? menu : undefined}
                actions={(
                    <>
                        <Button variant="outline" className="aia:md:hidden" onClick={() => setListing(true)}><MessagesSquare className="aia:size-4" /> {t('Your chats')}</Button>
                        <Button asChild variant="outline" className="aia:md:hidden"><Link href={props.urls.base}><MessageSquarePlus className="aia:size-4" /> {t('New chat')}</Link></Button>
                    </>
                )} />
            <div className="aia-chat aia:flex aia:gap-4">
                <aside className="aia:hidden aia:md:flex aia:w-64 aia:shrink-0 aia:flex-col aia:rounded-xl aia:border aia:border-border aia:bg-card aia:shadow-card aia:overflow-hidden">{list}</aside>
                <ChatPane key={props.conversation?.id ?? 'new'} {...props} tier={tier} onTier={chooseTier} onSaved={(id) => { setOpen(id ?? open); refresh(); }} />
            </div>
            <Dialog open={listing} onOpenChange={setListing}>
                {/* The focus is on the dialog, not in the search: that would open the keyboard of a phone. */}
                <DialogContent aria-describedby={undefined} onOpenAutoFocus={(e: Event) => { e.preventDefault(); (e.currentTarget as HTMLElement).focus(); }}>
                    <DialogHeader><DialogTitle>{t('Your chats')}</DialogTitle></DialogHeader>
                    <div className="aia:flex aia:max-h-[60dvh] aia:min-w-0 aia:flex-col">{list}</div>
                </DialogContent>
            </Dialog>
            {open && renaming && (
                <RenameDialog url={`${props.urls.base}/conversations/${open}`} title={conversations.find((c) => c.id === open)?.title ?? props.conversation?.title ?? ''}
                    onClose={() => setRenaming(false)} onRenamed={() => refresh()} />
            )}
        </div>
    );
}

function RenameDialog({ url, title, onClose, onRenamed }: { url: string; title: string; onClose: () => void; onRenamed: () => void }) {
    const [name, setName] = useState(title);
    const [error, setError] = useState<string>();
    const [busy, setBusy] = useState(false);
    const save = async (e: FormEvent) => {
        e.preventDefault();
        setBusy(true);
        try {
            await request(url, { method: 'PATCH', body: JSON.stringify({ title: name }) });
            toast.success(t('Saved.'));
            onRenamed();
            onClose();
        } catch (e) {
            setError((e as Error).message);
            setBusy(false);
        }
    };

    return (
        <Dialog open onOpenChange={onClose}>
            <DialogContent aria-describedby={undefined}>
                <form onSubmit={save} noValidate className="aia:grid aia:gap-4">
                    <DialogHeader><DialogTitle>{t('Rename this chat')}</DialogTitle></DialogHeader>
                    <div className="aia:grid aia:gap-2">
                        <Label htmlFor="chat-name">{t('Name')}</Label>
                        <Input id="chat-name" value={name} onChange={(e: { target: { value: string } }) => { setName(e.target.value); setError(undefined); }} maxLength={120}
                            aria-invalid={error ? true : undefined} aria-describedby={error ? 'chat-name-error' : undefined} />
                        {error && <p id="chat-name-error" role="alert" className="aia:text-sm aia:text-destructive">{error}</p>}
                    </div>
                    <DialogFooter>
                        <Button type="button" variant="ghost" onClick={onClose}>{t('Cancel')}</Button>
                        <Button type="submit" disabled={busy}>{busy && <LoaderCircle className="aia:size-4 aia:animate-spin" />} {t('Save')}</Button>
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>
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

type PaneProps = Props & { tier: string; onTier: (key: string) => void; onSaved: (id: string | null) => void };

function ChatPane({ conversation, urls, tiers, tier, onTier, onSaved, enabled, settingsUrl, hasProvider, attachments, areas, showToolCalls }: PaneProps) {
    const idRef = useRef<string | null>(conversation?.id ?? null);
    const tierRef = useRef(tier);
    tierRef.current = tier;
    const [changes, setChanges] = useState<Record<number, Change>>(conversation?.changes ?? {});
    const [confirmations, setConfirmations] = useState<Record<string, string>>(conversation?.confirmations ?? {});
    const [input, setInput] = useState('');
    const [files, setFiles] = useState<Pending[]>([]);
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

    const { messages, setMessages, sendMessage, status, stop, error } = useChat<Message>({
        id: conversation?.id ?? undefined,
        messages: conversation?.messages ?? [],
        transport,
        onFinish: ({ message, isAbort }) => {
            const id = message.metadata?.conversationId;
            if (id && !idRef.current) {
                idRef.current = id;
                window.history.replaceState(window.history.state, '', `${urls.base}/c/${id}`);
            }
            if (isAbort) setMessages((all) => all.map((m) => (m.id === message.id && m.role === 'assistant' ? { ...m, metadata: { ...m.metadata, ended: 'stopped' } } : m)));
            onSaved(idRef.current);
        },
        onError: (e) => {
            toast.error(e.message || t('The assistant could not answer.'));
            onSaved(idRef.current);
        },
    });

    const disabled = !enabled || !hasProvider;
    const busy = status === 'submitted' || status === 'streaming';
    const last = messages[messages.length - 1];

    useEffect(() => {
        if (messages.length === 0) return; // What it is for is read from the top.
        bottom.current?.scrollIntoView({ block: 'end', behavior: status === 'streaming' ? 'auto' : 'smooth' });
    }, [messages, status]);

    const uploading = files.some((file) => !file.url);
    const submit = (e?: FormEvent) => {
        e?.preventDefault();
        const text = input.trim();
        if ((!text && files.length === 0) || busy || uploading) return;
        sendMessage({
            text,
            files: files.map((file) => ({ type: 'file', mediaType: file.mediaType, filename: file.name, url: file.url!, providerMetadata: { aia: { size: file.size } } })),
        });
        files.forEach((file) => file.preview && URL.revokeObjectURL(file.preview));
        setInput('');
        setFiles([]);
    };

    const onKeyDown = (e: KeyboardEvent<HTMLTextAreaElement>) => {
        if (e.key === 'Enter' && !e.shiftKey && !e.nativeEvent.isComposing) {
            e.preventDefault();
            submit();
        }
    };

    const addFiles = (list: FileList | null) => {
        if (!list) return;
        let count = files.length;
        let total = files.reduce((sum, file) => sum + file.size, 0);
        const next: Pending[] = [];
        for (const file of Array.from(list)) {
            const extension = file.name.includes('.') ? file.name.split('.').pop()!.toLowerCase() : '';
            const mediaType = attachments.types[extension];
            if (!mediaType) {
                toast.error(t(':name can\'t be attached.', { name: file.name }));
                continue;
            }
            if (file.size > attachments.maxKb * 1024) {
                toast.error(t(':name is larger than :size.', { name: file.name, size: readableKb(attachments.maxKb) }));
                continue;
            }
            if (count >= attachments.maxFiles) {
                toast.error(t(':name: at most :count files per message.', { name: file.name, count: attachments.maxFiles }));
                continue;
            }
            if (total + file.size > attachments.maxTotalKb * 1024) {
                toast.error(t(':name: at most :size per message.', { name: file.name, size: readableKb(attachments.maxTotalKb) }));
                continue;
            }
            count++;
            total += file.size;
            next.push({ key: `${Date.now()}-${Math.random()}`, name: file.name, size: file.size, mediaType, progress: 0,
                preview: mediaType.startsWith('image/') ? URL.createObjectURL(file) : undefined, file });
        }
        if (!next.length) return;
        setFiles((current) => [...current, ...next]);
        next.forEach((pending) => upload(urls.attachments, pending.file, (progress) => update(pending.key, { progress }))
            .then((stored) => update(pending.key, { url: stored.url, progress: 1 }))
            .catch((e: Error) => {
                toast.error(e.message || t(':name could not be attached.', { name: pending.name }));
                remove(pending.key);
            }));
    };
    const update = (key: string, patch: Partial<Pending>) => setFiles((current) => current.map((file) => (file.key === key ? { ...file, ...patch } : file)));
    const remove = (key: string) => setFiles((current) => {
        const preview = current.find((file) => file.key === key)?.preview;
        if (preview) URL.revokeObjectURL(preview);
        return current.filter((file) => file.key !== key);
    });

    const question = messages.filter((message) => message.role === 'user').at(-1);
    const again = question && !busy && !disabled ? () => sendMessage({ text: textOf(question), files: filesOf(question) }) : undefined;
    const updateChange = (change: Change) => setChanges((current) => ({ ...current, [change.id]: change }));
    const answered = (card: Confirmation, approved: boolean) => {
        setConfirmations((current) => ({ ...current, [card.id]: card.status }));
        if (approved && !busy) sendMessage({ text: t('Confirmed, go ahead.') });
    };
    const selected = tiers.find((option) => option.key === tier);

    return (
        <section className="aia:flex aia:min-w-0 aia:flex-1 aia:flex-col aia:rounded-xl aia:border aia:border-border aia:bg-card aia:shadow-card aia:overflow-hidden" aria-label={t('Chat')}>
            <div className="aia:flex-1 aia:overflow-y-auto" role="log" aria-live="polite">
                <div className="aia:mx-auto aia:max-w-3xl aia:px-4 aia:py-6 aia:space-y-6">
                    {messages.length === 0 && <Welcome areas={areas} onPick={(text) => { setInput(text); textarea.current?.focus(); }} />}
                    {messages.map((message) => (
                        <MessageView key={message.id} message={message} changes={changes} onChange={updateChange} confirmations={confirmations} onAnswer={answered}
                            showToolCalls={showToolCalls} streaming={busy && message === last} failed={status === 'error' && message === last} onRetry={message === last ? again : undefined} />
                    ))}
                    {last?.role === 'user' && !busy && status !== 'error' && <AnswerEnd onRetry={again} />}
                    {status === 'submitted' && (
                        <div className="aia:flex aia:items-center aia:gap-2 aia:text-sm aia:text-muted-foreground">
                            <Avatar /> <span className="aia:animate-pulse">{t('Thinking…')}</span>
                        </div>
                    )}
                    {error && status === 'error' && (
                        <div className="aia:rounded-lg aia:border aia:border-destructive/40 aia:bg-destructive/5 aia:px-3 aia:py-2 aia:text-sm aia:text-destructive">
                            {error.message || t('The assistant could not answer. Try again.')}
                            {last && !hasAnswer(last) && again && <div className="aia:mt-2"><Retry onClick={again} /></div>}
                        </div>
                    )}
                    <div ref={bottom} />
                </div>
            </div>

            <form onSubmit={submit} className="aia:border-t aia:border-border aia:bg-background/60 aia:p-3">
                <div className="aia:mx-auto aia:max-w-3xl">
                    {disabled && (
                        <div className="aia:mb-2 aia:rounded-md aia:bg-muted aia:px-3 aia:py-2 aia:text-sm aia:text-muted-foreground">
                            {!enabled ? (
                                <>
                                    {t('The AI assistant is off. You can still read your chats.')}
                                    {settingsUrl && <>{' '}<Link href={settingsUrl} className="aia:underline aia:underline-offset-4">{t('Turn it on in Settings')}</Link></>}
                                </>
                            ) : t('The AI assistant isn\'t set up yet, so it can\'t answer. Ask your developer to finish this.')}
                            {enabled && <DeveloperHelp className="aia:mt-1" text={t('Add the key of an AI provider to .env, then clear the config cache.')} code="OPENROUTER_API_KEY=" />}
                        </div>
                    )}
                    <div className="aia:rounded-xl aia:border aia:border-input aia:bg-background aia:shadow-card aia:transition-shadow aia:focus-within:border-ring aia:focus-within:ring-4 aia:focus-within:ring-ring-glow"
                        onDragOver={(e) => e.preventDefault()} onDrop={(e) => { e.preventDefault(); addFiles(e.dataTransfer.files); }}>
                        {files.length > 0 && (
                            <div className="aia:flex aia:flex-wrap aia:gap-2 aia:px-3 aia:pt-3">
                                {files.map((file) => (
                                    <FileChip key={file.key} name={file.name} size={file.size} mediaType={file.mediaType} thumb={file.preview}
                                        progress={file.url ? undefined : file.progress} onRemove={() => remove(file.key)} />
                                ))}
                            </div>
                        )}
                        <textarea ref={textarea} value={input} onChange={(e) => setInput(e.target.value)} onKeyDown={onKeyDown}
                            onPaste={(e) => { if (e.clipboardData.files.length) { e.preventDefault(); addFiles(e.clipboardData.files); } }}
                            rows={2} disabled={disabled} aria-label={t('Message')}
                            placeholder={t('Ask about your store, or tell it what to change…')}
                            className="aia:block aia:w-full aia:resize-none aia:bg-transparent aia:px-3 aia:pt-3 aia:pb-1 aia:text-sm aia:outline-none aia:max-h-48 aia:field-sizing-content aia:placeholder:text-muted-foreground" />
                        <div className="aia:flex aia:items-center aia:gap-1.5 aia:px-2 aia:pb-2">
                            <input ref={fileInput} type="file" hidden multiple accept={Object.keys(attachments.types).map((ext) => `.${ext}`).join(',')} onChange={(e) => { addFiles(e.target.files); e.target.value = ''; }} />
                            <Tooltip>
                                <TooltipTrigger asChild>
                                    <Button type="button" variant="ghost" size="icon" onClick={() => fileInput.current?.click()} disabled={disabled} aria-label={t('Attach files')}>
                                        <Paperclip className="aia:size-4" />
                                    </Button>
                                </TooltipTrigger>
                                <TooltipContent>{t('Attach files: images, PDF, Word, Excel, CSV, TXT, MD, JSON')}</TooltipContent>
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
                            <span className="aia:ml-auto aia:hidden aia:sm:flex aia:items-center aia:gap-1 aia:text-xs aia:text-muted-foreground">
                                <ShieldCheck className="aia:size-3" aria-hidden /> {t('Changes apply at once. Some can\'t be undone.')}
                            </span>
                            {busy ? (
                                <Button type="button" size="icon" variant="secondary" onClick={() => stop()} aria-label={t('Stop')} className="aia:ml-auto aia:sm:ml-2 aia:rounded-full">
                                    <Square className="aia:size-3.5 aia:fill-current" />
                                </Button>
                            ) : (
                                <Button type="submit" size="icon" disabled={disabled || uploading || (!input.trim() && files.length === 0)} aria-label={t('Send')} className="aia:ml-auto aia:sm:ml-2 aia:rounded-full">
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

type Pending = { key: string; name: string; size: number; mediaType: string; progress: number; preview?: string; url?: string; file: File };

function readableKb(kb: number): string {
    return kb >= 1024 ? `${Math.round((kb / 1024) * 10) / 10} MB` : `${kb} KB`;
}

function readableSize(bytes: number): string {
    return bytes >= 1024 * 1024 ? `${Math.round((bytes / 1048576) * 10) / 10} MB` : `${Math.max(1, Math.round(bytes / 1024))} KB`;
}

/** Uploads one attachment, reporting progress (0–1); resolves with where it is kept. */
function upload(url: string, file: File, onProgress: (progress: number) => void): Promise<{ id: string; url: string }> {
    return new Promise((resolve, reject) => {
        const xhr = new XMLHttpRequest();
        xhr.open('POST', url);
        xhr.withCredentials = true;
        xhr.setRequestHeader('Accept', 'application/json');
        xhr.setRequestHeader('X-Requested-With', 'XMLHttpRequest');
        xhr.setRequestHeader('X-XSRF-TOKEN', xsrfToken());
        xhr.upload.onprogress = (e) => e.lengthComputable && onProgress(e.loaded / e.total);
        xhr.onload = () => {
            let body: { id?: string; url?: string; message?: string; errors?: Record<string, string[]> } = {};
            try {
                body = JSON.parse(xhr.responseText);
            } catch {
                // Not JSON: a server error page.
            }
            if (xhr.status === 201 && body.url && body.id) resolve({ id: body.id, url: body.url });
            else reject(new Error(body.errors?.file?.[0] ?? body.message ?? ''));
        };
        xhr.onerror = () => reject(new Error(''));
        const data = new FormData();
        data.append('file', file);
        xhr.send(data);
    });
}

function FileChip({ name, size, mediaType, thumb, href, progress, onRemove }: {
    name: string; size?: number; mediaType?: string; thumb?: string; href?: string; progress?: number; onRemove?: () => void;
}) {
    const extension = name.includes('.') ? name.split('.').pop()!.toLowerCase() : '';
    const Icon = ['xlsx', 'csv'].includes(extension) ? FileSpreadsheet : extension === 'json' ? FileJson : mediaType?.startsWith('image/') ? FileIcon : FileText;
    const body = (
        <>
            <span className="aia:flex aia:size-9 aia:shrink-0 aia:items-center aia:justify-center aia:overflow-hidden aia:rounded-md aia:bg-muted aia:text-muted-foreground">
                {thumb ? <img src={thumb} alt="" className="aia:size-full aia:object-cover" /> : <Icon className="aia:size-4" aria-hidden />}
            </span>
            <span className="aia:min-w-0 aia:text-left aia:leading-tight">
                <span className="aia:block aia:truncate aia:text-xs aia:font-medium">{name}</span>
                <span className="aia:block aia:text-xs aia:text-muted-foreground">{[extension.toUpperCase(), size ? readableSize(size) : ''].filter(Boolean).join(' · ')}</span>
            </span>
        </>
    );
    return (
        <div className="aia-file aia:relative aia:flex aia:w-48 aia:max-w-full aia:items-center aia:overflow-hidden aia:rounded-lg aia:border aia:border-border aia:bg-card">
            {href ? (
                <a href={href} target="_blank" rel="noopener" className="aia:flex aia:min-w-0 aia:flex-1 aia:items-center aia:gap-2 aia:p-1.5 aia:hover:bg-muted/50">{body}</a>
            ) : (
                <div className="aia:flex aia:min-w-0 aia:flex-1 aia:items-center aia:gap-2 aia:p-1.5">{body}</div>
            )}
            {onRemove && (
                <button type="button" onClick={onRemove} aria-label={t('Remove :name', { name })}
                    className="aia:mr-1 aia:shrink-0 aia:rounded-full aia:p-1 aia:text-muted-foreground aia:hover:bg-muted aia:hover:text-foreground">
                    <X className="aia:size-3.5" />
                </button>
            )}
            {progress !== undefined && (
                <span className="aia:absolute aia:inset-x-0 aia:bottom-0 aia:h-0.5 aia:bg-muted" role="progressbar" aria-valuenow={Math.round(progress * 100)} aria-label={t('Uploading :name', { name })}>
                    <span className="aia:block aia:h-full aia:bg-primary aia:transition-[width]" style={{ width: `${Math.max(4, progress * 100)}%` }} />
                </span>
            )}
        </div>
    );
}

function Avatar() {
    return (
        <span className="aia:flex aia:size-7 aia:shrink-0 aia:items-center aia:justify-center aia:rounded-full aia:bg-accent-tint aia:text-primary">
            <Bot className="aia:size-4" aria-hidden />
        </span>
    );
}

const textOf = (message: Message) => message.parts.filter((p) => p.type === 'text').map((p) => (p as { text: string }).text).join('\n');
const filesOf = (message: Message) => message.parts.filter((p): p is FileUIPart => p.type === 'file');

/** Whether something of an answer came. One that fails at once leaves an empty message. */
const hasAnswer = (message: Message) => message.role === 'assistant' && message.parts.some((part) => {
    if (part.type === 'text') return part.text !== '';
    const output = parseOutput((part as { output?: unknown }).output);
    return Boolean(output?.change || output?.confirmation);
});

function MessageView({ message, changes, onChange, confirmations, onAnswer, showToolCalls, streaming, failed, onRetry }: {
    message: Message; changes: Record<number, Change>; onChange: (c: Change) => void;
    confirmations: Record<string, string>; onAnswer: (card: Confirmation, approved: boolean) => void; showToolCalls: boolean; streaming: boolean; failed: boolean; onRetry?: () => void;
}) {
    if (message.role === 'user') {
        const text = textOf(message);
        const files = filesOf(message);
        return (
            <div className="aia-message-in aia:flex aia:flex-col aia:items-end aia:gap-2">
                {files.length > 0 && (
                    <div className="aia:flex aia:max-w-[85%] aia:flex-wrap aia:justify-end aia:gap-2">
                        {files.map((file, i) => (
                            <FileChip key={i} name={file.filename ?? ''} mediaType={file.mediaType} href={file.url}
                                size={Number((file.providerMetadata?.aia as { size?: number } | undefined)?.size) || undefined}
                                thumb={file.mediaType?.startsWith('image/') ? file.url : undefined} />
                        ))}
                    </div>
                )}
                {text && <div className="aia:max-w-[85%] aia:rounded-2xl aia:rounded-br-md aia:bg-secondary aia:px-4 aia:py-2 aia:text-sm aia:whitespace-pre-wrap aia:break-words">{text}</div>}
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
                    <Answer text={part.text} streaming={streaming} />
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

    // A failure that happens now has its own message below.
    const end = !streaming && !failed && <AnswerEnd empty={rendered.length === 0} ended={message.metadata?.ended} onRetry={onRetry} />;
    if (rendered.length === 0 && !streaming) return end || null;

    return (
        <div className="aia-message-in aia:flex aia:gap-3">
            <Avatar />
            <div className="aia:min-w-0 aia:flex-1 aia:space-y-3 aia:pt-0.5">
                {rendered.length > 0 ? rendered : <span className="aia:text-sm aia:text-muted-foreground aia:animate-pulse">{t('Thinking…')}</span>}
                {end}
            </div>
        </div>
    );
}

/** One line under an answer that isn't whole, or in its place when nothing came. */
function AnswerEnd({ empty = true, ended, onRetry }: { empty?: boolean; ended?: Ended | null; onRetry?: () => void }) {
    const text = ended === 'stopped' ? t('This answer was stopped.')
        : empty ? t('No answer came. Ask it again, or in smaller parts.')
            : ended === 'length' ? t('This answer was cut off because it got too long. Ask for the rest.')
                : ended === 'error' ? t('Something went wrong, so this answer isn\'t complete.') : null;
    return text && (
        <div className="aia:flex aia:flex-wrap aia:items-center aia:gap-2">
            <p className="aia:text-xs aia:text-muted-foreground">{text}</p>
            {empty && ended !== 'stopped' && onRetry && <Retry onClick={onRetry} />}
        </div>
    );
}

/** Sends the question again. */
function Retry({ onClick }: { onClick: () => void }) {
    return <Button type="button" variant="outline" size="sm" onClick={onClick}><RotateCcw className="aia:size-3.5" /> {t('Try again')}</Button>;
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
                {t('Answers come from your store\'s own data. Changes are logged, and most go live at once. Some can\'t be undone, and their card says so.')}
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
