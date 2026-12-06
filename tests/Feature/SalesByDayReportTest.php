<?php

namespace Tests\Feature;

use App\Models\DailySalesLine;
use App\Models\DailySalesLog;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SalesByDayReportTest extends TestCase
{
    use RefreshDatabase;

    private function sale(string $date, string $unit, float $amount, string $status = 'submitted'): void
    {
        $log = DailySalesLog::create([
            'date' => $date, 'business_unit' => $unit, 'status' => $status,
            'created_by' => User::first()->id, 'approval_method' => 'not_applicable',
        ]);
        DailySalesLine::create([
            'daily_sales_log_id' => $log->id, 'description' => 'Service', 'qty' => 1, 'unit_price' => $amount,
            'payment_method' => 'cash', 'line_total' => $amount, 'is_stock_item' => false, 'is_gst_applicable' => false, 'gst_amount' => 0,
        ]);
    }

    public function test_report_marks_missing_draft_closed_and_sales_days(): void
    {
        $this->travelTo('2026-11-30 18:00:00');
        $manager = User::factory()->create(['role' => User::ROLE_MANAGER]);

        $this->sale('2026-11-01', 'cool', 1500);              // Sunday: sale
        $this->sale('2026-11-01', 'cool', 500, 'paid');       // same day, second sale
        $this->sale('2026-11-02', 'cool', 800, 'draft');      // Monday: draft only
        $this->sale('2026-11-03', 'cool', 900, 'quotation');  // Tuesday: quotation is not a sale

        $response = $this->actingAs($manager)->get(route('reports.sales-by-day', ['month' => '2026-11']));
        $response->assertOk()->assertSee('Sales by Day')->assertSee('November 2026');

        $grid = $response->viewData('grid');
        $summary = $response->viewData('summary');

        $this->assertSame('sales', $grid['cool']['2026-11-01']['state']);
        $this->assertSame(2000.0, $grid['cool']['2026-11-01']['amount']);
        $this->assertSame(2, $grid['cool']['2026-11-01']['count']);
        $this->assertSame('draft', $grid['cool']['2026-11-02']['state']);
        $this->assertSame('missing', $grid['cool']['2026-11-03']['state']);
        $this->assertSame('closed', $grid['cool']['2026-11-06']['state']);   // Friday
        $this->assertSame('missing', $grid['moto']['2026-11-01']['state']);

        // November 2026 has 30 days, 4 Fridays: 26 working days
        $this->assertSame(26, $summary['cool']['working_days']);
        $this->assertSame(1, $summary['cool']['days_with_sales']);
        $this->assertSame(25, $summary['cool']['missing']);
        $this->assertSame(2000.0, $summary['cool']['total']);
        $this->assertSame(2000.0, $response->viewData('monthTotal'));
    }

    public function test_future_days_are_not_counted_as_missing(): void
    {
        $this->travelTo('2026-12-06 10:00:00'); // Sunday
        $manager = User::factory()->create(['role' => User::ROLE_MANAGER]);

        $response = $this->actingAs($manager)->get(route('reports.sales-by-day'));
        $response->assertOk();

        $grid = $response->viewData('grid');
        $this->assertSame('future', $grid['it']['2026-12-07']['state']);
        // 1-6 Dec: Tue 1 .. Sun 6, Friday 4th closed -> 5 working days
        $this->assertSame(5, $response->viewData('summary')['it']['working_days']);
    }

    public function test_listed_on_reports_page_and_restricted(): void
    {
        $manager = User::factory()->create(['role' => User::ROLE_MANAGER]);
        $this->actingAs($manager)->get(route('reports.index'))->assertOk()->assertSee('Sales by Day');

        $mechanic = User::factory()->create(['role' => User::ROLE_MOTO_MECHANIC]);
        $this->actingAs($mechanic)->get(route('reports.sales-by-day'))->assertForbidden();
    }
}
