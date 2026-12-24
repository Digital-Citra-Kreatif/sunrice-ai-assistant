import { t } from '@imajiner/admin-sdk';
import { useBreadcrumbs } from '@imajiner/admin-sdk/ui';
import { LockKeyhole } from 'lucide-react';

/** Every address of the assistant, for someone who uses the panel as somebody else. */
export default function Private() {
    useBreadcrumbs([{ label: t('AI assistant') }]);

    return (
        <div className="aia:mx-auto aia:flex aia:max-w-md aia:flex-col aia:items-center aia:px-4 aia:py-16 aia:text-center">
            <span className="aia:flex aia:size-12 aia:items-center aia:justify-center aia:rounded-2xl aia:bg-accent-tint aia:text-primary aia:shadow-card">
                <LockKeyhole className="aia:size-6" aria-hidden />
            </span>
            <h1 className="sunrice-page-title aia:mt-4 aia:text-xl">{t('Chats with the assistant are private.')}</h1>
            <p className="aia:mt-2 aia:text-sm aia:text-muted-foreground">{t('You are using the panel as someone else. Return to your own account to use the assistant.')}</p>
        </div>
    );
}
