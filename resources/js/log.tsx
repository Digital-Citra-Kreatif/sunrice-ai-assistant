import { t } from '@imajiner/admin-sdk';
import { Badge } from '@imajiner/admin-sdk/ui';
import { locale } from './lib';

/** What the list of the log and the page of a request both have of it. */
export type LogRow = {
    id: number; user: string | null; status: string; prompt: string | null; reason: string | null;
    tokens_in: number; tokens_out: number; latency_ms: number | null; created_at: string;
};

export const STATUS: Record<string, { label: string; variant: string }> = {
    ok: { label: 'Answered', variant: 'success' },
    error: { label: 'Error', variant: 'destructive' },
    stopped: { label: 'Stopped', variant: 'secondary' },
    refused: { label: 'Refused', variant: 'secondary' },
    blocked: { label: 'Blocked', variant: 'warning' },
    pending: { label: 'Pending', variant: 'secondary' },
};

export function StatusBadge({ status }: { status: string }) {
    return <Badge variant={STATUS[status]?.variant ?? 'secondary'}>{t(STATUS[status]?.label ?? status)}</Badge>;
}

export const duration = (ms: number | null) => (ms ? `${(ms / 1000).toLocaleString(locale(), { maximumFractionDigits: 1 })} s` : '—');
