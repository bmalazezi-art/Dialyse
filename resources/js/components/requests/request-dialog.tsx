import { FormField, NativeSelect } from '@/components/form-field';
import { Button } from '@/components/ui/button';
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { useTranslation } from '@/lib/i18n';
import { cn } from '@/lib/utils';
import { useForm } from '@inertiajs/react';
import { type FormEvent } from 'react';
import { type RequestType } from './request-meta';

export interface RequestFormOptions {
    shiftOptions: { id: number; code: string; label: string; color: string }[];
    colleagues: { id: number; name: string }[];
}

const TYPES: RequestType[] = ['wish_work', 'wish_off', 'vacation', 'swap'];

export function RequestDialog({
    open,
    onClose,
    shiftOptions,
    colleagues,
    defaultDate,
}: RequestFormOptions & { open: boolean; onClose: () => void; defaultDate?: string }) {
    const { t } = useTranslation();
    const today = new Date().toISOString().slice(0, 10);

    const { data, setData, post, processing, errors, reset, clearErrors } = useForm({
        type: 'wish_work' as RequestType,
        start_date: defaultDate && defaultDate >= today ? defaultDate : today,
        end_date: '',
        shift_code_id: '' as string | number,
        swap_with_employee_id: '' as string | number,
        message: '',
    });

    const isRange = data.type === 'vacation' || data.type === 'wish_off';

    const close = () => {
        reset();
        clearErrors();
        onClose();
    };

    const submit = (e: FormEvent) => {
        e.preventDefault();
        post(route('requests.store'), { preserveScroll: true, onSuccess: close });
    };

    return (
        <Dialog open={open} onOpenChange={(o) => !o && close()}>
            <DialogContent className="sm:max-w-md">
                <DialogHeader>
                    <DialogTitle>{t('request.new')}</DialogTitle>
                    <DialogDescription>{t('request.new_hint')}</DialogDescription>
                </DialogHeader>

                <form id="request-form" onSubmit={submit} className="grid gap-4">
                    <div className="grid grid-cols-2 gap-2" role="radiogroup" aria-label={t('request.type')}>
                        {TYPES.map((type) => (
                            <button
                                key={type}
                                type="button"
                                role="radio"
                                aria-checked={data.type === type}
                                onClick={() => setData('type', type)}
                                className={cn(
                                    'rounded-md border px-3 py-2 text-left text-sm transition-colors',
                                    data.type === type ? 'border-primary bg-primary/5 text-primary font-medium' : 'hover:bg-muted',
                                )}
                            >
                                {t(`request.type.${type}`)}
                                <span className="text-muted-foreground block text-xs font-normal">{t(`request.type_hint.${type}`)}</span>
                            </button>
                        ))}
                    </div>

                    <div className={cn('grid gap-4', isRange && 'grid-cols-2')}>
                        <FormField id="start_date" label={isRange ? t('request.from') : t('request.date')} error={errors.start_date}>
                            <Input
                                id="start_date"
                                type="date"
                                min={today}
                                value={data.start_date}
                                onChange={(e) => setData('start_date', e.target.value)}
                                required
                            />
                        </FormField>
                        {isRange && (
                            <FormField id="end_date" label={t('request.to')} error={errors.end_date}>
                                <Input
                                    id="end_date"
                                    type="date"
                                    min={data.start_date}
                                    value={data.end_date}
                                    onChange={(e) => setData('end_date', e.target.value)}
                                />
                            </FormField>
                        )}
                    </div>

                    {data.type === 'wish_work' && (
                        <FormField id="shift_code_id" label={t('request.shift')} error={errors.shift_code_id}>
                            <NativeSelect
                                id="shift_code_id"
                                value={data.shift_code_id}
                                onChange={(e) => setData('shift_code_id', e.target.value)}
                                required
                            >
                                <option value="">—</option>
                                {shiftOptions.map((c) => (
                                    <option key={c.id} value={c.id}>
                                        {c.code} – {c.label}
                                    </option>
                                ))}
                            </NativeSelect>
                        </FormField>
                    )}

                    {data.type === 'swap' && (
                        <FormField id="swap_with_employee_id" label={t('request.swap_with')} error={errors.swap_with_employee_id}>
                            <NativeSelect
                                id="swap_with_employee_id"
                                value={data.swap_with_employee_id}
                                onChange={(e) => setData('swap_with_employee_id', e.target.value)}
                                required
                            >
                                <option value="">—</option>
                                {colleagues.map((c) => (
                                    <option key={c.id} value={c.id}>
                                        {c.name}
                                    </option>
                                ))}
                            </NativeSelect>
                        </FormField>
                    )}

                    <FormField id="message" label={t('request.message')} error={errors.message}>
                        <textarea
                            id="message"
                            rows={2}
                            value={data.message}
                            onChange={(e) => setData('message', e.target.value)}
                            placeholder={t('request.message_placeholder')}
                            className="border-input bg-background focus-visible:ring-ring/50 rounded-md border px-3 py-2 text-sm outline-none focus-visible:ring-[3px]"
                        />
                    </FormField>
                </form>

                <DialogFooter>
                    <Button variant="outline" type="button" onClick={close}>
                        {t('common.cancel')}
                    </Button>
                    <Button type="submit" form="request-form" disabled={processing}>
                        {t('request.send')}
                    </Button>
                </DialogFooter>
            </DialogContent>
        </Dialog>
    );
}
