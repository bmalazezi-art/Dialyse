import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { useTranslation } from '@/lib/i18n';
import { cn } from '@/lib/utils';
import { router, usePage } from '@inertiajs/react';
import { CheckCircle2, Loader2, Sparkles } from 'lucide-react';
import { useState } from 'react';

type Mode = 'replace' | 'fill_empty';
const RULES = ['fixed', 'coverage', 'ege', 'core', 'rest', 'weeks', 'fair'] as const;

export function GenerateDialog({
    rosterId,
    open,
    onClose,
    monthLabel,
}: {
    rosterId: number;
    open: boolean;
    onClose: () => void;
    monthLabel: string;
}) {
    const { t } = useTranslation();
    const { errors } = usePage().props as { errors: Record<string, string> };
    const [mode, setMode] = useState<Mode>('replace');
    const [busy, setBusy] = useState(false);

    const generate = () =>
        router.post(
            route('roster.generate', rosterId),
            { mode },
            {
                preserveScroll: true,
                onStart: () => setBusy(true),
                onFinish: () => setBusy(false),
                onSuccess: onClose,
            },
        );

    return (
        <Dialog open={open} onOpenChange={(o) => !o && !busy && onClose()}>
            <DialogContent className="sm:max-w-lg">
                <DialogHeader>
                    <DialogTitle>{t('generate.title', { month: monthLabel })}</DialogTitle>
                    <DialogDescription>{t('generate.intro')}</DialogDescription>
                </DialogHeader>

                <ul className="grid gap-1.5 text-sm">
                    {RULES.map((rule) => (
                        <li key={rule} className="flex gap-2">
                            <CheckCircle2 className="text-primary mt-0.5 size-4 shrink-0" />
                            {t(`generate.rule.${rule}`)}
                        </li>
                    ))}
                </ul>

                <div className="grid gap-2" role="radiogroup">
                    {(['replace', 'fill_empty'] as const).map((m) => (
                        <button
                            key={m}
                            type="button"
                            role="radio"
                            aria-checked={mode === m}
                            onClick={() => setMode(m)}
                            className={cn(
                                'rounded-md border px-3 py-2 text-left text-sm',
                                mode === m ? 'border-primary bg-primary/5' : 'hover:bg-muted',
                            )}
                        >
                            <span className="font-medium">{t(`generate.mode.${m}`)}</span>
                            <span className="text-muted-foreground block text-xs">{t(`generate.mode_hint.${m}`)}</span>
                        </button>
                    ))}
                </div>
                <InputError message={errors.generate ?? errors.mode} />

                <DialogFooter>
                    <Button variant="outline" onClick={onClose} disabled={busy}>
                        {t('common.cancel')}
                    </Button>
                    <Button onClick={generate} disabled={busy}>
                        {busy ? <Loader2 className="animate-spin" /> : <Sparkles />} {t('generate.run')}
                    </Button>
                </DialogFooter>
            </DialogContent>
        </Dialog>
    );
}
