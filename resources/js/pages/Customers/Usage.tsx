import { adminUrl, t } from '@imajiner/admin-sdk';
import { Badge, Button, Card, CardContent, CardDescription, CardHeader, CardTitle, PageHeader, Select, SelectContent, SelectItem, SelectTrigger, SelectValue, Table, TableBody, TableCell, TableHead, TableHeader, TableRow, useBreadcrumbs } from '@imajiner/admin-sdk/ui';
import { router } from '@inertiajs/react';

type Numbers = { steps: number; credits: number; cost: number | null; unpriced: number };
type Status = 'held' | 'settled' | 'failed' | 'expired';
type Step = { id: number; at: string | null; owner: string; workspace: string; model: string | null; credits: number; cost: number | null; status: Status };
type Props = {
    month: string;
    months: string[];
    /** The limit for all customers together; null for a month that is over. */
    ceiling: number | null;
    used: number;
    held: number;
    totals: Numbers & { expired: number; failed: number; over: number };
    owners: (Numbers & { id: number; name: string })[];
    log: { data: Step[]; current_page: number; last_page: number };
};

const locale = () => document.documentElement.lang || undefined;
const number = (value: number) => value.toLocaleString(locale());
const money = (cost: number | null) => (cost === null ? '—' : cost.toLocaleString(locale(), { minimumFractionDigits: 2, maximumFractionDigits: 4 }));
const monthName = (month: string) => new Date(`${month}-01T12:00:00`).toLocaleDateString(locale(), { month: 'long', year: 'numeric' });
const right = 'aia:text-right aia:tabular-nums';
const name = 'aia:whitespace-normal aia:[overflow-wrap:anywhere]';
const wide = 'aia:hidden aia:sm:table-cell';

export default function Usage({ month, months, ceiling, used, held, totals, owners, log }: Props) {
    useBreadcrumbs([{ label: t('Customer AI usage') }]);
    const visit = (query: { month?: string; page?: number }) => router.get(adminUrl('ai-customers'), { month, ...query }, { preserveScroll: true });
    const status: Record<Status, string> = { held: t('In progress'), settled: t('Done'), failed: t('Failed'), expired: t('Cut off') };

    return (
        <div className="aia:flex aia:flex-col aia:gap-4">
            <PageHeader title={t('Customer AI usage')} description={t('Credits and costs per customer. What customers write is not shown anywhere.')} />
            <Select value={month} onValueChange={(chosen: string) => visit({ month: chosen, page: 1 })}>
                <SelectTrigger className="aia:w-56" aria-label={t('Month')}><SelectValue /></SelectTrigger>
                <SelectContent>{months.map((option) => <SelectItem key={option} value={option}>{monthName(option)}</SelectItem>)}</SelectContent>
            </Select>

            <div className="aia:grid aia:gap-4 aia:sm:grid-cols-3">
                <Figure label={t('Credits used')} value={number(used)}
                    help={[ceiling !== null && t('of :limit for all customers', { limit: number(ceiling) }), held > 0 && t(':count held for answers that are running', { count: number(held) })]} />
                <Figure label={t('Cost')} value={money(totals.cost)} help={[totals.unpriced > 0 && t(':count steps have no known cost', { count: number(totals.unpriced) })]} />
                <Figure label={t('Steps')} value={number(totals.steps)}
                    help={[totals.failed > 0 && t(':count failed', { count: number(totals.failed) }), totals.expired > 0 && t(':count cut off, counted in full', { count: number(totals.expired) }), totals.over > 0 && t(':count cost more than expected', { count: number(totals.over) })]} />
            </div>

            <Card>
                <CardHeader>
                    <CardTitle>{t('Per customer')}</CardTitle>
                    <CardDescription>{t('The 50 customers who used the most.')}</CardDescription>
                </CardHeader>
                <CardContent>
                    <Table>
                        <TableHeader><TableRow><TableHead>{t('Customer')}</TableHead><TableHead className={`${right} ${wide}`}>{t('Steps')}</TableHead><TableHead className={right}>{t('Credits')}</TableHead><TableHead className={right}>{t('Cost')}</TableHead></TableRow></TableHeader>
                        <TableBody>
                            {owners.length === 0 && <Empty columns={4} />}
                            {owners.map((owner) => (
                                <TableRow key={owner.id}>
                                    <TableCell className={name}>{owner.name}</TableCell>
                                    <TableCell className={`${right} ${wide}`}>{number(owner.steps)}</TableCell>
                                    <TableCell className={right}>{number(owner.credits)}</TableCell>
                                    <TableCell className={right}>{money(owner.cost)}</TableCell>
                                </TableRow>
                            ))}
                        </TableBody>
                    </Table>
                </CardContent>
            </Card>

            <Card>
                <CardHeader>
                    <CardTitle>{t('Steps')}</CardTitle>
                    <CardDescription>{t('One answer can take several steps, and each one is a request to the AI provider.')}</CardDescription>
                </CardHeader>
                <CardContent>
                    <Table>
                        <TableHeader>
                            <TableRow><TableHead>{t('When')}</TableHead><TableHead>{t('Customer')}</TableHead><TableHead className={wide}>{t('AI model')}</TableHead><TableHead className={right}>{t('Credits')}</TableHead><TableHead className={`${right} ${wide}`}>{t('Cost')}</TableHead><TableHead className={wide}>{t('Status')}</TableHead></TableRow>
                        </TableHeader>
                        <TableBody>
                            {log.data.length === 0 && <Empty columns={6} />}
                            {log.data.map((step) => (
                                <TableRow key={step.id}>
                                    <TableCell className="aia:whitespace-normal aia:sm:whitespace-nowrap">{step.at === null ? '—' : new Date(step.at).toLocaleString(locale(), { day: 'numeric', month: 'short', hour: '2-digit', minute: '2-digit' })}</TableCell>
                                    <TableCell className={name}>
                                        {step.owner}
                                        <div className="aia:text-xs aia:text-muted-foreground">{step.workspace}</div>
                                        {step.status !== 'settled' && <Badge variant="outline" className="aia:mt-1 aia:sm:hidden">{status[step.status]}</Badge>}
                                    </TableCell>
                                    <TableCell className={`${name} ${wide}`}>{step.model ?? '—'}</TableCell>
                                    <TableCell className={right}>{number(step.credits)}</TableCell>
                                    <TableCell className={`${right} ${wide}`}>{money(step.cost)}</TableCell>
                                    <TableCell className={wide}><Badge variant={step.status === 'settled' ? 'secondary' : 'outline'}>{status[step.status]}</Badge></TableCell>
                                </TableRow>
                            ))}
                        </TableBody>
                    </Table>
                    {log.last_page > 1 && (
                        <div className="aia:mt-4 aia:flex aia:items-center aia:justify-end aia:gap-3 aia:text-sm aia:text-muted-foreground">
                            <Button variant="outline" size="sm" disabled={log.current_page <= 1} onClick={() => visit({ page: log.current_page - 1 })}>{t('Previous')}</Button>
                            <span>{t('Page :page of :pages', { page: log.current_page, pages: log.last_page })}</span>
                            <Button variant="outline" size="sm" disabled={log.current_page >= log.last_page} onClick={() => visit({ page: log.current_page + 1 })}>{t('Next')}</Button>
                        </div>
                    )}
                </CardContent>
            </Card>
        </div>
    );
}

function Figure({ label, value, help }: { label: string; value: string; help: (string | false)[] }) {
    return (
        <Card>
            <CardContent className="aia:pt-5">
                <div className="aia:text-sm aia:text-muted-foreground">{label}</div>
                <div className="sunrice-page-title aia:mt-1 aia:text-2xl aia:tabular-nums">{value}</div>
                {help.filter((line) => line !== false).map((line) => <div key={line} className="aia:mt-1.5 aia:text-xs aia:text-muted-foreground">{line}</div>)}
            </CardContent>
        </Card>
    );
}

function Empty({ columns }: { columns: number }) {
    return <TableRow><TableCell colSpan={columns} className="aia:py-6 aia:text-center aia:text-muted-foreground">{t('Nothing was used in this month.')}</TableCell></TableRow>;
}
