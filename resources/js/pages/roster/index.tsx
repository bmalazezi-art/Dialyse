import { ChecksPanel } from '@/components/roster/checks-panel';
import { GenerateDialog } from '@/components/roster/generate-dialog';
import { RosterGrid } from '@/components/roster/roster-grid';
import { ShareLinkDialog } from '@/components/roster/share-link-dialog';
import { SickCallDialog } from '@/components/roster/sick-call-dialog';
import { type OpenShift, StandInContext, StandInDialog } from '@/components/roster/stand-in-dialog';
import { type RosterPageProps } from '@/components/roster/types';
import { ShiftChip } from '@/components/shift-chip';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { DropdownMenu, DropdownMenuContent, DropdownMenuItem, DropdownMenuTrigger } from '@/components/ui/dropdown-menu';
import { Tooltip, TooltipContent, TooltipTrigger } from '@/components/ui/tooltip';
import AppLayout from '@/layouts/app-layout';
import { useTranslation } from '@/lib/i18n';
import { cn } from '@/lib/utils';
import { Head, Link, router, usePage } from '@inertiajs/react';
import {
    CalendarPlus,
    CalendarX2,
    ChevronLeft,
    ChevronRight,
    Clock,
    Download,
    FileSpreadsheet,
    FileText,
    Printer,
    Send,
    Sparkles,
    Thermometer,
    Trash2,
    TriangleAlert,
    Undo2 } from 'lucide-react';
import { useEffect, useState } from 'react';

export default function RosterIndex(props: RosterPageProps) {
    const { t, locale, formatNumber } = useTranslation();
    const weekdayColors = (usePage().props as { shiftDayColors?: { enabled: boolean } }).shiftDayColors?.enabled ?? false;
    const { roster, month, prevMonth, nextMonth, codes, employees, days, canManage } = props;

    const monthLabel = new Intl.DateTimeFormat(locale, { month: 'long', year: 'numeric' }).format(new Date(`${month}-01T00:00:00`));
    const title = t('nav.roster');
    const [confirmPublish, setConfirmPublish] = useState(false);
    const [confirmDelete, setConfirmDelete] = useState(false);
    const [generateOpen, setGenerateOpen] = useState(false);
    const [sickOpen, setSickOpen] = useState(false);
    const [openShift, setOpenShift] = useState<OpenShift | null>(null);
    // people pre-ticked in "Stunden abbauen" when opened from the hours warning
    const [hourPreselect, setHourPreselect] = useState<number[]>([]);
    const overHours =
        canManage && roster
            ? employees.filter((e) => (e.balance_new ?? 0) > props.balanceWarnHours).sort((a, b) => (b.balance_new ?? 0) - (a.balance_new ?? 0))
            : [];
    const [legendOpen, setLegendOpen] = useState(false); // phones: legend collapsed by default
    const [busy, setBusy] = useState(false);

    const createRoster = () => router.post(route('roster.store'), { month }, { onStart: () => setBusy(true), onFinish: () => setBusy(false) });
    const publish = () =>
        roster &&
        router.post(
            route('roster.publish', roster.id),
            {},
            {
                preserveScroll: true,
                onStart: () => setBusy(true),
                onFinish: () => {
                    setBusy(false);
                    setConfirmPublish(false);
                },
            },
        );
    const deleteRoster = () =>
        roster &&
        router.delete(route('roster.destroy', roster.id), {
            onStart: () => setBusy(true),
            onFinish: () => {
                setBusy(false);
                setConfirmDelete(false);
            },
        });
    const undo = () =>
        roster &&
        props.undo &&
        router.post(route('roster.undo', roster.id), {}, { preserveScroll: true, onStart: () => setBusy(true), onFinish: () => setBusy(false) });
    // Ctrl/⌘ + Z undoes the last change (not while typing in a field)
    useEffect(() => {
        const onKey = (e: KeyboardEvent) => {
            const target = e.target as HTMLElement | null;
            if (!(e.metaKey || e.ctrlKey) || e.shiftKey || e.key.toLowerCase() !== 'z') return;
            if (target && (target.isContentEditable || ['INPUT', 'TEXTAREA', 'SELECT'].includes(target.tagName))) return;
            if (!canManage || !props.undo || busy) return;
            e.preventDefault();
            undo();
        };
        window.addEventListener('keydown', onKey);
        return () => window.removeEventListener('keydown', onKey);
    });
    const isRepublish = roster?.status === 'published';
    const canPublish = roster && (!isRepublish || roster.changes_after_publish > 0);

    return (
        <StandInContext.Provider value={canManage && roster ? setOpenShift : null}>
            <AppLayout breadcrumbs={[{ title, href: '/roster' }]}>
                <Head title={`${title} · ${monthLabel}`} />
                <div className="flex min-w-0 flex-1 flex-col gap-3 p-4 md:p-6">
                    {/* Toolbar */}
                    <div className="flex flex-wrap items-center gap-3">
                        <h1 className="text-xl font-semibold tracking-tight">{title}</h1>
                        {roster && (
                            <Badge variant={roster.status === 'published' ? 'default' : 'secondary'}>{t(`roster.status.${roster.status}`)}</Badge>
                        )}

                        <div className="flex items-center gap-1 sm:ml-4 print:ml-0">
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

                        <div className="flex w-full flex-wrap items-center gap-2 sm:ml-auto sm:w-auto print:hidden">
                            <DropdownMenu>
                                <DropdownMenuTrigger asChild>
                                    <Button variant="outline" disabled={!roster}>
                                        <Download /> {t('roster.export')}
                                    </Button>
                                </DropdownMenuTrigger>
                                <DropdownMenuContent align="end">
                                    <DropdownMenuItem asChild>
                                        <a href={route('roster.export', { month, format: 'xlsx' })} download>
                                            <FileSpreadsheet /> {t('export.xlsx')}
                                        </a>
                                    </DropdownMenuItem>
                                    <DropdownMenuItem asChild>
                                        <a href={route('roster.export', { month, format: 'pdf' })} download>
                                            <FileText /> {t('export.pdf')}
                                        </a>
                                    </DropdownMenuItem>
                                    {canManage && (
                                        <DropdownMenuItem asChild>
                                            <a href={route('statements.show', { month })} download>
                                                <Clock /> {t('statement.menu_all')}
                                            </a>
                                        </DropdownMenuItem>
                                    )}
                                </DropdownMenuContent>
                            </DropdownMenu>
                            <Button variant="outline" asChild disabled={!roster}>
                                <a href={route('roster.print', { month })} target="_blank" rel="noreferrer">
                                    <Printer /> {t('roster.print')}
                                </a>
                            </Button>
                            {canManage && <ShareLinkDialog url={props.shareLink} />}
                            {canManage && roster && (
                                <Tooltip>
                                    <TooltipTrigger asChild>
                                        <span>
                                            <Button variant="outline" onClick={undo} disabled={busy || !props.undo}>
                                                <Undo2 /> {t('undo.button')}
                                            </Button>
                                        </span>
                                    </TooltipTrigger>
                                    {props.undo && (
                                        <TooltipContent className="max-w-80 text-left">
                                            <div className="font-medium">{t('undo.title')}</div>
                                            {props.undo.descriptions.slice(0, 4).map((d, i) => (
                                                <div key={i}>{d}</div>
                                            ))}
                                            {props.undo.descriptions.length > 4 && (
                                                <div>{t('undo.more', { count: props.undo.descriptions.length - 4 })}</div>
                                            )}
                                        </TooltipContent>
                                    )}
                                </Tooltip>
                            )}
                            {canManage && roster && (
                                <Button variant="outline" onClick={() => setSickOpen(true)} disabled={busy}>
                                    <Thermometer className="text-red-500" /> {t('sick.button')}
                                </Button>
                            )}
                            {canManage && roster?.status === 'draft' && (
                                <Button
                                    variant="secondary"
                                    onClick={() => {
                                        setHourPreselect([]);
                                        setGenerateOpen(true);
                                    }}
                                    disabled={busy}
                                >
                                    <Sparkles /> {t('generate.button')}
                                    {props.openWishes.length > 0 && (
                                        <span
                                            className="bg-primary text-primary-foreground ml-0.5 rounded-full px-1.5 text-[11px] leading-5 tabular-nums"
                                            title={t('generate.wishes.title')}
                                        >
                                            {props.openWishes.length}
                                        </span>
                                    )}
                                </Button>
                            )}
                            {canManage && roster?.status === 'draft' && (
                                <Button
                                    variant="outline"
                                    onClick={() => setConfirmDelete(true)}
                                    disabled={busy}
                                    className="text-destructive hover:text-destructive"
                                >
                                    <Trash2 /> {t('roster.delete')}
                                </Button>
                            )}
                            {canManage && roster && (
                                <Button onClick={() => setConfirmPublish(true)} disabled={!canPublish || busy}>
                                    <Send /> {isRepublish ? t('roster.republish') : t('roster.publish')}
                                </Button>
                            )}
                        </div>
                    </div>

                    {!roster ? (
                        <div className="text-muted-foreground flex flex-1 flex-col items-center justify-center gap-2 rounded-lg border border-dashed p-10 text-center text-sm">
                            <CalendarX2 className="size-6" />
                            <p className="text-foreground font-medium">{t('roster.empty', { month: monthLabel })}</p>
                            {canManage ? (
                                <Button className="mt-2" onClick={createRoster} disabled={busy}>
                                    <CalendarPlus /> {t('roster.create', { month: monthLabel })}
                                </Button>
                            ) : (
                                <p>{t('roster.empty_hint')}</p>
                            )}
                        </div>
                    ) : (
                        <>
                            {/* Legend (collapsed on phones) */}
                            <button
                                type="button"
                                onClick={() => setLegendOpen(!legendOpen)}
                                className="text-primary self-start text-xs font-medium md:hidden"
                                aria-expanded={legendOpen}
                            >
                                {legendOpen ? t('roster.legend_hide') : t('roster.legend_show')}
                            </button>
                            <div className={cn('flex-wrap items-center gap-x-4 gap-y-2 text-xs md:flex', legendOpen ? 'flex' : 'hidden')}>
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
                                {weekdayColors && (
                                    <span className="flex items-center gap-1.5">
                                        {[
                                            ['#2563EB', '#FFFFFF'],
                                            ['#DC2626', '#FFFFFF'],
                                            ['#16A34A', '#FFFFFF'],
                                            ['#FACC15', '#1F2937'],
                                        ].map(([bg], i) => (
                                            <span key={i} className="inline-block h-3 w-3 rounded-sm" style={{ background: bg }} />
                                        ))}
                                        <span className="text-muted-foreground">{t('roster.legend_weekday_colors')}</span>
                                    </span>
                                )}
                                <span className="text-muted-foreground ml-auto">{canManage ? t('roster.hint_edit') : t('roster.read_only')}</span>
                            </div>

                            {overHours.length > 0 && (
                                <div className="flex flex-wrap items-center gap-x-3 gap-y-1 rounded-lg border border-orange-200 bg-orange-50 px-3 py-2 text-sm text-orange-900 dark:border-orange-900 dark:bg-orange-950 dark:text-orange-200 print:hidden">
                                    <TriangleAlert className="size-4 shrink-0" />
                                    <span className="font-medium">
                                        {t('hours_warning.title', { hours: formatNumber(props.balanceWarnHours, 0) })}
                                    </span>
                                    <span className="min-w-0 flex-1">
                                        {overHours
                                            .map((e) => `${e.name} ${(e.balance_new ?? 0) > 0 ? '+' : ''}${formatNumber(e.balance_new ?? 0, 0)} h`)
                                            .join(' · ')}
                                    </span>
                                    {roster?.status === 'draft' ? (
                                        <Button
                                            size="sm"
                                            variant="outline"
                                            className="h-7 bg-white/60 dark:bg-transparent"
                                            onClick={() => {
                                                setHourPreselect(overHours.map((e) => e.id));
                                                setGenerateOpen(true);
                                            }}
                                        >
                                            <Clock /> {t('hours_warning.reduce')}
                                        </Button>
                                    ) : (
                                        <span className="text-xs opacity-80">{t('hours_warning.next_month')}</span>
                                    )}
                                </div>
                            )}

                            {canManage && (
                                <div className="print:hidden">
                                    <ChecksPanel problems={props.problems} />
                                </div>
                            )}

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

                {roster && canManage && (
                    <GenerateDialog
                        key={generateOpen ? 'open' : 'closed'}
                        rosterId={roster.id}
                        open={generateOpen}
                        onClose={() => setGenerateOpen(false)}
                        monthLabel={monthLabel}
                        wishes={props.openWishes}
                        month={month}
                        employees={employees.map((e) => ({ id: e.id, name: e.name, balance: e.balance_prev }))}
                        hourPlans={props.hourPlans}
                        hourPreselect={hourPreselect}
                        minRestHours={props.minRestHours}
                    />
                )}

                <Dialog open={confirmPublish} onOpenChange={setConfirmPublish}>
                    <DialogContent>
                        <DialogHeader>
                            <DialogTitle>{t('roster.publish_title', { month: monthLabel })}</DialogTitle>
                            <DialogDescription>
                                {isRepublish ? t('roster.republish_text', { count: roster?.changes_after_publish ?? 0 }) : t('roster.publish_text')}
                            </DialogDescription>
                        </DialogHeader>
                        <DialogFooter>
                            <Button variant="outline" onClick={() => setConfirmPublish(false)}>
                                {t('common.cancel')}
                            </Button>
                            <Button onClick={publish} disabled={busy}>
                                <Send /> {isRepublish ? t('roster.republish') : t('roster.publish')}
                            </Button>
                        </DialogFooter>
                    </DialogContent>
                </Dialog>

                {roster && canManage && (
                    <SickCallDialog
                        key={sickOpen ? 'sick-open' : 'sick-closed'}
                        open={sickOpen}
                        onClose={() => setSickOpen(false)}
                        rosterId={roster.id}
                        days={days}
                        employees={employees}
                        codes={codes}
                    />
                )}

                <Dialog open={confirmDelete} onOpenChange={(o) => !busy && setConfirmDelete(o)}>
                    <DialogContent>
                        <DialogHeader>
                            <DialogTitle>{t('roster.delete_title', { month: monthLabel })}</DialogTitle>
                            <DialogDescription>{t('roster.delete_text')}</DialogDescription>
                        </DialogHeader>
                        <DialogFooter>
                            <Button variant="outline" onClick={() => setConfirmDelete(false)} disabled={busy}>
                                {t('common.cancel')}
                            </Button>
                            <Button variant="destructive" onClick={deleteRoster} disabled={busy}>
                                <Trash2 /> {t('roster.delete_confirm')}
                            </Button>
                        </DialogFooter>
                    </DialogContent>
                </Dialog>
                {openShift && roster && (
                    <StandInDialog
                        key={`${openShift.date}-${openShift.group}-${openShift.location}`}
                        rosterId={roster.id}
                        shift={openShift}
                        onClose={() => setOpenShift(null)}
                    />
                )}
            </AppLayout>
        </StandInContext.Provider>
    );
}
