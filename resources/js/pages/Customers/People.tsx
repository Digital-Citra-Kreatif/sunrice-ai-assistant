import { adminUrl, t } from '@imajiner/admin-sdk';
import { Card, CardContent, PageHeader, Select, SelectContent, SelectItem, SelectTrigger, SelectValue, Table, TableBody, TableCell, TableHead, TableHeader, TableRow, useBreadcrumbs } from '@imajiner/admin-sdk/ui';
import { router } from '@inertiajs/react';
import { monthName, number } from '../../lib';

type Props = { workspace: { id: number; name: string }; month: string; months: string[]; people: { name: string; credits: number }[]; total: number };

export default function People({ workspace, month, months, people, total }: Props) {
    useBreadcrumbs([{ label: t('AI assistant'), href: adminUrl('assistant') }, { label: t('Workspaces'), href: adminUrl('assistant/workspaces') }, { label: workspace.name }]);
    const right = 'aia:text-right aia:tabular-nums';

    return (
        <div className="aia:flex aia:flex-col aia:gap-4">
            <PageHeader title={<span className="aia:[overflow-wrap:anywhere]">{workspace.name}</span>} back={{ href: adminUrl('assistant/workspaces'), label: t('Workspaces') }}
                description={t('Your AI credits, by who used them. You can\'t see what anyone asked.')} />
            <Select value={month} onValueChange={(chosen: string) => router.get(adminUrl(`assistant/workspaces/${workspace.id}/usage`), { month: chosen }, { preserveScroll: true })}>
                <SelectTrigger className="aia:w-56" aria-label={t('Month')}><SelectValue /></SelectTrigger>
                <SelectContent>{months.map((option) => <SelectItem key={option} value={option}>{monthName(option)}</SelectItem>)}</SelectContent>
            </Select>
            <Card>
                <CardContent className="aia:pt-2">
                    <Table>
                        <TableHeader><TableRow><TableHead>{t('Member')}</TableHead><TableHead className={right}>{t('Credits')}</TableHead></TableRow></TableHeader>
                        <TableBody>
                            {people.length === 0 && <TableRow><TableCell colSpan={2} className="aia:py-6 aia:text-center aia:text-muted-foreground">{t('Nothing was used in this month.')}</TableCell></TableRow>}
                            {people.map((person, index) => (
                                <TableRow key={index}>
                                    <TableCell className="aia:whitespace-normal aia:[overflow-wrap:anywhere]">{person.name}</TableCell>
                                    <TableCell className={right}>{number(person.credits)}</TableCell>
                                </TableRow>
                            ))}
                            {people.length > 1 && <TableRow><TableCell className="aia:font-medium">{t('Total')}</TableCell><TableCell className={`${right} aia:font-medium`}>{number(total)}</TableCell></TableRow>}
                        </TableBody>
                    </Table>
                </CardContent>
            </Card>
        </div>
    );
}
