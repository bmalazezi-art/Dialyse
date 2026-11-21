export type ShiftGroup = 'early' | 'late' | 'off' | 'absence' | 'training';

export interface RosterCode {
    id: number;
    code: string;
    label: string;
    color: string;
    group: ShiftGroup;
    active: boolean;
}

export interface RosterLocation {
    id: number;
    code: string;
    name: string;
}

export interface RosterDay {
    date: string;
    day: number;
    /** ISO weekday: 1 = Monday … 7 = Sunday */
    weekday: number;
    holiday: string | null;
}

export interface RosterCell {
    id: number;
    code_id: number;
    location: string | null;
    extra_hours: number;
    extra_reason: string | null;
    note: string | null;
    swapped_with: string | null;
    changed: boolean;
    locked: boolean;
}

export interface RosterEmployee {
    id: number;
    name: string;
    role: 'nurse' | 'trainee';
    employment_pct: number;
    is_core: boolean;
    // null for read-only viewers (balances are not shared with them)
    actual: number | null;
    target: number | null;
    target_days: number | null;
    daily_hours: number | null;
    actual_days: number | null;
    /** overtime paid out this month ("davon bezahlt") */
    paid: number | null;
    paid_note: string | null;
    balance_prev: number | null;
    balance_new: number | null;
    vacation_left: number | null;
    /** One slot per day of the month (index 0 = day 1). */
    entries: (RosterCell | null)[];
}

export interface CoverageCount {
    have: number;
    need: number;
}

export interface DayCoverage {
    early: CoverageCount;
    late: CoverageCount;
    locations: { location: string; early: CoverageCount; late: CoverageCount }[];
}

export interface RosterPageProps {
    month: string;
    prevMonth: string;
    nextMonth: string;
    days: RosterDay[];
    roster: { id: number; status: 'draft' | 'published'; published_at: string | null; changes_after_publish: number } | null;
    codes: RosterCode[];
    employees: RosterEmployee[];
    coverage: DayCoverage[];
    canManage: boolean;
    locations: RosterLocation[];
    showBalances: boolean;
    problems: import('./checks-panel').Problem[];
    openWishes: import('./generate-dialog').OpenWish[];
}
