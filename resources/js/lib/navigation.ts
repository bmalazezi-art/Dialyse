import { useTranslation } from '@/lib/i18n';
import { type NavItem, type SharedData } from '@/types';
import { usePage } from '@inertiajs/react';
import { CalendarCheck, CalendarDays, ChartColumn, Clock, History, Inbox, Palmtree, Sun, Tags, Users } from 'lucide-react';

/**
 * Sidebar entries for the signed-in user. Visibility mirrors the route middleware in routes/web.php;
 * the backend still enforces access, this only hides what the user cannot open.
 */
export function useNavItems(): NavItem[] {
    const { auth, openRequests } = usePage<SharedData>().props;
    const { t } = useTranslation();
    const can = auth.can;

    const items: { item: NavItem; visible: boolean }[] = [
        { item: { title: t('nav.today'), url: '/today', icon: Sun }, visible: can['view-roster'] },
        { item: { title: t('nav.roster'), url: '/roster', icon: CalendarDays }, visible: can['view-roster'] },
        { item: { title: t('nav.my_schedule'), url: '/my-schedule', icon: CalendarCheck }, visible: auth.user.role === 'staff' },
        {
            item: { title: can['decide-requests'] ? t('nav.requests') : t('nav.my_requests'), url: '/requests', icon: Inbox, badge: openRequests },
            visible: can['decide-requests'] || can['submit-requests'],
        },
        { item: { title: t('nav.vacation'), url: '/vacation', icon: Palmtree }, visible: can['manage-roster'] },
        { item: { title: t('nav.statistics'), url: '/statistics', icon: ChartColumn }, visible: can['manage-roster'] },
        { item: { title: t('nav.hours'), url: '/hours', icon: Clock }, visible: can['manage-roster'] },
        { item: { title: t('nav.employees'), url: '/employees', icon: Users }, visible: can['manage-master-data'] },
        { item: { title: t('nav.shift_codes'), url: '/shift-codes', icon: Tags }, visible: can['manage-master-data'] },
        { item: { title: t('nav.audit_log'), url: '/audit-log', icon: History }, visible: can['manage-master-data'] },
    ];

    return items.filter((entry) => entry.visible).map((entry) => entry.item);
}
