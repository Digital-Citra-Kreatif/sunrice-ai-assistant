import { type CSSProperties } from 'react';
import { adminUrl, t } from '@imajiner/admin-sdk';
import { Card, CardContent, CardHeader, CardTitle, PageHeader, Table, TableBody, TableCell, TableHead, TableHeader, TableRow, useBreadcrumbs } from '@imajiner/admin-sdk/ui';
import { type Usage as UsageData, compact, locale } from '../lib';

type Group = { name: string; requests: number; tokens_in: number; tokens_out: number };
type Props = {
    month: string;
    usage: UsageData;
    days: { date: string; requests: number; tokens: number }[];
    byUser: Group[];
    byModel: Group[];
    statuses: Record<string, number>;
    excluded?: number;
};

export default function Usage({ month, usage, days, byUser, byModel, statuses, excluded = 0 }: Props) {
    useBreadcrumbs([{ label: t('AI assistant'), href: adminUrl('ai-assistant') }, { label: t('Usage') }]);
    const { limits } = usage;
    const peak = Math.max(...days.map((d) => d.tokens), 1);
    const refused = (statuses.refused ?? 0) + (statuses.blocked ?? 0);

    return (
        <div className="aia:flex aia:flex-col aia:gap-6">
            <PageHeader title={t('AI usage')} description={t('Tokens and requests used by the AI assistant against the limits in config/ai-assistant.php.')}
                menu={[{ label: t('Assistant log'), href: adminUrl('ai-assistant/logs') }, { label: t('Open the assistant'), href: adminUrl('ai-assistant') }]} />
            <div className="aia:grid aia:gap-4 aia:sm:grid-cols-3">
                <Meter label={t('Tokens in :month', { month })} value={compact(usage.month.tokens)} share={limits.monthly_tokens ? usage.month.tokens / limits.monthly_tokens : null}
                    cap={limits.monthly_tokens ? t('of :cap store-wide', { cap: compact(limits.monthly_tokens) }) : t('no monthly cap')} />
                <Meter label={t('Your tokens today')} value={compact(usage.today.tokens)} share={limits.user_daily_tokens ? usage.today.tokens / limits.user_daily_tokens : null}
                    cap={limits.user_daily_tokens ? t('of :cap a day per admin', { cap: compact(limits.user_daily_tokens) }) : t('no daily cap')} />
                <Meter label={t('Requests this month')} value={String(usage.month.requests)} share={null}
                    cap={excluded > 0
                        ? t(':n refused or blocked · :excluded reset · :rate a minute per admin', { n: refused, excluded, rate: limits.per_minute })
                        : t(':n refused or blocked · :rate a minute per admin', { n: refused, rate: limits.per_minute })} />
            </div>
            <Card>
                <CardHeader><CardTitle>{t('Last 30 days')}</CardTitle></CardHeader>
                <CardContent>
                    <div className="aia:flex aia:h-40 aia:items-end aia:gap-1" role="img" aria-label={t('Tokens per day')}>
                        {days.map((d, index) => (
                            <div key={d.date} className="aia:group aia:relative aia:flex aia:h-full aia:flex-1 aia:items-end">
                                <div className="sunrice-row-in aia:w-full aia:rounded-t-sm aia:bg-primary/70 aia:transition-colors aia:group-hover:bg-primary"
                                    style={{ height: `${Math.max(d.tokens > 0 ? 3 : 1, (d.tokens / peak) * 100)}%`, '--i': index } as CSSProperties} />
                                <div className="aia:pointer-events-none aia:absolute aia:bottom-full aia:left-1/2 aia:z-10 aia:mb-1 aia:hidden aia:-translate-x-1/2 aia:whitespace-nowrap aia:rounded-md aia:bg-popover aia:px-2 aia:py-1 aia:text-xs aia:shadow-pop aia:group-hover:block">
                                    {new Date(`${d.date}T00:00:00`).toLocaleDateString(locale(), { day: 'numeric', month: 'short' })}: {compact(d.tokens)} {t('tokens')} · {d.requests} {t('requests')}
                                </div>
                            </div>
                        ))}
                    </div>
                    <div className="aia:mt-1 aia:flex aia:justify-between aia:text-xs aia:text-muted-foreground">
                        <span>{days[0] && new Date(`${days[0].date}T00:00:00`).toLocaleDateString(locale(), { day: 'numeric', month: 'short' })}</span>
                        <span>{t('Today')}</span>
                    </div>
                </CardContent>
            </Card>
            <div className="aia:grid aia:grid-cols-1 aia:gap-4 aia:lg:grid-cols-2">
                <Breakdown title={t('By admin, this month')} rows={byUser} />
                <Breakdown title={t('By model, this month')} rows={byModel} />
            </div>
        </div>
    );
}

function Meter({ label, value, share, cap }: { label: string; value: string; share: number | null; cap: string }) {
    const clamped = share === null ? null : Math.min(1, share);
    return (
        <Card>
            <CardContent className="aia:pt-5">
                <div className="aia:text-sm aia:text-muted-foreground">{label}</div>
                <div className="sunrice-page-title aia:mt-1 aia:text-2xl aia:tabular-nums">{value}</div>
                {clamped !== null && (
                    <div className="aia:mt-2 aia:h-1.5 aia:rounded-full aia:bg-muted aia:overflow-hidden">
                        <div className={`aia:h-full aia:rounded-full ${clamped > 0.9 ? 'aia:bg-destructive' : clamped > 0.7 ? 'aia:bg-amber-500' : 'aia:bg-primary'}`} style={{ width: `${clamped * 100}%` }} />
                    </div>
                )}
                <div className="aia:mt-1.5 aia:text-xs aia:text-muted-foreground">{cap}</div>
            </CardContent>
        </Card>
    );
}

function Breakdown({ title, rows }: { title: string; rows: Group[] }) {
    return (
        <Card className="aia:min-w-0">
            <CardHeader><CardTitle>{title}</CardTitle></CardHeader>
            <CardContent>
                <Table>
                    <TableHeader>
                        <TableRow>
                            <TableHead>{t('Name')}</TableHead>
                            <TableHead className="aia:hidden aia:text-right aia:sm:table-cell">{t('Requests')}</TableHead>
                            <TableHead className="aia:text-right aia:whitespace-normal">{t('Tokens in / out')}</TableHead>
                        </TableRow>
                    </TableHeader>
                    <TableBody>
                        {rows.length === 0 && <TableRow><TableCell colSpan={3} className="aia:py-6 aia:text-center aia:text-muted-foreground">{t('Nothing yet this month.')}</TableCell></TableRow>}
                        {rows.map((r) => (
                            <TableRow key={r.name}>
                                <TableCell className="aia:whitespace-normal aia:[overflow-wrap:anywhere]">
                                    {r.name}
                                    <div className="aia:text-xs aia:text-muted-foreground aia:sm:hidden">{r.requests} {t('requests')}</div>
                                </TableCell>
                                <TableCell className="aia:hidden aia:text-right aia:tabular-nums aia:sm:table-cell">{r.requests}</TableCell>
                                <TableCell className="aia:text-right aia:tabular-nums">{compact(r.tokens_in)} / {compact(r.tokens_out)}</TableCell>
                            </TableRow>
                        ))}
                    </TableBody>
                </Table>
            </CardContent>
        </Card>
    );
}
