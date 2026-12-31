import { Head, Link, router } from '@inertiajs/react';
import { type CSSProperties } from 'react';
import { adminUrl, t } from '@imajiner/admin-sdk';
import {
    Badge, Button, Card, DatePicker, formatDateTime, Label, ListFooter, NothingMatches, PageHeader, Popover, PopoverContent, PopoverTrigger, SearchInput, Select, SelectContent,
    SelectItem, SelectTrigger, SelectValue, Table, TableBody, TableCell, TableHead, TableHeader, TableRow, type TablePreferences, useBreadcrumbs, useTablePreferences,
} from '@imajiner/admin-sdk/ui';
import { ListFilter, X } from 'lucide-react';
import { compact } from '../lib';
import { duration, type LogRow, STATUS, StatusBadge } from '../log';

type Filters = { status?: string | null; user?: number | string | null; model?: string | null; search?: string | null; from?: string | null; to?: string | null };
type Props = {
    filters: Filters;
    requests: { data: LogRow[]; from: number | null; to: number | null; total: number; page: number; pages: number; prevUrl: string | null; nextUrl: string | null; perPage: number };
    perPageOptions: number[];
    preferences: TablePreferences & { key: string };
    users: { id: number; name: string }[];
    models: string[];
    keepDays: number | null;
};
type Option = { value: string; label: string };

const ALL = '__all';

export default function Logs({ filters, requests, perPageOptions, preferences, users, models, keepDays }: Props) {
    useBreadcrumbs([{ label: t('AI assistant'), href: adminUrl('ai-assistant') }, { label: t('Log') }]);
    const { setPerPage } = useTablePreferences(preferences.key, preferences);
    const base = adminUrl('ai-assistant/logs');
    const go = (query: Filters & { per_page?: number }) => {
        const set = Object.fromEntries(Object.entries(query).filter(([, value]) => value !== undefined && value !== null && value !== ''));
        router.get(base, { ...set, per_page: query.per_page ?? requests.perPage }, { preserveState: true, preserveScroll: true, replace: true });
    };
    const visit = (changes: Filters & { per_page?: number }) => go({ ...filters, ...changes });
    const inMenu = [filters.user, filters.model, filters.from || filters.to].filter(Boolean).length;
    const filtered = inMenu > 0 || Boolean(filters.status || filters.search);
    const clear = () => go({});

    return (
        <div className="aia:flex aia:flex-col aia:gap-6">
            <Head title={t('AI assistant log')} />
            <PageHeader title={t('AI assistant log')}
                description={keepDays ? t('Every request to the assistant: who asked, what it answered, the tools it used and the tokens used. Kept for :days days.', { days: keepDays }) : t('Every request to the assistant: who asked, what it answered, the tools it used and the tokens used.')}
                menu={[{ label: t('Usage'), href: adminUrl('ai-assistant/usage') }, { label: t('Open the assistant'), href: adminUrl('ai-assistant') }]} />
            <div className="aia:flex aia:flex-wrap aia:items-center aia:gap-2">
                <SearchInput value={filters.search} onSearch={(search) => visit({ search })} placeholder={t('Search prompts, replies, IP')} aria-label={t('Search prompts, replies, IP')} />
                <FilterSelect label={t('Status')} value={filters.status} onChange={(status) => visit({ status })}
                    options={Object.entries(STATUS).map(([value, s]) => ({ value, label: t(s.label) }))} />
                <Popover>
                    <PopoverTrigger asChild>
                        <Button variant="outline">
                            <ListFilter /> {t('Filters')}
                            {inMenu > 0 && <Badge variant="secondary" className="aia:ml-1 aia:px-1.5">{inMenu}</Badge>}
                        </Button>
                    </PopoverTrigger>
                    <PopoverContent align="start" className="aia:flex aia:w-80 aia:flex-col aia:gap-3">
                        <div className="aia:flex aia:flex-col aia:gap-1.5">
                            <Label htmlFor="log-user">{t('Admin')}</Label>
                            <FilterSelect id="log-user" label={t('Admin')} value={filters.user ? String(filters.user) : null} onChange={(user) => visit({ user })}
                                options={users.map((u) => ({ value: String(u.id), label: u.name }))} />
                        </div>
                        <div className="aia:flex aia:flex-col aia:gap-1.5">
                            <Label htmlFor="log-model">{t('Model')}</Label>
                            <FilterSelect id="log-model" label={t('Model')} value={filters.model} onChange={(model) => visit({ model })} options={models.map((m) => ({ value: m, label: m }))} />
                        </div>
                        <div className="aia:flex aia:flex-col aia:gap-1.5">
                            <Label htmlFor="log-from">{t('From')}</Label>
                            <DatePicker id="log-from" className="aia:max-w-full" value={filters.from ?? null} onChange={(from) => visit({ from })} />
                        </div>
                        <div className="aia:flex aia:flex-col aia:gap-1.5">
                            <Label htmlFor="log-to">{t('Until')}</Label>
                            <DatePicker id="log-to" className="aia:max-w-full" value={filters.to ?? null} onChange={(to) => visit({ to })} />
                        </div>
                    </PopoverContent>
                </Popover>
                {filtered && <Button variant="ghost" size="sm" onClick={clear}><X /> {t('Clear filters')}</Button>}
            </div>
            <Card className="aia:gap-0 aia:overflow-hidden aia:py-0">
                <Table className="sunrice-resource-table" role="table">
                    <TableHeader className="aia:bg-muted/60" role="rowgroup">
                        <TableRow className="aia:hover:bg-transparent" role="row">
                            <TableHead role="columnheader">{t('Prompt')}</TableHead>
                            <TableHead role="columnheader">{t('Status')}</TableHead>
                            <TableHead role="columnheader">{t('Admin')}</TableHead>
                            <TableHead role="columnheader">{t('When')}</TableHead>
                            <TableHead role="columnheader" className="aia:text-right">{t('Tokens in / out')}</TableHead>
                            <TableHead role="columnheader" className="aia:text-right">{t('Duration')}</TableHead>
                        </TableRow>
                    </TableHeader>
                    <TableBody role="rowgroup">
                        {requests.data.length === 0 && (
                            <TableRow role="row" className="aia:hover:bg-transparent">
                                <TableCell role="cell" data-col="empty" colSpan={6} className="aia:py-10 aia:text-center aia:text-muted-foreground">
                                    {filtered ? <NothingMatches onClear={clear} /> : t('Nothing logged yet.')}
                                </TableCell>
                            </TableRow>
                        )}
                        {requests.data.map((r, index) => (
                            <TableRow key={r.id} role="row" className="sunrice-row-in" style={{ '--i': index } as CSSProperties}>
                                <TableCell role="cell" data-col="title">
                                    <div className="aia:lg:max-w-96">
                                        <Link href={`${base}/${r.id}`} className="aia:block aia:font-medium aia:underline-offset-4 aia:hover:underline aia:max-lg:line-clamp-2 aia:max-lg:[overflow-wrap:anywhere] aia:lg:truncate">
                                            {r.prompt || t('Request #:id', { id: r.id })}
                                        </Link>
                                        {r.reason && <div className="aia:text-xs aia:whitespace-normal aia:text-muted-foreground">{r.reason}</div>}
                                    </div>
                                </TableCell>
                                <TableCell role="cell" data-col="field" data-label={t('Status')}><StatusBadge status={r.status} /></TableCell>
                                <TableCell role="cell" data-col="field" data-label={t('Admin')}>{r.user ?? '—'}</TableCell>
                                <TableCell role="cell" data-col="field" data-label={t('When')} className="aia:whitespace-nowrap">{formatDateTime(r.created_at)}</TableCell>
                                <TableCell role="cell" data-col="field" data-label={t('Tokens in / out')} className="aia:text-right aia:whitespace-nowrap">{compact(r.tokens_in)} / {compact(r.tokens_out)}</TableCell>
                                <TableCell role="cell" data-col="field" data-label={t('Duration')} className="aia:text-right aia:whitespace-nowrap">{duration(r.latency_ms)}</TableCell>
                            </TableRow>
                        ))}
                    </TableBody>
                </Table>
                <ListFooter from={requests.from} to={requests.to} total={requests.total} page={requests.page} pages={requests.pages} prevUrl={requests.prevUrl} nextUrl={requests.nextUrl}
                    perPage={{ value: requests.perPage, options: perPageOptions, onChange: (perPage) => { void setPerPage(perPage); visit({ per_page: perPage }); } }} />
            </Card>
        </div>
    );
}

/** With an `id` it stands under its label in the Filters menu, and is as wide as the menu. */
function FilterSelect({ id, label, value, onChange, options }: { id?: string; label: string; value?: string | null; onChange: (value: string | null) => void; options: Option[] }) {
    return (
        <Select value={value || ALL} onValueChange={(next: string) => onChange(next === ALL ? null : next)}>
            <SelectTrigger id={id} className={id ? 'aia:w-full' : 'aia:w-auto aia:max-w-full aia:min-w-40'} aria-label={label}><SelectValue /></SelectTrigger>
            <SelectContent>
                <SelectItem value={ALL}>{t(':filter: all', { filter: label })}</SelectItem>
                {options.map((o) => <SelectItem key={o.value} value={o.value}>{o.label}</SelectItem>)}
            </SelectContent>
        </Select>
    );
}
