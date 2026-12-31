<?php

namespace App\Support;

use App\Models\Setting as SettingModel;
use Illuminate\Support\Facades\Cache;

/** Company policy values: branch override, then company value, then config/hrms.php default. */
final class Setting
{
    public static function get(string $path, ?int $companyId = null, ?int $branchId = null): mixed
    {
        $all = Cache::remember('hrms.settings', 600, fn () => SettingModel::query()->get(['company_id', 'branch_id', 'group', 'key', 'value'])
            ->mapWithKeys(fn ($s) => [($s->company_id ?? 0).'|'.($s->branch_id ?? 0).'|'.$s->group.'.'.$s->key => $s->value])->all());
        foreach ([[$companyId ?? 0, $branchId ?? 0], [$companyId ?? 0, 0], [0, 0]] as [$c, $b]) {
            if (array_key_exists("$c|$b|$path", $all)) {
                return $all["$c|$b|$path"];
            }
        }

        return config("hrms.settings.$path");
    }

    public static function put(string $path, mixed $value, ?int $companyId = null, ?int $branchId = null): void
    {
        [$group, $key] = explode('.', $path, 2);
        SettingModel::query()->updateOrCreate(['company_id' => $companyId, 'branch_id' => $branchId, 'group' => $group, 'key' => $key], ['value' => $value]);
        Cache::forget('hrms.settings');
    }
}
