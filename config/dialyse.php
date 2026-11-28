<?php

return [
    /*
     * false (current): only the admin (Stationsleitung) signs in; nurses and doctors have no login.
     * true: staff and doctors sign in too (own schedule, requests, read-only roster).
     */
    'staff_login' => (bool) env('DIALYSE_STAFF_LOGIN', false),

    /*
     * Weekly hours of a 100 % position. Target hours per employee = this × employment %.
     * To confirm with the unit (TVöD is 38.5 h, many hospitals use 40 h).
     */
    'full_time_weekly_hours' => (float) env('DIALYSE_FULL_TIME_WEEKLY_HOURS', 40),

    /*
     * Fixed monthly target hours (SOLL) of a 100 % position, the same every month (168 h).
     * Per employee = this × employment %. Set to 0 to use "Mon–Fri working days × daily hours" instead.
     */
    'full_time_monthly_hours' => (float) env('DIALYSE_FULL_TIME_MONTHLY_HOURS', 168),

    /* Vacation: the weekend directly before and after a vacation is automatically free (F). */
    'vacation_free_weekends' => (bool) env('DIALYSE_VACATION_FREE_WEEKENDS', true),

    /* Vacation: the last working day before the vacation (and its free weekend) is an early shift (Früh). */
    'vacation_early_before' => (bool) env('DIALYSE_VACATION_EARLY_BEFORE', true),

    /* Trainees (Azubis): at most this many per shift; in the main unit never two in the same room (Saal). */
    'max_trainees_per_shift' => (int) env('DIALYSE_MAX_TRAINEES_PER_SHIFT', 2),

    /* Roster page: warn about people whose balance is above this many hours ("Stunden-Warnung"). */
    'balance_warning_hours' => (float) env('DIALYSE_BALANCE_WARNING_HOURS', 20),

    /* Vacation overview: default for "warn from N people on vacation at the same time" (0 = off; can be changed on the page). */
    'vacation_overlap_warn' => (int) env('DIALYSE_VACATION_OVERLAP_WARN', 0),

    /* Treated like holidays for fair sharing (MM-DD): Christmas Eve, New Year's Eve. */
    'special_days' => ['12-24', '12-31'],

    /* Schichtleitung: experienced staff ("Kann Schichtleitung") lead this many times as often as other examined nurses. */
    'lead_weight_experienced' => (float) env('DIALYSE_LEAD_WEIGHT_EXPERIENCED', 3),

    /* SLK: people needed on a Plasmapherese day (marked per day in the roster). */
    'plasmapheresis_slk_staff' => (int) env('DIALYSE_PLASMAPHERESIS_SLK_STAFF', 3),

    /*
     * Weekday colours for early / late shift codes (like the paper roster):
     * Mon / Wed / Fri – early blue, late red; Tue / Thu / Sat – early green, late yellow (dark text).
     * Codes in "except" (and all absence / off codes) keep their own colour. Set enabled = false for the code colours only.
     */
    'weekday_shift_colors' => [
        'enabled' => (bool) env('DIALYSE_WEEKDAY_COLORS', true),
        'days' => [1 => 'mwf', 3 => 'mwf', 5 => 'mwf', 2 => 'tts', 4 => 'tts', 6 => 'tts'],
        'sets' => [
            'mwf' => ['early' => ['#2563EB', '#FFFFFF'], 'late' => ['#DC2626', '#FFFFFF']],
            'tts' => ['early' => ['#16A34A', '#FFFFFF'], 'late' => ['#FACC15', '#1F2937']],
        ],
        'except' => ['SLK'],
    ],
    /*
     * Minimum rest between two shifts in hours (German Working Hours Act: 11, hospitals may agree on 10).
     * 0 = off: the ward works "one day early, one day late" (Spät → Früh next day is allowed).
     */
    'min_rest_hours' => (float) env('DIALYSE_MIN_REST_HOURS', 0),

    /* Planner: up to this many randomised attempts (the best plan wins) … */
    'planner_attempts' => 30,

    /* … but stop after this many seconds (always at least 5 attempts), so big teams don't wait long. */
    'planner_seconds' => 4,

    /* Default minimum staffing of the main unit per early / late shift (seeded; the admin can change it later). */
    'main_staffing' => (int) env('DIALYSE_MAIN_STAFFING', 5),

    /*
     * false: every shift gets exactly its minimum (e.g. 5) – people may end the month below their target hours.
     * true: the planner adds extra people to the main unit until everyone reaches their target hours.
     */
    /* Weekdays (ISO, 1 = Monday) with peritoneal dialysis in the EGE: only PD-qualified staff work there. */
    'pd_weekdays' => [2, 4, 6],

    /* Saturdays each person keeps free per month. */
    'saturdays_off_per_month' => (int) env('DIALYSE_SATURDAYS_OFF', 2),

    /* Wish days off ("Wunschfrei") each person may request per month. */
    'wish_off_per_month' => 2,

    'planner_top_up' => (bool) env('DIALYSE_PLANNER_TOP_UP', false),
];
