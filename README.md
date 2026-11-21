# Dialyse NSU – Roster

Shift roster for the hospital dialysis unit. Laravel 12 · React 19 + Inertia · TypeScript · Tailwind v4 · MySQL.
Build plan and milestones: `../PLAN.md`. UI reference: `../Dialyse-Dienstplan gestalten/`.

## Setup

```bash
composer install && npm install
cp .env.example .env && php artisan key:generate
# MySQL (XAMPP / MariaDB): create the database first
mysql -u root -e "CREATE DATABASE dialyse_nsu CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci"
php artisan migrate:fresh --seed
composer run dev
```

## Local accounts (password `password` for all – local development only)

| Role | Email |
|---|---|
| Admin (Stationsleitung) | admin@dialyse.test |
| Doctor | doctor@dialyse.test |
| Staff | first.last@dialyse.test, e.g. katrin.albrecht@dialyse.test (core), jana.lehmann@dialyse.test, heike.sommer@dialyse.test (50 %), lena.pohl@dialyse.test (trainee) |

**Currently only the admin signs in** (`DIALYSE_STAFF_LOGIN=false`, the default). Doctor and staff accounts exist in the demo data
but cannot sign in; new nurses need no email or password. Set `DIALYSE_STAFF_LOGIN=true` to switch staff and doctor logins on
(own schedule, requests, read-only roster) – everything for that is already built.

`php artisan migrate:fresh --seed` creates a fictional demo team of 34 (`StaffSeeder` – no real staff data in the repository) and rosters for
November 2026 (published) and December 2026 (draft), both filled by the planner.
Tests use a separate fictional team (`UserAndEmployeeSeeder`).

## Translations

All UI text goes through `t('key')` (`resources/js/lib/i18n.ts`) with strings in `lang/en.json` and `lang/de.json`.
The active locale comes from `users.locale` (`SetLocale` middleware).

## Confirmed by the unit (2026-11-20)

- Early shift 06:00–14:20, late shift 11:00–19:20. V1–V3 / S1–S3 = room 1–3.
- Closed on Sundays.
- EGE: Mon/Wed/Fri 2 early + 2 late, Tue/Thu/Sat 2 early.
- Main unit: 5 early + 5 late, rooms 2 + 1 + 2 (room 1: 2, room 2: 1, room 3: 2); exactly 5 per shift by default (people may end the month with minus hours); `DIALYSE_PLANNER_TOP_UP=true` adds extra people until everyone reaches their target hours.
- Peritoneal dialysis: EGE on Tue/Thu/Sat only with staff marked "Peritoneal dialysis (PD)" (`dialyse.pd_weekdays`).
- Saturdays: everyone keeps 2 Saturdays per month free (`dialyse.saturdays_off_per_month`).
- Paper wish list: the admin enters wishes in the generate dialog ("Early on the 20th"); a wished early/late shift fixes the shift, the room follows the 2 + 1 + 2 pattern.
- Wish days off: at most 2 per person and month (`dialyse.wish_off_per_month`). Open wishes are listed in the generate dialog; ticked ones are approved first and stay fixed.
- SOLL = working days (Mon–Fri without holidays) × daily hours, e.g. 22 × 8 h = 176 h; shown as a tooltip in the roster and on "My schedule".
- "Always in EGE" (employee setting): the person is only planned in the EGE (demo: Sabine Vogt, 70 %).
- The balance (Saldo) carries over month to month; it is fixed when the month is published.
- Core staff (5 key people) are marked with the "Core" flag on the Employees screen.

## Shift codes (as on the paper form)

V1–V3 / S1–S3 early/late in room 1–3 · VEG / SEG early/late in EGE · F day off · FA time off in lieu (uses overtime) ·
U vacation · A paid leave · K sick (confidential) · M maternity protection (confidential) · UA unpaid absence (lowers SOLL) ·
FB further training · Sch vocational school.
"davon bezahlt" (paid-out overtime) is entered per person and month in the roster grid and lowers the new balance.

## Assumptions still to confirm with the unit

- MAIN location: 5 early + 5 late, Mon–Sat (`DIALYSE_MAIN_STAFFING`; tests use 2). EGE: 2 early + 2 late Mon/Wed/Fri, 2 early Tue/Thu/Sat. Sunday closed.
- Paid hours per shift = 8.0 h (shift is 8 h 20 min incl. break). Only nationwide German holidays are seeded.
- SOLL = Mon–Fri working days of the month (without holidays) × 40 h / 5 × employment % (`config/dialyse.php`).
- Vacation / sick days (0 h codes that count as working time) are credited with the daily hours (8 h × employment %).
- Resturlaub counts each day with a vacation code as one day, per calendar year.
- `php artisan migrate:fresh --seed` also creates demo rosters for November 2026 (published) and December 2026 (draft).
