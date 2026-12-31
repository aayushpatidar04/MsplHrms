<?php

namespace App\Domain\Payroll;

use App\Models\StatutoryRule;
use App\Support\Dec;
use Brick\Math\BigDecimal;
use Illuminate\Support\Collection;

/** Reads date-effective statutory tables. Nothing here contains a rate. */
class Statutory
{
    /** @var array<string, ?StatutoryRule> */
    private array $cache = [];

    /** @var array<int, StatutoryRule> */
    private array $used = [];

    public function rule(string $code, string $date, ?string $state = null): ?array
    {
        $key = "$code|$date|$state";
        if (! array_key_exists($key, $this->cache)) {
            $this->cache[$key] = StatutoryRule::query()->where('code', $code)->where('effective_from', '<=', $date)
                ->where(fn ($q) => $q->whereNull('effective_to')->orWhere('effective_to', '>=', $date))
                ->where(fn ($q) => $q->whereNull('state')->orWhere('state', $state))->orderByRaw('state is null')->orderByDesc('effective_from')->first();
        }
        $rule = $this->cache[$key];
        $rule && $this->used[$rule->id] = $rule;

        return $rule?->config;
    }

    /** @return Collection<int, StatutoryRule> rules touched since the last reset */
    public function used(): Collection
    {
        return collect($this->used);
    }

    /**
     * "Wages" under the labour codes: basic + DA + retaining allowance, plus whatever the excluded
     * components exceed the permitted share (50%) of total remuneration.
     */
    public function wages(BigDecimal $wageComponents, BigDecimal $gross, string $date): BigDecimal
    {
        $cap = $this->rule('WAGE_DEFINITION', $date)['max_excluded_percent'] ?? null;
        if ($cap === null) {
            return $wageComponents;
        }
        $excess = $gross->minus($wageComponents)->minus(Dec::percent($gross, (string) $cap));

        return $excess->isPositive() ? $wageComponents->plus($excess) : $wageComponents;
    }

    /** @return array{employee: string, eps: string, epf: string, edli: string, admin: string, base: string} */
    public function pf(BigDecimal $wages, string $date, bool $fullWages): array
    {
        $r = $this->rule('PF', $date);
        if (! $r) {
            return array_fill_keys(['employee', 'eps', 'epf', 'edli', 'admin', 'base'], '0.00');
        }
        $capped = Dec::min($wages, (string) $r['ceiling']);
        $base = $fullWages ? $wages : $capped;
        $employer = Dec::rupee(Dec::percent($base, (string) $r['employer_percent']));
        $eps = Dec::rupee(Dec::percent($capped, (string) $r['eps_percent']));

        return ['employee' => Dec::rupee(Dec::percent($base, (string) $r['employee_percent'])), 'eps' => $eps, 'epf' => Dec::round(Dec::of($employer)->minus($eps)),
            'edli' => Dec::rupee(Dec::percent($capped, (string) $r['edli_percent'])), 'admin' => Dec::rupee(Dec::percent($base, (string) $r['admin_percent'])), 'base' => Dec::round($base)];
    }

    /** @return array{employee: string, employer: string}|null null when above the ceiling */
    public function esic(BigDecimal $wages, BigDecimal $fullMonthWages, string $date, bool $disabled): ?array
    {
        $r = $this->rule('ESIC', $date);
        if (! $r || $fullMonthWages->isGreaterThan((string) ($disabled ? $r['ceiling_disabled'] : $r['ceiling']))) {
            return null;
        }

        return ['employee' => Dec::ceilRupee(Dec::percent($wages, (string) $r['employee_percent'])), 'employer' => Dec::ceilRupee(Dec::percent($wages, (string) $r['employer_percent']))];
    }

    public function professionalTax(BigDecimal $gross, string $state, ?string $gender, string $date): string
    {
        $r = $this->rule('PT', $date, $state);
        foreach ($r[$gender === 'female' && isset($r['slabs_female']) ? 'slabs_female' : 'slabs'] ?? [] as $slab) {
            if ($gross->isGreaterThanOrEqualTo((string) $slab['from']) && ($slab['to'] === null || $gross->isLessThanOrEqualTo((string) $slab['to']))) {
                return Dec::round((string) ((int) substr($date, 5, 2) === 2 && isset($slab['february']) ? $slab['february'] : $slab['amount']));
            }
        }

        return '0.00';
    }

    /** @return array{employee: string, employer: string} */
    public function lwf(string $state, string $date): array
    {
        $r = $this->rule('LWF', $date, $state);

        return $r && in_array((int) substr($date, 5, 2), $r['months'], true) ? ['employee' => Dec::round((string) $r['employee']), 'employer' => Dec::round((string) $r['employer'])] : ['employee' => '0.00', 'employer' => '0.00'];
    }

    /** Annual tax under the new regime table, with rebate, marginal relief at the rebate limit, and cess. */
    public function annualTax(BigDecimal $annualSalary, string $date): string
    {
        $r = $this->rule('TDS', $date);
        if (! $r) {
            return '0.00';
        }
        $income = Dec::max($annualSalary->minus((string) $r['standard_deduction']), 0);
        $tax = BigDecimal::zero();
        foreach ($r['slabs'] as $slab) {
            $upper = $slab['to'] === null ? $income : Dec::min($income, (string) $slab['to']);
            $part = $upper->minus((string) $slab['from']);
            if ($part->isPositive()) {
                $tax = $tax->plus(Dec::percent($part, (string) $slab['percent']));
            }
        }
        $limit = (string) $r['rebate_income_limit'];
        if ($income->isLessThanOrEqualTo($limit)) {
            $tax = Dec::max($tax->minus((string) $r['rebate_max']), 0);
        } else {
            $tax = Dec::min($tax, $income->minus($limit));
        }

        return Dec::round($tax->plus(Dec::percent($tax, (string) $r['cess_percent'])));
    }

    /** Gratuity for completed service; six months or more counts as a full year. */
    public function gratuity(BigDecimal $monthlyWages, int $months, string $date, bool $fixedTerm = false): string
    {
        $r = $this->rule('GRATUITY', $date);
        if (! $r || $months < ($fixedTerm ? $r['min_months_fixed_term'] : $r['min_months'])) {
            return '0.00';
        }
        $years = intdiv($months, 12) + ($months % 12 >= 6 ? 1 : 0);

        return Dec::rupee(Dec::min(Dec::div($monthlyWages->multipliedBy($r['days_per_year'])->multipliedBy($years), $r['month_days']), (string) $r['maximum']));
    }
}
