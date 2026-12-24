import type { ReactNode } from 'react';
import { Label, Switch } from '@imajiner/admin-sdk/ui';
import { TriangleAlert } from 'lucide-react';

/** A field with what it means, and what is wrong with it. */
export function Field({ id, label, help, error, children }: { id: string; label: string; help?: ReactNode; error?: string; children: ReactNode }) {
    return (
        <div className="aia:grid aia:min-w-0 aia:content-start aia:gap-2">
            <Label htmlFor={id}>{label}</Label>
            {children}
            {help && <p className="aia:text-sm aia:text-muted-foreground">{help}</p>}
            <Problem message={error} />
        </div>
    );
}

export function Problem({ message }: { message?: string }) {
    return message ? <p role="alert" className="aia:text-sm aia:text-destructive">{message}</p> : null;
}

/** A switch with its meaning. */
export function Choice({ id, label, help, checked, disabled, onChange }: { id: string; label: string; help?: string; checked: boolean; disabled?: boolean; onChange: (checked: boolean) => void }) {
    return (
        <div className="aia:flex aia:items-start aia:gap-3">
            <Switch id={id} checked={checked} disabled={disabled} onCheckedChange={onChange} />
            <div className="aia:grid aia:min-w-0 aia:gap-0.5">
                <Label htmlFor={id} className="aia:font-normal">{label}</Label>
                {help && <p className="aia:text-[13px] aia:text-muted-foreground">{help}</p>}
            </div>
        </div>
    );
}

export function Warning({ children }: { children: ReactNode }) {
    return (
        <div role="status" className="aia:flex aia:items-start aia:gap-2 aia:rounded-md aia:bg-amber-500/10 aia:p-3 aia:text-sm aia:text-amber-800 aia:dark:text-amber-300">
            <TriangleAlert aria-hidden="true" className="aia:mt-0.5 aia:size-4 aia:shrink-0" />
            <div className="aia:min-w-0">{children}</div>
        </div>
    );
}
