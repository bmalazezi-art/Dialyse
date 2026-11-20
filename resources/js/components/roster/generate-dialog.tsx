import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Dialog, DialogContent, DialogDescription, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { useTranslation } from '@/lib/i18n';
import { cn } from '@/lib/utils';
import { router, usePage } from '@inertiajs/react';
import { CalendarCheck, CalendarOff, Check, CheckCircle2, ChevronDown, Loader2, Palmtree, Sparkles } from 'lucide-react';
import { useState } from 'react';

type Mode = 'replace' | 'fill_empty';
const RULES = ['fixed', 'coverage', 'ege', 'pd', 'core', 'rest', 'weeks', 'fair'] as const;

export interface OpenWish {
    id: number;
    type: 'wish_off' | 'wish_work' | 'vacation';
    employee: string;
    start_date: string;
    end_date: string;
    code: string | null;
    message: string | null;
}

const WISH_ICON = { wish_off: CalendarOff, wish_work: CalendarCheck, vacation: Palmtree };

export function GenerateDialog({
    rosterId,
    open,
    onClose,
    monthLabel,
    wishes,
}: {
    rosterId: number;
    open: boolean;
    onClose: () => void;
    monthLabel: string;
    wishes: OpenWish[];
}) {
    const { t, locale } = useTranslation();
    const { errors } = usePage().props as { errors: Record<string, string> };
    const [mode, setMode] = useState<Mode>('replace');
    const [busy, setBusy] = useState(false);
    const [rulesOpen, setRulesOpen] = useState(false);
    // every open wish is pre-selected: the secretary unticks the ones she does not want
    const [approve, setApprove] = useState<Set<number>>(() => new Set(wishes.map((w) => w.id)));

    const fmt = (iso: string) =>
        new Intl.DateTimeFormat(locale, { weekday: 'short', day: '2-digit', month: '2-digit' }).format(new Date(`${iso}T00:00:00`));
    const toggle = (id: number) =>
        setApprove((s) => {
            const next = new Set(s);
            if (next.has(id)) next.delete(id);
            else next.add(id);
            return next;
        });
    const allOn = wishes.length > 0 && approve.size === wishes.length;

    const generate = () =>
        router.post(
            route('roster.generate', rosterId),
            { mode, approve: [...approve] },
            {
                preserveScroll: true,
                onStart: () => setBusy(true),
                onFinish: () => setBusy(false),
                onSuccess: onClose,
            },
        );

    return (
        <Dialog open={open} onOpenChange={(o) => !o && !busy && onClose()}>
            <DialogContent className="flex max-h-[92dvh] flex-col gap-0 overflow-hidden p-0 sm:max-w-xl sm:p-0">
                <DialogHeader className="border-b px-5 py-4 text-left sm:px-6 sm:text-left">
                    <DialogTitle>{t('generate.title', { month: monthLabel })}</DialogTitle>
                    <DialogDescription>{t('generate.intro')}</DialogDescription>
                </DialogHeader>

                <div className="grid min-h-0 flex-1 content-start gap-5 overflow-y-auto px-5 py-4 sm:px-6">
                    {/* 1. Wishes */}
                    <section className="grid gap-2">
                        <div className="flex items-center justify-between gap-3">
                            <h3 className="text-sm font-semibold">
                                1. {t('generate.wishes.title')} <span className="text-muted-foreground font-normal">({wishes.length})</span>
                            </h3>
                            {wishes.length > 0 && (
                                <button
                                    type="button"
                                    className="text-primary text-xs font-medium hover:underline"
                                    onClick={() => setApprove(allOn ? new Set() : new Set(wishes.map((w) => w.id)))}
                                >
                                    {allOn ? t('generate.wishes.none') : t('generate.wishes.all')}
                                </button>
                            )}
                        </div>
                        {wishes.length === 0 ? (
                            <p className="text-muted-foreground bg-muted/40 rounded-lg border border-dashed p-3 text-sm">
                                {t('generate.wishes.empty')}
                            </p>
                        ) : (
                            <>
                                <p className="text-muted-foreground text-xs">{t('generate.wishes.hint')}</p>
                                <ul className="divide-y rounded-lg border">
                                    {wishes.map((w) => {
                                        const Icon = WISH_ICON[w.type];
                                        const on = approve.has(w.id);
                                        return (
                                            <li key={w.id}>
                                                <button
                                                    type="button"
                                                    role="checkbox"
                                                    aria-checked={on}
                                                    onClick={() => toggle(w.id)}
                                                    className={cn(
                                                        'flex w-full items-center gap-3 px-3 py-2 text-left text-sm transition-colors',
                                                        !on && 'opacity-60',
                                                    )}
                                                >
                                                    <span
                                                        className={cn(
                                                            'flex size-5 shrink-0 items-center justify-center rounded border',
                                                            on ? 'bg-primary border-primary text-primary-foreground' : 'bg-background',
                                                        )}
                                                    >
                                                        {on && <Check className="size-3.5" />}
                                                    </span>
                                                    <Icon className="text-muted-foreground size-4 shrink-0" />
                                                    <span className="min-w-0 flex-1">
                                                        <span className="block truncate font-medium">{w.employee}</span>
                                                        <span className="text-muted-foreground block truncate text-xs">
                                                            {t(`request.type.${w.type}`)}
                                                            {w.code && ` · ${w.code}`}
                                                            {w.message && ` · „${w.message}“`}
                                                        </span>
                                                    </span>
                                                    <span className="text-muted-foreground shrink-0 text-xs tabular-nums">
                                                        {fmt(w.start_date)}
                                                        {w.end_date !== w.start_date && ` – ${fmt(w.end_date)}`}
                                                    </span>
                                                </button>
                                            </li>
                                        );
                                    })}
                                </ul>
                            </>
                        )}
                    </section>

                    {/* 2. Mode */}
                    <section className="grid gap-2">
                        <h3 className="text-sm font-semibold">2. {t('generate.mode_title')}</h3>
                        <div className="grid gap-2 sm:grid-cols-2" role="radiogroup">
                            {(['replace', 'fill_empty'] as const).map((m) => (
                                <button
                                    key={m}
                                    type="button"
                                    role="radio"
                                    aria-checked={mode === m}
                                    onClick={() => setMode(m)}
                                    className={cn(
                                        'rounded-lg border px-3 py-2 text-left text-sm',
                                        mode === m ? 'border-primary bg-primary/5 ring-primary/20 ring-2' : 'hover:bg-muted',
                                    )}
                                >
                                    <span className="font-medium">{t(`generate.mode.${m}`)}</span>
                                    <span className="text-muted-foreground block text-xs">{t(`generate.mode_hint.${m}`)}</span>
                                </button>
                            ))}
                        </div>
                    </section>

                    {/* Rules (collapsed) */}
                    <section>
                        <button
                            type="button"
                            onClick={() => setRulesOpen((v) => !v)}
                            aria-expanded={rulesOpen}
                            className="text-muted-foreground hover:text-foreground flex items-center gap-1 text-xs font-medium"
                        >
                            <ChevronDown className={cn('size-3.5 transition-transform', rulesOpen && 'rotate-180')} />
                            {t('generate.rules_title')}
                        </button>
                        {rulesOpen && (
                            <ul className="mt-2 grid gap-1.5 text-sm">
                                {RULES.map((rule) => (
                                    <li key={rule} className="flex gap-2">
                                        <CheckCircle2 className="text-primary mt-0.5 size-4 shrink-0" />
                                        {t(`generate.rule.${rule}`)}
                                    </li>
                                ))}
                            </ul>
                        )}
                    </section>
                    <InputError message={errors.generate ?? errors.mode} />
                </div>

                <footer className="bg-muted/30 flex items-center justify-between gap-3 border-t px-5 py-3 sm:px-6">
                    <span className="text-muted-foreground text-xs">
                        {approve.size > 0 && t('generate.wishes.will_approve', { count: approve.size })}
                    </span>
                    <div className="flex shrink-0 gap-2">
                        <Button variant="outline" onClick={onClose} disabled={busy}>
                            {t('common.cancel')}
                        </Button>
                        <Button onClick={generate} disabled={busy}>
                            {busy ? <Loader2 className="animate-spin" /> : <Sparkles />} {t('generate.run')}
                        </Button>
                    </div>
                </footer>
            </DialogContent>
        </Dialog>
    );
}
