import { useState } from 'react';
import { adminUrl, t } from '@imajiner/admin-sdk';
import { Badge, Button, DeveloperHelp, toast } from '@imajiner/admin-sdk/ui';
import { ExternalLink, FileCode2, FileText, History, LayoutList, Package, RotateCcw, Settings2 } from 'lucide-react';
import { type Change, type DiffLine, foldDiff, lineDiff, request, when } from '../lib';

const ICONS = { journal: History, entry: FileText, menu: LayoutList, settings: Settings2, template: FileCode2, stylesheet: FileCode2 } as const;
const AREA_ICONS: Partial<Record<string, typeof FileText>> = { products: Package, layout: LayoutList, settings: Settings2, content: FileText };

type Row = { field: string; before: string | null; after: string | null };

/**
 * A change the assistant made, as it was applied: what it was before,
 * what it is now, and an Undo button that puts it back.
 */
export function ChangeCard({ change, onChange, compact = false }: { change: Change; onChange?: (change: Change) => void; compact?: boolean }) {
    const [busy, setBusy] = useState(false);
    const Icon = change.kind === 'journal' ? AREA_ICONS[change.area] ?? History : ICONS[change.kind as keyof typeof ICONS] ?? FileText;
    const undoable = change.after?.undoable !== false;
    const url = typeof change.after?.url === 'string' ? change.after.url : null;
    // Its label is what happened to it: "Published: product “Sofa Oslo”".
    const name = change.label.match(/“(.+)”/)?.[1] ?? change.label;
    const draft = change.after?.live === false;
    const backup = typeof change.after?.backup === 'string' ? change.after.backup : null;

    const undo = async () => {
        setBusy(true);
        try {
            const result = await request<{ message: string; change: Change }>(adminUrl(`ai-assistant/changes/${change.id}/undo`), { method: 'POST' });
            toast.success(result.message);
            onChange?.(result.change);
        } catch (error) {
            toast.error((error as Error).message);
        } finally {
            setBusy(false);
        }
    };

    return (
        <div className={`aia:rounded-lg aia:border aia:bg-card aia:shadow-card aia:overflow-hidden ${change.reverted ? 'aia:border-dashed aia:opacity-80' : 'aia:border-border'}`}
            data-change={change.id}>
            <div className="aia:flex aia:flex-wrap aia:items-center aia:gap-2 aia:px-3 aia:py-2 aia:border-b aia:border-border aia:bg-muted/40">
                <Icon className="aia:size-4 aia:shrink-0 aia:text-muted-foreground" aria-hidden />
                <div className="aia:min-w-0 aia:flex-1 aia:basis-40">
                    <div className="aia:truncate aia:text-sm aia:font-medium">{change.label}</div>
                    <div className="aia:text-xs aia:text-muted-foreground">
                        {change.reverted ? t('Undone :when', { when: when(change.reverted_at) }) : draft ? t('Saved :when as a draft · not on the site yet', { when: when(change.created_at) }) : t('Applied :when · live now', { when: when(change.created_at) })}
                    </div>
                    {backup && <div className="aia:text-xs aia:text-muted-foreground">{t('The old version is backed up.')}</div>}
                </div>
                {change.reverted
                    ? <Badge variant="secondary">{t('Undone')}</Badge>
                    : <Badge variant="success">{t('Applied')}</Badge>}
                {url && !change.reverted && (
                    <Button asChild variant="ghost" size="icon">
                        <a href={url} target="_blank" rel="noreferrer" title={t('Open on the site')} aria-label={t('Open :name on the site', { name })}><ExternalLink className="aia:size-4" /></a>
                    </Button>
                )}
                {!change.reverted && !undoable && (
                    <span className="aia:text-xs aia:text-muted-foreground">{t('Can\'t be undone here')}</span>
                )}
                {!change.reverted && undoable && onChange && (
                    <Button variant="outline" size="sm" onClick={undo} disabled={busy} data-undo={change.id}>
                        <RotateCcw className="aia:size-3.5" /> {busy ? t('Undoing…') : t('Undo')}
                    </Button>
                )}
            </div>
            <div className={compact ? 'aia:max-h-48 aia:overflow-auto' : 'aia:max-h-96 aia:overflow-auto'}>
                <ChangeBody change={change} compact={compact} />
            </div>
            {backup && <DeveloperHelp text={t('Where the old version is')} code={backup} className="aia:border-t aia:border-border aia:px-3 aia:py-2" />}
        </div>
    );
}

const COLLAPSE_ROWS = 6;
const COLLAPSE_ROWS_COMPACT = 4;

function ChangeBody({ change, compact = false }: { change: Change; compact?: boolean }) {
    const [expanded, setExpanded] = useState(false);
    const before = change.before ?? {};
    const after = change.after ?? {};
    const rows = Array.isArray(before.rows) ? (before.rows as Row[]) : [];
    const published = typeof before.published === 'boolean' && typeof after.published === 'boolean' && before.published !== after.published;
    const limit = compact ? COLLAPSE_ROWS_COMPACT : COLLAPSE_ROWS;
    const hiddenCount = !expanded && rows.length > limit ? rows.length - limit : 0;
    const visibleRows = hiddenCount > 0 ? rows.slice(0, limit) : rows;

    if (typeof before.content === 'string' || typeof after.content === 'string') {
        const created = before.exists === false;
        return <CodeDiff lines={lineDiff(created ? '' : String(before.content ?? ''), String(after.content ?? ''))} created={created} />;
    }
    if (typeof before.text === 'string' || typeof after.text === 'string') {
        return <CodeDiff lines={lineDiff(String(before.text ?? ''), String(after.text ?? ''))} />;
    }

    return (
        <div>
            <table className="aia:w-full aia:text-sm">
                <thead>
                    <tr className="aia:text-left aia:text-xs aia:text-muted-foreground">
                        <th className="aia:px-3 aia:py-1.5 aia:font-medium aia:w-1/4">{t('Field')}</th>
                        <th className="aia:px-3 aia:py-1.5 aia:font-medium">{t('Before')}</th>
                        <th className="aia:px-3 aia:py-1.5 aia:font-medium">{t('After')}</th>
                    </tr>
                </thead>
                <tbody>
                    {published && (
                        <tr className="aia:border-t aia:border-border">
                            <td className="aia:px-3 aia:py-1.5 aia:text-muted-foreground">{t('Status')}</td>
                            <td className="aia:px-3 aia:py-1.5">{before.published ? t('Published') : t('Not published')}</td>
                            <td className="aia:px-3 aia:py-1.5">{after.published ? t('Published') : t('Not published')}</td>
                        </tr>
                    )}
                    {visibleRows.map((row) => (
                        <tr key={row.field} className="aia:border-t aia:border-border aia:align-top">
                            <td className="aia:px-3 aia:py-1.5 aia:text-muted-foreground aia:[overflow-wrap:anywhere]">{fieldLabel(row.field)}</td>
                            <td className="aia:px-3 aia:py-1.5 aia:break-words"><Value value={row.before} kind="del" /></td>
                            <td className="aia:px-3 aia:py-1.5 aia:break-words"><Value value={row.after} kind="ins" /></td>
                        </tr>
                    ))}
                    {rows.length === 0 && !published && (
                        <tr><td colSpan={3} className="aia:px-3 aia:py-2 aia:text-muted-foreground">{t('No visible differences.')}</td></tr>
                    )}
                </tbody>
            </table>
            {rows.length > limit && (
                <div className="aia:border-t aia:border-border aia:bg-muted/20 aia:px-3 aia:py-1.5">
                    <button type="button" onClick={() => setExpanded((v) => !v)} data-toggle-rows
                        className="aia:text-xs aia:font-medium aia:text-primary aia:hover:underline">
                        {hiddenCount > 0 ? t('Show :count more changes', { count: hiddenCount }) : t('Show fewer')}
                    </button>
                </div>
            )}
        </div>
    );
}

/** A field as a person reads it: "seo.meta_title" → "SEO › Meta title", also after the name of its record ("Sofa · price"). */
function fieldLabel(field: string): string {
    const [name = '', ...record] = field.split(' · ').reverse();
    const words = name.split('.').map((part) => (part === 'seo' ? 'SEO' : t(part.replace(/_/g, ' ').replace(/^./, (first) => first.toUpperCase())))).join(' › ');
    return [...record.reverse(), words].join(' · ');
}

function Value({ value, kind }: { value: string | null; kind: 'del' | 'ins' }) {
    if (value === null || value === '') return <span className="aia:text-muted-foreground aia:italic">{t('empty')}</span>;
    return <span className={`aia:rounded-sm aia:px-1 ${kind === 'del' ? 'aia-diff-del aia:line-through aia:decoration-destructive/40' : 'aia-diff-ins'}`}>{value}</span>;
}

function CodeDiff({ lines, created = false }: { lines: DiffLine[]; created?: boolean }) {
    return (
        <div className="aia:font-mono aia:text-xs aia:leading-5">
            {created && <div className="aia:px-3 aia:py-1 aia:text-muted-foreground aia:font-sans">{t('New file')}</div>}
            {foldDiff(lines).map((line, index) => line.kind === 'fold'
                ? <div key={index} className="aia:px-3 aia:text-muted-foreground aia:bg-muted/40">⋯ {t(':count unchanged lines', { count: line.count })}</div>
                : (
                    <div key={index} className={`aia:flex aia:px-3 ${line.kind === 'del' ? 'aia-diff-del' : line.kind === 'ins' ? 'aia-diff-ins' : ''}`}>
                        <span className="aia:w-4 aia:shrink-0 aia:select-none aia:text-muted-foreground">{line.kind === 'del' ? '−' : line.kind === 'ins' ? '+' : ' '}</span>
                        <span className="aia:whitespace-pre-wrap aia:break-all">{line.text || ' '}</span>
                    </div>
                ))}
        </div>
    );
}
