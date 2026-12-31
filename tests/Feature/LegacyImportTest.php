<?php

namespace Tests\Feature;

use App\Domain\Kpi\LegacyKpiImporter;
use App\Models\Employee;
use App\Models\KpiSheet;
use App\Models\User;
use App\Support\Clock;
use App\Support\Setting;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/** A miniature copy of the old KPI database, including its known quirks. All people are fictional. */
class LegacyImportTest extends TestCase
{
    private function old(): ConnectionInterface
    {
        config(['database.connections.old' => ['driver' => 'sqlite', 'database' => ':memory:', 'prefix' => '']]);
        DB::purge('old');
        $s = Schema::connection('old');
        $s->create('departments', fn (Blueprint $t) => [$t->id(), $t->string('name'), $t->string('branch')->nullable()]);
        $s->create('users', fn (Blueprint $t) => [$t->id(), $t->string('name'), $t->string('email'), $t->string('phone'), $t->string('branch')->nullable(), $t->string('role'), $t->string('department')->nullable(), $t->string('password'), $t->timestamps()]);
        $s->create('parameters', fn (Blueprint $t) => [$t->id(), $t->text('name')]);
        $s->create('kpis', fn (Blueprint $t) => [$t->id(), $t->string('name'), $t->integer('department_id')]);
        $s->create('kpi_parameters', fn (Blueprint $t) => [$t->id(), $t->integer('kpi_id'), $t->integer('parameter_id')]);
        $s->create('decline_notes', fn (Blueprint $t) => [$t->id(), $t->integer('goal_id'), $t->string('date'), $t->text('note'), $t->string('status'), $t->timestamps()]);
        $s->create('goal_records', function (Blueprint $t) {
            $t->id();
            foreach (['user_id', 'department_id', 'kpi_id', 'parameter_id'] as $c) {
                $t->integer($c);
            }
            foreach (['goal', 'weightage', 'month', 'kpi_rating'] as $c) {
                $t->string($c)->nullable();
            }
            for ($d = 1; $d <= 31; $d++) {
                $t->string("goal_$d")->nullable();
                $t->text("proof_$d")->nullable();
                $t->string("approval_$d")->default('no');
            }
            $t->timestamps();
        });
        $old = DB::connection('old');
        $hash = password_hash('old-secret', PASSWORD_BCRYPT, ['cost' => 4]);
        $old->table('departments')->insert([['id' => 1, 'name' => 'Sales', 'branch' => 'Mumbai'], ['id' => 13, 'name' => 'AHD Sales', 'branch' => 'Ahmedabad']]);
        foreach ([[1, 'Head One', 'Branch Manager'], [2, 'Lead Two', 'Manager'], [3, 'Exec THREE', 'Employee'], [4, 'New Four', 'User']] as [$id, $name, $role]) {
            $old->table('users')->insert(['id' => $id, 'name' => $name, 'email' => "P$id@Example.com", 'phone' => '9000000000', 'branch' => 'Mumbai', 'role' => $role, 'department' => 'Sales', 'password' => $hash, 'created_at' => '2024-01-01 00:00:00']);
        }
        $old->table('parameters')->insert([['id' => 1, 'name' => 'Revenue'], ['id' => 2, 'name' => 'Visits']]);
        $old->table('kpis')->insert(['id' => 5, 'name' => 'Exec KPI', 'department_id' => 1]);
        $old->table('kpi_parameters')->insert([['kpi_id' => 5, 'parameter_id' => 1], ['kpi_id' => 5, 'parameter_id' => 2]]);
        $row = fn (array $r) => $old->table('goal_records')->insertGetId($r + ['user_id' => 3, 'department_id' => 1, 'kpi_id' => 5, 'goal' => '1,000', 'weightage' => '50', 'month' => '2024-06', 'kpi_rating' => '4.20']);
        $row(['parameter_id' => 1, 'goal_1' => '600', 'approval_1' => 'yes', 'goal_2' => '500', 'approval_2' => 'yes', 'proof_1' => '["a.pdf"]']);
        $visits = $row(['parameter_id' => 2, 'goal' => '10', 'goal_1' => '4', 'approval_1' => 'yes', 'goal_2' => '9', 'approval_2' => 'decline', 'proof_2' => 'https://drive.google.com/x']);
        $row(['parameter_id' => 2, 'goal' => '10', 'month' => '06/2024', 'goal_3' => '1', 'approval_3' => 'yes']);
        $old->table('decline_notes')->insert(['goal_id' => $visits, 'date' => '2024-06-2', 'note' => 'No photo', 'status' => 'unseen']);
        $row(['user_id' => 99, 'parameter_id' => 1]);
        $row(['parameter_id' => 1, 'month' => Clock::month(), 'goal_1' => '1000', 'approval_1' => 'no']);

        return $old;
    }

    public function test_import_keeps_people_passwords_history_and_quirks_and_can_be_repeated(): void
    {
        $old = $this->old();
        $first = app(LegacyKpiImporter::class);
        $first->run($old);
        $exec = Employee::query()->where('legacy_id', 3)->firstOrFail();
        $this->assertSame('Exec Three', $exec->full_name);
        $this->assertSame(2, Employee::query()->find($exec->reporting_manager_id)->legacy_id);
        $this->assertFalse(User::query()->where('legacy_id', 4)->value('is_active'), 'People never given a role in the old software cannot sign in.');
        $this->post('/login', ['email' => 'p3@example.com', 'password' => 'old-secret'])->assertRedirect('/');

        $closed = KpiSheet::query()->with('lines.kpiEntries')->where('month', '2024-06')->firstOrFail();
        // Revenue 1,100 of 1,000 is capped at 50; visits 4 + 1 (from the duplicate row) of 10 give 25.
        $this->assertSame(['75.00', '4.20', '4.20', 'locked'], [$closed->total_score, $closed->rating, $closed->legacy_rating, $closed->status]);
        $visits = $closed->lines->firstWhere('sequence', 2);
        $this->assertSame([1 => 'approved', 2 => 'declined', 3 => 'approved'], $visits->kpiEntries->sortBy('day')->pluck('status', 'day')->all());
        $this->assertSame('No photo', $visits->kpiEntries->firstWhere('day', 2)->decline_note);
        $this->assertSame('link', $visits->kpiEntries->firstWhere('day', 2)->proof[0]['type']);
        $this->assertSame('kpi-proof/legacy/a.pdf', $closed->lines->firstWhere('sequence', 1)->kpiEntries->firstWhere('day', 1)->proof[0]['path']);
        $this->assertSame('active', KpiSheet::query()->where('month', Clock::month())->value('status'));
        $this->assertSame(1, $first->stats['goal rows skipped (deleted user)']);

        $counts = fn () => [Employee::query()->count(), User::query()->count(), KpiSheet::query()->count(), DB::table('kpi_sheet_lines')->count(), DB::table('kpi_entries')->count()];
        $before = $counts();
        app(LegacyKpiImporter::class)->run($old);
        $this->assertSame($before, $counts());
    }

    public function test_import_is_refused_after_cut_over(): void
    {
        Setting::put('setup.kpi_cutover', '2027-01-01');
        $this->artisan('kpi:import')->assertFailed()->expectsOutputToContain('already done');
    }
}
