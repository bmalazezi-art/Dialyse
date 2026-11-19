import AppLayout from '@/layouts/app-layout';
import { useTranslation } from '@/lib/i18n';
import { Head } from '@inertiajs/react';
import { Construction } from 'lucide-react';

interface PagePlaceholderProps {
    /** Translation key of the page title (also used for the breadcrumb). */
    titleKey: string;
    url: string;
    /** Milestone from PLAN.md that builds this screen, e.g. "M3". */
    milestone: string;
}

/** Temporary page body until the screen is built in its milestone. */
export default function PagePlaceholder({ titleKey, url, milestone }: PagePlaceholderProps) {
    const { t } = useTranslation();
    const title = t(titleKey);

    return (
        <AppLayout breadcrumbs={[{ title, href: url }]}>
            <Head title={title} />
            <div className="flex flex-1 flex-col gap-4 p-4 md:p-6">
                <h1 className="text-xl font-semibold tracking-tight">{title}</h1>
                <div className="text-muted-foreground flex flex-1 flex-col items-center justify-center gap-2 rounded-lg border border-dashed p-10 text-center text-sm">
                    <Construction className="size-6" />
                    <p>{t('placeholder.coming', { milestone })}</p>
                </div>
            </div>
        </AppLayout>
    );
}
