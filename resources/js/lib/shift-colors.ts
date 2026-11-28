import { usePage } from '@inertiajs/react';

interface DayColors {
    enabled: boolean;
    /** ISO weekday (1 = Monday) → colour set */
    days: Record<string, string>;
    /** set → group → [background, text] */
    sets: Record<string, Record<string, [string, string]>>;
    except: string[];
}

/**
 * Weekday colours for early / late shifts (like the paper roster):
 * Mo/Mi/Fr early blue, late red – Di/Do/Sa early green, late yellow. Same rule as App\Support\ShiftColors.
 */
export function useShiftColor() {
    const config = (usePage().props as { shiftDayColors?: DayColors }).shiftDayColors;

    return (code: { code: string; group: string; color: string }, isoWeekday: number): { background: string; color: string } => {
        const set = config?.enabled ? config.days[String(isoWeekday)] : undefined;
        const pair = set && !config!.except.includes(code.code) ? config!.sets[set]?.[code.group] : undefined;
        return pair ? { background: pair[0], color: pair[1] } : { background: code.color, color: '#FFFFFF' };
    };
}

/** ISO weekday (1 = Monday … 7 = Sunday) of a 'YYYY-MM-DD' date. */
export function isoWeekday(date: string): number {
    const day = new Date(`${date}T00:00:00`).getDay();
    return day === 0 ? 7 : day;
}
