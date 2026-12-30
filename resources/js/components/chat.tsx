import type { ReactNode } from 'react';
import { t } from '@imajiner/admin-sdk';
import { Button } from '@imajiner/admin-sdk/ui';
import { Bot, RotateCcw } from 'lucide-react';
import { Answer } from './Answer';

/* What the chats of staff and of customers look like alike. */

export function Avatar() {
    return (
        <span className="aia:flex aia:size-7 aia:shrink-0 aia:items-center aia:justify-center aia:rounded-full aia:bg-accent-tint aia:text-primary">
            <Bot className="aia:size-4" aria-hidden />
        </span>
    );
}

export function OwnText({ children }: { children: ReactNode }) {
    return <div className="aia:max-w-[85%] aia:rounded-2xl aia:rounded-br-md aia:bg-secondary aia:px-4 aia:py-2 aia:text-sm aia:whitespace-pre-wrap aia:break-words">{children}</div>;
}

export function AnswerText({ text, streaming, boxed = false }: { text: string; streaming: boolean; boxed?: boolean }) {
    return (
        <div className={boxed ? 'aia-md aia:rounded-lg aia:border aia:border-border aia:bg-muted/50 aia:px-3 aia:py-2 aia:text-sm' : 'aia-md aia:text-sm'}>
            <Answer text={text} streaming={streaming} />
        </div>
    );
}

/** One message of the assistant, beside its picture. */
export function AnswerRow({ children }: { children: ReactNode }) {
    return (
        <div className="aia-message-in aia:flex aia:gap-3">
            <Avatar />
            <div className="aia:min-w-0 aia:flex-1 aia:space-y-3 aia:pt-0.5">{children}</div>
        </div>
    );
}

export function Waiting({ children }: { children: ReactNode }) {
    return <span className="aia:text-sm aia:text-muted-foreground aia:animate-pulse">{children}</span>;
}

/** Why an answer isn't whole. */
export type Ended = 'stopped' | 'error' | 'length';

/** One line under an answer that isn't whole, or in its place when nothing came. */
export function AnswerEnd({ empty = true, ended, onRetry }: { empty?: boolean; ended?: Ended | null; onRetry?: () => void }) {
    const text = ended === 'stopped' ? t('This answer was stopped.')
        : empty ? t('No answer came. Ask it again, or in smaller parts.')
            : ended === 'length' ? t('This answer was cut off because it got too long. Ask for the rest.')
                : ended === 'error' ? t('Something went wrong, so this answer isn\'t complete.') : null;
    return text && (
        <div className="aia:flex aia:flex-wrap aia:items-center aia:gap-2">
            <p className="aia:text-xs aia:text-muted-foreground">{text}</p>
            {empty && ended !== 'stopped' && onRetry && <Retry onClick={onRetry} />}
        </div>
    );
}

/** Sends the question again. */
export function Retry({ onClick }: { onClick: () => void }) {
    return <Button type="button" variant="outline" size="sm" onClick={onClick}><RotateCcw className="aia:size-3.5" /> {t('Try again')}</Button>;
}

/** A chat without messages: what it is for. */
export function Start({ title, text, children }: { title: string; text: string; children?: ReactNode }) {
    return (
        <div className="aia:flex aia:flex-col aia:items-center aia:py-10 aia:text-center">
            <span className="aia:flex aia:size-12 aia:items-center aia:justify-center aia:rounded-2xl aia:bg-accent-tint aia:text-primary aia:shadow-card">
                <Bot className="aia:size-6" aria-hidden />
            </span>
            <h2 className="sunrice-page-title aia:mt-4 aia:text-xl">{title}</h2>
            <p className="aia:mt-1 aia:max-w-md aia:text-sm aia:text-muted-foreground">{text}</p>
            {children}
        </div>
    );
}

export const PANE = 'aia:flex aia:min-w-0 aia:flex-1 aia:flex-col aia:rounded-xl aia:border aia:border-border aia:bg-card aia:shadow-card aia:overflow-hidden';
export const FIELD = 'aia:rounded-xl aia:border aia:border-input aia:bg-background aia:shadow-card aia:transition-shadow aia:focus-within:border-ring aia:focus-within:ring-4 aia:focus-within:ring-ring-glow';
export const TEXT = 'aia:block aia:w-full aia:resize-none aia:bg-transparent aia:px-3 aia:pt-3 aia:pb-1 aia:text-sm aia:outline-none aia:max-h-48 aia:field-sizing-content aia:placeholder:text-muted-foreground';
export const chatRow = (current: boolean) => `sunrice-row-in aia:flex aia:items-baseline aia:gap-2 aia:rounded-md aia:px-2 aia:py-1.5 aia:text-sm aia:transition-colors ${current ? 'aia:bg-accent-tint aia:font-medium' : 'aia:hover:bg-muted/60'}`;
