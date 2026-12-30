// The panel gives the bundle these at runtime; here, just enough to render an answer.
import type { ReactNode } from 'react';

const Plain = ({ children }: { children?: ReactNode }) => <>{children}</>;

export const t = (text: string, replace: Record<string, string> = {}) => Object.entries(replace).reduce((all, [key, value]) => all.replace(`:${key}`, value), text);
export const adminUrl = (path = '') => `/admin${path ? `/${path}` : ''}`;
export const Button = ({ children, variant = 'default' }: { children?: ReactNode; variant?: string }) => <b data-variant={variant}>{children}</b>;
export { Plain as Dialog, Plain as DialogContent, Plain as DialogDescription, Plain as DialogFooter, Plain as DialogHeader, Plain as DialogTitle };

export const Badge = ({ children, variant }: { children?: ReactNode; variant?: string }) => <b data-badge={variant}>{children}</b>;
export const NothingMatches = () => <>Nothing matches.</>;
export const DeveloperHelp = ({ text, code }: { text?: string; code?: string }) => <details>{text}{code}</details>;
export const formatDate = (value: string | Date) => `date ${new Date(value).getFullYear()}`;
export const formatDateTime = formatDate;
export const formatTime = formatDate;
export const useTablePreferences = () => ({ setPerPage: () => {} });

export const Input = ({ type = 'text' }: { type?: string }) => <input type={type} />;

export const useBreadcrumbs = () => {};
export const useUnsavedChanges = () => {};
export const toast = { error: () => {}, success: () => {} };
export const PageHeader = ({ title, description, primary, actions, children, menu = [] }: { title: ReactNode; description?: ReactNode; primary?: ReactNode; actions?: ReactNode; children?: ReactNode; menu?: { label: string }[] }) => (
    <header><h1>{title}</h1><p>{description}</p>{children}{actions}{primary}{menu.map(({ label }) => <i key={label}>{label}</i>)}</header>
);
export {
    Plain as Card, Plain as CardContent, Plain as CardHeader, Plain as CardTitle, Plain as CardDescription, Plain as SettingsLayout, Plain as Switch, Plain as Label, Plain as Table, Plain as TableBody, Plain as TableCell, Plain as TableHead, Plain as TableHeader, Plain as TableRow,
    Plain as CollapsibleCard, Plain as Popover, Plain as PopoverContent, Plain as PopoverTrigger, Plain as DatePicker, Plain as SearchInput, Plain as ListFooter,
    Plain as Select, Plain as SelectContent, Plain as SelectItem, Plain as SelectTrigger, Plain as SelectValue, Plain as Tooltip, Plain as TooltipContent, Plain as TooltipTrigger,
};
