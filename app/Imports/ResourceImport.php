<?php

namespace App\Imports;

use App\Domain\Resources\Registry;
use App\Domain\Resources\ResourceService;
use App\Models\Employee;
use App\Models\User;
use App\Support\BusinessRuleException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Maatwebsite\Excel\Concerns\ToCollection;
use Maatwebsite\Excel\Concerns\WithHeadingRow;
use PhpOffice\PhpSpreadsheet\Shared\Date;
use Symfony\Component\HttpKernel\Exception\HttpException;

/** All rows or none. Relations may be given as id, code, name or employee code. */
class ResourceImport implements ToCollection, WithHeadingRow
{
    public array $errors = [];

    public int $count = 0;

    public function __construct(private User $user, private string $key)
    {
        DB::beginTransaction();
    }

    public function collection(Collection $rows): void
    {
        $columns = app(Registry::class)->columns($this->key);
        foreach ($rows as $i => $row) {
            $data = $row->only(array_keys($columns))->map(fn ($v, $k) => $this->convert($columns[$k], $v))->all();
            if (array_filter($data, fn ($v) => $v !== null) === []) {
                continue;
            }
            try {
                app(ResourceService::class)->save($this->user, $this->key, $data);
                $this->count++;
            } catch (ValidationException $e) {
                $this->errors[] = 'Row '.($i + 2).': '.collect($e->errors())->flatten()->first();
            } catch (BusinessRuleException|HttpException $e) {
                $this->errors[] = 'Row '.($i + 2).': '.($e->getMessage() ?: 'not permitted');
            }
        }
    }

    public function finish(): void
    {
        $this->errors ? DB::rollBack() : DB::commit();
    }

    private function convert(array $column, mixed $value): mixed
    {
        if ($value === null || $value === '') {
            return null;
        }

        return match ($column['type']) {
            'date' => is_numeric($value) ? Date::excelToDateTimeObject($value)->format('Y-m-d') : (preg_match('#^(\d{1,2})/(\d{1,2})/(\d{4})$#', (string) $value, $m) ? sprintf('%04d-%02d-%02d', $m[3], $m[2], $m[1]) : (string) $value),
            'boolean' => in_array(strtolower((string) $value), ['1', 'yes', 'true', 'y'], true),
            'relation' => is_numeric($value) ? (int) $value : $this->find($column['table'], (string) $value),
            'integer' => (int) $value,
            default => (string) $value,
        };
    }

    private function find(string $table, string $value): ?int
    {
        if ($table === 'employees') {
            return Employee::query()->where('employee_code', $value)->value('id') ?? -1;
        }
        $columns = app(Registry::class)->columns($table);

        return DB::table($table)->where(function ($q) use ($columns, $value) {
            foreach (['code', 'name', 'title'] as $c) {
                isset($columns[$c]) && $q->orWhere($c, $value);
            }
        })->value('id') ?? -1;
    }
}
