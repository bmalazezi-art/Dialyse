<?php

return [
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
];
