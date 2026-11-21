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

    /* Minimum rest between two shifts (German Working Hours Act: 11 h). */
    'min_rest_hours' => 11,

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
