<?php

namespace Database\Factories;

use App\Models\Branch;
use App\Models\Company;
use App\Models\Department;
use App\Models\Employee;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<Employee> */
class EmployeeFactory extends Factory
{
    protected $model = Employee::class;

    public function definition(): array
    {
        return ['company_id' => fn () => Company::query()->value('id'), 'branch_id' => fn () => Branch::query()->where('code', 'MUM')->value('id'), 'department_id' => fn () => Department::query()->where('code', 'SAL')->value('id'),
            'employee_code' => 'T'.fake()->unique()->numerify('#####'), 'first_name' => fake()->firstName(), 'last_name' => fake()->lastName(), 'gender' => 'male', 'joining_date' => '2022-04-01', 'status' => 'confirmed', 'hierarchy_level' => 4, 'employment_category' => 'office'];
    }
}
