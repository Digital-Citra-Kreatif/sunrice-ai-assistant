import { useEffect, useRef, useState } from 'react';
import { adminUrl, t } from '@imajiner/admin-sdk';
import { Button } from '@imajiner/admin-sdk/ui';
import { Ban, Check, CircleHelp, Clock, LoaderCircle, type LucideIcon, RefreshCw } from 'lucide-react';
import { isOver, request } from '../lib';

/** `full` when the line isn't all of it. */
type Text = { text: string; full: string | null };
type Status = 'waiting' | 'running' | 'done' | 'cancelled' | 'changed' | 'refused' | 'expired' | 'unknown';
/** A change the assistant asked for, all of it written by the server. */
export type Card = {
    id: string;
    status: Status;
    question: Text;
    workspace: Text;
    record: Text | null;
    values: { label: string; old: Text | null; new: Text | null }[];
    isNew: boolean;
    said: string | null;
    /** Left to decide. */
    seconds: number;
};

const ENDS: Record<Exclude<Status, 'waiting' | 'running'>, [LucideIcon, string]> = {
    done: [Check, 'aia:text-emerald-700 aia:dark:text-emerald-400'],
    cancelled: [Ban, 'aia:text-muted-foreground'],
    changed: [RefreshCw, 'aia:text-amber-800 aia:dark:text-amber-300'],
    refused: [Ban, 'aia:text-amber-800 aia:dark:text-amber-300'],
    expired: [Clock, 'aia:text-muted-foreground'],
    unknown: [CircleHelp, 'aia:text-amber-800 aia:dark:text-amber-300'],
};

function said({ status, said: why }: Card): string {
    switch (status) {
        case 'done': return t('Done. Your change is saved.');
        case 'cancelled': return t('Cancelled. Nothing has changed.');
        case 'changed': return t('This was changed in the meantime. Ask again.');
        case 'expired': return t('This took too long to confirm. Ask again if you still want it.');
        case 'unknown': return t('We can\'t tell whether this was saved. Look it up before you ask again.');
        default: return [why, t('Nothing has changed.')].filter(Boolean).join(' ');
    }
}

/**
 * What the assistant would change. Only Confirm here lets it happen, and only
 * the id of the card goes up. When the connection is lost it asks what came
 * of it, and never presses again by itself.
 */
export function CustomerCard({ card, onChange, arrived = false }: { card: Card; onChange: (card: Card) => void; arrived?: boolean }) {
    const [pressed, setPressed] = useState(false);
    const [lost, setLost] = useState(false);
    const [failed, setFailed] = useState(false);
    const [over, setOver] = useState<string>();
    const box = useRef<HTMLDivElement>(null);
    const waiting = card.status === 'waiting' && !pressed && !lost && !over;
    const running = card.status === 'running' || pressed || lost;

    // It is read out and Tab goes to its buttons, but no key presses one by accident.
    useEffect(() => {
        if (arrived) box.current?.focus({ preventScroll: true });
    }, [arrived]);

    useEffect(() => {
        if (card.status !== 'waiting') return;
        const timer = window.setTimeout(() => onChange({ ...card, status: 'expired' }), card.seconds * 1000);
        return () => window.clearTimeout(timer);
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [card.id, card.status]);

    const press = async (what: 'confirm' | 'cancel') => {
        setPressed(true);
        setFailed(false);
        try {
            onChange((await request<{ card: Card }>(adminUrl(`assistant/changes/${card.id}/${what}`), { method: 'POST' })).card);
        } catch (error) {
            if (isOver(error)) setOver((error as Error).message);
            else setLost(true); // It may have arrived.
        } finally {
            setPressed(false);
            box.current?.focus({ preventScroll: true }); // The button is gone.
        }
    };

    const asking = !pressed && (lost || card.status === 'running');
    useEffect(() => {
        if (!asking) return;
        let timer = 0;
        let old = false; // An answer that comes after a newer one says nothing.
        const ask = async () => {
            try {
                const now = (await request<{ card: Card }>(adminUrl(`assistant/changes/${card.id}`))).card;
                if (old) return;
                setLost(false);
                setFailed(now.status === 'waiting');
                onChange(now);
            } catch (error) {
                if (old) return;
                if (!(error instanceof TypeError)) { // Otherwise still offline.
                    setLost(false);
                    onChange({ ...card, status: 'unknown' });
                }
            }
            if (!old) timer = window.setTimeout(ask, 2000); // One at a time.
        };
        timer = window.setTimeout(ask, 2000);
        return () => {
            old = true;
            window.clearTimeout(timer);
        };
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [asking, card.id]);

    const [Icon, tone] = card.status === 'waiting' || card.status === 'running' ? [null, ''] : ENDS[card.status];

    return (
        <div ref={box} tabIndex={-1} role="group" aria-labelledby={`change-${card.id}`} data-change={card.status}
            className="aia:grid aia:gap-3 aia:rounded-xl aia:border aia:border-border aia:bg-background aia:p-4 aia:text-sm aia:shadow-card aia:outline-none aia:focus-visible:border-ring">
            <div className="aia:grid aia:min-w-0 aia:gap-1">
                <p className="aia:text-xs aia:text-muted-foreground aia:[overflow-wrap:anywhere]">
                    <Whole of={card.workspace} />{card.record && <> <span aria-hidden>›</span> <span className="aia:font-medium aia:text-foreground"><Whole of={card.record} /></span></>}
                </p>
                <p id={`change-${card.id}`} className="aia:font-medium aia:[overflow-wrap:anywhere]"><Whole of={card.question} /></p>
            </div>
            {card.values.length > 0 && (
                <dl className="aia:grid aia:gap-3 aia:border-t aia:border-border aia:pt-3">
                    {card.values.map(({ label, old, new: next }, index) => (
                        <div key={index} className="aia:grid aia:gap-1.5">
                            <dt className="aia:text-xs aia:text-muted-foreground">{label}</dt>
                            <dd className="aia:grid aia:gap-1.5 aia:sm:grid-cols-2 aia:sm:gap-4">
                                {!card.isNew && <Value name={t('Old value')} text={old} quiet />}
                                <Value name={card.isNew ? undefined : t('New value')} text={next} />
                            </dd>
                        </div>
                    ))}
                </dl>
            )}
            <div className="aia:grid aia:gap-3 aia:border-t aia:border-border aia:pt-3">
                <div role="status">
                    {waiting && <p className="aia:text-muted-foreground">{failed && `${t('That did not arrive.')} `}{t('Nothing has changed yet.')}</p>}
                    {running && (
                        <p className="aia:flex aia:items-center aia:gap-2 aia:text-muted-foreground">
                            <LoaderCircle className="aia:size-4 aia:shrink-0 aia:animate-spin" aria-hidden /> {lost ? t('The connection was lost. Checking whether this was saved…') : t('One moment…')}
                        </p>
                    )}
                    {over && <p className="aia:flex aia:items-start aia:gap-2 aia:text-amber-800 aia:dark:text-amber-300"><Ban className="aia:mt-0.5 aia:size-4 aia:shrink-0" aria-hidden /> {over}</p>}
                    {Icon && !running && !over && <p className={`aia:flex aia:items-start aia:gap-2 ${tone}`}><Icon className="aia:mt-0.5 aia:size-4 aia:shrink-0" aria-hidden /> <span className="aia:min-w-0 aia:[overflow-wrap:anywhere]">{said(card)}</span></p>}
                </div>
                {waiting && (
                    <div className="aia:flex aia:flex-wrap aia:gap-2">
                        <Button className="aia:h-11 aia:max-sm:flex-1 aia:sm:h-9" onClick={() => press('confirm')}>{t('Confirm change')}</Button>
                        <Button variant="outline" className="aia:h-11 aia:max-sm:flex-1 aia:sm:h-9" onClick={() => press('cancel')}>{t('Cancel')}</Button>
                    </div>
                )}
            </div>
        </div>
    );
}

function Value({ name, text, quiet = false }: { name?: string; text: Text | null; quiet?: boolean }) {
    return (
        <div className={`aia:min-w-0 aia:rounded-lg aia:px-3 aia:py-2 ${quiet ? 'aia:bg-muted/50 aia:text-muted-foreground' : 'aia:bg-accent-tint'}`}>
            {name && <p className="aia:text-xs aia:text-muted-foreground">{name}</p>}
            {text ? <Whole of={text} /> : <span className="aia:text-muted-foreground aia:italic">{t('Not filled in')}</span>}
        </div>
    );
}

/** The button that opened it is gone, and the focus with it. */
const focus = (text: HTMLElement | null): void => text?.focus();

/** One line, and a button for all of it when it is longer. */
function Whole({ of: { text, full } }: { of: Text }) {
    const [open, setOpen] = useState(false);
    if (full !== null && open) {
        return <span ref={focus} tabIndex={0} className="aia:block aia:max-h-72 aia:overflow-y-auto aia:whitespace-pre-wrap aia:outline-none aia:[overflow-wrap:anywhere] aia:focus-visible:ring-2 aia:focus-visible:ring-ring">{full}</span>;
    }

    return (
        <span className="aia:whitespace-pre-wrap aia:[overflow-wrap:anywhere]">
            {text}
            {full !== null && <> <button type="button" onClick={() => setOpen(true)} className="aia:font-medium aia:whitespace-nowrap aia:text-primary aia:underline aia:underline-offset-4">{t('Read all of it')}</button></>}
        </span>
    );
}
