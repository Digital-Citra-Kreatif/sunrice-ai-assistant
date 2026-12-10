import { useState } from 'react';
import { adminUrl, t } from '@imajiner/admin-sdk';
import { Badge, Button, toast } from '@imajiner/admin-sdk/ui';
import { ShieldQuestion } from 'lucide-react';
import { type Confirmation, request, toolLabel } from '../lib';

/**
 * The assistant wants to do something that asks first (cancel an order,
 * refund, switch a module…). Only Confirm here lets it go ahead; after
 * Confirm the chat tells the assistant to carry on.
 */
export function ConfirmationCard({ confirmation, onAnswer }: { confirmation: Confirmation; onAnswer: (card: Confirmation, approved: boolean) => void }) {
    const [busy, setBusy] = useState(false);
    const pending = confirmation.status === 'pending';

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
        approved: t('Confirmed'), used: t('Confirmed'), cancelled: t('Cancelled'), expired: t('Expired'),
    };

    return (
        <div className={`aia:rounded-lg aia:border aia:bg-card aia:shadow-card ${pending ? 'aia:border-amber-500/50' : 'aia:border-border aia:opacity-80'}`} data-confirmation={confirmation.id}>
            <div className="aia:flex aia:items-start aia:gap-2 aia:px-3 aia:py-2">
                <ShieldQuestion className="aia:mt-0.5 aia:size-4 aia:shrink-0 aia:text-amber-600" aria-hidden />
                <div className="aia:min-w-0 aia:flex-1">
                    <div className="aia:text-sm aia:font-medium">{t('Confirm: :tool', { tool: toolLabel(confirmation.tool) })}</div>
                    <div className="aia:text-xs aia:text-muted-foreground aia:break-words">{confirmation.what.replace(/\s*Ask the user first.*$/s, '')}</div>
                </div>
                {!pending && <Badge variant="secondary">{status[confirmation.status] ?? confirmation.status}</Badge>}
            </div>
            {pending && (
                <div className="aia:flex aia:justify-end aia:gap-2 aia:border-t aia:border-border aia:px-3 aia:py-2">
                    <Button variant="ghost" size="sm" onClick={() => answer(false)} disabled={busy} data-cancel={confirmation.id}>{t('Cancel')}</Button>
                    <Button size="sm" onClick={() => answer(true)} disabled={busy} data-confirm={confirmation.id}>{t('Confirm')}</Button>
                </div>
            )}
        </div>
    );
}
