import { RosterGrid } from '@/components/roster/roster-grid';
import { type RosterPageProps } from '@/components/roster/types';
import { ShiftChip } from '@/components/shift-chip';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Tooltip, TooltipContent, TooltipTrigger } from '@/components/ui/tooltip';
import AppLayout from '@/layouts/app-layout';
import { useTranslation } from '@/lib/i18n';
import { Head, Link } from '@inertiajs/react';
import { CalendarX2, ChevronLeft, ChevronRight, Download, Printer, Send } from 'lucide-react';

export default function RosterIndex(props: RosterPageProps) {
    const { t, locale } = useTranslation();
    const { roster, month, prevMonth, nextMonth, codes, employees, days, canManage } = props;

    const monthLabel = new Intl.DateTimeFormat(locale, { month: 'long', year: 'numeric' }).format(new Date(`${month}-01T00:00:00`));
    const title = t('nav.roster');

    return (
        <AppLayout breadcrumbs={[{ title, href: '/roster' }]}>
            <Head title={`${title} · ${monthLabel}`} />
            <div className="flex min-w-0 flex-1 flex-col gap-3 p-4 md:p-6">
                {/* Toolbar */}
                <div className="flex flex-wrap items-center gap-3">
                    <h1 className="text-xl font-semibold tracking-tight">{title}</h1>
                    {roster && <Badge variant={roster.status === 'published' ? 'default' : 'secondary'}>{t(`roster.status.${roster.status}`)}</Badge>}

                    <div className="flex items-center gap-1 sm:ml-4">
                        <Button variant="outline" size="icon" asChild aria-label={t('common.previous')}>
                            <Link href={route('roster.index', { month: prevMonth })} preserveScroll>
                                <ChevronLeft />
                            </Link>
                        </Button>
                        <span className="w-40 text-center font-medium capitalize">{monthLabel}</span>
                        <Button variant="outline" size="icon" asChild aria-label={t('common.next')}>
                            <Link href={route('roster.index', { month: nextMonth })} preserveScroll>
                                <ChevronRight />
                            </Link>
                        </Button>
                    </div>

                    <div className="ml-auto flex items-center gap-2">
                        <ComingSoon milestone="M7">
                            <Button variant="outline" disabled>
                                <Download /> {t('roster.export')}
                            </Button>
                        </ComingSoon>
                        <Button variant="outline" onClick={() => window.print()} disabled={!roster}>
                            <Printer /> {t('roster.print')}
                        </Button>
                        {canManage && (
                            <ComingSoon milestone="M4">
                                <Button disabled>
                                    <Send /> {t('roster.publish')}
                                </Button>
                            </ComingSoon>
                        )}
                    </div>
                </div>

                {!roster ? (
                    <div className="text-muted-foreground flex flex-1 flex-col items-center justify-center gap-2 rounded-lg border border-dashed p-10 text-center text-sm">
                        <CalendarX2 className="size-6" />
                        <p className="text-foreground font-medium">{t('roster.empty', { month: monthLabel })}</p>
                        <p>{t('roster.empty_hint')}</p>
                    </div>
                ) : (
                    <>
                        {/* Legend */}
                        <div className="flex flex-wrap items-center gap-x-4 gap-y-2 text-xs">
                            {codes.map((c) => (
                                <span key={c.id} className="flex items-center gap-1.5">
                                    <ShiftChip code={c.code} color={c.color} className="min-w-7 px-1 py-0 text-[11px]" />
                                    <span className="text-muted-foreground">{c.label}</span>
                                </span>
                            ))}
                            <span className="flex items-center gap-1.5">
                                <span className="bg-muted-foreground/40 inline-block h-4 w-7 rounded ring-2 ring-sky-400 ring-offset-1" />
                                <span className="text-muted-foreground">{t('roster.legend_ege')}</span>
                            </span>
                            <span className="text-muted-foreground ml-auto">{canManage ? t('roster.hint_edit_soon') : t('roster.read_only')}</span>
                        </div>

                        <RosterGrid {...props} />

                        <div className="text-muted-foreground flex flex-wrap justify-between gap-2 text-xs">
                            <span className="flex items-center gap-1.5">
                                {roster.status === 'published' && (
                                    <>
                                        <span className="bg-roster-changed size-2 rounded-full" />
                                        {t('roster.changes_since_publish', { count: roster.changes_after_publish })}
                                    </>
                                )}
                            </span>
                            <span>{t('roster.footer', { employees: employees.length, days: days.length })}</span>
                        </div>
                    </>
                )}
            </div>
        </AppLayout>
    );
}

function ComingSoon({ milestone, children }: { milestone: string; children: React.ReactNode }) {
    const { t } = useTranslation();
    return (
        <Tooltip>
            <TooltipTrigger asChild>
                <span tabIndex={0}>{children}</span>
            </TooltipTrigger>
            <TooltipContent>{t('placeholder.coming', { milestone })}</TooltipContent>
        </Tooltip>
    );
}
