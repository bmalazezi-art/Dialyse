<?php

namespace App\Http\Controllers;

use App\Services\Export\RosterSpreadsheet;
use App\Services\Roster\RosterMonthView;
use Barryvdh\DomPDF\Facade\Pdf;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Symfony\Component\HttpFoundation\Response;

class RosterExportController extends Controller
{
    public function export(Request $request, RosterMonthView $view, RosterSpreadsheet $spreadsheet): Response
    {
        $validated = $request->validate([
            'month' => ['required', 'date_format:Y-m'],
            'format' => ['required', 'in:xlsx,pdf'],
        ]);

        $month = CarbonImmutable::createFromFormat('!Y-m', $validated['month']);
        $data = $view->build($month->year, $month->month);

        abort_if($data['roster'] === null, 404);
        // Read-only users only get published rosters.
        if (! $request->user()->can('manage-roster')) {
            abort_if($data['roster']['status'] !== 'published', 404);
            $data = $view->redactForReadOnly($data);
        }

        $monthLabel = $month->locale(app()->getLocale())->isoFormat('MMMM YYYY');
        $title = __('app.name').' · '.$monthLabel;
        $filename = sprintf('%s-%s.%s', __('export.filename'), $validated['month'], $validated['format']);

        if ($validated['format'] === 'pdf') {
            return Pdf::loadView('exports.roster', [...$data, 'title' => $title, 'codesById' => collect($data['codes'])->keyBy('id')])
                ->setPaper('a3', 'landscape')
                ->download($filename);
        }

        $writer = new Xlsx($spreadsheet->build($data, $title));

        return response()->streamDownload(fn () => $writer->save('php://output'), $filename, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        ]);
    }
}
