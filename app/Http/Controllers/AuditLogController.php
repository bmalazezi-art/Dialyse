<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\Employee;
use App\Models\Roster;
use App\Models\ShiftCode;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Protokoll: who changed what, for whom, on which day and why.
 */
class AuditLogController extends Controller
{
    /** Areas shown as filter buttons; value = prefixes of the action column. */
    private const AREAS = [
        'roster' => ['Roster', 'RosterEntry', 'OvertimePayout', 'BalanceAdjustment'],
        'requests' => ['StaffRequest'],
        'people' => ['User', 'Employee'],
        'settings' => ['ShiftCode', 'StaffingRule', 'Holiday'],
    ];

    public function index(Request $request): Response
    {
        $filters = $this->filters($request);

        $logs = $this->query($filters)->paginate(50)->withQueryString()->through(fn (AuditLog $log) => $this->present($log));

        $months = Roster::orderByDesc('year')->orderByDesc('month')->get(['year', 'month'])->toBase()
            ->map(fn ($r) => sprintf('%04d-%02d', $r->year, $r->month))
            ->push(now()->format('Y-m'))->unique()->sortDesc()->values();

        return Inertia::render('audit-log/index', [
            'logs' => $logs,
            'filters' => $filters,
            'areas' => array_keys(self::AREAS),
            'months' => $months,
            'employees' => Employee::rosterOrder()->get()->map(fn ($e) => ['id' => $e->id, 'name' => "{$e->first_name} {$e->last_name}"]),
            'codeColors' => ShiftCode::pluck('color', 'code'),
        ]);
    }

    /** Excel export of exactly the filtered list. */
    public function export(Request $request): StreamedResponse
    {
        $filters = $this->filters($request);
        $book = new Spreadsheet;
        $sheet = $book->getActiveSheet();
        $sheet->setTitle(mb_substr(__('nav.audit_log'), 0, 31));
        $sheet->fromArray([[
            __('audit.col.time'), __('audit.col.user'), __('audit.col.employee'), __('audit.col.day'),
            __('audit.col.change'), __('audit.col.reason'),
        ]]);
        $sheet->getStyle('A1:F1')->getFont()->setBold(true);

        $row = 2;
        $this->query($filters)->limit(5000)->get()->each(function (AuditLog $log) use ($sheet, &$row) {
            $p = $this->present($log);
            $change = $p['old_code'] || $p['new_code'] ? ($p['old_code'] ?? '—').' → '.($p['new_code'] ?? '—') : $p['description'];
            $sheet->fromArray([[
                $log->created_at?->format('d.m.Y H:i'), $p['user'] ?? __('audit.system'), $p['employee'],
                $log->subject_date?->format('d.m.Y'), $change, $p['reason'] ? __('audit.reason.'.$p['reason'], $this->stringParams($p['reason_params'])) : '',
            ]], null, "A{$row}");
            $row++;
        });
        foreach (['A' => 17, 'B' => 18, 'C' => 22, 'D' => 12, 'E' => 40, 'F' => 45] as $col => $width) {
            $sheet->getColumnDimension($col)->setWidth($width);
        }
        $sheet->freezePane('A2');

        $name = sprintf('%s-%s.xlsx', __('audit.filename'), $filters['month'] ?? 'all');

        return response()->streamDownload(fn () => (new Xlsx($book))->save('php://output'), $name, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        ]);
    }

    /** @return array{area: string, month: ?string, employee: ?int, search: string} */
    private function filters(Request $request): array
    {
        $area = $request->query('area', 'roster');
        $month = $request->query('month');

        return [
            'area' => $area === 'all' || isset(self::AREAS[$area]) ? $area : 'roster',
            'month' => is_string($month) && preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $month) ? $month : null,
            'employee' => $request->integer('employee') ?: null,
            'search' => trim((string) $request->query('search')),
        ];
    }

    private function query(array $f): Builder
    {
        return AuditLog::with(['user:id,name', 'employee:id,first_name,last_name'])
            ->when($f['area'] !== 'all', fn ($q) => $q->where(function ($q) use ($f) {
                foreach (self::AREAS[$f['area']] as $prefix) {
                    $q->orWhere('action', 'like', $prefix.'.%');
                }
            }))
            ->when($f['month'], function ($q) use ($f) {
                $start = CarbonImmutable::createFromFormat('!Y-m', $f['month']);
                $q->where(fn ($q) => $q
                    ->whereBetween('subject_date', [$start->toDateString(), $start->endOfMonth()->toDateString()])
                    ->orWhere(fn ($q) => $q->whereNull('subject_date')->whereBetween('created_at', [$start, $start->endOfMonth()->endOfDay()])));
            })
            ->when($f['employee'], fn ($q) => $q->where('employee_id', $f['employee']))
            ->when($f['search'] !== '', fn ($q) => $q->where('description', 'like', "%{$f['search']}%"))
            ->latest('id');
    }

    private function present(AuditLog $log): array
    {
        $old = $log->old_values;
        $new = $log->new_values;
        $isCell = str_starts_with($log->action, 'RosterEntry.');
        $isPayout = $log->action === 'OvertimePayout.updated';
        $isHours = $log->action === 'BalanceAdjustment.updated'; // the description says it all

        return [
            'id' => $log->id,
            'created_at' => $log->created_at?->toIso8601String(),
            'user' => $log->user?->name,
            'employee' => $log->employee ? "{$log->employee->first_name} {$log->employee->last_name}" : null,
            'subject_date' => $log->subject_date?->toDateString(),
            'action' => $log->action,
            'old_code' => $isCell ? ($old['code'] ?? null) : null,
            'new_code' => $isCell ? ($new['code'] ?? null) : null,
            'old_hours' => $isPayout ? ($old['hours'] ?? 0) : null,
            'new_hours' => $isPayout ? ($new['hours'] ?? 0) : null,
            'description' => $log->description,
            'reason' => $log->reason,
            'reason_params' => $log->reason_params ?? [],
            // field-level details for settings/people changes
            'old_values' => $isCell || $isPayout || $isHours ? null : $old,
            'new_values' => $isCell || $isPayout || $isHours ? null : $new,
        ];
    }

    /** @return array<string, string> */
    private function stringParams(array $params): array
    {
        return collect($params)->map(fn ($v, $k) => $k === 'type' ? __('request.type.'.$v) : (string) $v)->all();
    }
}
