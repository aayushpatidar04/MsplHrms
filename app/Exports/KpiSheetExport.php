<?php

namespace App\Exports;

use App\Models\KpiSheet;
use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Concerns\WithStyles;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

/** Same day-by-day layout as "Export performance" in the old KPI software. */
class KpiSheetExport implements FromArray, WithStyles
{
    public function __construct(private KpiSheet $sheet) {}

    public function array(): array
    {
        $s = $this->sheet->load(['lines.kpiParameter', 'lines.kpiEntries', 'employee']);
        $rows = [['KPI Report'], [$s->employee->full_name.' - '.$s->month.' - score '.$s->total_score.', rating '.$s->rating], ['KPI Parameter', 'Goal', 'Weightage (%)', ...range(1, 31), 'Total', '% Achievement', 'KPI Score', 'KPI Rating']];
        foreach ($s->lines->sortBy('sequence') as $l) {
            $by = $l->kpiEntries->where('status', 'approved')->keyBy('day');
            $rows[] = [ResourceExport::safe($l->kpiParameter->name), ResourceExport::safe($l->target), $l->weightage, ...array_map(fn ($d) => ResourceExport::safe($by[$d]->value ?? null), range(1, 31)), $l->achieved_text ?? $l->achieved_value, $l->achievement_percent, $l->score, $s->rating];
        }

        return $rows;
    }

    public function styles(Worksheet $sheet): array
    {
        $sheet->mergeCells('A1:AL1');
        $sheet->getColumnDimension('A')->setWidth(40);
        $sheet->freezePane('D4');

        return [1 => ['font' => ['bold' => true, 'size' => 16]], 2 => ['font' => ['bold' => true]], 3 => ['font' => ['bold' => true]]];
    }
}
