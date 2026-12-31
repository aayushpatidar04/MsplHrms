<?php

namespace App\Exports;

use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;
use Maatwebsite\Excel\Concerns\WithStyles;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

class ReportExport implements FromArray, ShouldAutoSize, WithStyles
{
    public function __construct(private string $title, private array $headings, private array $rows) {}

    public function array(): array
    {
        return [[$this->title], $this->headings, ...array_map(fn ($r) => array_map(ResourceExport::safe(...), $r), $this->rows)];
    }

    public function styles(Worksheet $sheet): array
    {
        $sheet->freezePane('A3');

        return [1 => ['font' => ['bold' => true, 'size' => 14]], 2 => ['font' => ['bold' => true]]];
    }
}
