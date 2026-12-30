import { useEffect, useState } from 'react';
import { adminUrl, t } from '@imajiner/admin-sdk';
import { Badge, Button, toast } from '@imajiner/admin-sdk/ui';
import { ShieldQuestion } from 'lucide-react';
import { type Confirmation, type SiteCode, request } from '../lib';

/**
 * The assistant wants to do something that asks first (cancel an order,
 * refund, switch a module…). Only Confirm here lets it go ahead; after
 * Confirm the chat tells the assistant to carry on.
 */
export function ConfirmationCard({ confirmation, onAnswer }: { confirmation: Confirmation; onAnswer: (card: Confirmation, approved: boolean) => void }) {
    const [busy, setBusy] = useState(false);
    const pending = confirmation.status === 'pending';
    const [code, setCode] = useState<SiteCode[]>();
    const asksCode = pending && confirmation.code === true;

    useEffect(() => {
        if (!asksCode) return;
        request<{ code: SiteCode[] }>(adminUrl(`ai-assistant/confirmations/${confirmation.id}/code`)).then((found) => setCode(found.code), (error: Error) => toast.error(error.message));
    }, [asksCode, confirmation.id]);

    const answer = async (approve: boolean) => {
        setBusy(true);
        try {
            const result = await request<{ confirmation: Confirmation }>(adminUrl(`ai-assistant/confirmations/${confirmation.id}/${approve ? 'approve' : 'cancel'}`), { method: 'POST' });
            onAnswer(result.confirmation, approve);
        } catch (error) {
            toast.error((error as Error).message);
        } finally {
            setBusy(false);
        }
    };

    const status: Record<string, string> = {
        approved: t('Confirmed'), used: t('Confirmed'), cancelled: t('Cancelled'), failed: t('Failed'), expired: t('Expired'),
    };

    return (
        <div className={`aia:rounded-lg aia:border aia:bg-card aia:shadow-card ${pending ? 'aia:border-amber-500/50' : 'aia:border-border aia:opacity-80'}`} data-confirmation={confirmation.id}>
            <div className="aia:flex aia:items-start aia:gap-2 aia:px-3 aia:py-2">
                <ShieldQuestion className="aia:mt-0.5 aia:size-4 aia:shrink-0 aia:text-amber-600" aria-hidden />
                <div className="aia:min-w-0 aia:flex-1">
                    <div className="aia:text-sm aia:font-medium aia:break-words">{confirmation.title || t('Confirm this change')}</div>
                    {pending && confirmation.undoable === false && <p className="aia:mt-0.5 aia:text-sm aia:text-amber-700 aia:dark:text-amber-400">{t('This change can\'t be undone.')}</p>}
                </div>
                {!pending && <Badge variant="secondary">{status[confirmation.status] ?? confirmation.status}</Badge>}
            </div>
            {asksCode && (
                <div className="aia:space-y-3 aia:border-t aia:border-border aia:px-3 aia:py-2 aia:text-sm">
                    <p>{t('This code runs in the browser of everyone who visits your site. Only confirm it if you know what it does and trust where it comes from.')}</p>
                    {code?.map((part) => (
                        <div key={part.name} className="aia:space-y-2" data-code>
                            {part.new.length > 0 && <Snippet title={t('What is new')} text={part.new.join('\n')} />}
                            <Snippet title={t('All of :name', { name: part.name })} text={part.code} />
                        </div>
                    ))}
                </div>
            )}
            {pending && (
                <div className="aia:flex aia:justify-end aia:gap-2 aia:border-t aia:border-border aia:px-3 aia:py-2">
                    <Button variant="ghost" size="sm" onClick={() => answer(false)} disabled={busy} data-cancel={confirmation.id}>{t('Cancel')}</Button>
                    <Button size="sm" onClick={() => answer(true)} disabled={busy || (asksCode && !code)} data-confirm={confirmation.id}>{t('Confirm')}</Button>
                </div>
            )}
        </div>
    );
}

function Snippet({ title, text }: { title: string; text: string }) {
    return (
        <div>
            <div className="aia:text-xs aia:text-muted-foreground aia:break-words">{title}</div>
            <pre tabIndex={0} aria-label={title} className="aia:mt-1 aia:max-h-72 aia:overflow-auto aia:rounded-md aia:border aia:border-border aia:bg-muted/50 aia:p-2 aia:font-mono aia:text-xs aia:whitespace-pre-wrap aia:break-all">{text}</pre>
        </div>
    );
}
