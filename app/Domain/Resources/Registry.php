<?php

namespace App\Domain\Resources;

use App\Models\BaseModel;
use Illuminate\Support\Str;

/** Combines hrms_resources.php (what) with hrms_schema.php (columns) into form and list definitions. */
class Registry
{
    /** Child tables whose visibility follows their parent record: table => [foreign key, parent resource]. */
    public const PARENTS = [
        'expense_items' => ['expense_claim_id', 'expense_claims'], 'appraisal_scores' => ['appraisal_id', 'appraisals'], 'checklist_items' => ['checklist_id', 'checklists'],
        'settlement_lines' => ['settlement_id', 'settlements'], 'loan_instalments' => ['loan_id', 'loans'], 'employee_salary_items' => ['employee_salary_id', 'employee_salaries'],
        'disciplinary_events' => ['disciplinary_case_id', 'disciplinary_cases'], 'probation_reviews' => ['probation_id', 'probations'], 'exit_interviews' => ['resignation_id', 'resignations'],
        'task_members' => ['task_id', 'tasks'], 'task_milestones' => ['task_id', 'tasks'], 'task_dependencies' => ['task_id', 'tasks'],
    ];

    /** System-managed paths that a form may still fill with an uploaded file. */
    private const FILES = ['photo_path', 'document_path', 'resume_path', 'receipt_path', 'certificate_path', 'evidence_path', 'material_path', 'employee_documents.path'];

    public function has(string $key): bool
    {
        return config("hrms_resources.$key") !== null;
    }

    public function get(string $key): array
    {
        return config("hrms_resources.$key") ?? abort(404);
    }

    /** @return array<string, array> */
    public function columns(string $table): array
    {
        return config("hrms_schema.$table.columns", []);
    }

    /** @return class-string<BaseModel> */
    public function model(string $key): string
    {
        return config("hrms_schema.$key.model") ?? abort(404);
    }

    public function relation(string $column, string $table): string
    {
        $base = str_ends_with($column, '_id') ? substr($column, 0, -3) : $column.'_user';

        return Str::camel($base).(isset($this->columns($table)[$base]) ? 'Record' : '');
    }

    /** Fields a person may type into, in schema order. @return list<array> */
    public function fields(string $key): array
    {
        $fields = [];
        foreach ($this->columns($key) as $name => $column) {
            $isFile = in_array($name, self::FILES, true) || in_array("$key.$name", self::FILES, true);
            if (($column['system'] ?? false) && ! $isFile) {
                continue;
            }
            $fields[] = $this->describe($key, $name) + ($isFile ? ['type' => 'file'] : []);
        }

        return array_map(fn ($f) => $f + [], $fields);
    }

    public function describe(string $key, string $name): array
    {
        $column = $this->columns($key)[$name] ?? ['type' => in_array($name, ['created_at', 'updated_at'], true) ? 'datetime' : 'string'];
        $isFile = in_array($name, self::FILES, true) || in_array("$key.$name", self::FILES, true);

        return array_filter([
            'name' => $name, 'label' => $this->label($name), 'type' => $isFile ? 'file' : $column['type'], 'options' => $column['options'] ?? null, 'table' => $column['table'] ?? null,
            'required' => $column['required'] ?? false, 'max' => $column['max'] ?? null, 'default' => $column['default'] ?? null,
        ], fn ($v) => $v !== null);
    }

    public function label(string $name): string
    {
        $text = preg_replace('/_(id|path)$/', '', $name);
        $text = ucfirst(str_replace('_', ' ', $text));

        return preg_replace_callback('/\b(pf|esic|pt|lwf|uan|pan|tan|gstin|tds|kpi|ctc|ifsc|url|sap|tat|fy|id|m)\b/i', fn ($m) => strtolower($m[0]) === 'm' ? '(metres)' : strtoupper($m[0]), $text);
    }

    /** @return array<string, list<mixed>> validation rules for the editable fields */
    public function rules(string $key, bool $partial = false): array
    {
        $rules = [];
        foreach ($this->fields($key) as $field) {
            $r = [$partial ? 'sometimes' : null, $field['required'] && ! isset($field['default']) && $field['type'] !== 'boolean' ? 'required' : 'nullable'];
            $r = [...$r, ...match ($field['type']) {
                'string', 'secret' => ['string', 'max:'.($field['max'] ?? 255)],
                'text', 'longtext' => ['string', 'max:'.($field['type'] === 'text' ? 5000 : 100000)],
                'boolean' => ['boolean'],
                'integer' => ['integer', 'between:-1000000000,1000000000'],
                'money' => ['decimal:0,2', 'between:0,99999999999'],
                'decimal' => ['decimal:0,2', 'between:-9999999,9999999'],
                'decimal4' => ['decimal:0,4'],
                'coordinate' => ['numeric', str_contains($field['name'], 'lat') ? 'between:-90,90' : 'between:-180,180'],
                'date' => ['date_format:Y-m-d'],
                'datetime' => ['date'],
                'time' => ['regex:/^([01]\d|2[0-3]):[0-5]\d(:[0-5]\d)?$/'],
                'enum' => ['in:'.implode(',', $field['options'])],
                'relation' => ['integer', 'exists:'.$field['table'].',id'],
                'json' => ['array'],
                'file' => ['file', 'max:'.config('hrms.max_upload_kb'), 'mimes:'.config('hrms.upload_mimes')],
                default => [],
            }];
            if ($key === 'expense_items' && $field['name'] === 'amount') {
                // Worked out from the rate for per-kilometre categories; the hook insists on it for the rest.
                $r = array_map(fn ($x) => $x === 'required' ? 'nullable' : $x, $r);
            }
            if ($field['name'] === 'month' || str_ends_with($field['name'], '_month')) {
                $r[] = 'regex:/^\d{4}-(0[1-9]|1[0-2])$/';
            }
            $rules[$field['name']] = array_values(array_filter($r));
        }

        return $rules;
    }
}
