<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class AuditLogController extends Controller
{
    /** Areas shown as filter chips; value = prefix of the action column. */
    private const AREAS = ['roster' => ['Roster', 'RosterEntry'], 'people' => ['User', 'Employee'], 'settings' => ['ShiftCode', 'StaffingRule', 'Holiday']];

    public function index(Request $request): Response
    {
        $area = $request->query('area');
        $search = trim((string) $request->query('search'));

        $logs = AuditLog::with('user:id,name')
            ->when(isset(self::AREAS[$area]), fn ($q) => $q->where(function ($q) use ($area) {
                foreach (self::AREAS[$area] as $prefix) {
                    $q->orWhere('action', 'like', $prefix.'.%');
                }
            }))
            ->when($search !== '', fn ($q) => $q->where('description', 'like', "%{$search}%"))
            ->latest('id')
            ->paginate(50)
            ->withQueryString()
            ->through(fn (AuditLog $log) => [
                'id' => $log->id,
                'created_at' => $log->created_at?->toIso8601String(),
                'user' => $log->user?->name,
                'action' => $log->action,
                'description' => $log->description,
                'old_values' => $log->old_values,
                'new_values' => $log->new_values,
            ]);

        return Inertia::render('audit-log/index', [
            'logs' => $logs,
            'filters' => ['area' => $area, 'search' => $search],
            'areas' => array_keys(self::AREAS),
        ]);
    }
}
