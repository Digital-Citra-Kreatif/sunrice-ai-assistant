import { type ChangeEvent, type ReactNode, useEffect, useState } from 'react';
import { adminUrl, t } from '@imajiner/admin-sdk';
import {
    Button, Checkbox, Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle, Input, Label, Popover, PopoverContent, PopoverTrigger,
    Select, SelectContent, SelectItem, SelectTrigger, SelectValue,
} from '@imajiner/admin-sdk/ui';
import { ChevronDown, Eye } from 'lucide-react';
import { number, request } from '../lib';
import { Choice as Toggle, Field, Problem } from './form';

/** What a chat can see, by name. No things: all of the workspace. */
export type Scope = { workspace: string; things: { label: string; names: string[] }[] | null };
type Item = { id: number | string; name: string };
type Workspace = { id: number; name: string };
export type Choice = { workspace: Workspace; things: { type: string; label: string; items: Item[] }[] | null };
type Found = { type: string; label: string; items: Item[]; more: boolean };

/** Always above the chat: which workspace, and which things in it. */
export function ScopeBar({ scope, onChange, disabled, children }: { scope: Scope; onChange?: () => void; disabled?: boolean; children?: ReactNode }) {
    const about = scope.things === null ? t('Everything in it') : scope.things.flatMap(({ names }) => names).join(', ');
    const bar = (
        <button type="button" disabled={disabled} onClick={onChange} aria-label={t('This chat can only see: :scope', { scope: `${scope.workspace}, ${about}` })}
            className="aia:flex aia:min-h-9 aia:min-w-0 aia:flex-1 aia:items-center aia:gap-2 aia:rounded-md aia:px-2 aia:text-left aia:text-sm aia:outline-none aia:hover:bg-muted/60 aia:focus-visible:ring-4 aia:focus-visible:ring-ring-glow">
            <Eye className="aia:size-4 aia:shrink-0 aia:text-muted-foreground" aria-hidden />
            <span className="aia:max-w-[60%] aia:shrink-0 aia:truncate aia:font-medium">{scope.workspace}</span>
            <span className="aia:min-w-0 aia:truncate aia:text-muted-foreground">{about}</span>
            <ChevronDown className="aia:size-4 aia:shrink-0 aia:text-muted-foreground" aria-hidden />
        </button>
    );

    return (
        <div className="aia:flex aia:min-h-13 aia:items-center aia:gap-1 aia:border-b aia:border-border aia:px-2 aia:py-1.5">
            {onChange ? bar : (
                <Popover>
                    <PopoverTrigger asChild>{bar}</PopoverTrigger>
                    <PopoverContent align="start" className="aia:grid aia:max-h-80 aia:w-80 aia:max-w-[calc(100vw-2rem)] aia:gap-3 aia:overflow-y-auto aia:text-sm">
                        <p className="aia:font-medium aia:[overflow-wrap:anywhere]">{scope.workspace}</p>
                        {scope.things === null ? <p>{t('This chat sees everything you can see in this workspace.')}</p> : scope.things.map(({ label, names }) => (
                            <div key={label}>
                                <p className="aia:text-xs aia:text-muted-foreground">{label}</p>
                                <ul>{names.map((name, index) => <li key={index} className="aia:[overflow-wrap:anywhere]">{name}</li>)}</ul>
                            </div>
                        ))}
                        <p className="aia:text-xs aia:text-muted-foreground">{t('Need something else? Start a new chat.')}</p>
                    </PopoverContent>
                </Popover>
            )}
            {children}
        </div>
    );
}

/** What a new chat will be about. */
export function ScopeDialog({ workspaces, choice, onChoose, onClose }: { workspaces: Workspace[]; choice: Choice; onChoose: (choice: Choice) => void; onClose: () => void }) {
    const [workspace, setWorkspace] = useState(choice.workspace);
    const [some, setSome] = useState(choice.things !== null);
    const [chosen, setChosen] = useState(choice.things ?? []);
    const [search, setSearch] = useState('');
    const [found, setFound] = useState<Found[]>();
    const [problem, setProblem] = useState<string>();

    useEffect(() => {
        if (!some) return;
        let current = true;
        const timer = window.setTimeout(() => request<{ things: Found[] }>(adminUrl(`assistant/workspaces/${workspace.id}/things?search=${encodeURIComponent(search)}`))
            .then(({ things }) => { if (current) { setFound(things); setProblem(undefined); } })
            .catch((error: Error) => { if (current) setProblem(error instanceof TypeError ? t('The connection was lost. Check your internet and try again.') : error.message); }), search ? 250 : 0);
        return () => { current = false; window.clearTimeout(timer); };
    }, [some, workspace.id, search]);

    const count = chosen.reduce((sum, { items }) => sum + items.length, 0);
    const toggle = ({ type, label }: Found, item: Item, on: boolean) => setChosen((all) => {
        const of = all.find((group) => group.type === type)?.items.filter(({ id }) => id !== item.id) ?? [];
        const items = on ? [...of, item] : of;
        return [...all.filter((group) => group.type !== type), ...(items.length > 0 ? [{ type, label, items }] : [])];
    });

    return (
        <Dialog open onOpenChange={onClose}>
            <DialogContent>
                <DialogHeader>
                    <DialogTitle>{t('What is this chat about?')}</DialogTitle>
                    <DialogDescription>{t('After your first message this stays as it is.')}</DialogDescription>
                </DialogHeader>
                <div className="aia:grid aia:min-w-0 aia:gap-4">
                    {workspaces.length > 1 && (
                        <Field id="aia-workspace" label={t('Workspace')}>
                            <Select value={String(workspace.id)} onValueChange={(id: string) => { setWorkspace(workspaces.find((one) => String(one.id) === id)!); setChosen([]); setFound(undefined); setSearch(''); }}>
                                <SelectTrigger id="aia-workspace" className="aia:min-w-0"><SelectValue /></SelectTrigger>
                                <SelectContent>{workspaces.map(({ id, name }) => <SelectItem key={id} value={String(id)}>{name}</SelectItem>)}</SelectContent>
                            </Select>
                        </Field>
                    )}
                    <Toggle id="aia-some" label={t('Only what I choose')} checked={some} onChange={setSome} help={t('Otherwise the chat sees everything you can see in this workspace.')} />
                    {some && (
                        <div className="aia:grid aia:gap-2">
                            <Input value={search} onChange={(event: ChangeEvent<HTMLInputElement>) => setSearch(event.target.value)} placeholder={t('Search by name')} aria-label={t('Search by name')} />
                            <div className="aia:grid aia:h-52 aia:content-start aia:gap-3 aia:overflow-y-auto aia:rounded-md aia:border aia:border-border aia:p-3" aria-busy={!found}>
                                {found?.every(({ items }) => items.length === 0) && <p className="aia:text-sm aia:text-muted-foreground">{search ? t('Nothing with that name.') : t('There is nothing in this workspace yet.')}</p>}
                                {found?.filter(({ items }) => items.length > 0).map((group) => (
                                    <fieldset key={group.type} className="aia:grid aia:min-w-0 aia:gap-2">
                                        <legend className="aia:mb-2 aia:text-xs aia:text-muted-foreground">{group.label}</legend>
                                        {group.items.map((item) => (
                                            <div key={item.id} className="aia:flex aia:items-start aia:gap-2">
                                                <Checkbox id={`aia-${group.type}-${item.id}`} checked={chosen.some(({ type, items }) => type === group.type && items.some(({ id }) => id === item.id))}
                                                    onCheckedChange={(on: boolean | 'indeterminate') => toggle(group, item, on === true)} />
                                                <Label htmlFor={`aia-${group.type}-${item.id}`} className="aia:min-w-0 aia:font-normal aia:leading-snug aia:[overflow-wrap:anywhere]">{item.name}</Label>
                                            </div>
                                        ))}
                                        {group.more && <p className="aia:text-xs aia:text-muted-foreground">{t('There are more. Search to find them.')}</p>}
                                    </fieldset>
                                ))}
                            </div>
                            <Problem message={problem} />
                        </div>
                    )}
                </div>
                <DialogFooter>
                    <Button variant="ghost" onClick={onClose}>{t('Cancel')}</Button>
                    <Button disabled={some && count === 0} onClick={() => onChoose({ workspace, things: some ? chosen : null })}>{some && count > 0 ? t('Use these (:count)', { count: number(count) }) : t('Use this')}</Button>
                </DialogFooter>
            </DialogContent>
        </Dialog>
    );
}
