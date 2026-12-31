<?php

namespace App\Exports;

use App\Domain\Resources\Registry;
use App\Domain\Resources\ResourceService;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Maatwebsite\Excel\Concerns\FromQuery;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithMapping;

class ResourceExport implements FromQuery, ShouldAutoSize, WithHeadings, WithMapping
{
    private array $columns;

    public function __construct(private User $user, private string $key, private array $input)
    {
        $this->columns = app(Registry::class)->get($key)['list'];
    }

    public function query(): Builder
    {
        $service = app(ResourceService::class);

        return $service->filtered($this->user, $this->key, $this->input)->with($service->relations($this->key, $this->columns));
    }

    public function headings(): array
    {
        return array_map(fn ($c) => app(Registry::class)->label($c), $this->columns);
    }

    public function map($row): array
    {
        $values = app(ResourceService::class)->row($this->user, $this->key, $row, $this->columns);

        return array_map(fn ($c) => self::safe(is_array($values[$c] ?? null) ? ($values[$c]['label'] ?? '') : ($values[$c] ?? '')), $this->columns);
    }

    /** Stops spreadsheet formula injection from user-entered text. */
    public static function safe(mixed $value): mixed
    {
        return is_string($value) && preg_match('/^[=+\-@\t\r]/', $value) && ! is_numeric($value) ? "'".$value : $value;
    }
}
