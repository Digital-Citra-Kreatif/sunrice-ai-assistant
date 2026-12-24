// The panel gives the bundle these at runtime; here, just enough to render an answer.
import type { ReactNode } from 'react';

const Plain = ({ children }: { children?: ReactNode }) => <>{children}</>;

export const t = (text: string, replace: Record<string, string> = {}) => Object.entries(replace).reduce((all, [key, value]) => all.replace(`:${key}`, value), text);
export const adminUrl = (path = '') => `/admin${path ? `/${path}` : ''}`;
export { Plain as Button, Plain as Dialog, Plain as DialogContent, Plain as DialogDescription, Plain as DialogFooter, Plain as DialogHeader, Plain as DialogTitle };
