import { t } from '@imajiner/admin-sdk';

export type Area = 'products' | 'orders' | 'promotions' | 'content' | 'layout' | 'settings' | 'other';

export type Change = {
    id: number;
    area: Area;
    kind: 'journal' | 'template' | 'stylesheet' | string;
    label: string;
    subject: string;
    before: Record<string, unknown> | null;
    after: Record<string, unknown> | null;
    reverted: boolean;
    reverted_at: string | null;
    created_at: string;
};

/** A tier the admin picks (its label only; the models behind it stay on the server). */
export type Tier = { key: string; label: string; available: boolean };

/** A card asking the admin before a tool that needs confirming runs. */
export type Confirmation = { id: string; tool: string; what: string; title?: string; status: 'pending' | 'approved' | 'cancelled' | 'used' | 'expired' | string; code?: boolean };

/** Code that a card asks about: whole, and what the current version doesn't have. */
export type SiteCode = { name: string; code: string; new: string[] };

export type Totals = { tokens: number; requests: number };

export type Usage = {
    today: Totals;
    month: Totals;
    limits: {
        user_daily_tokens: number | null;
        monthly_tokens: number | null;
        per_minute: number;
        max_tokens_per_reply: number;
    };
};

export type ConversationSummary = { id: string; title: string; updated_at: string | null };

/** The XSRF cookie Laravel sets, sent back as a header (as Inertia's own requests do). */
export function xsrfToken(): string {
    const match = document.cookie.match(/(?:^|;\s*)XSRF-TOKEN=([^;]*)/);
    return match ? decodeURIComponent(match[1]) : '';
}

export async function request<T>(url: string, init: RequestInit = {}): Promise<T> {
    const response = await fetch(url, {
        credentials: 'same-origin',
        ...init,
        headers: {
            Accept: 'application/json',
            'X-Requested-With': 'XMLHttpRequest',
            'X-XSRF-TOKEN': xsrfToken(),
            ...(init.body ? { 'Content-Type': 'application/json' } : {}),
            ...init.headers,
        },
    });
    const data = await response.json().catch(() => ({}));
    if (!response.ok) {
        throw new Error((data as { message?: string }).message || t('Something went wrong.'));
    }
    return data as T;
}

export function compact(value: number): string {
    return new Intl.NumberFormat(undefined, { notation: 'compact', maximumFractionDigits: 1 }).format(value);
}

/** The language of the panel, for numbers and dates. */
export const locale = () => document.documentElement.lang || undefined;
export const number = (value: number) => value.toLocaleString(locale());
/** "2026-12" → "December 2026" */
export const monthName = (month: string) => new Date(`${month}-01T12:00:00`).toLocaleDateString(locale(), { month: 'long', year: 'numeric' });

export function when(iso: string | null, language?: string): string {
    if (!iso) return '';
    const date = new Date(iso);
    const days = (Date.now() - date.getTime()) / 86_400_000;
    if (days < 1 && date.getDate() === new Date().getDate()) {
        return date.toLocaleTimeString(language, { hour: '2-digit', minute: '2-digit' });
    }
    if (days < 6) return date.toLocaleDateString(language, { weekday: 'short' });
    return date.toLocaleDateString(language, { day: 'numeric', month: 'short' });
}

/** A tool's name as a person reads it: "update_product" → "Update product". */
export function toolLabel(name: string): string {
    const words = name.replace(/_/g, ' ');
    return t(words.charAt(0).toUpperCase() + words.slice(1));
}

/** Tool results arrive as the tool's JSON text; parse it when it is JSON. */
export function parseOutput(output: unknown): Record<string, unknown> | null {
    if (output && typeof output === 'object') return output as Record<string, unknown>;
    if (typeof output !== 'string') return null;
    try {
        const parsed = JSON.parse(output);
        return parsed && typeof parsed === 'object' ? parsed : null;
    } catch {
        return null;
    }
}

export type DiffLine = { kind: 'same' | 'del' | 'ins'; text: string };

/** A line diff (longest common subsequence), enough for a template excerpt. */
export function lineDiff(before: string, after: string): DiffLine[] {
    const a = before.split('\n');
    const b = after.split('\n');
    if (a.length * b.length > 400_000) {
        return [...a.map((text) => ({ kind: 'del' as const, text })), ...b.map((text) => ({ kind: 'ins' as const, text }))];
    }
    const lcs: number[][] = Array.from({ length: a.length + 1 }, () => new Array(b.length + 1).fill(0));
    for (let i = a.length - 1; i >= 0; i--) {
        for (let j = b.length - 1; j >= 0; j--) {
            lcs[i][j] = a[i] === b[j] ? lcs[i + 1][j + 1] + 1 : Math.max(lcs[i + 1][j], lcs[i][j + 1]);
        }
    }
    const out: DiffLine[] = [];
    let i = 0;
    let j = 0;
    while (i < a.length && j < b.length) {
        if (a[i] === b[j]) {
            out.push({ kind: 'same', text: a[i] });
            i++;
            j++;
        } else if (lcs[i + 1][j] >= lcs[i][j + 1]) {
            out.push({ kind: 'del', text: a[i++] });
        } else {
            out.push({ kind: 'ins', text: b[j++] });
        }
    }
    while (i < a.length) out.push({ kind: 'del', text: a[i++] });
    while (j < b.length) out.push({ kind: 'ins', text: b[j++] });
    return out;
}

/** Unchanged runs longer than a few lines fold into "…", as a code review does. */
export function foldDiff(lines: DiffLine[], context = 2): (DiffLine | { kind: 'fold'; count: number })[] {
    const keep = lines.map((line, index) => line.kind !== 'same'
        || lines.slice(Math.max(0, index - context), index + context + 1).some((near) => near.kind !== 'same'));
    const out: (DiffLine | { kind: 'fold'; count: number })[] = [];
    let folded = 0;
    lines.forEach((line, index) => {
        if (keep[index]) {
            if (folded) out.push({ kind: 'fold', count: folded });
            folded = 0;
            out.push(line);
        } else {
            folded++;
        }
    });
    if (folded) out.push({ kind: 'fold', count: folded });
    return out;
}
