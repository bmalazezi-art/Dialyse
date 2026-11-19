import { useTranslation } from '@/lib/i18n';
import AppLogoIcon from './app-logo-icon';

export default function AppLogo() {
    const { t } = useTranslation();

    return (
        <>
            <div className="bg-sidebar-primary text-sidebar-primary-foreground flex aspect-square size-8 items-center justify-center rounded-md">
                <AppLogoIcon className="size-5 fill-current text-white" />
            </div>
            <div className="ml-1 grid flex-1 text-left text-sm leading-tight">
                <span className="truncate font-semibold">Dialyse NSU</span>
                <span className="text-muted-foreground truncate text-xs">{t('app.subtitle')}</span>
            </div>
        </>
    );
}
