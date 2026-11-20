import { cn } from '@/lib/utils';

/** Initials in a soft colour derived from the name (stable per person). Trainees get a teal ring. */
export function InitialsAvatar({ name, trainee = false, size = 'md' }: { name: string; trainee?: boolean; size?: 'sm' | 'md' | 'lg' }) {
    const initials = name
        .split(' ')
        .filter(Boolean)
        .slice(0, 2)
        .map((p) => p[0]?.toUpperCase())
        .join('');
    let hash = 0;
    for (const ch of name) hash = (hash * 31 + ch.charCodeAt(0)) % 360;

    return (
        <span
            className={cn(
                'inline-flex shrink-0 items-center justify-center rounded-full font-semibold text-slate-800',
                size === 'lg' && 'size-9 text-xs',
                size === 'md' && 'size-7 text-[11px]',
                size === 'sm' && 'ring-background size-6 text-[9px] ring-2',
                trainee && size !== 'sm' && 'ring-2 ring-teal-400',
            )}
            style={{ background: `hsl(${hash} 70% 88%)` }}
            title={name}
        >
            {initials}
        </span>
    );
}
