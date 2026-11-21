<?php

use App\Enums\UserRole;
use App\Http\Controllers\Admin\HolidayController;
use App\Http\Controllers\Admin\ShiftCodeController;
use App\Http\Controllers\Admin\StaffingRuleController;
use App\Http\Controllers\Admin\StaffMemberController;
use App\Http\Controllers\AuditLogController;
use App\Http\Controllers\MyScheduleController;
use App\Http\Controllers\OverviewController;
use App\Http\Controllers\RosterController;
use App\Http\Controllers\RosterExportController;
use App\Http\Controllers\RosterWishController;
use App\Http\Controllers\StaffRequestController;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

Route::get('/', fn () => redirect()->route('dashboard'))->name('home');

Route::middleware(['auth'])->group(function () {
    // Landing route after login: sends each role to its start page.
    Route::get('dashboard', fn (Request $request) => match ($request->user()->role) {
        UserRole::Staff => redirect()->route('schedule.mine'),
        UserRole::Doctor => redirect()->route('overview'),
        default => redirect()->route('roster.index'),
    })->name('dashboard');

    // Admin + doctor: full roster (doctors read-only, enforced per action from M4 on)
    Route::middleware('role:admin,doctor')->group(function () {
        Route::get('roster', [RosterController::class, 'index'])->name('roster.index');
        Route::get('roster/export', [RosterExportController::class, 'export'])->name('roster.export');
        Route::get('today', [OverviewController::class, 'index'])->name('overview');
    });

    // Staff: own schedule
    Route::middleware('role:staff')->group(function () {
        Route::get('my-schedule', [MyScheduleController::class, 'index'])->name('schedule.mine');
        Route::post('requests', [StaffRequestController::class, 'store'])->name('requests.store');
        Route::delete('requests/{staffRequest}', [StaffRequestController::class, 'destroy'])->name('requests.destroy');
    });

    // Requests: admin sees the inbox, staff sees their own
    Route::middleware('role:admin,staff')->group(function () {
        Route::get('requests', [StaffRequestController::class, 'index'])->name('requests.index');
    });

    // Admin only: master data + audit log
    Route::middleware('role:admin')->group(function () {
        Route::get('employees', [StaffMemberController::class, 'index'])->name('employees.index');
        Route::post('employees', [StaffMemberController::class, 'store'])->name('employees.store');
        Route::put('employees/{user}', [StaffMemberController::class, 'update'])->name('employees.update');
        Route::post('employees/{user}/invite', [StaffMemberController::class, 'invite'])->name('employees.invite');

        Route::get('shift-codes', [ShiftCodeController::class, 'index'])->name('shift-codes.index');
        Route::post('shift-codes', [ShiftCodeController::class, 'store'])->name('shift-codes.store');
        Route::put('shift-codes/{shiftCode}', [ShiftCodeController::class, 'update'])->name('shift-codes.update');
        Route::delete('shift-codes/{shiftCode}', [ShiftCodeController::class, 'destroy'])->name('shift-codes.destroy');

        Route::put('staffing-rules/{location}', [StaffingRuleController::class, 'update'])->name('staffing-rules.update');

        Route::post('holidays', [HolidayController::class, 'store'])->name('holidays.store');
        Route::delete('holidays/{holiday}', [HolidayController::class, 'destroy'])->name('holidays.destroy');
        Route::get('audit-log', [AuditLogController::class, 'index'])->name('audit-log.index');
        Route::get('audit-log/export', [AuditLogController::class, 'export'])->name('audit-log.export');

        Route::post('roster', [RosterController::class, 'store'])->name('roster.store');
        Route::put('roster/{roster}/cell', [RosterController::class, 'updateCell'])->name('roster.cell');
        Route::post('roster/{roster}/cell/preview', [RosterController::class, 'previewCell'])->name('roster.cell.preview');
        Route::post('roster/{roster}/swap/preview', [RosterController::class, 'previewSwap'])->name('roster.swap.preview');
        Route::post('roster/{roster}/replace/preview', [RosterController::class, 'previewReplace'])->name('roster.replace.preview');
        Route::post('roster/{roster}/swap', [RosterController::class, 'swap'])->name('roster.swap');
        Route::post('requests/{staffRequest}/approve', [StaffRequestController::class, 'approve'])->name('requests.approve');
        Route::post('requests/{staffRequest}/reject', [StaffRequestController::class, 'reject'])->name('requests.reject');

        Route::get('roster/{roster}/replacements', [RosterController::class, 'replacements'])->name('roster.replacements');
        Route::post('roster/{roster}/replace', [RosterController::class, 'replace'])->name('roster.replace');
        Route::post('roster/{roster}/payouts', [RosterController::class, 'payout'])->name('roster.payout');
        Route::post('roster/{roster}/generate', [RosterController::class, 'generate'])->name('roster.generate');
        Route::post('roster/{roster}/wishes', [RosterWishController::class, 'store'])->name('roster.wishes.store');
        Route::delete('roster/{roster}/wishes/{staffRequest}', [RosterWishController::class, 'destroy'])->name('roster.wishes.destroy');
        Route::post('roster/{roster}/publish', [RosterController::class, 'publish'])->name('roster.publish');
    });
});

require __DIR__.'/settings.php';
require __DIR__.'/auth.php';
