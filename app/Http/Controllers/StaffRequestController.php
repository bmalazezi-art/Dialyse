<?php

namespace App\Http\Controllers;

use App\Enums\RequestStatus;
use App\Enums\RequestType;
use App\Enums\ShiftGroup;
use App\Http\Requests\StoreStaffRequestRequest;
use App\Models\AuditLog;
use App\Models\Employee;
use App\Models\Holiday;
use App\Models\RosterEntry;
use App\Models\ShiftCode;
use App\Models\StaffRequest;
use App\Services\Requests\RequestService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class StaffRequestController extends Controller
{
    public function __construct(private RequestService $service) {}

    /** Admin: inbox of everyone's requests. Staff: own requests + form. */
    public function index(Request $request): Response
    {
        $user = $request->user();

        if ($user->can('decide-requests')) {
            $status = $request->query('status') === 'decided' ? 'decided' : 'open';
            $requests = StaffRequest::with(['employee', 'shiftCode', 'swapWith', 'decider'])
                ->when($status === 'open', fn ($q) => $q->where('status', RequestStatus::Open)->orderBy('start_date'))
                ->when($status === 'decided', fn ($q) => $q->where('status', '!=', RequestStatus::Open)->latest('decided_at')->limit(100))
                ->get();

            return Inertia::render('requests/index', [
                'mode' => 'admin',
                'status' => $status,
                'counts' => [
                    'open' => StaffRequest::where('status', RequestStatus::Open)->count(),
                    // decisions of the last 30 days
                    'approved' => StaffRequest::where('status', RequestStatus::Approved)->where('decided_at', '>=', now()->subDays(30))->count(),
                    'rejected' => StaffRequest::where('status', RequestStatus::Rejected)->where('decided_at', '>=', now()->subDays(30))->count(),
                ],
                'requests' => $requests->map(fn (StaffRequest $r) => [
                    ...$this->present($r),
                    'warnings' => $r->status === RequestStatus::Open ? $this->service->warnings($r) : [],
                    // what the roster says today for the requested days (before → after preview)
                    'current' => $r->status === RequestStatus::Open ? $this->currentCells($r) : [],
                ]),
            ]);
        }

        $employee = $user->employee;

        return Inertia::render('requests/index', [
            'mode' => 'staff',
            'requests' => StaffRequest::with(['employee', 'shiftCode', 'swapWith', 'decider'])
                ->where('employee_id', $employee->id)->latest()->get()->map(fn ($r) => $this->present($r)),
            ...self::formOptions($employee),
        ]);
    }

    public function store(StoreStaffRequestRequest $request): RedirectResponse
    {
        $staffRequest = $request->user()->employee->requests()->create([
            ...$request->validated(),
            'status' => RequestStatus::Open,
        ]);

        AuditLog::create([
            'user_id' => $request->user()->id,
            'action' => 'StaffRequest.created',
            'auditable_type' => $staffRequest->getMorphClass(),
            'auditable_id' => $staffRequest->id,
            'employee_id' => $staffRequest->employee_id,
            'subject_date' => $staffRequest->start_date->toDateString(),
            'reason' => 'request_open',
            'reason_params' => ['type' => $staffRequest->type->value, 'to' => $staffRequest->end_date->toDateString()],
            'description' => sprintf('%s request %s–%s submitted', ucfirst(str_replace('_', ' ', $staffRequest->type->value)),
                $staffRequest->start_date->toDateString(), $staffRequest->end_date->toDateString()),
        ]);

        return back()->with('success', __('flash.request_sent'));
    }

    /** Staff withdraws an own, still open request. */
    public function destroy(Request $request, StaffRequest $staffRequest): RedirectResponse
    {
        abort_unless($staffRequest->employee_id === $request->user()->employee?->id, 403);
        abort_unless($staffRequest->status === RequestStatus::Open, 422);

        $staffRequest->delete();

        return back()->with('success', __('flash.request_withdrawn'));
    }

    public function approve(Request $request, StaffRequest $staffRequest): RedirectResponse
    {
        $comment = $request->validate(['comment' => ['nullable', 'string', 'max:500']])['comment'] ?? null;
        abort_unless($staffRequest->status === RequestStatus::Open, 422);

        $this->service->approve($staffRequest, $request->user(), $comment);

        return back()->with('success', __('flash.request_approved'));
    }

    public function reject(Request $request, StaffRequest $staffRequest): RedirectResponse
    {
        $comment = $request->validate(['comment' => ['nullable', 'string', 'max:500']])['comment'] ?? null;
        abort_unless($staffRequest->status === RequestStatus::Open, 422);

        $this->service->reject($staffRequest, $request->user(), $comment);

        return back()->with('success', __('flash.request_rejected'));
    }

    /** Options for the "new request" dialog (also used on My schedule). */
    public static function formOptions(Employee $employee): array
    {
        return [
            'shiftOptions' => ShiftCode::where('active', true)->whereIn('group', [ShiftGroup::Early, ShiftGroup::Late])->orderBy('sort')
                ->get(['id', 'code', 'label', 'color']),
            'colleagues' => Employee::active()->where('id', '!=', $employee->id)->orderBy('first_name')->get()
                ->map(fn (Employee $e) => ['id' => $e->id, 'name' => "{$e->first_name} {$e->last_name}"]),
        ];
    }

    private function present(StaffRequest $r): array
    {
        return [
            'id' => $r->id,
            'employee' => ['id' => $r->employee->id, 'name' => "{$r->employee->first_name} {$r->employee->last_name}"],
            'type' => $r->type->value,
            'start_date' => $r->start_date->toDateString(),
            'end_date' => $r->end_date->toDateString(),
            'vacation_days' => $r->type->value === 'vacation' ? $this->service->vacationDays($r) : null,
            'shift_code' => $r->shiftCode?->only(['code', 'label', 'color']),
            'swap_with' => $r->swapWith ? "{$r->swapWith->first_name} {$r->swapWith->last_name}" : null,
            'message' => $r->message,
            'status' => $r->status->value,
            'admin_comment' => $r->admin_comment,
            'decided_by' => $r->decider?->name,
            'decided_at' => $r->decided_at?->toIso8601String(),
            'created_at' => $r->created_at->toIso8601String(),
        ];
    }

    /**
     * Current roster cells of the requester (and the swap partner) on the requested days, max. 14 days.
     *
     * @return list<array{date: string, mine: ?array{code: string, color: string}, partner: ?array{code: string, color: string}}>
     */
    private function currentCells(StaffRequest $r): array
    {
        $end = $r->start_date->addDays(13)->min($r->end_date);
        $ids = array_filter([$r->employee_id, $r->swap_with_employee_id]);
        $entries = RosterEntry::with('shiftCode')->whereIn('employee_id', $ids)
            ->whereBetween('date', [$r->start_date->toDateString(), $end->toDateString()])->get()
            ->keyBy(fn ($e) => $e->employee_id.'|'.$e->date->toDateString());

        $chip = fn (ShiftCode $c, $date) => ['code' => $c->code] + array_combine(['color', 'text'],
            array_values(\App\Support\ShiftColors::for($c->code, $c->group->value, $c->color, $date->isoWeekday())));
        $cell = fn (?RosterEntry $e) => $e ? $chip($e->shiftCode, $e->date) : null;
        $code = fn (string $c) => ($sc = ShiftCode::where('code', $c)->first()) ? ['code' => $sc->code, 'color' => $sc->color] : null;
        [$vacation, $off] = [$code('U'), $code('F')];
        $holidays = Holiday::whereBetween('date', [$r->start_date->toDateString(), $end->toDateString()])->get()
            ->mapWithKeys(fn ($h) => [$h->date->toDateString() => true]);

        $days = [];
        for ($d = $r->start_date; $d <= $end; $d = $d->addDay()) {
            $mine = $cell($entries->get($r->employee_id.'|'.$d->toDateString()));
            $partner = $r->swap_with_employee_id ? $cell($entries->get($r->swap_with_employee_id.'|'.$d->toDateString())) : null;
            $days[] = [
                'date' => $d->toDateString(),
                'mine' => $mine,
                'partner' => $partner,
                // same rules as RequestService::approve
                'after' => match ($r->type) {
                    RequestType::Vacation => $d->isWeekday() && ! isset($holidays[$d->toDateString()]) ? $vacation : $off,
                    RequestType::WishOff => $off,
                    RequestType::WishWork => $r->shiftCode ? $chip($r->shiftCode, $d) : null,
                    RequestType::Swap => $partner,
                },
            ];
        }

        return $days;
    }
}
