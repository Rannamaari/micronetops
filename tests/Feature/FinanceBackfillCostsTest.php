<?php

namespace Tests\Feature;

use App\Models\Account;
use App\Models\Expense;
use App\Models\ExpenseCategory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class FinanceBackfillCostsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2026-12-12 15:00:00');
    }

    public function test_without_commit_nothing_is_written(): void
    {
        $this->artisan('finance:backfill-costs')->assertSuccessful();

        $this->assertSame(0, Expense::count());
    }

    public function test_commit_records_fixed_costs_tops_up_and_can_run_twice(): void
    {
        $salary = ExpenseCategory::create(['name' => 'Salary', 'type' => ExpenseCategory::TYPE_OPERATING, 'is_active' => true]);
        $water = ExpenseCategory::create(['name' => 'Water Bill', 'type' => ExpenseCategory::TYPE_OPERATING, 'is_active' => true]);
        Expense::create(['expense_category_id' => $salary->id, 'business_unit' => 'moto', 'amount' => 27500, 'incurred_at' => '2026-11-28']);
        Expense::create(['expense_category_id' => $water->id, 'business_unit' => 'ac', 'amount' => 60, 'incurred_at' => '2026-11-10']);
        $account = Account::create(['name' => 'Main Bank', 'type' => 'bank', 'balance' => 5000, 'is_active' => true, 'is_system' => false]);

        $this->artisan('finance:backfill-costs --commit')->assertSuccessful();

        $nov = fn (string $key) => Expense::where('reference', "BACKFILL-2026-11-{$key}")->first();
        $this->assertEquals(25000, (float) $nov('RENT-MALE')->amount);
        $this->assertSame('moto', $nov('RENT-MALE')->business_unit);
        $this->assertEquals(15000, (float) $nov('RENT-HULHUMALE')->amount);
        $this->assertEquals(12000, (float) $nov('FOOD')->amount);
        $this->assertEquals(7940, (float) $nov('BILLS')->amount);
        $this->assertEquals(44000, (float) $nov('SALARY')->amount);
        $this->assertTrue($nov('SALARY')->is_paid);
        $this->assertNull($nov('SALARY')->account_id);

        // Current month: rent paid, food/bills/salary still owed.
        $this->assertTrue(Expense::where('reference', 'BACKFILL-2026-12-RENT-MALE')->first()->is_paid);
        $this->assertFalse(Expense::where('reference', 'BACKFILL-2026-12-FOOD')->first()->is_paid);
        $this->assertEquals(71500, (float) Expense::where('reference', 'BACKFILL-2026-12-SALARY')->first()->amount);

        $this->assertEquals(5000, (float) $account->fresh()->balance);
        $this->assertSame(15, Expense::where('reference', 'like', 'BACKFILL-%')->count());

        $this->artisan('finance:backfill-costs --commit')->assertSuccessful();
        $this->assertSame(15, Expense::where('reference', 'like', 'BACKFILL-%')->count());
    }
}
