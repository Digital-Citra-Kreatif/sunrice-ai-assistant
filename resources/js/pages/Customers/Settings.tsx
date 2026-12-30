import type { ChangeEvent, FormEvent } from 'react';
import { adminUrl, t } from '@imajiner/admin-sdk';
import { Button, Card, CardContent, CardDescription, CardHeader, CardTitle, Input, PageHeader, Select, SelectContent, SelectItem, SelectTrigger, SelectValue, SettingsLayout, useBreadcrumbs, useUnsavedChanges, type SettingsNavEntry } from '@imajiner/admin-sdk/ui';
import { useForm } from '@inertiajs/react';
import { LoaderCircle } from 'lucide-react';
import { number } from '../../lib';
import { Choice, Field, Problem, Warning } from '../../components/form';

type Tier = { key: string; label: string; available: boolean; companies: string[]; free: boolean; /** Credits a month has to have at least for one answer. */ answer: number | null };
type Props = {
    values: { enabled: boolean; tier: string | null; ceiling: number | null; keepDays: number | null };
    tiers: Tier[];
    /** Whether the switch counts at all: AI_ASSISTANT_ENABLED. */
    allowed: boolean;
    /** Whether customers can use it now. */
    on: boolean;
    settingsNav: SettingsNavEntry[];
};

export default function Settings({ values, tiers, allowed, on, settingsNav }: Props) {
    useBreadcrumbs([{ label: t('Settings'), href: adminUrl('settings') }, { label: t('AI for customers') }]);
    const form = useForm({ enabled: values.enabled, tier: values.tier, ceiling: values.ceiling?.toString() ?? '', keepDays: values.keepDays?.toString() ?? '' });
    const { data, errors } = form;
    const tier = tiers.find(({ key }) => key === data.tier);
    const save = () => form.put(adminUrl('settings/ai-customers'), { preserveScroll: true, onSuccess: () => form.setDefaults() });
    useUnsavedChanges(form.isDirty, save);

    return (
        <SettingsLayout items={settingsNav} current="ai-customers">
            <form className="aia:flex aia:flex-col aia:gap-6" onSubmit={(event: FormEvent) => { event.preventDefault(); save(); }}>
                <PageHeader title={t('AI for customers')} description={t('An assistant that answers customers about their own workspaces.')}
                    primary={<Button type="submit" disabled={form.processing}>{form.processing && <LoaderCircle className="aia:animate-spin" />} {t('Save')}</Button>} />
                {!allowed && <Warning>{t('The AI assistant is switched off in the setup of this site. The switch below only works once your developer turns it on there.')}</Warning>}
                {allowed && values.enabled && !on && <Warning>{t('Customers can\'t use it now: the chosen model doesn\'t work. Choose another one, or ask your developer to check its key.')}</Warning>}

                <Card>
                    <CardContent className="aia:grid aia:gap-3">
                        <Choice id="enabled" label={t('Customers can use the AI assistant')} checked={data.enabled} onChange={(enabled) => form.setData('enabled', enabled)}
                            help={t('Their plan has to include it, and the owner turns it on for each workspace. When you turn it off, it stops at once and nothing is deleted.')} />
                        <Problem message={errors.enabled} />
                    </CardContent>
                </Card>

                <Card>
                    <CardHeader><CardTitle>{t('AI model')}</CardTitle></CardHeader>
                    <CardContent className="aia:grid aia:gap-4">
                        <Field id="tier" label={t('Model for customers')} error={errors.tier}
                            help={tier && tier.companies.length > 0 && t('Messages of customers and the data needed to answer go to: :companies. Customers are told so.', { companies: tier.companies.join(', ') })}>
                            <Select value={data.tier ?? undefined} onValueChange={(key: string) => form.setData('tier', key)}>
                                <SelectTrigger id="tier" aria-invalid={errors.tier !== undefined}><SelectValue placeholder={t('Choose a model')} /></SelectTrigger>
                                <SelectContent>
                                    {tiers.map(({ key, label, available }) => <SelectItem key={key} value={key} disabled={!available}>{available ? label : t(':model (no key yet)', { model: label })}</SelectItem>)}
                                </SelectContent>
                            </Select>
                        </Field>
                        {tier?.free && <Warning>{t('This uses a free model. Its provider may keep what customers write and train on it. Choose a paid model for customers.')}</Warning>}
                    </CardContent>
                </Card>

                <Card>
                    <CardHeader>
                        <CardTitle>{t('Limits')}</CardTitle>
                        <CardDescription>{t('How many credits one customer gets is part of their plan.')}{tier?.answer != null && ` ${t('With this model, one answer needs :count or more.', { count: number(tier.answer) })}`}</CardDescription>
                    </CardHeader>
                    <CardContent className="aia:grid aia:gap-5 aia:sm:grid-cols-2">
                        <Field id="ceiling" label={t('Credits a month for all customers together')} error={errors.ceiling} help={t('Once they are used up, the assistant stops for everyone until the next month.')}>
                            <Input id="ceiling" inputMode="numeric" value={data.ceiling} aria-invalid={errors.ceiling !== undefined} onChange={(event: ChangeEvent<HTMLInputElement>) => form.setData('ceiling', event.target.value)} />
                        </Field>
                        <Field id="keepDays" label={t('Delete chats after this many days without a message')} error={errors.keepDays} help={t('This can\'t be undone. Leave it empty to keep them until the customer deletes them.')}>
                            <Input id="keepDays" inputMode="numeric" value={data.keepDays} aria-invalid={errors.keepDays !== undefined} onChange={(event: ChangeEvent<HTMLInputElement>) => form.setData('keepDays', event.target.value)} />
                        </Field>
                        {tier?.answer != null && data.ceiling !== '' && Number(data.ceiling) < tier.answer && <div className="aia:sm:col-span-2"><Warning>{t('With so few AI credits a month the assistant can\'t answer. One answer needs :count or more.', { count: number(tier.answer) })}</Warning></div>}
                    </CardContent>
                </Card>
            </form>
        </SettingsLayout>
    );
}
