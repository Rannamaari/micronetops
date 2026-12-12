<?php

namespace Tests\Feature;

use App\Models\Account;
use App\Models\Employee;
use App\Models\EmployeeSalary;
use App\Models\Expense;
use App\Models\ExpenseCategory;
use App\Models\InventoryItem;
use App\Models\InventoryPurchase;
use App\Models\Job;
use App\Models\Payment;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class FinanceSnapshotApiTest extends TestCase
{
    use RefreshDatabase;

    private array $read = ['Authorization' => 'Bearer read-token', 'Accept' => 'application/json'];

    protected function setUp(): void
    {
        parent::setUp();
        config(['app.finance_read_token' => 'read-token', 'app.openclaw_api_token' => 'bot-token']);
        $this->travelTo('2026-11-30 18:00:00');
    }

    private function job(string $type, float $total, float $gst, string $date, string $paymentStatus = 'paid'): Job
    {
        $job = new Job;
        $job->forceFill([
            'job_date' => $date, 'job_type' => $type, 'job_category' => 'general', 'title' => 'Test job',
            'customer_name' => 'Ahmed', 'customer_phone' => '7771234', 'status' => Job::STATUS_COMPLETED,
            'payment_status' => $paymentStatus, 'total_amount' => $total, 'gst_amount' => $gst,
            'completed_at' => $date.' 12:00:00',
        ])->save();

        return $job;
    }

    public function test_snapshot_needs_a_token_and_is_read_only(): void
    {
        $this->getJson('/api/finance/snapshot')->assertUnauthorized();
        $this->getJson('/api/finance/snapshot', ['Authorization' => 'Bearer wrong'])->assertUnauthorized();
        $this->postJson('/api/finance/snapshot', [], $this->read)->assertStatus(405);
    }

    public function test_read_token_cannot_use_the_rest_of_the_api(): void
    {
        $this->getJson('/api/dashboard', $this->read)->assertUnauthorized();
        $this->postJson('/api/sales', [], $this->read)->assertUnauthorized();
    }

    public function test_snapshot_reports_revenue_without_gst_and_counts_stock_once(): void
    {
        $paid = $this->job('ac', 1080, 80, '2026-11-10');
        Payment::create(['job_id' => $paid->id, 'amount' => 1080, 'method' => 'cash', 'status' => 'completed']);
        $this->job('moto', 500, 0, '2026-11-12', 'unpaid');
        $this->job('moto', 999, 0, '2026-10-01'); // outside the period

        $cogs = ExpenseCategory::create(['name' => 'Parts', 'type' => ExpenseCategory::TYPE_COGS, 'is_active' => true]);
        $opex = ExpenseCategory::create(['name' => 'Rent', 'type' => ExpenseCategory::TYPE_OPERATING, 'is_active' => true]);
        $other = ExpenseCategory::create(['name' => 'Owner drawings', 'type' => ExpenseCategory::TYPE_OTHER, 'is_active' => true]);

        $partsExpense = Expense::create(['expense_category_id' => $cogs->id, 'business_unit' => 'moto', 'amount' => 200, 'incurred_at' => '2026-11-05', 'is_paid' => true]);
        Expense::create(['expense_category_id' => $opex->id, 'business_unit' => 'ac', 'amount' => 300, 'incurred_at' => '2026-11-06', 'is_paid' => false]);
        Expense::create(['expense_category_id' => $other->id, 'business_unit' => 'shared', 'amount' => 50, 'incurred_at' => '2026-11-07', 'is_paid' => true]);

        $item = InventoryItem::create(['category' => 'moto', 'name' => 'Engine oil', 'unit' => 'pcs', 'quantity' => 4, 'cost_price' => 50, 'sell_price' => 90, 'is_active' => true, 'is_service' => false]);
        // Stock bought through the parts expense: must not be counted a second time.
        InventoryPurchase::create(['inventory_item_id' => $item->id, 'expense_id' => $partsExpense->id, 'business_unit' => 'moto', 'quantity' => 4, 'unit_cost' => 50, 'total_cost' => 200, 'purchased_at' => '2026-11-05']);
        // Stock bought with no expense row: counted as cost of sales.
        InventoryPurchase::create(['inventory_item_id' => $item->id, 'business_unit' => 'moto', 'quantity' => 1, 'unit_cost' => 40, 'total_cost' => 40, 'purchased_at' => '2026-11-08']);

        Account::create(['name' => 'Main Bank', 'type' => 'bank', 'balance' => 5000, 'is_active' => true, 'is_system' => false]);

        $response = $this->getJson('/api/finance/snapshot?month=2026-11', $this->read)->assertOk();

        $response->assertJsonPath('period.from', '2026-11-01')
            ->assertJsonPath('period.to', '2026-11-30')
            ->assertJsonPath('sales.by_unit.ac.total_including_gst', 1080)
            ->assertJsonPath('sales.by_unit.ac.revenue_excluding_gst', 1000)
            ->assertJsonPath('sales.by_unit.moto.revenue_excluding_gst', 500)
            ->assertJsonPath('sales.total_revenue_excluding_gst', 1500)
            ->assertJsonPath('payments_received.total', 1080)
            ->assertJsonPath('expenses.by_unit.moto.cost_of_sales', 200)
            ->assertJsonPath('expenses.stock_purchases.recorded_without_an_expense', 40)
            ->assertJsonPath('expenses.unpaid_total', 300)
            ->assertJsonPath('profit_and_loss.by_unit.moto.cost_of_sales', 240)
            ->assertJsonPath('profit_and_loss.by_unit.moto.gross_profit', 260)
            ->assertJsonPath('profit_and_loss.by_unit.ac.profit_before_payroll', 700)
            ->assertJsonPath('profit_and_loss.other_expenses', 50)
            ->assertJsonPath('profit_and_loss.profit_before_payroll', 910)
            ->assertJsonPath('receivables.total', 500)
            ->assertJsonPath('payables.total', 300)
            ->assertJsonPath('inventory.stock_value_at_cost', 200)
            ->assertJsonPath('accounts.total_active_balance', 5000);

        $warnings = implode(' | ', $response->json('warnings'));
        $this->assertStringContainsString('no payroll run recorded for 2026-11', $warnings);
        $this->assertStringContainsString('Owner drawings', $warnings);
    }

    public function test_snapshot_includes_payroll_and_takes_it_off_profit(): void
    {
        $this->job('ac', 2000, 0, '2026-11-10');

        $employee = Employee::create([
            'employee_number' => 'E001', 'name' => 'Test Tech', 'phone' => '7000000', 'type' => 'full-time',
            'position' => 'Technician', 'hire_date' => '2026-01-01', 'status' => 'active', 'basic_salary' => 900,
        ]);
        $salary = new EmployeeSalary([
            'employee_id' => $employee->id, 'month' => 11, 'year' => 2026, 'basic_salary' => 900, 'allowances' => 100,
            'bonuses' => 0, 'overtime' => 0, 'loan_deduction' => 0, 'absent_deduction' => 0, 'prorated_deduction' => 0,
            'other_deductions' => 0, 'status' => 'paid',
        ]);
        $salary->calculateTotals()->save();

        $this->getJson('/api/finance/snapshot?from=2026-11-01&to=2026-11-30', $this->read)
            ->assertOk()
            ->assertJsonPath('payroll.total_gross', 1000)
            ->assertJsonPath('payroll.by_month.0.payroll_run', true)
            ->assertJsonPath('payroll.active_employees.monthly_basic_salary_total', 900)
            ->assertJsonPath('profit_and_loss.profit_before_payroll', 2000)
            ->assertJsonPath('profit_and_loss.profit_after_payroll', 1000);
    }

    public function test_snapshot_rejects_bad_ranges(): void
    {
        $this->getJson('/api/finance/snapshot?from=2026-11-30&to=2026-11-01', $this->read)->assertStatus(422);
        $this->getJson('/api/finance/snapshot?from=2024-01-01&to=2026-11-01', $this->read)->assertStatus(422);
        $this->getJson('/api/finance/snapshot?from=yesterday', $this->read)->assertStatus(422);
    }

    public function test_signed_in_manager_can_read_the_snapshot_and_mechanic_cannot(): void
    {
        $manager = User::factory()->create(['role' => User::ROLE_MANAGER]);
        $mechanic = User::factory()->create(['role' => User::ROLE_MOTO_MECHANIC]);

        $this->actingAs($manager)->get(route('reports.finance-snapshot', ['month' => '2026-11']))
            ->assertOk()->assertJsonPath('period.from', '2026-11-01');
        $this->actingAs($mechanic)->get(route('reports.finance-snapshot'))->assertForbidden();
    }

    public function test_sections_and_compact_options(): void
    {
        $response = $this->getJson('/api/finance/snapshot?month=2026-11&sections=receivables,accounts&compact=1', $this->read)->assertOk();

        $this->assertSame(['generated_at', 'period', 'receivables', 'accounts'], array_keys($response->json()));
        $this->assertStringNotContainsString("\n", $response->getContent());
    }
}
