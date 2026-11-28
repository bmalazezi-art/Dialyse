/** Extra hours as signed h:mm, e.g. -0.333333 → "−0:20", 1.25 → "+1:15". Minutes are rounded only for display. */
export function formatHM(hours: number): string {
    const total = Math.round(hours * 60);
    const sign = total < 0 ? '−' : '+';
    const abs = Math.abs(total);
    return `${sign}${Math.floor(abs / 60)}:${String(abs % 60).padStart(2, '0')}`;
}

/** "HH:MM" → minutes since midnight (null for empty / invalid). */
export function toMinutes(time: string | null | undefined): number | null {
    if (!time) return null;
    const m = /^(\d{1,2}):(\d{2})/.exec(time);
    return m ? Number(m[1]) * 60 + Number(m[2]) : null;
}
