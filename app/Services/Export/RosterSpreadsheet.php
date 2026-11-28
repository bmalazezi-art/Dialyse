<?php

namespace App\Services\Export;

use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Worksheet\PageSetup;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

/**
 * Excel version of the roster grid (same data as the screen: RosterMonthView payload).
 */
class RosterSpreadsheet
{
    private const WEEKDAYS = ['mon', 'tue', 'wed', 'thu', 'fri', 'sat', 'sun'];

    public function build(array $view, string $title): Spreadsheet
    {
        $book = new Spreadsheet;
        $book->getProperties()->setTitle($title)->setCreator('Dialyse NSU');
        $sheet = $book->getActiveSheet();
        $sheet->setTitle(mb_substr(__('nav.roster'), 0, 31));

        $codes = collect($view['codes'])->keyBy('id');
        $days = $view['days'];
        $firstDayCol = 4;
        $lastDayCol = $firstDayCol + count($days) - 1;
        $metrics = ($view['showBalances'] ?? true) ? ['actual', 'target', 'balance_prev', 'paid', 'balance_new', 'vacation_left'] : [];

        $sheet->setCellValue('A1', $title);
        $sheet->getStyle('A1')->getFont()->setBold(true)->setSize(14);
        $sheet->setCellValue('A2', __('roster.status.'.$view['roster']['status']));

        // header
        $row = 4;
        $sheet->fromArray([__('roster.col.employee'), __('employees.col.role'), '%'], null, "A{$row}");
        foreach ($days as $i => $day) {
            $col = Coordinate::stringFromColumnIndex($firstDayCol + $i);
            $sheet->setCellValue("{$col}{$row}", __('weekday.'.self::WEEKDAYS[$day['weekday'] - 1])."\n".$day['day']);
            $sheet->getColumnDimension($col)->setWidth(5.5);
            $this->tint($sheet, "{$col}{$row}", $day);
        }
        foreach ($metrics as $m => $metric) {
            $sheet->setCellValue(Coordinate::stringFromColumnIndex($lastDayCol + 1 + $m).$row, __("roster.col.{$metric}"));
        }
        $lastCol = Coordinate::stringFromColumnIndex($lastDayCol + max(0, count($metrics)));
        $sheet->getStyle("A{$row}:{$lastCol}{$row}")->getFont()->setBold(true);
        $sheet->getStyle("A{$row}:{$lastCol}{$row}")->getAlignment()->setWrapText(true)->setHorizontal(Alignment::HORIZONTAL_CENTER)->setVertical(Alignment::VERTICAL_CENTER);
        $sheet->getRowDimension($row)->setRowHeight(30);

        // employees
        foreach ($view['employees'] as $employee) {
            $row++;
            $sheet->fromArray([$employee['name'], __('employee.'.$employee['role']), $employee['employment_pct'] / 100], null, "A{$row}");
            $sheet->getStyle("C{$row}")->getNumberFormat()->setFormatCode('0%');

            foreach ($employee['entries'] as $i => $cell) {
                $coord = Coordinate::stringFromColumnIndex($firstDayCol + $i).$row;
                $this->tint($sheet, $coord, $days[$i]);
                if (! $cell || ! isset($codes[$cell['code_id']])) {
                    continue;
                }
                $code = $codes[$cell['code_id']];
                $sheet->setCellValue($coord, ($cell['lead'] ?? false) ? '●'.$code['code'] : $code['code']);
                $style = $sheet->getStyle($coord);
                // weekday colours (Mo/Mi/Fr blue/red, Di/Do/Sa green/yellow)
                $clr = \App\Support\ShiftColors::for($code['code'], $code['group'], $code['color'], $days[$i]['weekday']);
                $style->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setRGB(ltrim($clr['background'], '#'));
                $style->getFont()->setBold(true)->getColor()->setRGB(ltrim($clr['text'], '#'));
                if ($cell['location'] === 'EGE') {
                    $style->getBorders()->getOutline()->setBorderStyle(Border::BORDER_THICK)->getColor()->setRGB('38BDF8');
                }

                $notes = array_filter([
                    $cell['location'] === 'EGE' ? 'EGE' : null,
                    $cell['swapped_with'] ? __('roster.tip.swapped', ['name' => $cell['swapped_with']]) : null,
                    $cell['extra_hours'] != 0 ? __('roster.tip.extra', ['hours' => \App\Support\Minutes::hm((float) $cell['extra_hours'])]).($cell['extra_reason'] ? " – {$cell['extra_reason']}" : '') : null,
                    $cell['note'],
                ]);
                if ($notes) {
                    $sheet->getComment($coord)->getText()->createText(implode("\n", $notes));
                }
            }

            $values = $metrics ? [$employee['actual'], $employee['target'], $employee['balance_prev'], $employee['paid'], $employee['balance_new'], $employee['vacation_left']] : [];
            foreach ($values as $m => $value) {
                $coord = Coordinate::stringFromColumnIndex($lastDayCol + 1 + $m).$row;
                $sheet->setCellValue($coord, $value);
                $sheet->getStyle($coord)->getNumberFormat()->setFormatCode(match ($m) {
                    5 => '0.0',
                    0, 1, 3 => '0.00',
                    default => '+0.00;-0.00;0',
                });
            }
            if (! $metrics) {
                continue;
            }
            $balance = Coordinate::stringFromColumnIndex($lastDayCol + 5).$row;
            $sheet->getStyle($balance)->getFont()->setBold(true)->getColor()
                ->setRGB($employee['balance_new'] < 0 ? 'C0392B' : ($employee['balance_new'] > 0 ? '1E7E46' : '000000'));
        }

        // coverage
        foreach (['early', 'late'] as $group) {
            $row++;
            $sheet->setCellValue("A{$row}", __('roster.coverage_title').' – '.__("shift_group.{$group}"));
            $sheet->getStyle("A{$row}")->getFont()->setBold(true);
            foreach ($view['coverage'] as $i => $coverage) {
                $c = $coverage[$group];
                if ($c['need'] === 0 && $c['have'] === 0) {
                    continue;
                }
                $coord = Coordinate::stringFromColumnIndex($firstDayCol + $i).$row;
                $sheet->setCellValueExplicit($coord, "{$c['have']}/{$c['need']}", DataType::TYPE_STRING);
                if ($c['have'] < $c['need']) {
                    $sheet->getStyle($coord)->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setRGB('FDE68A');
                }
            }
        }

        $sheet->getStyle("D4:{$lastCol}{$row}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
        $sheet->getStyle("A4:{$lastCol}{$row}")->getBorders()->getAllBorders()->setBorderStyle(Border::BORDER_THIN)->getColor()->setRGB('D1D5DB');
        $sheet->getColumnDimension('A')->setWidth(22);
        $sheet->getColumnDimension('B')->setWidth(9);
        $sheet->getColumnDimension('C')->setWidth(6);
        foreach ($metrics as $m => $metric) {
            $sheet->getColumnDimension(Coordinate::stringFromColumnIndex($lastDayCol + 1 + $m))->setWidth(9);
        }
        $sheet->freezePane('D5');
        $sheet->getPageSetup()->setOrientation(PageSetup::ORIENTATION_LANDSCAPE)->setPaperSize(PageSetup::PAPERSIZE_A3)->setFitToWidth(1)->setFitToHeight(0);

        $this->legend($book, $view['codes']);
        $book->setActiveSheetIndex(0);

        return $book;
    }

    private function tint(Worksheet $sheet, string $coord, array $day): void
    {
        $color = $day['holiday'] ? 'E9DDFF' : ($day['weekday'] === 7 ? 'EFEFEF' : ($day['weekday'] === 6 ? 'F2F7FD' : null));
        if ($color) {
            $sheet->getStyle($coord)->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setRGB($color);
        }
    }

    private function legend(Spreadsheet $book, iterable $codes): void
    {
        $codes = collect($codes)->values()->all();
        $sheet = $book->createSheet();
        $sheet->setTitle(mb_substr(__('nav.shift_codes'), 0, 31));
        $sheet->fromArray([__('codes.col.code'), __('codes.col.label'), __('codes.col.group')], null, 'A1');
        $sheet->getStyle('A1:C1')->getFont()->setBold(true);
        foreach (array_values($codes) as $i => $code) {
            $row = $i + 2;
            $sheet->fromArray([$code['code'], $code['label'], __('shift_group.'.$code['group'])], null, "A{$row}");
            $sheet->getStyle("A{$row}")->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setRGB(ltrim($code['color'], '#'));
            $sheet->getStyle("A{$row}")->getFont()->setBold(true)->getColor()->setRGB('FFFFFF');
        }
        $sheet->setCellValue('A'.(count($codes) + 3), __('roster.legend_ege'));
        $sheet->setCellValue('A'.(count($codes) + 4), '● = '.__('roster.legend_lead'));
        $sheet->getColumnDimension('B')->setWidth(28);
        $sheet->getColumnDimension('C')->setWidth(16);
    }
}
