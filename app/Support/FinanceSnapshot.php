<?php

namespace App\Support;

use App\Models\Account;
use App\Models\DailySalesLog;
use App\Models\Employee;
use App\Models\EmployeeSalary;
use App\Models\Expense;
use App\Models\ExpenseCategory;
use App\Models\InventoryItem;
use App\Models\InventoryPurchase;
use App\Models\Job;
use App\Models\Payment;
use App\Models\RecurringExpense;
use Carbon\Carbon;
use Carbon\CarbonPeriod;

/**
 * Read-only finance snapshot: every money figure in the system for a date range, in one array.
 *
 * Used by GET /api/finance/snapshot (read-only token) and GET /reports/finance-snapshot (admin, manager).
 * It only reads. Nothing here creates, updates or deletes.
 *
 * Money rules used here (they differ from the older P&L page, on purpose):
 *  - Revenue is shown both with GST and without GST. Profit uses revenue WITHOUT GST.
 *  - An inventory purchase recorded through an expense is counted once, not twice.
 *  - Payroll is listed on its own, because payroll runs do not create expense rows.
 */
class FinanceSnapshot
{
    /** Units as used on jobs and expenses. Sales logs call Micro Cool "cool"; jobs and expenses call it "ac". */
    public const UNITS = ['moto', 'ac', 'it', 'easyfix', 'shared'];

    private const LIST_LIMIT = 2000;

    public static function build(Carbon $from, Carbon $to): array
    {
        $from = $from->copy()->startOfDay();
        $to = $to->copy()->endOfDay();

        $sales = self::sales($from, $to);
        $payments = self::payments($from, $to);
        $expenses = self::expenses($from, $to);
        $payroll = self::payroll($from, $to);
        $inventory = self::inventory();
        $salesLogs = self::salesLogs($from, $to);
        $receivables = self::receivables();

        return [
            'generated_at' => now()->toIso8601String(),
            'period' => ['from' => $from->toDateString(), 'to' => $to->toDateString()],
            'units' => Expense::getBusinessUnits(),
            'profit_and_loss' => self::profitAndLoss($sales, $expenses, $payroll),
            'sales' => $sales,
            'payments_received' => $payments,
            'daily' => self::daily($from, $to),
            'sales_logs' => $salesLogs,
            'expenses' => $expenses,
            'payroll' => $payroll,
            'recurring_expenses' => self::recurring(),
            'receivables' => $receivables,
            'payables' => self::payables(),
            'inventory' => $inventory,
            'accounts' => self::accounts(),
            'warnings' => self::warnings($sales, $expenses, $payroll, $inventory, $salesLogs, $receivables),
        ];
    }

    // ---------------------------------------------------------------- sales

    /** Completed jobs in the period (same rule as the P&L page: completed_at, or job_date when completed_at is empty). */
    private static function sales(Carbon $from, Carbon $to): array
    {
        $jobs = Job::query()
            ->where('status', Job::STATUS_COMPLETED)
            ->where(function ($query) use ($from, $to) {
                $query->whereBetween('completed_at', [$from, $to])
                    ->orWhere(function ($q) use ($from, $to) {
                        $q->whereNull('completed_at')
                            ->whereBetween('job_date', [$from->toDateString(), $to->toDateString()]);
                    });
            })
            ->get(['id', 'job_type', 'total_amount', 'gst_amount', 'discount', 'labour_total', 'parts_total', 'travel_charges', 'payment_status', 'completed_at']);

        $byUnit = [];
        foreach (self::UNITS as $unit) {
            $rows = $jobs->where('job_type', $unit);
            if ($unit === 'shared' && $rows->isEmpty()) {
                continue;
            }
            $total = (float) $rows->sum('total_amount');
            $gst = (float) $rows->sum('gst_amount');
            $byUnit[$unit] = [
                'completed_jobs' => $rows->count(),
                'total_including_gst' => round($total, 2),
                'gst_charged' => round($gst, 2),
                'revenue_excluding_gst' => round($total - $gst, 2),
                'labour' => round((float) $rows->sum('labour_total'), 2),
                'parts' => round((float) $rows->sum('parts_total'), 2),
                'travel' => round((float) $rows->sum('travel_charges'), 2),
                'discounts' => round((float) $rows->sum('discount'), 2),
                'jobs_not_fully_paid' => $rows->where('payment_status', '!=', 'paid')->count(),
            ];
        }

        $otherTypes = $jobs->whereNotIn('job_type', self::UNITS);

        return [
            'basis' => 'Completed jobs, by completion date. Profit uses revenue_excluding_gst.',
            'by_unit' => $byUnit,
            'total_including_gst' => round((float) $jobs->sum('total_amount'), 2),
            'total_gst_charged' => round((float) $jobs->sum('gst_amount'), 2),
            'total_revenue_excluding_gst' => round((float) $jobs->sum('total_amount') - (float) $jobs->sum('gst_amount'), 2),
            'completed_jobs_without_completion_date' => $jobs->whereNull('completed_at')->count(),
            'jobs_with_unknown_type' => $otherTypes->count(),
        ];
    }

    /** Money actually received in the period, by the date the payment was recorded. */
    private static function payments(Carbon $from, Carbon $to): array
    {
        $rows = Payment::query()
            ->join('jobs', 'payments.job_id', '=', 'jobs.id')
            ->whereBetween('payments.created_at', [$from, $to])
            ->get(['payments.amount', 'payments.method', 'payments.status', 'jobs.job_type']);

        $byUnit = [];
        foreach ($rows->groupBy('job_type') as $unit => $group) {
            $byUnit[$unit ?: 'unknown'] = round((float) $group->sum('amount'), 2);
        }
        $byMethod = [];
        foreach ($rows->groupBy('method') as $method => $group) {
            $byMethod[$method ?: 'unknown'] = round((float) $group->sum('amount'), 2);
        }

        return [
            'basis' => 'Payments recorded in the period (cash basis, includes GST).',
            'total' => round((float) $rows->sum('amount'), 2),
            'count' => $rows->count(),
            'by_unit' => $byUnit,
            'by_method' => $byMethod,
            'not_completed_status_total' => round((float) $rows->where('status', '!=', 'completed')->sum('amount'), 2),
        ];
    }

    /** One row per day: jobs dated that day (not cancelled) and expenses that day, per unit. */
    private static function daily(Carbon $from, Carbon $to): array
    {
        $jobs = Job::query()
            ->where('status', '!=', Job::STATUS_CANCELLED)
            ->where('total_amount', '>', 0)
            ->whereBetween('job_date', [$from->toDateString(), $to->toDateString()])
            ->get(['job_date', 'job_type', 'total_amount', 'gst_amount']);

        $expenses = Expense::query()
            ->whereBetween('incurred_at', [$from->toDateString(), $to->toDateString()])
            ->get(['incurred_at', 'business_unit', 'amount']);

        $jobsByDay = $jobs->groupBy(fn ($j) => optional($j->job_date)->toDateString());
        $expensesByDay = $expenses->groupBy(fn ($e) => optional($e->incurred_at)->toDateString());

        $days = [];
        foreach (CarbonPeriod::create($from->copy()->startOfDay(), $to->copy()->startOfDay()) as $day) {
            $key = $day->toDateString();
            $dayJobs = $jobsByDay->get($key, collect());
            $dayExpenses = $expensesByDay->get($key, collect());

            $row = [
                'date' => $key,
                'day' => $day->format('D'),
                'jobs' => $dayJobs->count(),
                'sales_including_gst' => round((float) $dayJobs->sum('total_amount'), 2),
                'sales_excluding_gst' => round((float) $dayJobs->sum('total_amount') - (float) $dayJobs->sum('gst_amount'), 2),
                'expenses' => round((float) $dayExpenses->sum('amount'), 2),
                'sales_by_unit' => [],
            ];
            foreach ($dayJobs->groupBy('job_type') as $unit => $group) {
                $row['sales_by_unit'][$unit ?: 'unknown'] = round((float) $group->sum('total_amount') - (float) $group->sum('gst_amount'), 2);
            }
            $days[] = $row;
        }

        return $days;
    }

    /** Daily sales logs: which days were entered, which are still drafts, which days are missing. */
    private static function salesLogs(Carbon $from, Carbon $to): array
    {
        $logs = DailySalesLog::query()
            ->whereBetween('date', [$from->toDateString(), $to->toDateString()])
            ->get(['id', 'date', 'business_unit', 'status']);

        $submitted = ['submitted', DailySalesLog::STATUS_INVOICED, DailySalesLog::STATUS_PARTIAL_PAID, DailySalesLog::STATUS_PAID];
        $lastDay = $to->copy()->startOfDay()->min(now()->startOfDay());

        $out = [];
        foreach (['moto', 'cool'] as $unit) {
            $unitLogs = $logs->where('business_unit', $unit);
            $daysWithSales = $unitLogs->whereIn('status', $submitted)
                ->map(fn ($l) => optional($l->date)->toDateString())->unique()->values()->all();

            $missing = [];
            if ($lastDay->gte($from)) {
                foreach (CarbonPeriod::create($from->copy()->startOfDay(), $lastDay) as $day) {
                    if ($day->isFriday()) {
                        continue; // closed
                    }
                    if (! in_array($day->toDateString(), $daysWithSales, true)) {
                        $missing[] = $day->toDateString();
                    }
                }
            }

            $out[$unit] = [
                'logs' => $unitLogs->count(),
                'drafts_not_submitted' => $unitLogs->where('status', DailySalesLog::STATUS_DRAFT)->count(),
                'quotations_open' => $unitLogs->where('status', DailySalesLog::STATUS_QUOTATION)->count(),
                'days_with_sales' => count($daysWithSales),
                'working_days_without_sales' => $missing,
            ];
        }

        return $out;
    }

    // ------------------------------------------------------------- expenses

    private static function expenses(Carbon $from, Carbon $to): array
    {
        $rows = Expense::query()
            ->with(['category:id,name,type', 'vendorEntity:id,name'])
            ->withCount('inventoryPurchases')
            ->whereBetween('incurred_at', [$from->toDateString(), $to->toDateString()])
            ->orderBy('incurred_at')->orderBy('id')
            ->get();

        // Net of GST where a subtotal was recorded (same rule as the P&L page).
        $net = fn (Expense $e) => (float) ((float) $e->subtotal_amount > 0 ? $e->subtotal_amount : $e->amount);
        $type = fn (Expense $e) => $e->category?->type ?? 'uncategorised';

        $byUnit = [];
        foreach ($rows->groupBy(fn ($e) => $e->business_unit ?: 'unknown') as $unit => $group) {
            $byUnit[$unit] = [
                'cost_of_sales' => round($group->filter(fn ($e) => $type($e) === ExpenseCategory::TYPE_COGS)->sum($net), 2),
                'operating' => round($group->filter(fn ($e) => $type($e) === ExpenseCategory::TYPE_OPERATING)->sum($net), 2),
                'other' => round($group->filter(fn ($e) => ! in_array($type($e), [ExpenseCategory::TYPE_COGS, ExpenseCategory::TYPE_OPERATING], true))->sum($net), 2),
                'total_excluding_gst' => round($group->sum($net), 2),
                'total_paid_out' => round((float) $group->sum('amount'), 2),
            ];
        }

        $byCategory = [];
        foreach ($rows->groupBy(fn ($e) => $e->category?->name ?? 'Uncategorised') as $name => $group) {
            $byCategory[] = [
                'category' => $name,
                'type' => $type($group->first()),
                'count' => $group->count(),
                'total_excluding_gst' => round($group->sum($net), 2),
            ];
        }
        usort($byCategory, fn ($a, $b) => $b['total_excluding_gst'] <=> $a['total_excluding_gst']);

        // Stock bought directly (no expense row) still has to be counted as a cost.
        $purchases = InventoryPurchase::query()
            ->whereBetween('purchased_at', [$from->toDateString(), $to->toDateString()])
            ->get(['expense_id', 'business_unit', 'total_cost']);
        $standalone = $purchases->whereNull('expense_id');
        $standaloneByUnit = [];
        foreach ($standalone->groupBy(fn ($p) => $p->business_unit ?: 'unknown') as $unit => $group) {
            $standaloneByUnit[$unit] = round((float) $group->sum('total_cost'), 2);
        }

        $list = $rows->take(self::LIST_LIMIT)->map(fn (Expense $e) => [
            'id' => $e->id,
            'date' => optional($e->incurred_at)->toDateString(),
            'unit' => $e->business_unit,
            'category' => $e->category?->name,
            'type' => $type($e),
            'vendor' => $e->vendorEntity?->name ?? $e->vendor,
            'amount' => (float) $e->amount,
            'amount_excluding_gst' => round($net($e), 2),
            'gst' => (float) $e->gst_amount,
            'paid' => (bool) $e->is_paid,
            'has_stock_purchase' => $e->inventory_purchases_count > 0,
            'reference' => $e->reference,
            'notes' => $e->notes,
        ])->values()->all();

        return [
            'basis' => 'Expenses by the date incurred. Amounts exclude GST where a subtotal was recorded.',
            'count' => $rows->count(),
            'total_excluding_gst' => round($rows->sum($net), 2),
            'total_paid_out' => round((float) $rows->sum('amount'), 2),
            'unpaid_total' => round((float) $rows->where('is_paid', false)->sum('amount'), 2),
            'by_unit' => $byUnit,
            'by_category' => $byCategory,
            'stock_purchases' => [
                'total' => round((float) $purchases->sum('total_cost'), 2),
                'recorded_through_an_expense' => round((float) $purchases->whereNotNull('expense_id')->sum('total_cost'), 2),
                'recorded_without_an_expense' => round((float) $standalone->sum('total_cost'), 2),
                'without_an_expense_by_unit' => $standaloneByUnit,
            ],
            'list_truncated' => $rows->count() > self::LIST_LIMIT,
            'list' => $list,
        ];
    }

    private static function payables(): array
    {
        $rows = Expense::query()
            ->with(['category:id,name', 'vendorEntity:id,name'])
            ->where('is_paid', false)
            ->orderBy('due_date')->orderBy('incurred_at')
            ->limit(self::LIST_LIMIT)
            ->get();

        return [
            'total' => round((float) $rows->sum('amount'), 2),
            'count' => $rows->count(),
            'list' => $rows->map(fn (Expense $e) => [
                'id' => $e->id,
                'date' => optional($e->incurred_at)->toDateString(),
                'due_date' => optional($e->due_date)->toDateString(),
                'unit' => $e->business_unit,
                'category' => $e->category?->name,
                'vendor' => $e->vendorEntity?->name ?? $e->vendor,
                'amount' => (float) $e->amount,
            ])->all(),
        ];
    }

    private static function recurring(): array
    {
        $rows = RecurringExpense::query()->with('category:id,name')->orderBy('name')->get();
        $monthly = fn (RecurringExpense $r) => $r->frequency === 'weekly' ? (float) $r->amount * 52 / 12 : (float) $r->amount;

        return [
            'active_monthly_total' => round($rows->where('is_active', true)->sum($monthly), 2),
            'list' => $rows->map(fn (RecurringExpense $r) => [
                'name' => $r->name,
                'unit' => $r->business_unit,
                'category' => $r->category?->name,
                'amount' => (float) $r->amount,
                'frequency' => $r->frequency,
                'monthly_equivalent' => round($monthly($r), 2),
                'active' => (bool) $r->is_active,
                'next_due' => optional($r->next_due_at)->toDateString(),
                'last_generated' => optional($r->last_generated_at)->toDateString(),
            ])->all(),
        ];
    }

    // -------------------------------------------------------------- payroll

    private static function payroll(Carbon $from, Carbon $to): array
    {
        $months = [];
        $cursor = $from->copy()->startOfMonth();
        while ($cursor->lte($to)) {
            $months[] = ['year' => $cursor->year, 'month' => $cursor->month];
            $cursor->addMonth();
        }

        $rows = EmployeeSalary::query()
            ->with('employee:id,name,company,position,status')
            ->where(function ($q) use ($months) {
                foreach ($months as $m) {
                    $q->orWhere(fn ($w) => $w->where('year', $m['year'])->where('month', $m['month']));
                }
            })
            ->orderBy('year')->orderBy('month')
            ->get();

        $byMonth = [];
        foreach ($months as $m) {
            $run = $rows->where('year', $m['year'])->where('month', $m['month']);
            $byMonth[] = [
                'year' => $m['year'],
                'month' => $m['month'],
                'payroll_run' => $run->isNotEmpty(),
                'employees' => $run->count(),
                'gross' => round((float) $run->sum('gross_salary'), 2),
                'deductions' => round((float) $run->sum('total_deductions'), 2),
                'net' => round((float) $run->sum('net_salary'), 2),
                'paid' => round((float) $run->where('status', 'paid')->sum('net_salary'), 2),
                'pending' => round((float) $run->where('status', '!=', 'paid')->sum('net_salary'), 2),
            ];
        }

        $active = Employee::query()->where('status', 'active')->get(['id', 'name', 'company', 'position', 'basic_salary']);

        return [
            'basis' => 'Payroll runs for the months in the period. Payroll does not create expense rows.',
            'total_gross' => round((float) $rows->sum('gross_salary'), 2),
            'total_net' => round((float) $rows->sum('net_salary'), 2),
            'by_month' => $byMonth,
            'list' => $rows->map(fn (EmployeeSalary $s) => [
                'employee' => $s->employee?->name,
                'company' => $s->employee?->company,
                'year' => $s->year,
                'month' => $s->month,
                'basic' => (float) $s->basic_salary,
                'allowances' => (float) $s->allowances,
                'bonuses' => (float) $s->bonuses,
                'overtime' => (float) $s->overtime,
                'gross' => (float) $s->gross_salary,
                'deductions' => (float) $s->total_deductions,
                'net' => (float) $s->net_salary,
                'status' => $s->status,
                'payment_date' => optional($s->payment_date)->toDateString(),
            ])->all(),
            'active_employees' => [
                'count' => $active->count(),
                'monthly_basic_salary_total' => round((float) $active->sum('basic_salary'), 2),
                'list' => $active->map(fn (Employee $e) => [
                    'name' => $e->name,
                    'company' => $e->company,
                    'position' => $e->position,
                    'basic_salary' => (float) $e->basic_salary,
                ])->all(),
            ],
        ];
    }

    // ---------------------------------------------------- receivables, stock

    /** Completed or invoiced jobs that are not fully paid (all dates, not only the period). */
    private static function receivables(): array
    {
        $jobs = Job::query()
            ->withSum('payments', 'amount')
            ->where('status', '!=', Job::STATUS_CANCELLED)
            ->where('total_amount', '>', 0)
            ->where(function ($q) {
                $q->where('status', Job::STATUS_COMPLETED)->orWhereNotNull('invoiced_at');
            })
            ->where(function ($q) {
                $q->whereNull('payment_status')->orWhere('payment_status', '!=', 'paid');
            })
            ->orderBy('job_date')
            ->limit(self::LIST_LIMIT)
            ->get(['id', 'job_date', 'due_date', 'job_type', 'customer_name', 'customer_phone', 'title', 'total_amount', 'payment_status', 'status']);

        $list = $jobs->map(function (Job $j) {
            $paid = (float) $j->payments_sum_amount;

            return [
                'job_id' => $j->id,
                'date' => optional($j->job_date)->toDateString(),
                'due_date' => optional($j->due_date)->toDateString(),
                'unit' => $j->job_type,
                'customer' => $j->customer_name,
                'phone' => $j->customer_phone,
                'title' => $j->title,
                'total' => (float) $j->total_amount,
                'paid' => round($paid, 2),
                'balance' => round(max(0, (float) $j->total_amount - $paid), 2),
                'days_old' => $j->job_date ? (int) $j->job_date->diffInDays(now()) : null,
            ];
        })->filter(fn ($r) => $r['balance'] > 0)->values();

        return [
            'basis' => 'All completed or invoiced jobs with money still owed, any date.',
            'total' => round((float) $list->sum('balance'), 2),
            'count' => $list->count(),
            'older_than_30_days' => round((float) $list->filter(fn ($r) => ($r['days_old'] ?? 0) > 30)->sum('balance'), 2),
            'list' => $list->all(),
        ];
    }

    private static function inventory(): array
    {
        $items = InventoryItem::query()->where('is_service', false)->where('is_active', true)
            ->get(['id', 'name', 'sku', 'category', 'quantity', 'cost_price', 'sell_price', 'low_stock_limit']);

        $value = fn (InventoryItem $i) => max(0, (float) $i->quantity) * (float) $i->cost_price;

        $byCategory = [];
        foreach ($items->groupBy(fn ($i) => $i->category ?: 'unknown') as $cat => $group) {
            $byCategory[$cat] = ['items' => $group->count(), 'stock_value_at_cost' => round($group->sum($value), 2)];
        }

        $problem = fn (InventoryItem $i) => [
            'id' => $i->id, 'name' => $i->name, 'category' => $i->category,
            'quantity' => (float) $i->quantity, 'cost_price' => (float) $i->cost_price, 'sell_price' => (float) $i->sell_price,
        ];

        $negative = $items->filter(fn ($i) => (float) $i->quantity < 0);
        $noCost = $items->filter(fn ($i) => (float) $i->cost_price <= 0);
        $belowCost = $items->filter(fn ($i) => (float) $i->cost_price > 0 && (float) $i->sell_price > 0 && (float) $i->sell_price < (float) $i->cost_price);
        $low = $items->filter(fn ($i) => (float) $i->low_stock_limit > 0 && (float) $i->quantity <= (float) $i->low_stock_limit);

        return [
            'active_stock_items' => $items->count(),
            'stock_value_at_cost' => round($items->sum($value), 2),
            'by_category' => $byCategory,
            'negative_quantity' => ['count' => $negative->count(), 'list' => $negative->take(200)->map($problem)->values()->all()],
            'no_cost_price' => ['count' => $noCost->count(), 'list' => $noCost->take(200)->map($problem)->values()->all()],
            'selling_below_cost' => ['count' => $belowCost->count(), 'list' => $belowCost->take(200)->map($problem)->values()->all()],
            'low_stock' => ['count' => $low->count(), 'list' => $low->take(200)->map($problem)->values()->all()],
        ];
    }

    private static function accounts(): array
    {
        $rows = Account::query()->orderBy('name')->get();

        return [
            'total_active_balance' => round((float) $rows->where('is_active', true)->sum('balance'), 2),
            'list' => $rows->map(fn (Account $a) => [
                'name' => $a->name,
                'type' => $a->type,
                'balance' => (float) $a->balance,
                'active' => (bool) $a->is_active,
                'petty_cash' => (bool) ($a->is_petty_cash ?? false),
            ])->all(),
        ];
    }

    // ------------------------------------------------------ profit and loss

    private static function profitAndLoss(array $sales, array $expenses, array $payroll): array
    {
        $byUnit = [];
        $units = array_unique(array_merge(array_keys($sales['by_unit']), array_keys($expenses['by_unit']), array_keys($expenses['stock_purchases']['without_an_expense_by_unit'])));

        foreach ($units as $unit) {
            $revenue = (float) ($sales['by_unit'][$unit]['revenue_excluding_gst'] ?? 0);
            $cogs = (float) ($expenses['by_unit'][$unit]['cost_of_sales'] ?? 0)
                + (float) ($expenses['stock_purchases']['without_an_expense_by_unit'][$unit] ?? 0);
            $operating = (float) ($expenses['by_unit'][$unit]['operating'] ?? 0);
            $other = (float) ($expenses['by_unit'][$unit]['other'] ?? 0);

            $byUnit[$unit] = [
                'revenue_excluding_gst' => round($revenue, 2),
                'cost_of_sales' => round($cogs, 2),
                'gross_profit' => round($revenue - $cogs, 2),
                'gross_margin' => $revenue > 0 ? round(($revenue - $cogs) / $revenue, 4) : null,
                'operating_expenses' => round($operating, 2),
                'other_expenses' => round($other, 2),
                'profit_before_payroll' => round($revenue - $cogs - $operating - $other, 2),
            ];
        }

        $sum = fn (string $key) => round(array_sum(array_column($byUnit, $key)), 2);
        $profitBeforePayroll = $sum('profit_before_payroll');

        return [
            'basis' => 'Revenue without GST. Cost of sales = cost-of-sales expenses plus stock bought without an expense row. Payroll is taken off at the end because payroll runs are not stored as expenses; if salaries are also entered as expenses they are already inside operating_expenses.',
            'by_unit' => $byUnit,
            'revenue_excluding_gst' => $sum('revenue_excluding_gst'),
            'cost_of_sales' => $sum('cost_of_sales'),
            'gross_profit' => $sum('gross_profit'),
            'operating_expenses' => $sum('operating_expenses'),
            'other_expenses' => $sum('other_expenses'),
            'profit_before_payroll' => $profitBeforePayroll,
            'payroll_gross' => (float) $payroll['total_gross'],
            'profit_after_payroll' => round($profitBeforePayroll - (float) $payroll['total_gross'], 2),
        ];
    }

    // ------------------------------------------------------------- warnings

    /** Plain-language list of things that make the numbers above incomplete or unreliable. */
    private static function warnings(array $sales, array $expenses, array $payroll, array $inventory, array $salesLogs, array $receivables): array
    {
        $w = [];

        foreach ($salesLogs as $unit => $info) {
            $n = count($info['working_days_without_sales']);
            if ($n > 0) {
                $w[] = "Sales ({$unit}): {$n} working day(s) with no submitted sales in this period.";
            }
            if ($info['drafts_not_submitted'] > 0) {
                $w[] = "Sales ({$unit}): {$info['drafts_not_submitted']} draft sales log(s) not submitted, so they are not counted as sales.";
            }
        }
        if ($sales['completed_jobs_without_completion_date'] > 0) {
            $w[] = "{$sales['completed_jobs_without_completion_date']} completed job(s) have no completion date; they are placed by job date instead.";
        }
        if ($sales['jobs_with_unknown_type'] > 0) {
            $w[] = "{$sales['jobs_with_unknown_type']} completed job(s) have a business type that is not moto, ac, it or easyfix.";
        }
        foreach ($payroll['by_month'] as $m) {
            if (! $m['payroll_run']) {
                $w[] = sprintf('Payroll: no payroll run recorded for %04d-%02d, so salaries are missing from profit for that month.', $m['year'], $m['month']);
            }
        }
        foreach ($expenses['by_category'] as $c) {
            if (! in_array($c['type'], [ExpenseCategory::TYPE_COGS, ExpenseCategory::TYPE_OPERATING], true)) {
                $w[] = "Expenses: category \"{$c['category']}\" is type \"{$c['type']}\" ({$c['total_excluding_gst']} in this period). The older P&L page leaves these out.";
            }
        }
        if (isset($expenses['by_unit']['unknown'])) {
            $w[] = 'Expenses: some expenses have no business unit.';
        }
        if ($expenses['count'] === 0) {
            $w[] = 'Expenses: none recorded in this period. Rent, bills and stock purchases are probably missing.';
        }
        if ($inventory['negative_quantity']['count'] > 0) {
            $w[] = "Inventory: {$inventory['negative_quantity']['count']} item(s) have a negative quantity (sold without stock being added).";
        }
        if ($inventory['no_cost_price']['count'] > 0) {
            $w[] = "Inventory: {$inventory['no_cost_price']['count']} item(s) have no cost price, so stock value and margins are understated.";
        }
        if ($receivables['older_than_30_days'] > 0) {
            $w[] = "Receivables: {$receivables['older_than_30_days']} is owed on jobs older than 30 days.";
        }

        return $w;
    }
}
