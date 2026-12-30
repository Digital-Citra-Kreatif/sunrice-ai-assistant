import { router } from '@inertiajs/react';
import { type CSSProperties, useState } from 'react';
import { adminUrl, t } from '@imajiner/admin-sdk';
import {
    Badge, Button, Card, CardContent, Dialog, DialogContent, DialogDescription, DialogHeader, DialogTitle, Input, PageHeader, Select, SelectContent,
    SelectItem, SelectTrigger, SelectValue, Table, TableBody, TableCell, TableHead, TableHeader, TableRow, useBreadcrumbs,
} from '@imajiner/admin-sdk/ui';
import { ChangeCard } from '../components/ChangeCard';
import { type Change, compact, locale, request } from '../lib';

type Row = {
    id: number; user: string | null; user_id: number | null; ip: string | null; status: string; provider: string | null; model: string | null;
    requested_model: string | null; fallback: number | null; prompt: string | null; error: string | null; tokens_in: number; tokens_out: number;
    latency_ms: number | null; created_at: string;
};
type Detail = Row & { user_agent: string | null; conversation_id: string | null; response: string | null; tool_calls: unknown[]; changes: Change[] };
type Filters = { status?: string; user?: number; model?: string; search?: string; from?: string; to?: string };
type Props = {
    filters: Filters;
    requests: { data: Row[]; current_page: number; last_page: number; total: number };
    users: { id: number; name: string }[];
    models: string[];
    keepDays: number | null;
};

const STATUS: Record<string, { label: string; variant: string }> = {
    ok: { label: 'Answered', variant: 'secondary' },
    error: { label: 'Error', variant: 'destructive' },
    stopped: { label: 'Stopped', variant: 'outline' },
    refused: { label: 'Refused', variant: 'outline' },
    blocked: { label: 'Blocked', variant: 'outline' },
    pending: { label: 'Pending', variant: 'outline' },
};
const ALL = '__all';

export default function Logs({ filters, requests, users, models, keepDays }: Props) {
    useBreadcrumbs([{ label: t('AI assistant'), href: adminUrl('ai-assistant') }, { label: t('Log') }]);
    const [search, setSearch] = useState(filters.search ?? '');
    const [open, setOpen] = useState<Detail | null>(null);
    const visit = (changes: Partial<Filters> & { page?: number }) => {
        const next = Object.fromEntries(Object.entries({ ...filters, ...changes }).filter(([, v]) => v !== undefined && v !== '' && v !== ALL));
        router.get(adminUrl('ai-assistant/logs'), next, { preserveState: true, preserveScroll: true, replace: true });
    };
    const show = async (id: number) => setOpen(await request<Detail>(adminUrl(`ai-assistant/logs/${id}`)));

    return (
        <div className="aia:flex aia:flex-col aia:gap-6">
            <PageHeader title={t('AI assistant log')}
                description={keepDays ? t('Every request to the assistant: who asked, what it answered, the tools it used and the tokens used. Kept for :days days.', { days: keepDays }) : t('Every request to the assistant: who asked, what it answered, the tools it used and the tokens used.')}
                menu={[{ label: t('Usage'), href: adminUrl('ai-assistant/usage') }, { label: t('Open the assistant'), href: adminUrl('ai-assistant') }]} />
            <Card>
                <CardContent>
                    <div className="aia:flex aia:flex-wrap aia:items-center aia:gap-2 aia:mb-3">
                        <form onSubmit={(e) => { e.preventDefault(); visit({ search, page: 1 }); }}>
                            <Input value={search} onChange={(e: { target: { value: string } }) => setSearch(e.target.value)} placeholder={t('Search prompts, replies, IP')} className="aia:w-64 aia:max-w-full" />
                        </form>
                        <FilterSelect label={t('Status')} value={filters.status} onChange={(v) => visit({ status: v, page: 1 })}
                            options={Object.entries(STATUS).map(([value, s]) => ({ value, label: t(s.label) }))} />
                        <FilterSelect label={t('Admin')} value={filters.user ? String(filters.user) : undefined} onChange={(v) => visit({ user: v ? Number(v) : undefined, page: 1 })}
                            options={users.map((u) => ({ value: String(u.id), label: u.name }))} />
                        <FilterSelect label={t('Model')} value={filters.model} onChange={(v) => visit({ model: v, page: 1 })} options={models.map((m) => ({ value: m, label: m }))} />
                        <input type="date" aria-label={t('From')} value={filters.from ?? ''} onChange={(e) => visit({ from: e.target.value, page: 1 })}
                            className="aia:h-9 aia:rounded-md aia:border aia:border-input aia:bg-background aia:px-2 aia:text-sm" />
                        <input type="date" aria-label={t('Until')} value={filters.to ?? ''} onChange={(e) => visit({ to: e.target.value, page: 1 })}
                            className="aia:h-9 aia:rounded-md aia:border aia:border-input aia:bg-background aia:px-2 aia:text-sm" />
                        <span className="aia:ml-auto aia:text-sm aia:text-muted-foreground">{t(':count requests', { count: requests.total })}</span>
                    </div>
                    <ul className="aia:divide-y aia:divide-border aia:border-t aia:border-border aia:lg:hidden">
                        {requests.data.length === 0 && <li className="aia:py-10 aia:text-center aia:text-sm aia:text-muted-foreground">{t('Nothing logged yet.')}</li>}
                        {requests.data.map((r) => (
                            <li key={r.id}>
                                <button type="button" onClick={() => show(r.id)} className="aia:flex aia:w-full aia:flex-col aia:gap-1.5 aia:py-3 aia:text-left aia:text-sm">
                                    <span className="aia:flex aia:w-full aia:items-start aia:justify-between aia:gap-3">
                                        <span className="aia:line-clamp-2 aia:min-w-0 aia:font-medium aia:[overflow-wrap:anywhere]">{r.prompt || '—'}</span>
                                        <StatusBadge status={r.status} />
                                    </span>
                                    {r.error && <span className="aia:line-clamp-2 aia:text-xs aia:text-destructive aia:[overflow-wrap:anywhere]">{r.error}</span>}
                                    <span className="aia:text-xs aia:text-muted-foreground aia:[overflow-wrap:anywhere]">
                                        {[r.user ?? '—', new Date(r.created_at).toLocaleString(locale(), { dateStyle: 'medium', timeStyle: 'short' }), `${compact(r.tokens_in)} / ${compact(r.tokens_out)} ${t('tokens')}`].join(' · ')}
                                    </span>
                                </button>
                            </li>
                        ))}
                    </ul>
                    <div className="aia:hidden aia:w-full aia:overflow-x-auto aia:lg:block">
                        <Table className="aia:w-full aia:min-w-[880px] aia:table-fixed">
                            <TableHeader>
                                <TableRow>
                                    <TableHead className="aia:w-[115px]">{t('When')}</TableHead>
                                    <TableHead className="aia:w-[140px]">{t('Admin')}</TableHead>
                                    <TableHead>{t('Prompt')}</TableHead>
                                    <TableHead className="aia:w-[95px]">{t('Status')}</TableHead>
                                    <TableHead className="aia:w-[165px]">{t('Model')}</TableHead>
                                    <TableHead className="aia:w-[110px] aia:text-right">{t('Tokens')}</TableHead>
                                    <TableHead className="aia:w-[68px] aia:text-right">{t('Duration')}</TableHead>
                                </TableRow>
                            </TableHeader>
                            <TableBody>
                                {requests.data.length === 0 && (
                                    <TableRow><TableCell colSpan={7} className="aia:py-10 aia:text-center aia:text-muted-foreground">{t('Nothing logged yet.')}</TableCell></TableRow>
                                )}
                                {requests.data.map((r, index) => {
                                    const dt = new Date(r.created_at);
                                    return (
                                        <TableRow key={r.id} className="sunrice-row-in" style={{ '--i': index } as CSSProperties}>
                                            <TableCell className="aia:text-xs aia:text-muted-foreground" title={dt.toLocaleString(locale())}>
                                                <div className="aia:whitespace-nowrap">{dt.toLocaleDateString(locale())}</div>
                                                <div className="aia:whitespace-nowrap">{dt.toLocaleTimeString(locale())}</div>
                                            </TableCell>
                                            <TableCell className="aia:min-w-0">
                                                <div className="aia:truncate" title={r.user ?? undefined}>{r.user ?? '—'}</div>
                                                <div className="aia:truncate aia:text-xs aia:text-muted-foreground">{r.ip}</div>
                                            </TableCell>
                                            <TableCell className="aia:min-w-0">
                                                <button type="button" onClick={() => show(r.id)} title={r.prompt ?? undefined} aria-haspopup="dialog"
                                                    className="aia:block aia:max-w-full aia:cursor-pointer aia:truncate aia:rounded-sm aia:text-left aia:font-medium aia:underline-offset-4 aia:hover:underline">
                                                    {r.prompt || t('Request #:id', { id: r.id })}
                                                </button>
                                                {r.error && <div className="aia:truncate aia:text-xs aia:text-destructive" title={r.error}>{r.error}</div>}
                                            </TableCell>
                                            <TableCell><StatusBadge status={r.status} /></TableCell>
                                            <TableCell className="aia:min-w-0 aia:text-xs">
                                                <div className="aia:truncate" title={r.model ?? undefined}>{r.model ?? '—'}</div>
                                                {(r.fallback ?? 0) > 0 && <div className="aia:text-amber-600">{t('fallback #:n', { n: r.fallback ?? 0 })}</div>}
                                            </TableCell>
                                            <TableCell className="aia:text-right aia:whitespace-nowrap aia:tabular-nums">{compact(r.tokens_in)} / {compact(r.tokens_out)}</TableCell>
                                            <TableCell className="aia:text-right aia:whitespace-nowrap aia:tabular-nums aia:text-muted-foreground">{seconds(r)}</TableCell>
                                        </TableRow>
                                    );
                                })}
                            </TableBody>
                        </Table>
                    </div>
                    {requests.last_page > 1 && (
                        <div className="aia:mt-3 aia:flex aia:items-center aia:justify-end aia:gap-2 aia:text-sm">
                            <Button variant="outline" size="sm" disabled={requests.current_page <= 1} onClick={() => visit({ page: requests.current_page - 1 } as Filters)}>{t('Previous')}</Button>
                            <span>{t('Page :page of :pages', { page: requests.current_page, pages: requests.last_page })}</span>
                            <Button variant="outline" size="sm" disabled={requests.current_page >= requests.last_page} onClick={() => visit({ page: requests.current_page + 1 } as Filters)}>{t('Next')}</Button>
                        </div>
                    )}
                </CardContent>
            </Card>
            <Dialog open={open !== null} onOpenChange={(value: boolean) => !value && setOpen(null)}>
                <DialogContent className="aia:max-w-3xl aia:max-h-[85vh] aia:overflow-y-auto">
                    {open && <DetailView detail={open} />}
                </DialogContent>
            </Dialog>
        </div>
    );
}

const seconds = (row: Row) => (row.latency_ms ? `${(row.latency_ms / 1000).toLocaleString(locale(), { maximumFractionDigits: 1 })} s` : '—');

function StatusBadge({ status }: { status: string }) {
    return <Badge variant={STATUS[status]?.variant ?? 'outline'} className="aia:shrink-0">{t(STATUS[status]?.label ?? status)}</Badge>;
}

function FilterSelect({ label, value, onChange, options }: { label: string; value?: string; onChange: (v: string | undefined) => void; options: { value: string; label: string }[] }) {
    return (
        <Select value={value ?? ALL} onValueChange={(v: string) => onChange(v === ALL ? undefined : v)}>
            <SelectTrigger className="aia:w-40" aria-label={label}><SelectValue /></SelectTrigger>
            <SelectContent>
                <SelectItem value={ALL}>{t('Any :label', { label: label.toLowerCase() })}</SelectItem>
                {options.map((o) => <SelectItem key={o.value} value={o.value}>{o.label}</SelectItem>)}
            </SelectContent>
        </Select>
    );
}

function DetailView({ detail }: { detail: Detail }) {
    const facts: [string, string][] = [
        [t('Admin'), detail.user ?? '—'],
        [t('IP address'), detail.ip ?? '—'],
        [t('Browser'), detail.user_agent ?? '—'],
        [t('When'), new Date(detail.created_at).toLocaleString(locale())],
        [t('Status'), t(STATUS[detail.status]?.label ?? detail.status)],
        [t('Provider'), detail.provider ?? '—'],
        [t('Model'), `${detail.model ?? '—'}${detail.requested_model && detail.requested_model !== `${detail.provider}:${detail.model}` ? ` (${t('asked for :model', { model: detail.requested_model })})` : ''}`],
        [t('Fallback'), detail.fallback ? t('yes, #:n in the chain', { n: detail.fallback }) : t('no')],
        [t('Tokens in / out'), `${detail.tokens_in} / ${detail.tokens_out}`],
        [t('Duration'), seconds(detail)],
        [t('Conversation'), detail.conversation_id ?? '—'],
    ];
    return (
        <>
            <DialogHeader>
                <DialogTitle>{t('Request #:id', { id: detail.id })}</DialogTitle>
                <DialogDescription>{t('Secrets in prompts and replies are masked before they are stored.')}</DialogDescription>
            </DialogHeader>
            <dl className="aia:grid aia:grid-cols-[7rem_1fr] aia:sm:grid-cols-[10rem_1fr] aia:gap-x-4 aia:gap-y-1 aia:text-sm">
                {facts.map(([k, v]) => (
                    <div key={k} className="aia:contents">
                        <dt className="aia:text-muted-foreground">{k}</dt>
                        <dd className="aia:break-all">{v}</dd>
                    </div>
                ))}
            </dl>
            <Block title={t('Prompt')} text={detail.prompt} />
            <Block title={t('Answer')} text={detail.response} />
            {detail.error && <Block title={t('Error')} text={detail.error} destructive />}
            {detail.tool_calls.length > 0 && <Block title={t('Tool calls')} text={JSON.stringify(detail.tool_calls, null, 2)} />}
            {detail.changes.length > 0 && (
                <div className="aia:space-y-2">
                    <div className="aia:text-sm aia:font-medium">{t('Changes')}</div>
                    {detail.changes.map((c) => <ChangeCard key={c.id} change={c} compact />)}
                </div>
            )}
        </>
    );
}

function Block({ title, text, destructive = false }: { title: string; text: string | null; destructive?: boolean }) {
    return (
        <div>
            <div className="aia:mb-1 aia:text-sm aia:font-medium">{title}</div>
            <pre className={`aia:max-h-64 aia:overflow-auto aia:rounded-md aia:bg-muted/60 aia:p-3 aia:text-xs aia:whitespace-pre-wrap aia:break-words ${destructive ? 'aia:text-destructive' : ''}`}>{text || '—'}</pre>
        </div>
    );
}
