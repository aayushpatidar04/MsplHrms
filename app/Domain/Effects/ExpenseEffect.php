<?php

namespace App\Domain\Effects;

use App\Models\ExpenseAdvance;
use App\Models\ExpenseItem;
use App\Models\ExpenseLimit;
use App\Models\WorkflowInstance;
use App\Support\BusinessRuleException;
use App\Support\Clock;
use App\Support\Dec;
use App\Support\Setting;
use Illuminate\Database\Eloquent\Model;

class ExpenseEffect extends SimpleEffect
{
    public function submitting(Model $claim): array
    {
        $items = $claim->expenseItems()->with('expenseCategory.expenseLimits')->get();
        if ($items->isEmpty()) {
            throw new BusinessRuleException('Add at least one expense item before submitting.', 'EXPENSE_EMPTY');
        }
        $oldest = Clock::now()->subDays((int) Setting::get('expenses.max_claim_age_days', $claim->employee->company_id))->toDateString();
        foreach ($items as $item) {
            $category = $item->expenseCategory;
            $label = "$category->name, {$item->expense_date->format('d/m/Y')}";
            if ($item->expense_date->toDateString() < $oldest || $item->expense_date->toDateString() > Clock::today()) {
                throw new BusinessRuleException("$label is outside the period in which expenses can be claimed.", 'EXPENSE_DATE');
            }
            if ($category->requires_receipt && ! $item->receipt_path && Dec::of($item->amount)->isGreaterThan($category->receipt_above)) {
                throw new BusinessRuleException("Attach the receipt for $label.", 'EXPENSE_RECEIPT');
            }
            $duplicate = ExpenseItem::query()->where('fingerprint', $item->fingerprint)->whereKeyNot($item->id)->whereHas('expenseClaim', fn ($q) => $q->whereNotIn('status', ['rejected', 'cancelled']))->first();
            if ($duplicate) {
                throw new BusinessRuleException("$label for ₹$item->amount was already claimed in claim #$duplicate->expense_claim_id.", 'EXPENSE_DUPLICATE');
            }
            $limit = $category->expenseLimits->first(fn (ExpenseLimit $l) => $l->grade_id === $claim->employee->grade_id) ?? $category->expenseLimits->firstWhere('grade_id', null);
            if ($limit?->per_claim_limit !== null && Dec::of($item->amount)->isGreaterThan($limit->per_claim_limit)) {
                throw new BusinessRuleException("$label exceeds your limit of ₹$limit->per_claim_limit.", 'EXPENSE_LIMIT');
            }
            if ($limit?->monthly_limit !== null) {
                $month = $item->expense_date->format('Y-m');
                $spent = Dec::sum(ExpenseItem::query()->where('expense_category_id', $category->id)->whereRaw("date_format(expense_date, '%Y-%m') = ?", [$month])
                    ->whereHas('expenseClaim', fn ($q) => $q->where('employee_id', $claim->employee_id)->where(fn ($q) => $q->whereIn('status', ['pending_approval', 'approved'])->orWhere('id', $claim->id)))->pluck('amount'));
                if ($spent->isGreaterThan($limit->monthly_limit)) {
                    throw new BusinessRuleException("$category->name exceeds your monthly limit of ₹$limit->monthly_limit.", 'EXPENSE_LIMIT');
                }
            }
        }
        $total = Dec::round(Dec::sum($items->pluck('amount')));
        $claim->forceFill(['total_amount' => $total])->save();

        return ['title' => "Expense: $claim->title (₹$total)", 'amount' => $total];
    }

    /** Oldest open advances are settled against the claim first. */
    public function approved(Model $claim, WorkflowInstance $instance): void
    {
        $left = Dec::of($claim->total_amount);
        $adjusted = Dec::of(0);
        foreach (ExpenseAdvance::query()->where('employee_id', $claim->employee_id)->where('status', 'approved')->whereNotNull('paid_at')->whereColumn('settled_amount', '<', 'amount')->orderBy('id')->lockForUpdate()->get() as $advance) {
            $use = Dec::min(Dec::of($advance->amount)->minus($advance->settled_amount), $left);
            $advance->update(['settled_amount' => Dec::round(Dec::of($advance->settled_amount)->plus($use))]);
            $left = $left->minus($use);
            $adjusted = $adjusted->plus($use);
        }
        $claim->forceFill(['approved_amount' => $claim->total_amount, 'advance_adjusted' => Dec::round($adjusted), 'payment_status' => $left->isZero() ? 'paid' : 'unpaid', 'paid_at' => $left->isZero() ? now() : null])->save();
    }
}
