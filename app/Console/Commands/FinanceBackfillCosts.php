<?php

namespace App\Console\Commands;

use App\Models\Expense;
use App\Models\ExpenseCategory;
use Carbon\Carbon;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Record the fixed monthly costs that were never entered: accommodation rent, staff food,
 * bills and the part of salaries that is missing.
 *
 *   php artisan finance:backfill-costs            Show what would be recorded (writes nothing)
 *   php artisan finance:backfill-costs --commit   Record it
 *
 * Rows are plain expenses with no account, so no account balance changes.
 * Food, bills and salaries are topped up to the monthly figure: whatever is already recorded
 * in those categories for the month is taken off first, so nothing is counted twice.
 * Safe to run again: each row has a BACKFILL reference and is skipped if it already exists.
 */
class FinanceBackfillCosts extends Command
{
    protected $signature = 'finance:backfill-costs
        {--commit : Write the rows (without this it only shows them)}
        {--months=2026-10,2026-11,2026-12 : Months to fill, comma separated}';

    protected $description = 'Record missing rent, staff food, bills and salaries as expenses for past months';

    /** Monthly figures given by the owner on 12 Dec 2026. */
    private const FIXED = [
        ['key' => 'RENT-MALE', 'label' => 'Malé garage accommodation rent', 'category' => 'Rent', 'unit' => Expense::UNIT_MOTO, 'amount' => 25000],
        ['key' => 'RENT-HULHUMALE', 'label' => 'Hulhumalé accommodation rent', 'category' => 'Rent', 'unit' => Expense::UNIT_SHARED, 'amount' => 15000],
    ];

    private const TOP_UPS = [
        ['key' => 'FOOD', 'label' => 'Staff food money (8 staff x 1,500)', 'category' => 'Food', 'target' => 12000, 'match' => '/food/i', 'month_end' => false],
        ['key' => 'BILLS', 'label' => 'Electricity, water, internet and phone bills', 'category' => 'Bills', 'target' => 8000, 'match' => '/water|internet|electric|phone|bill/i', 'month_end' => true],
        ['key' => 'SALARY', 'label' => 'Staff salaries not yet recorded', 'category' => 'Salary', 'target' => 71500, 'match' => '/salar|payroll|wage/i', 'month_end' => true],
    ];

    public function handle(): int
    {
        $months = array_filter(array_map('trim', explode(',', (string) $this->option('months'))));
        $rows = [];

        foreach ($months as $month) {
            if (! preg_match('/^\d{4}-\d{2}$/', $month)) {
                $this->error("Bad month: {$month} (use YYYY-MM)");

                return self::FAILURE;
            }

            $start = Carbon::createFromFormat('Y-m-d', $month.'-01')->startOfDay();
            $end = $start->copy()->endOfMonth();
            $isCurrentMonth = $start->isSameMonth(now());

            foreach (self::FIXED as $item) {
                $rows[] = $this->row($month, $item['key'], $item['label'], $item['category'], $item['unit'], $item['amount'], $start, true);
            }

            $existing = Expense::query()
                ->with('category:id,name')
                ->whereBetween('incurred_at', [$start->toDateString(), $end->toDateString()])
                ->where(fn ($q) => $q->whereNull('reference')->orWhere('reference', 'not like', 'BACKFILL-%'))
                ->get();

            foreach (self::TOP_UPS as $item) {
                $already = (float) $existing
                    ->filter(fn (Expense $e) => preg_match($item['match'], (string) $e->category?->name) === 1)
                    ->sum('amount');
                $amount = round($item['target'] - $already, 2);
                $label = $item['label'].($already > 0 ? ' (monthly '.number_format($item['target']).' less '.number_format($already, 2).' already recorded)' : '');
                // In the current month food, bills and salaries are still owed, so they are left unpaid.
                $rows[] = $this->row($month, $item['key'], $label, $item['category'], Expense::UNIT_SHARED, $amount, $item['month_end'] ? $end : $start, ! $isCurrentMonth);
            }
        }

        $this->table(
            ['Month', 'What', 'Category', 'Business', 'Amount', 'Date', 'Paid', 'Status'],
            array_map(fn ($r) => [$r['month'], $r['label'], $r['category'], $r['unit'], number_format($r['amount'], 2), $r['date'], $r['paid'] ? 'yes' : 'no', $r['status']], $rows)
        );

        $new = array_filter($rows, fn ($r) => $r['status'] === 'new');
        $this->line('New rows: '.count($new).', total MVR '.number_format(array_sum(array_column($new, 'amount')), 2));

        if (! $this->option('commit')) {
            $this->warn('Nothing was written. Run again with --commit to record these rows.');

            return self::SUCCESS;
        }

        DB::transaction(function () use ($new) {
            foreach ($new as $r) {
                $category = ExpenseCategory::query()->whereRaw('LOWER(name) = ?', [strtolower($r['category'])])->first()
                    ?? ExpenseCategory::create(['name' => $r['category'], 'type' => ExpenseCategory::TYPE_OPERATING, 'is_active' => true]);

                Expense::create([
                    'expense_category_id' => $category->id,
                    'business_unit' => $r['unit'],
                    'amount' => $r['amount'],
                    'subtotal_amount' => $r['amount'],
                    'is_gst_applicable' => false,
                    'gst_rate' => 0,
                    'gst_amount' => 0,
                    'is_paid' => $r['paid'],
                    'incurred_at' => $r['date'],
                    'due_date' => $r['paid'] ? null : $r['date'],
                    'paid_at' => $r['paid'] ? $r['date'] : null,
                    'vendor' => 'Monthly fixed cost',
                    'reference' => $r['reference'],
                    'notes' => $r['label'].'. Recorded afterwards from the owner\'s monthly figures; no account was deducted.',
                ]);
            }
        });

        $this->info('Recorded '.count($new).' rows.');

        return self::SUCCESS;
    }

    private function row(string $month, string $key, string $label, string $category, string $unit, float $amount, Carbon $date, bool $paid): array
    {
        $reference = "BACKFILL-{$month}-{$key}";
        $status = 'new';
        if ($amount <= 0) {
            $status = 'skip: already covered';
        } elseif (Expense::where('reference', $reference)->exists()) {
            $status = 'skip: already recorded';
        }

        return [
            'month' => $month, 'label' => $label, 'category' => $category, 'unit' => $unit, 'amount' => max(0, $amount),
            'date' => $date->toDateString(), 'paid' => $paid, 'reference' => $reference, 'status' => $status,
        ];
    }
}
