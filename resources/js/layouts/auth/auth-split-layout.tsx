import AppLogoIcon from '@/components/app-logo-icon';
import { useTranslation } from '@/lib/i18n';
import { type SharedData } from '@/types';
import { Link, usePage } from '@inertiajs/react';
import { ArrowLeftRight, CalendarDays, Inbox, ShieldCheck } from 'lucide-react';

interface AuthLayoutProps {
    children: React.ReactNode;
    title?: string;
    description?: string;
}

/* A few rows of shift chips as a quiet illustration of the roster (purely decorative). */
const PREVIEW: string[][] = [
    ['V1', 'V1', 'S2', 'F', 'VEG', 'VEG', 'F'],
    ['S1', 'F', 'V2', 'V2', 'U', 'U', 'F'],
    ['VEG', 'S1', 'S1', 'F', 'V3', 'V1', 'F'],
    ['F', 'V2', 'SEG', 'SEG', 'F', 'S3', 'F'],
];
const CHIP: Record<string, string> = {
    V1: 'bg-sky-300/90',
    V2: 'bg-sky-400/90',
    V3: 'bg-blue-300/90',
    VEG: 'bg-cyan-300/90 ring-2 ring-white/70',
    S1: 'bg-orange-300/90',
    S2: 'bg-orange-400/90',
    S3: 'bg-amber-500/90',
    SEG: 'bg-amber-600/90 ring-2 ring-white/70',
    F: 'bg-white/20',
    U: 'bg-emerald-300/90',
};

/** Sign-in pages: brand panel with what the app does (left, large screens) and the form (right). */
export default function AuthSplitLayout({ children, title, description }: AuthLayoutProps) {
    const { t } = useTranslation();
    const staffLogin = usePage<SharedData>().props.staffLogin === true;
    const features = [
        { icon: CalendarDays, text: t('auth.brand.feature_roster') },
        { icon: Inbox, text: staffLogin ? t('auth.brand.feature_requests') : t('auth.brand.feature_wishes') },
        { icon: ArrowLeftRight, text: t('auth.brand.feature_changes') },
        { icon: ShieldCheck, text: t('auth.brand.feature_privacy') },
    ];

    return (
        <div className="auth-classic bg-background grid min-h-dvh lg:grid-cols-[minmax(0,1.05fr)_minmax(0,1fr)]">
            {/* Brand panel */}
            <aside className="relative hidden overflow-hidden bg-gradient-to-br from-[#1E5AA8] via-[#1a4f94] to-[#123a6e] p-12 text-white lg:flex lg:flex-col">
                {/* soft decorative circles */}
                <div className="pointer-events-none absolute -top-24 -right-24 size-96 rounded-full bg-white/5" />
                <div className="pointer-events-none absolute -bottom-32 -left-20 size-[28rem] rounded-full bg-white/5" />

                <Link href={route('home')} className="relative flex items-center gap-3">
                    <span className="flex size-11 items-center justify-center rounded-xl bg-white/15 ring-1 ring-white/25">
                        <AppLogoIcon className="size-6 fill-current text-white" />
                    </span>
                    <span className="leading-tight">
                        <span className="block text-lg font-semibold">Dialyse NSU</span>
                        <span className="block text-sm text-white/70">{t('auth.brand.unit')}</span>
                    </span>
                </Link>

                <div className="relative mt-16 max-w-md [@media(max-height:820px)]:mt-10">
                    <h2 className="text-3xl leading-tight font-semibold tracking-tight">{t('auth.brand.headline')}</h2>
                    <p className="mt-3 text-white/75">{t('auth.brand.subline')}</p>

                    <ul className="mt-8 space-y-3.5">
                        {features.map(({ icon: Icon, text }) => (
                            <li key={text} className="flex items-start gap-3">
                                <span className="mt-0.5 flex size-7 shrink-0 items-center justify-center rounded-lg bg-white/15">
                                    <Icon className="size-4" />
                                </span>
                                <span className="text-sm leading-relaxed text-white/90">{text}</span>
                            </li>
                        ))}
                    </ul>
                </div>

                {/* roster illustration */}
                <div
                    className="relative mt-auto max-w-md rounded-2xl bg-white/10 p-4 ring-1 ring-white/15 backdrop-blur-sm [@media(max-height:820px)]:hidden"
                    aria-hidden="true"
                >
                    <div className="mb-3 flex items-center justify-between text-xs text-white/70">
                        <span className="font-medium text-white/90">{t('nav.roster')}</span>
                        <span className="flex items-center gap-1.5">
                            <span className="size-1.5 rounded-full bg-emerald-300" /> {t('roster.status.published')}
                        </span>
                    </div>
                    <div className="grid gap-1.5">
                        {PREVIEW.map((row, r) => (
                            <div key={r} className="flex items-center gap-1.5">
                                <span className="h-2 w-14 rounded-full bg-white/25" />
                                {row.map((code, c) => (
                                    <span
                                        key={c}
                                        className={`flex h-6 flex-1 items-center justify-center rounded text-[10px] font-semibold text-[#123a6e] ${CHIP[code]}`}
                                    >
                                        {code !== 'F' ? code : ''}
                                    </span>
                                ))}
                            </div>
                        ))}
                    </div>
                </div>

                <p className="relative mt-auto pt-6 text-xs text-white/60 [@media(min-height:821px)]:mt-6">
                    {staffLogin ? t('auth.brand.footer') : t('auth.brand.footer_admin')}
                </p>
            </aside>

            {/* Form */}
            <main className="flex items-center justify-center px-6 py-12 sm:px-10">
                <div className="w-full max-w-sm">
                    <Link href={route('home')} className="mb-8 flex items-center gap-3 lg:hidden">
                        <span className="bg-primary flex size-10 items-center justify-center rounded-xl">
                            <AppLogoIcon className="size-5 fill-current text-white" />
                        </span>
                        <span className="leading-tight">
                            <span className="block font-semibold">Dialyse NSU</span>
                            <span className="text-muted-foreground block text-xs">{t('auth.brand.unit')}</span>
                        </span>
                    </Link>

                    <div className="mb-8">
                        <h1 className="text-2xl font-semibold tracking-tight">{title}</h1>
                        {description && <p className="text-muted-foreground mt-1.5 text-sm">{description}</p>}
                    </div>

                    {children}
                </div>
            </main>
        </div>
    );
}
