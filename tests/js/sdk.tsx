// The panel gives the bundle these at runtime; here, just enough to render an answer.
import type { ReactNode } from 'react';

const Plain = ({ children }: { children?: ReactNode }) => <>{children}</>;

export const t = (text: string, replace: Record<string, string> = {}) => Object.entries(replace).reduce((all, [key, value]) => all.replace(`:${key}`, value), text);
export const adminUrl = (path = '') => `/admin${path ? `/${path}` : ''}`;
export { Plain as Button, Plain as Dialog, Plain as DialogContent, Plain as DialogDescription, Plain as DialogFooter, Plain as DialogHeader, Plain as DialogTitle };

export const useBreadcrumbs = () => {};
export const toast = { error: () => {}, success: () => {} };
export const PageHeader = ({ title, description, actions, menu = [] }: { title: ReactNode; description?: ReactNode; actions?: ReactNode; menu?: { label: string }[] }) => (
    <header><h1>{title}</h1><p>{description}</p>{actions}{menu.map(({ label }) => <i key={label}>{label}</i>)}</header>
);
export {
    Plain as Badge, Plain as Card, Plain as CardContent, Plain as Input, Plain as Label, Plain as Table, Plain as TableBody, Plain as TableCell, Plain as TableHead, Plain as TableHeader, Plain as TableRow,
    Plain as Select, Plain as SelectContent, Plain as SelectItem, Plain as SelectTrigger, Plain as SelectValue, Plain as Tooltip, Plain as TooltipContent, Plain as TooltipTrigger,
};
