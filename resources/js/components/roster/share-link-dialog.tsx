import { Button } from '@/components/ui/button';
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { useTranslation } from '@/lib/i18n';
import { router } from '@inertiajs/react';
import { Check, Copy, ExternalLink, Link2, RefreshCw, Trash2 } from 'lucide-react';
import { useState } from 'react';

/** "Link für Mitarbeiter": create / copy / renew / switch off the read-only link to the published plans. */
export function ShareLinkDialog({ url }: { url: string | null }) {
    const { t } = useTranslation();
    const [open, setOpen] = useState(false);
    const [busy, setBusy] = useState(false);
    const [copied, setCopied] = useState(false);

    const send = (method: 'post' | 'delete') =>
        router[method](route(method === 'post' ? 'roster-link.renew' : 'roster-link.destroy'), {}, {
            preserveScroll: true,
            preserveState: true,
            onStart: () => setBusy(true),
            onFinish: () => setBusy(false),
        });
    const copy = async () => {
        if (!url) return;
        try {
            await navigator.clipboard.writeText(url);
            setCopied(true);
            setTimeout(() => setCopied(false), 1500);
        } catch {
            /* clipboard blocked: the field can still be selected by hand */
        }
    };

    return (
        <>
            <Button variant="outline" onClick={() => setOpen(true)}>
                <Link2 /> {t('share.button')}
            </Button>
            <Dialog open={open} onOpenChange={setOpen}>
                <DialogContent className="sm:max-w-lg">
                    <DialogHeader>
                        <DialogTitle>{t('share.title')}</DialogTitle>
                        <DialogDescription>{t('share.intro')}</DialogDescription>
                    </DialogHeader>
                    {url ? (
                        <div className="grid gap-2">
                            <div className="flex gap-2">
                                <Input readOnly value={url} onFocus={(e) => e.currentTarget.select()} className="font-mono text-xs" />
                                <Button variant="outline" size="icon" onClick={copy} aria-label={t('share.copy')}>
                                    {copied ? <Check /> : <Copy />}
                                </Button>
                                <Button variant="outline" size="icon" asChild aria-label={t('share.open')}>
                                    <a href={url} target="_blank" rel="noreferrer">
                                        <ExternalLink />
                                    </a>
                                </Button>
                            </div>
                            <ul className="text-muted-foreground list-disc space-y-0.5 pl-5 text-xs">
                                <li>{t('share.only_published')}</li>
                                <li>{t('share.private')}</li>
                                <li>{t('share.renew_hint')}</li>
                            </ul>
                        </div>
                    ) : (
                        <p className="text-muted-foreground text-sm">{t('share.none')}</p>
                    )}
                    <DialogFooter className="gap-2 sm:justify-between">
                        {url ? (
                            <>
                                <Button variant="ghost" className="text-destructive" onClick={() => send('delete')} disabled={busy}>
                                    <Trash2 /> {t('share.delete')}
                                </Button>
                                <Button variant="outline" onClick={() => send('post')} disabled={busy}>
                                    <RefreshCw /> {t('share.renew')}
                                </Button>
                            </>
                        ) : (
                            <Button onClick={() => send('post')} disabled={busy} className="sm:ml-auto">
                                <Link2 /> {t('share.create')}
                            </Button>
                        )}
                    </DialogFooter>
                </DialogContent>
            </Dialog>
        </>
    );
}
