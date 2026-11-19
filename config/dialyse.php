<?php

return [
    /*
     * Weekly hours of a 100 % position. Target hours per employee = this × employment %.
     * To confirm with the unit (TVöD is 38.5 h, many hospitals use 40 h).
     */
    'full_time_weekly_hours' => (float) env('DIALYSE_FULL_TIME_WEEKLY_HOURS', 40),
];
