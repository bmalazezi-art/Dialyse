<?php

namespace App\Http\Controllers;

use App\Models\Employee;
use App\Models\OvertimePayout;
use App\Models\RosterEntry;
use App\Services\Roster\BalanceCalculator;
use App\Services\Roster\WorkTime;
use Barryvdh\DomPDF\Facade\Pdf;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\Response;

/**
 * "Stundennachweis": one PDF page per person and month – every day with code and hours,
 * then SOLL / IST / balance / paid out / vacation left and a signature line.
 */
class StatementController extends Controller
{
    public function show(Request $request, BalanceCalculator $balances): Response
    {
        $data = $request->validate([
            'month' => ['required', 'date_format:Y-m'],
            'employee_id' => ['nullable', 'integer', Rule::exists('employees', 'id')],
        ]);
        // one page per person: the PDF for the whole team needs more memory than a normal request
        @ini_set('memory_limit', '1024M');
        @set_time_limit(180);

        $month = CarbonImmutable::createFromFormat('!Y-m', $data['month']);
        $start = $month->startOfMonth();
        $end = $month->endOfMonth();

        $employees = Employee::when($data['employee_id'] ?? null, fn ($q, $id) => $q->whereKey($id))
            ->when(! ($data['employee_id'] ?? null), fn ($q) => $q->where('active', true))
            ->orderByDesc('is_core')->orderByDesc('employment_pct')->orderBy('sort')->orderBy('last_name')->get();

        $totals = $balances->forMonth($month->year, $month->month, $employees);
        $entries = RosterEntry::with('shiftCode')->whereBetween('date', [$start->toDateString(), $end->toDateString()])
            ->whereIn('employee_id', $employees->pluck('id'))->get()->groupBy('employee_id');
        $holidays = \App\Models\Holiday::whereBetween('date', [$start->toDateString(), $end->toDateString()])->get()
            ->mapWithKeys(fn ($h) => [$h->date->toDateString() => $h->name]);
        $payouts = OvertimePayout::where(['year' => $month->year, 'month' => $month->month])->get()->keyBy('employee_id');

        $pages = $employees->map(function (Employee $e) use ($entries, $totals, $start, $end, $payouts, $holidays) {
            $byDate = $entries->get($e->id, collect())->keyBy(fn ($x) => $x->date->toDateString());
            $days = [];
            for ($d = $start; $d <= $end; $d = $d->addDay()) {
                $entry = $byDate->get($d->toDateString());
                $days[] = [
                    'date' => $d,
                    'holiday' => $holidays[$d->toDateString()] ?? null,
                    'code' => $entry?->shiftCode->code,
                    'label' => $entry?->shiftCode->label,
                    'color' => $entry ? \App\Support\ShiftColors::for($entry->shiftCode->code, $entry->shiftCode->group->value, $entry->shiftCode->color, $d->isoWeekday())['background'] : null,
                    'text' => $entry ? \App\Support\ShiftColors::for($entry->shiftCode->code, $entry->shiftCode->group->value, $entry->shiftCode->color, $d->isoWeekday())['text'] : null,
                    'times' => $entry && $entry->shiftCode->starts_at ? substr($entry->shiftCode->starts_at, 0, 5).'–'.substr($entry->shiftCode->ends_at, 0, 5) : null,
                    'hours' => $entry ? WorkTime::creditedHours($entry->shiftCode, (float) $entry->extra_hours, $e) : 0.0,
                    'extra' => $entry ? (float) $entry->extra_hours : 0.0,
                    'reason' => $entry?->extra_reason,
                    'lead' => (bool) $entry?->is_lead,
                ];
            }

            return ['employee' => $e, 'days' => $days, 'totals' => $totals[$e->id], 'payout_note' => $payouts->get($e->id)?->note];
        });

        $label = $month->locale(app()->getLocale())->isoFormat('MMMM YYYY');
        $name = ($data['employee_id'] ?? null) && $employees->first()
            ? '-'.str($employees->first()->first_name.'-'.$employees->first()->last_name)->slug()
            : '';

        return Pdf::loadView('exports.statement', ['pages' => $pages, 'monthLabel' => $label])
            ->setPaper('a4', 'portrait')
            ->download(sprintf('%s-%s%s.pdf', __('statement.filename'), $data['month'], $name));
    }
}
