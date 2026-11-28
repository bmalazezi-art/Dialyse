export type ShiftGroup = 'early' | 'late' | 'off' | 'absence' | 'training' | 'office';

export interface RosterCode {
    id: number;
    code: string;
    label: string;
    color: string;
    group: ShiftGroup;
    active: boolean;
    /** planned times "HH:MM" (null for absences) */
    starts_at?: string | null;
    ends_at?: string | null;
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
    /** note for this day ("Techniker Saal 2") */
    note: string | null;
    /** Plasmapherese in SLK that day (SLK needs a 3rd person) */
    plasmapheresis: boolean;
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
    /** Schichtleitung of this shift (dot on the cell) */
    lead: boolean;
    /** lead chosen by the admin (kept when re-planning) */
    lead_manual: boolean;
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
    hourPlans: import('./hour-plans').HourPlan[];
    /** hours warning: balances above this are listed in a banner */
    balanceWarnHours: number;
    /** minimum rest between shifts in hours; 0 = rule off */
    minRestHours: number;
    /** what "Rückgängig" would undo (null: nothing) */
    undo: { count: number; descriptions: string[]; at: string } | null;
    /** "Link für Mitarbeiter" (admin only; null = no link) */
    shareLink: string | null;
}
