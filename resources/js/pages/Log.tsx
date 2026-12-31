import { Head } from '@inertiajs/react';
import { type ReactNode } from 'react';
import { adminUrl, t } from '@imajiner/admin-sdk';
import { Card, CardContent, CardHeader, CardTitle, CollapsibleCard, formatDateTime, PageHeader, useBreadcrumbs } from '@imajiner/admin-sdk/ui';
import { ChangeCard } from '../components/ChangeCard';
import { type Change, locale } from '../lib';
import { duration, type LogRow, StatusBadge } from '../log';

type Props = {
    request: LogRow & {
        response: string | null; ip: string | null; user_agent: string | null; conversation_id: string | null; provider: string | null; model: string | null;
        requested_model: string | null; fallback: number | null; error: string | null; tool_calls: unknown[];
    };
    changes: Change[];
};

export default function Log({ request: r, changes }: Props) {
    const title = t('Request #:id', { id: r.id });
    const logs = adminUrl('ai-assistant/logs');
    useBreadcrumbs([{ label: t('AI assistant'), href: adminUrl('ai-assistant') }, { label: t('Log'), href: logs }, { label: title }]);

    return (
        <div className="aia:flex aia:flex-col aia:gap-6">
            <Head title={title} />
            <PageHeader title={title} back={{ href: logs, label: t('Back to the log') }} description={t('Secrets in prompts and replies are masked before they are stored.')}>
                <StatusBadge status={r.status} />
            </PageHeader>
            <div className="aia:grid aia:items-start aia:gap-6 aia:lg:grid-cols-[minmax(0,1fr)_18rem]">
                <div className="aia:flex aia:min-w-0 aia:flex-col aia:gap-6">
                    <Text title={t('Prompt')}>{r.prompt || '—'}</Text>
                    <Text title={t('Answer')} note={r.reason !== r.response ? r.reason : null}>{r.response || t('No answer.')}</Text>
                    {changes.length > 0 && (
                        <section className="aia:flex aia:flex-col aia:gap-3">
                            <h2 className="aia:text-base aia:font-medium">{t('Changes')}</h2>
                            {changes.map((change) => <ChangeCard key={change.id} change={change} compact />)}
                        </section>
                    )}
                    <CollapsibleCard title={t('For developers')} defaultOpen={false}>
                        <div className="aia:flex aia:flex-col aia:gap-5 aia:text-sm">
                            <Facts wide facts={[
                                [t('Provider'), r.provider],
                                [t('Model'), r.model],
                                [t('Asked for'), r.requested_model],
                                [t('Fallback'), r.fallback ? t('yes, #:n in the chain', { n: r.fallback }) : t('no')],
                                [t('Conversation'), r.conversation_id],
                                [t('Browser'), r.user_agent],
                            ]} />
                            {r.error && <Code title={t('Error')}>{r.error}</Code>}
                            {r.tool_calls.length > 0 && <Code title={t('Tool calls')}>{JSON.stringify(r.tool_calls, null, 2)}</Code>}
                        </div>
                    </CollapsibleCard>
                </div>
                <Card>
                    <CardHeader><CardTitle>{t('Details')}</CardTitle></CardHeader>
                    <CardContent>
                        <Facts facts={[
                            [t('Admin'), r.user],
                            [t('When'), formatDateTime(r.created_at)],
                            [t('IP address'), r.ip],
                            [t('Tokens in / out'), `${r.tokens_in.toLocaleString(locale())} / ${r.tokens_out.toLocaleString(locale())}`],
                            [t('Duration'), duration(r.latency_ms)],
                        ]} />
                    </CardContent>
                </Card>
            </div>
        </div>
    );
}

function Text({ title, note, children }: { title: string; note?: string | null; children: ReactNode }) {
    return (
        <Card>
            <CardHeader><CardTitle>{title}</CardTitle></CardHeader>
            <CardContent className="aia:flex aia:flex-col aia:gap-3 aia:text-sm">
                {note && <p className="aia:text-muted-foreground">{note}</p>}
                <p className="aia:whitespace-pre-wrap aia:[overflow-wrap:anywhere]">{children}</p>
            </CardContent>
        </Card>
    );
}

/** `wide` for names of machines, beside their label where there is room. */
function Facts({ facts, wide = false }: { facts: [string, string | null][]; wide?: boolean }) {
    return (
        <dl className={`aia:grid aia:gap-3 aia:text-sm ${wide ? 'aia:sm:grid-cols-[10rem_minmax(0,1fr)]' : ''}`}>
            {facts.map(([name, value]) => (
                <div key={name} className={wide ? 'aia:contents' : ''}>
                    <dt className="aia:text-muted-foreground">{name}</dt>
                    <dd className={`aia:[overflow-wrap:anywhere] ${wide ? 'aia:font-mono aia:text-xs aia:leading-5' : 'aia:tabular-nums'}`}>{value || '—'}</dd>
                </div>
            ))}
        </dl>
    );
}

function Code({ title, children }: { title: string; children: string }) {
    return (
        <div>
            <div className="aia:mb-1 aia:text-muted-foreground">{title}</div>
            <pre tabIndex={0} aria-label={title} className="aia:max-h-72 aia:overflow-auto aia:rounded-md aia:border aia:border-border aia:bg-muted/60 aia:p-3 aia:font-mono aia:text-xs aia:whitespace-pre-wrap aia:[overflow-wrap:anywhere]">{children}</pre>
        </div>
    );
}
