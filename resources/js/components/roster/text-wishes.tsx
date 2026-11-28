import { Button } from '@/components/ui/button';
import { useTranslation } from '@/lib/i18n';
import { cn } from '@/lib/utils';
import { router } from '@inertiajs/react';
import { Check, LoaderCircle, TextCursorInput, TriangleAlert } from 'lucide-react';
import { useState } from 'react';

interface Row {
    text: string;
    employee_id: number | null;
    employee: string | null;
    option: string | null;
    start_date: string | null;
    end_date: string | null;
    /** null = understood and allowed; otherwise a problem key (or a ready message) */
    problem: string | null;
}

/**
 * "Als Text eintragen": write the paper list as free text ("Bajram am 12. Früh, am 15. Schule, am 20. frei"),
 * check the preview, then add the ticked lines as wishes. The text is read by rules on the server, not by AI.
 */
export function TextWishes({ rosterId }: { rosterId: number }) {
    const { t, locale } = useTranslation();
    const [open, setOpen] = useState(false);
    const [text, setText] = useState('');
    const [rows, setRows] = useState<Row[] | null>(null);
    const [picked, setPicked] = useState<Set<number>>(new Set());
    const [busy, setBusy] = useState(false);
    const [error, setError] = useState(false);

    const recognise = async () => {
        setBusy(true);
        setError(false);
        try {
            const token = (document.querySelector('meta[name="csrf-token"]') as HTMLMetaElement | null)?.content ?? '';
            const xsrf = decodeURIComponent(
                document.cookie
                    .split('; ')
                    .find((c) => c.startsWith('XSRF-TOKEN='))
                    ?.split('=')[1] ?? '',
            );
            const response = await fetch(route('roster.wishes.parse', rosterId), {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    Accept: 'application/json',
                    'X-Requested-With': 'XMLHttpRequest',
                    'X-CSRF-TOKEN': token,
                    'X-XSRF-TOKEN': xsrf,
                },
                body: JSON.stringify({ text }),
            });
            if (!response.ok) throw new Error(String(response.status));
            const data = (await response.json()) as { rows: Row[] };
            setRows(data.rows);
            setPicked(new Set(data.rows.map((r, i) => (r.problem === null ? i : -1)).filter((i) => i >= 0)));
        } catch {
            setError(true);
        } finally {
            setBusy(false);
        }
    };

    const apply = () => {
        if (!rows) return;
        const chosen = rows.filter((r, i) => picked.has(i) && r.problem === null);
        router.post(
            route('roster.wishes.many', rosterId),
            {
                rows: chosen.map((r) => ({
                    employee_id: r.employee_id,
                    option: r.option,
                    start_date: r.start_date,
                    end_date: r.end_date,
                    message: r.text.slice(0, 200),
                })),
            },
            {
                preserveScroll: true,
                preserveState: true,
                onStart: () => setBusy(true),
                onFinish: () => setBusy(false),
                onSuccess: () => {
                    setRows(null);
                    setText('');
                    setOpen(false);
                },
            },
        );
    };

    const day = (iso: string) =>
        new Intl.DateTimeFormat(locale, { weekday: 'short', day: '2-digit', month: '2-digit' }).format(new Date(`${iso}T00:00:00`));
    const problemText = (p: string) => {
        const key = `textwish.problem.${p}`;
        const text = t(key);
        return text === key ? p : text;
    };

    if (!open) {
        return (
            <button
                type="button"
                onClick={() => setOpen(true)}
                className="text-primary hover:bg-primary/5 flex items-center justify-center gap-1.5 rounded-lg border border-dashed px-3 py-2 text-sm font-medium"
            >
                <TextCursorInput className="size-4" /> {t('textwish.open')}
            </button>
        );
    }

    return (
        <div className="bg-muted/30 grid gap-3 rounded-lg border p-3">
            <div className="flex items-center justify-between gap-2">
                <span className="text-sm font-medium">{t('textwish.title')}</span>
                <span className="text-muted-foreground text-right text-xs">{t('textwish.hint')}</span>
            </div>
            <textarea
                id="text-wishes"
                rows={4}
                value={text}
                onChange={(e) => {
                    setText(e.target.value);
                    setRows(null);
                }}
                placeholder={t('textwish.placeholder')}
                className="border-input bg-background focus-visible:ring-ring/50 rounded-md border px-2 py-1.5 text-sm outline-none focus-visible:ring-[3px]"
            />
            {error && <p className="text-sm text-red-600">{t('replace.load_error')}</p>}

            {rows && (
                <ul className="divide-y rounded-md border bg-white/60 dark:bg-transparent">
                    {rows.length === 0 && <li className="text-muted-foreground px-3 py-2 text-sm">{t('textwish.nothing')}</li>}
                    {rows.map((r, i) => {
                        const ok = r.problem === null;
                        const on = picked.has(i);
                        return (
                            <li key={i} className={cn('flex items-start gap-2 px-3 py-2 text-sm', !ok && 'bg-red-50/60 dark:bg-red-950/30')}>
                                {ok ? (
                                    <button
                                        type="button"
                                        role="checkbox"
                                        aria-checked={on}
                                        onClick={() =>
                                            setPicked((s) => {
                                                const next = new Set(s);
                                                if (next.has(i)) next.delete(i);
                                                else next.add(i);
                                                return next;
                                            })
                                        }
                                        className={cn(
                                            'mt-0.5 flex size-4 shrink-0 items-center justify-center rounded border',
                                            on ? 'bg-primary border-primary text-primary-foreground' : 'bg-background',
                                        )}
                                    >
                                        {on && <Check className="size-3" />}
                                    </button>
                                ) : (
                                    <TriangleAlert className="mt-0.5 size-4 shrink-0 text-red-600" />
                                )}
                                <span className="min-w-0 flex-1">
                                    <span className="font-medium">{r.employee ?? '–'}</span>
                                    {r.option && <span> · {t(`generate.wishes.option.${r.option}`)}</span>}
                                    {r.start_date && (
                                        <span className="text-muted-foreground tabular-nums">
                                            {' '}
                                            · {day(r.start_date)}
                                            {r.end_date && r.end_date !== r.start_date && ` – ${day(r.end_date)}`}
                                        </span>
                                    )}
                                    <span className="text-muted-foreground block truncate text-xs">„{r.text}“</span>
                                    {!ok && <span className="block text-xs text-red-700 dark:text-red-400">{problemText(r.problem!)}</span>}
                                </span>
                            </li>
                        );
                    })}
                </ul>
            )}

            <div className="flex justify-end gap-2">
                <Button type="button" variant="ghost" size="sm" onClick={() => setOpen(false)}>
                    {t('common.cancel')}
                </Button>
                {!rows ? (
                    <Button type="button" size="sm" variant="secondary" disabled={busy || text.trim() === ''} onClick={recognise}>
                        {busy && <LoaderCircle className="animate-spin" />}
                        {t('textwish.recognise')}
                    </Button>
                ) : (
                    <Button type="button" size="sm" disabled={busy || picked.size === 0} onClick={apply}>
                        {busy && <LoaderCircle className="animate-spin" />}
                        {t('textwish.apply', { count: picked.size })}
                    </Button>
                )}
            </div>
        </div>
    );
}
