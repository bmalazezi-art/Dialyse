import { useSidebar } from '@/components/ui/sidebar';
import { useTranslation } from '@/lib/i18n';
import { useNavItems } from '@/lib/navigation';
import { cn } from '@/lib/utils';
import { Link, usePage } from '@inertiajs/react';
import { Menu } from 'lucide-react';

const MAX_ITEMS = 5;

/** Bottom tab bar on phones (like a native app). More than 5 entries → first 4 + "More" opens the full menu. */
export function MobileNav() {
    const items = useNavItems();
    const { url } = usePage();
    const { setOpenMobile } = useSidebar();
    const { t } = useTranslation();

    const overflow = items.length > MAX_ITEMS;
    const visible = overflow ? items.slice(0, MAX_ITEMS - 1) : items;
    const isActive = (href: string) => url === href || url.startsWith(`${href}?`) || url.startsWith(`${href}/`);

    return (
        <nav
            className="bg-background/95 fixed inset-x-0 bottom-0 z-40 border-t pb-[env(safe-area-inset-bottom)] backdrop-blur md:hidden print:hidden"
            aria-label={t('nav.mobile')}
        >
            <ul className="flex">
                {visible.map((item) => {
                    const active = isActive(item.url);
                    return (
                        <li key={item.url} className="flex-1">
                            <Link
                                href={item.url}
                                prefetch
                                className={cn(
                                    'relative flex h-16 flex-col items-center justify-center gap-1 px-1 text-[11px] font-medium',
                                    active ? 'text-primary' : 'text-muted-foreground',
                                )}
                                aria-current={active ? 'page' : undefined}
                            >
                                {active && <span className="bg-primary absolute top-0 h-0.5 w-10 rounded-full" />}
                                <span className="relative">
                                    {item.icon && <item.icon className="size-5" />}
                                    {!!item.badge && (
                                        <span className="bg-primary text-primary-foreground absolute -top-1.5 -right-2.5 min-w-4 rounded-full px-1 text-center text-[10px] leading-4">
                                            {item.badge}
                                        </span>
                                    )}
                                </span>
                                <span className="max-w-full truncate">{item.title}</span>
                            </Link>
                        </li>
                    );
                })}
                {overflow && (
                    <li className="flex-1">
                        <button
                            type="button"
                            onClick={() => setOpenMobile(true)}
                            className="text-muted-foreground flex h-16 w-full flex-col items-center justify-center gap-1 text-[11px] font-medium"
                        >
                            <Menu className="size-5" />
                            {t('nav.more')}
                        </button>
                    </li>
                )}
            </ul>
        </nav>
    );
}
