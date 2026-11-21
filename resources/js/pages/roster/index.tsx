import { ChecksPanel } from '@/components/roster/checks-panel';
import { GenerateDialog } from '@/components/roster/generate-dialog';
import { RosterGrid } from '@/components/roster/roster-grid';
import { type RosterPageProps } from '@/components/roster/types';
import { ShiftChip } from '@/components/shift-chip';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { DropdownMenu, DropdownMenuContent, DropdownMenuItem, DropdownMenuTrigger } from '@/components/ui/dropdown-menu';
import AppLayout from '@/layouts/app-layout';
import { useTranslation } from '@/lib/i18n';
import { cn } from '@/lib/utils';
import { Head, Link, router } from '@inertiajs/react';
import { CalendarPlus, CalendarX2, ChevronLeft, ChevronRight, Download, FileSpreadsheet, FileText, Printer, Send, Sparkles } from 'lucide-react';
import { useState } from 'react';

export default function RosterIndex(props: RosterPageProps) {
    const { t, locale } = useTranslation();
    const { roster, month, prevMonth, nextMonth, codes, employees, days, canManage } = props;

    const monthLabel = new Intl.DateTimeFormat(locale, { month: 'long', year: 'numeric' }).format(new Date(`${month}-01T00:00:00`));
    const title = t('nav.roster');
    const [confirmPublish, setConfirmPublish] = useState(false);
    const [generateOpen, setGenerateOpen] = useState(false);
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
    const isRepublish = roster?.status === 'published';
    const canPublish = roster && (!isRepublish || roster.changes_after_publish > 0);

    return (
        <AppLayout breadcrumbs={[{ title, href: '/roster' }]}>
            <Head title={`${title} · ${monthLabel}`} />
            <div className="flex min-w-0 flex-1 flex-col gap-3 p-4 md:p-6">
                {/* Toolbar */}
                <div className="flex flex-wrap items-center gap-3">
                    <h1 className="text-xl font-semibold tracking-tight">{title}</h1>
                    {roster && <Badge variant={roster.status === 'published' ? 'default' : 'secondary'}>{t(`roster.status.${roster.status}`)}</Badge>}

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
                            </DropdownMenuContent>
                        </DropdownMenu>
                        <Button variant="outline" onClick={() => window.print()} disabled={!roster}>
                            <Printer /> {t('roster.print')}
                        </Button>
                        {canManage && roster?.status === 'draft' && (
                            <Button variant="secondary" onClick={() => setGenerateOpen(true)} disabled={busy}>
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
                            <span className="text-muted-foreground ml-auto">{canManage ? t('roster.hint_edit') : t('roster.read_only')}</span>
                        </div>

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
                    employees={employees.map((e) => ({ id: e.id, name: e.name }))}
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
        </AppLayout>
    );
}
