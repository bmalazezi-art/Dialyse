import { cn } from '@/lib/utils';

/** Coloured shift code badge, e.g. "V1". Colours come from the shift_codes table. */
export function ShiftChip({ code, color, className }: { code: string; color: string; className?: string }) {
    return (
        <span
            className={cn('inline-flex min-w-9 justify-center rounded-md px-1.5 py-0.5 text-xs font-semibold text-white', className)}
            style={{ background: color }}
        >
            {code}
        </span>
    );
}
