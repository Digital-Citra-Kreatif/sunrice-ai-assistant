import { useState } from 'react';
import { adminUrl, t } from '@imajiner/admin-sdk';
import { Button, Card, CardContent, CardHeader, CardTitle, PageHeader, useBreadcrumbs } from '@imajiner/admin-sdk/ui';
import { Link, router } from '@inertiajs/react';
import { Choice, Problem, Warning } from '../../components/form';

type Row = { id: number; name: string; on: boolean; others: boolean };
type Props = {
    workspaces: { data: Row[]; current_page: number; last_page: number };
    /** Whether the assistant is on for the app. */
    open: boolean;
    /** Whether their plan has it. */
    included: boolean;
    companies: string[];
};

export default function Workspaces({ workspaces, open, included, companies }: Props) {
    useBreadcrumbs([{ label: t('AI assistant'), href: adminUrl('assistant') }, { label: t('Workspaces') }]);
    const visit = (page: number) => router.get(adminUrl('assistant/workspaces'), { page });

    return (
        <div className="aia:flex aia:flex-col aia:gap-6">
            <PageHeader back={{ href: adminUrl('assistant'), label: t('Your chats') }} title={t('Workspaces')} description={t('Choose the workspaces where the assistant may be used. You can only do this for workspaces you own.')} />
            {!open ? <Warning>{t('The assistant is off for now.')}</Warning> : !included && <Warning>{t('Your plan does not include the assistant.')}</Warning>}
            {companies.length > 0 && <p className="aia:text-sm aia:text-muted-foreground">{t('Your messages and the data needed to answer go to :companies. Don\'t share passwords.', { companies: companies.join(', ') })}</p>}
            {workspaces.data.length === 0 && <p className="aia:text-sm aia:text-muted-foreground">{t('You don\'t own a workspace.')}</p>}
            <div className="aia:grid aia:gap-4 aia:lg:grid-cols-2">
                {workspaces.data.map((row) => <Workspace key={row.id} row={row} canTurnOn={open && included} />)}
            </div>
            {workspaces.last_page > 1 && (
                <div className="aia:flex aia:items-center aia:justify-end aia:gap-3 aia:text-sm aia:text-muted-foreground">
                    <Button variant="outline" size="sm" disabled={workspaces.current_page <= 1} onClick={() => visit(workspaces.current_page - 1)}>{t('Previous')}</Button>
                    <span>{t('Page :page of :pages', { page: workspaces.current_page, pages: workspaces.last_page })}</span>
                    <Button variant="outline" size="sm" disabled={workspaces.current_page >= workspaces.last_page} onClick={() => visit(workspaces.current_page + 1)}>{t('Next')}</Button>
                </div>
            )}
        </div>
    );
}

/** Saved at once, and shown as the server says it is. */
function Workspace({ row, canTurnOn }: { row: Row; canTurnOn: boolean }) {
    const [busy, setBusy] = useState(false);
    const [problem, setProblem] = useState<string>();
    const save = (on: boolean, others: boolean) => router.put(adminUrl(`assistant/workspaces/${row.id}`), { on, others }, {
        preserveScroll: true, preserveState: true,
        onStart: () => { setBusy(true); setProblem(undefined); },
        onError: (errors) => setProblem(Object.values(errors)[0]),
        onFinish: () => setBusy(false),
    });

    return (
        <Card>
            <CardHeader><CardTitle className="aia:[overflow-wrap:anywhere]">{row.name}</CardTitle></CardHeader>
            <CardContent className="aia:grid aia:gap-4">
                <Choice id={`on-${row.id}`} label={t('Use the assistant')} checked={row.on} disabled={busy || (!row.on && !canTurnOn)} onChange={(on) => save(on, false)}
                    help={t('It can only reach what the person asking can.')} />
                {row.on && <Choice id={`others-${row.id}`} label={t('Let members use the assistant')} checked={row.others} disabled={busy} onChange={(others) => save(true, others)}
                    help={t('What they use counts toward your credits.')} />}
                <Problem message={problem} />
                <Link href={adminUrl(`assistant/workspaces/${row.id}/usage`)} className="aia:justify-self-start aia:text-sm aia:text-muted-foreground aia:underline aia:underline-offset-4 aia:hover:text-foreground">{t('See who used how much')}</Link>
            </CardContent>
        </Card>
    );
}
