import { useState } from 'react';
import { t } from '@imajiner/admin-sdk';
import { Check, ChevronRight, CircleAlert, LoaderCircle, Wrench } from 'lucide-react';
import { toolLabel } from '../lib';

export type ToolPart = {
    type: string;
    toolName?: string;
    toolCallId: string;
    state: 'input-streaming' | 'input-available' | 'output-available' | 'output-error' | 'output-denied' | string;
    input?: unknown;
    output?: unknown;
    errorText?: string;
};

export function toolName(part: ToolPart): string {
    return part.type === 'dynamic-tool' ? String(part.toolName ?? '') : part.type.replace(/^tool-/, '');
}

/** One tool the assistant used: its name and state; open it for what went in and came out. */
export function ToolCard({ part, output }: { part: ToolPart; output: Record<string, unknown> | null }) {
    const [open, setOpen] = useState(false);
    const name = toolName(part);
    const running = part.state === 'input-streaming' || part.state === 'input-available';
    const failed = part.state === 'output-error' || typeof output?.error === 'string';

    return (
        <div className="aia:rounded-lg aia:border aia:border-border aia:bg-card aia:text-sm">
            <button type="button" onClick={() => setOpen(!open)} aria-expanded={open}
                className="aia:flex aia:w-full aia:items-center aia:gap-2 aia:px-3 aia:py-1.5 aia:text-left aia:rounded-lg aia:hover:bg-muted/40 aia:transition-colors">
                <Wrench className="aia:size-3.5 aia:text-muted-foreground" aria-hidden />
                <span className="aia:flex-1 aia:truncate">{toolLabel(name)}</span>
                {running && <LoaderCircle className="aia:size-3.5 aia:animate-spin aia:text-muted-foreground" aria-label={t('Running')} />}
                {!running && failed && <CircleAlert className="aia:size-3.5 aia:text-destructive" aria-label={t('Failed')} />}
                {!running && !failed && <Check className="aia:size-3.5 aia:text-emerald-600" aria-label={t('Done')} />}
                <ChevronRight className={`aia:size-3.5 aia:text-muted-foreground aia:transition-transform ${open ? 'aia:rotate-90' : ''}`} aria-hidden />
            </button>
            {failed && !open && (
                <div className="aia:px-3 aia:pb-2 aia:text-xs aia:text-destructive">{String(output?.error ?? part.errorText ?? '')}</div>
            )}
            {open && (
                <div className="aia:border-t aia:border-border aia:px-3 aia:py-2 aia:space-y-2">
                    <Section title={t('Input')} value={part.input} />
                    {!running && <Section title={t('Result')} value={output ?? part.errorText ?? part.output} />}
                </div>
            )}
        </div>
    );
}

function Section({ title, value }: { title: string; value: unknown }) {
    const text = typeof value === 'string' ? value : JSON.stringify(value, null, 2);
    return (
        <div>
            <div className="aia:text-xs aia:font-medium aia:text-muted-foreground aia:mb-1">{title}</div>
            <pre className="aia:max-h-60 aia:overflow-auto aia:rounded-md aia:bg-muted/60 aia:p-2 aia:text-xs aia:whitespace-pre-wrap aia:break-all">{text ?? '—'}</pre>
        </div>
    );
}
