<?php

namespace App\Console\Commands;

use App\Domain\Kpi\LegacyKpiImporter;
use App\Support\Setting;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\Process\Process;

class ImportKpiSoftware extends Command
{
    protected $signature = 'kpi:import {--sql= : phpMyAdmin dump of the old KPI database} {--proof= : folder with the old public/Proof files} {--final : this is the cut-over run; later imports are refused so they cannot overwrite live HRMS entries} {--keep-staging : keep the staging copy of the old database}';

    protected $description = 'Bring people, logins, KPIs, daily entries, proofs and history across from the KPI software. Safe to run again.';

    public function handle(LegacyKpiImporter $importer): int
    {
        if (Setting::get('setup.kpi_cutover')) {
            $this->error('The final KPI import was already done on '.Setting::get('setup.kpi_cutover').'. HRMS is now the live system.');

            return self::FAILURE;
        }
        if ($sql = $this->option('sql')) {
            if (! is_readable($sql)) {
                $this->error("Cannot read $sql");

                return self::FAILURE;
            }
            $this->loadDump($sql);
        }
        $old = DB::connection('legacy_kpi');
        if (! $old->getSchemaBuilder()->hasTable('goal_records')) {
            $this->error('The legacy_kpi connection does not contain the KPI software tables. Pass --sql=/path/to/dump.sql or set LEGACY_KPI_DATABASE.');

            return self::FAILURE;
        }
        $importer->run($old, fn (string $step) => $this->line("  $step"));
        if ($folder = $this->option('proof')) {
            $this->copyProof($folder);
        }
        Setting::put('setup.kpi_imported_at', now()->toIso8601String());
        $this->option('final') && Setting::put('setup.kpi_cutover', now()->toDateString());
        $this->newLine();
        $this->table(['Imported', 'Count'], collect($importer->stats)->map(fn ($v, $k) => [$k, number_format($v)])->values()->all());
        foreach ($importer->warnings as $warning) {
            $this->warn("- $warning");
        }
        $this->info('Closed months keep the rating that was originally given; open months are scored by HRMS.');
        if ($sql && ! $this->option('keep-staging')) {
            DB::statement('DROP DATABASE IF EXISTS `'.$old->getDatabaseName().'`');
        }

        return self::SUCCESS;
    }

    private function loadDump(string $sql): void
    {
        $c = config('database.connections.legacy_kpi');
        if ($c['database'] === config('database.connections.'.config('database.default').'.database')) {
            $this->fail('LEGACY_KPI_DATABASE must not be the HRMS database.');
        }
        $this->line("  loading the dump into staging database {$c['database']}");
        DB::statement("DROP DATABASE IF EXISTS `{$c['database']}`");
        DB::statement("CREATE DATABASE `{$c['database']}` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
        $client = collect(['mariadb', 'mysql'])->first(fn ($b) => (new Process(['which', $b]))->run() === 0) ?? $this->fail('The mysql or mariadb command-line client is needed.');
        $process = new Process([$client, '-h', $c['host'], '-P', (string) $c['port'], '-u', $c['username'], $c['database']], env: ['MYSQL_PWD' => (string) $c['password']], input: fopen($sql, 'r'), timeout: 900);
        $process->mustRun();
        DB::purge('legacy_kpi');
    }

    private function copyProof(string $folder): void
    {
        $copied = 0;
        foreach (File::files($folder) as $file) {
            $target = 'kpi-proof/legacy/'.$file->getFilename();
            if (! Storage::disk('local')->exists($target)) {
                Storage::disk('local')->putFileAs('kpi-proof/legacy', $file->getPathname(), $file->getFilename());
                $copied++;
            }
        }
        $this->info("$copied proof files copied to private storage.");
    }
}
