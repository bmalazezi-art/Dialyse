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

## Demo accounts (local only, password `password`)

| Role | Email |
|---|---|
| Admin | admin@dialyse.test |
| Doctor | doctor@dialyse.test |
| Staff | anna.keller@dialyse.test (and the other 11 seeded employees: `first.last@dialyse.test`) |

## Translations

All UI text goes through `t('key')` (`resources/js/lib/i18n.ts`) with strings in `lang/en.json` and `lang/de.json`.
The active locale comes from `users.locale` (`SetLocale` middleware).

## Seed assumptions to confirm with the unit

- MAIN location: 2 early + 2 late, Mon–Sat. EGE: 2 early + 2 late Mon/Wed/Fri, 2 early Tue/Thu/Sat. Sunday closed.
- All working shift codes = 8.0 h. Only nationwide German holidays are seeded.
- SOLL = Mon–Fri working days of the month (without holidays) × 40 h / 5 × employment % (`config/dialyse.php`).
- Vacation / sick days (0 h codes that count as working time) are credited with the daily hours (8 h × employment %).
- Resturlaub counts each day with a vacation code as one day, per calendar year.
- `php artisan migrate:fresh --seed` also creates demo rosters for November 2026 (published) and December 2026 (draft).
