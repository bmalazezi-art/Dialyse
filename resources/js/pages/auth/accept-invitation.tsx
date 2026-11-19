import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import AuthLayout from '@/layouts/auth-layout';
import { useTranslation } from '@/lib/i18n';
import { Head, useForm } from '@inertiajs/react';
import { LoaderCircle } from 'lucide-react';
import { type FormEvent } from 'react';

interface Props {
    token: string;
    email: string;
    name: string | null;
}

/** Landing page of the invitation email: choose your own password. */
export default function AcceptInvitation({ token, email, name }: Props) {
    const { t } = useTranslation();
    const { data, setData, post, processing, errors, reset } = useForm({ token, email, password: '', password_confirmation: '' });

    const submit = (e: FormEvent) => {
        e.preventDefault();
        post(route('invitation.store'), { onFinish: () => reset('password', 'password_confirmation') });
    };

    return (
        <AuthLayout title={t('invite.title', { name: name ?? '' })} description={t('invite.description')}>
            <Head title={t('invite.head')} />
            <form onSubmit={submit} className="grid gap-5">
                <div className="grid gap-2">
                    <Label htmlFor="email">{t('employees.field.email')}</Label>
                    <Input id="email" type="email" value={data.email} readOnly className="bg-muted" />
                    <InputError message={errors.email} />
                </div>
                <div className="grid gap-2">
                    <Label htmlFor="password">{t('employees.field.password')}</Label>
                    <Input
                        id="password"
                        type="password"
                        autoComplete="new-password"
                        autoFocus
                        value={data.password}
                        onChange={(e) => setData('password', e.target.value)}
                        required
                    />
                    <p className="text-muted-foreground text-xs">{t('invite.password_hint')}</p>
                    <InputError message={errors.password} />
                </div>
                <div className="grid gap-2">
                    <Label htmlFor="password_confirmation">{t('invite.confirm')}</Label>
                    <Input
                        id="password_confirmation"
                        type="password"
                        autoComplete="new-password"
                        value={data.password_confirmation}
                        onChange={(e) => setData('password_confirmation', e.target.value)}
                        required
                    />
                </div>
                <Button type="submit" disabled={processing}>
                    {processing && <LoaderCircle className="size-4 animate-spin" />}
                    {t('invite.submit')}
                </Button>
            </form>
        </AuthLayout>
    );
}
