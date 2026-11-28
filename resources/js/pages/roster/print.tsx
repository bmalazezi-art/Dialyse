import { RosterGrid } from '@/components/roster/roster-grid';
import { type RosterCode, type RosterDay, type RosterEmployee, type RosterPageProps } from '@/components/roster/types';
import { ShiftChip } from '@/components/shift-chip';
import { Button } from '@/components/ui/button';
import { TooltipProvider } from '@/components/ui/tooltip';
import { useTranslation } from '@/lib/i18n';
import { Head, Link, usePage } from '@inertiajs/react';
import { ChevronLeft, ChevronRight, FileDown, Printer } from 'lucide-react';

interface Props {
    month: string;
    prevMonth: string | null;
    nextMonth: string | null;
    days: RosterDay[];
    roster: { id: number; status: 'draft' | 'published'; published_at: string | null; changes_after_publish: number } | null;
    codes: RosterCode[];
    employees: RosterEmployee[];
    /** set when opened from the staff link (no login) */
    token: string | null;
}

/**
 * The plan alone – no menu, no buttons in the printout, no hours. Used for "Druckansicht" (office)
 * and for the "Link für Mitarbeiter" (read-only, without logging in).
 */
export default function RosterPrint({ month, prevMonth, nextMonth, days, roster, codes, employees, token }: Props) {
    const { t, locale } = useTranslation();
    const weekdayColors = (usePage().props as { shiftDayColors?: { enabled: boolean } }).shiftDayColors?.enabled ?? false;
    const monthLabel = new Intl.DateTimeFormat(locale, { month: 'long', year: 'numeric' }).format(new Date(`${month}-01T00:00:00`));
    const href = (m: string) => (token ? route('roster.shared', { token, month: m }) : route('roster.print', { month: m }));
    const published = roster?.published_at
        ? new Intl.DateTimeFormat(locale, { day: '2-digit', month: '2-digit', year: 'numeric' }).format(new Date(roster.published_at))
        : null;

    return (
        <TooltipProvider delayDuration={200}>
            <Head title={`${t('roster.print_title')} · ${monthLabel}`}>
                <meta name="robots" content="noindex, nofollow" />
            </Head>
            <div className="roster-print bg-background text-foreground min-h-screen p-4 md:p-6 print:p-0">
                <header className="mb-3 flex flex-wrap items-center gap-3">
                    <div>
                        <div className="text-muted-foreground text-xs font-medium tracking-wide uppercase">Dialyse NSU</div>
                        <h1 className="text-xl font-semibold tracking-tight capitalize">
                            {t('nav.roster')} · {monthLabel}
                        </h1>
                        {roster && (
                            <p className="text-muted-foreground text-xs">
                                {roster.status === 'published' ? t('roster.print_published', { date: published ?? '' }) : t('roster.print_draft')}
                            </p>
                        )}
                    </div>
                    <div className="ml-auto flex items-center gap-1 print:hidden">
                        <Button variant="outline" size="icon" asChild={!!prevMonth} disabled={!prevMonth} aria-label={t('common.previous')}>
                            {prevMonth ? (
                                <Link href={href(prevMonth)}>
                                    <ChevronLeft />
                                </Link>
                            ) : (
                                <ChevronLeft />
                            )}
                        </Button>
                        <Button variant="outline" size="icon" asChild={!!nextMonth} disabled={!nextMonth} aria-label={t('common.next')}>
                            {nextMonth ? (
                                <Link href={href(nextMonth)}>
                                    <ChevronRight />
                                </Link>
                            ) : (
                                <ChevronRight />
                            )}
                        </Button>
                        {!token && roster && (
                            <Button className="ml-2" asChild>
                                <a href={route('roster.export', { month, format: 'pdf' })} download>
                                    <FileDown /> {t('roster.print_pdf')}
                                </a>
                            </Button>
                        )}
                        <Button className="ml-2" variant={token ? 'default' : 'outline'} onClick={() => window.print()} disabled={!roster}>
                            <Printer /> {t('roster.print')}
                        </Button>
                    </div>
                </header>

                {!roster ? (
                    <div className="text-muted-foreground rounded-lg border border-dashed p-10 text-center text-sm">
                        {token ? t('roster.print_none_published') : t('roster.empty', { month: monthLabel })}
                    </div>
                ) : (
                    <>
                        <RosterGrid
                            {...({
                                days,
                                employees,
                                codes,
                                coverage: [],
                                roster,
                                canManage: false,
                                locations: [],
                                showBalances: false,
                            } as unknown as RosterPageProps)}
                        />
                        <div className="mt-3 flex flex-wrap items-center gap-x-4 gap-y-1.5 text-xs">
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
                            <span className="flex items-center gap-1.5">
                                <span className="lead-badge size-4 text-[10px]">L</span>
                                <span className="text-muted-foreground">{t('roster.legend_lead')}</span>
                            </span>
                            <span className="flex items-center gap-1.5">
                                <span className="bg-roster-holiday-strong inline-block h-3 w-4 rounded-sm" />
                                <span className="text-muted-foreground">{t('roster.legend_holiday')}</span>
                            </span>
                            {weekdayColors && <span className="text-muted-foreground">{t('roster.legend_weekday_colors')}</span>}
                        </div>
                    </>
                )}
            </div>
        </TooltipProvider>
    );
}
