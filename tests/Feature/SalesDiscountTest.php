<?php

namespace Tests\Feature;

use App\Models\ActivityLog;
use App\Models\DailySalesLine;
use App\Models\DailySalesLog;
use App\Models\Job;
use App\Models\JobItem;
use App\Models\User;
use App\Support\Discount;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SalesDiscountTest extends TestCase
{
    use RefreshDatabase;

    private User $manager;

    protected function setUp(): void
    {
        parent::setUp();
        $this->manager = User::factory()->create(['role' => User::ROLE_MANAGER]);
    }

    /** AC service 1,000 (GST) + parts 500 (no GST). */
    private function makeSale(string $status = DailySalesLog::STATUS_QUOTATION): DailySalesLog
    {
        $log = DailySalesLog::create([
            'date' => now()->toDateString(),
            'business_unit' => 'cool',
            'created_by' => $this->manager->id,
            'status' => $status,
            'approval_method' => 'not_applicable',
        ]);

        foreach ([['AC service', 1000, true], ['Capacitor', 500, false]] as $i => [$name, $price, $gst]) {
            DailySalesLine::create([
                'daily_sales_log_id' => $log->id,
                'sort_order' => $i + 1,
                'description' => $name,
                'qty' => 1,
                'unit_price' => $price,
                'payment_method' => 'cash',
                'line_total' => $price,
                'is_stock_item' => false,
                'is_gst_applicable' => $gst,
                'gst_amount' => $gst ? round($price * 0.08, 2) : 0,
            ]);
        }

        return $log->fresh('lines');
    }

    public function test_discount_helper(): void
    {
        $this->assertSame(150.0, Discount::amount('percent', 10, 1500));
        $this->assertSame(150.0, Discount::amount('amount', 150, 1500));
        $this->assertSame(1500.0, Discount::amount('amount', 9999, 1500));
        $this->assertSame(0.0, Discount::amount(null, 10, 1500));
        $this->assertSame(72.0, Discount::gst(1000, 150, 1500));
        $this->assertSame('Discount (12.5%)', Discount::label('percent', 12.5));
        $this->assertSame('Discount', Discount::label('amount', 100));
    }

    public function test_totals_without_discount_are_unchanged(): void
    {
        $totals = $this->makeSale()->totals;

        $this->assertSame(1500.0, $totals['subtotal']);
        $this->assertSame(0.0, $totals['discount']);
        $this->assertSame(80.0, $totals['gst']);
        $this->assertSame(1580.0, $totals['grand']);
    }

    public function test_percentage_discount_on_a_sale(): void
    {
        $log = $this->makeSale();

        $this->actingAs($this->manager)->patch(route('sales.daily.update-discount', $log), [
            'discount_type' => 'percent',
            'discount_value' => 10,
            'discount_reason' => 'Regular customer',
        ])->assertRedirect()->assertSessionHasNoErrors();

        $totals = $log->fresh('lines')->totals;
        $this->assertSame(150.0, $totals['discount']);
        $this->assertSame(72.0, $totals['gst']);           // 8% of 900
        $this->assertSame(1422.0, $totals['grand']);
        $this->assertSame('Discount (10%)', $totals['discount_label']);

        $this->assertTrue(ActivityLog::where('action', 'sale.discount_updated')->exists());

        $this->actingAs($this->manager)->get(route('sales.daily.quotation-builder', $log))->assertOk()
            ->assertSee('Discount (10%)')->assertSee('Regular customer')->assertSee('1,422.00');
        $this->actingAs($this->manager)->get(route('sales.daily.quotation', $log))->assertOk()
            ->assertSee('Discount (10%)')->assertSee('-150.00');
    }

    public function test_amount_discount_and_removal(): void
    {
        $log = $this->makeSale();

        $this->actingAs($this->manager)->patch(route('sales.daily.update-discount', $log), [
            'discount_type' => 'amount', 'discount_value' => 300, 'discount_reason' => 'Bulk job',
        ])->assertSessionHasNoErrors();

        $totals = $log->fresh('lines')->totals;
        $this->assertSame(300.0, $totals['discount']);
        $this->assertSame(64.0, $totals['gst']);           // 8% of 1000 x 0.8
        $this->assertSame(1264.0, $totals['grand']);

        $this->actingAs($this->manager)->patch(route('sales.daily.update-discount', $log), [
            'discount_type' => 'amount', 'discount_value' => 0,
        ])->assertSessionHasNoErrors();

        $log->refresh();
        $this->assertNull($log->discount_type);
        $this->assertNull($log->discount_reason);
        $this->assertSame(1580.0, $log->load('lines')->totals['grand']);
    }

    public function test_discount_validation(): void
    {
        $log = $this->makeSale();

        $this->actingAs($this->manager)->patch(route('sales.daily.update-discount', $log), [
            'discount_type' => 'percent', 'discount_value' => 10,
        ])->assertSessionHasErrors('discount_reason');

        $this->actingAs($this->manager)->patch(route('sales.daily.update-discount', $log), [
            'discount_type' => 'percent', 'discount_value' => 120, 'discount_reason' => 'x',
        ])->assertSessionHasErrors('discount_value');

        $this->actingAs($this->manager)->patch(route('sales.daily.update-discount', $log), [
            'discount_type' => 'amount', 'discount_value' => 2000, 'discount_reason' => 'x',
        ])->assertSessionHasErrors('discount_value');

        $this->assertFalse($log->fresh()->hasDiscount());
    }

    public function test_discount_cannot_change_after_payment(): void
    {
        $log = $this->makeSale(DailySalesLog::STATUS_PAID);

        $this->actingAs($this->manager)->patch(route('sales.daily.update-discount', $log), [
            'discount_type' => 'percent', 'discount_value' => 10, 'discount_reason' => 'Late',
        ])->assertSessionHas('error');

        $this->assertFalse($log->fresh()->hasDiscount());
    }

    public function test_discount_flows_to_invoice_payment_and_reports(): void
    {
        $log = $this->makeSale();
        $log->update(['discount_type' => 'percent', 'discount_value' => 10, 'discount_reason' => 'Regular customer']);

        // Convert to invoice: job carries the same discount and totals
        $this->actingAs($this->manager)->post(route('sales.daily.convert-invoice', $log))->assertRedirect();
        $log->refresh();
        $job = $log->job->fresh();

        $this->assertSame('percent', $job->discount_type);
        $this->assertSame(150.0, (float) $job->discount);
        $this->assertSame(72.0, (float) $job->gst_amount);
        $this->assertSame(1422.0, (float) $job->total_amount);

        $this->actingAs($this->manager)->get(route('jobs.invoice', $job))->assertOk()
            ->assertSee('Discount (10%)')->assertSee('-150.00')->assertSee('1,500.00')->assertSee('1,422.00');

        // Pay in cash: payment and job are settled at the discounted total
        $this->actingAs($this->manager)->post(route('sales.daily.submit', $log), [
            'payment_method' => 'cash', 'cash_tendered' => 1422,
        ])->assertSessionHasNoErrors();

        $job = $log->fresh()->job;
        $this->assertSame(1422.0, (float) $job->payments()->sum('amount'));
        $this->assertSame('paid', $job->payment_status);

        $this->actingAs($this->manager)->get(route('sales.reports'))->assertOk()
            ->assertSee('Discounts given')->assertSee('150.00');
    }

    public function test_job_page_discount_in_percent_and_amount(): void
    {
        $job = Job::create([
            'job_type' => 'ac', 'job_category' => 'general', 'job_date' => now()->toDateString(),
            'title' => 'AC service', 'customer_name' => 'Test', 'status' => 'in_progress',
            'priority' => 'normal', 'payment_status' => 'unpaid', 'travel_charges' => 0, 'discount' => 0,
        ]);
        JobItem::create(['job_id' => $job->id, 'item_name' => 'Service', 'is_service' => true, 'quantity' => 1, 'unit_price' => 1000, 'subtotal' => 1000, 'is_gst_applicable' => true]);
        JobItem::create(['job_id' => $job->id, 'item_name' => 'Part', 'is_service' => false, 'quantity' => 1, 'unit_price' => 500, 'subtotal' => 500, 'is_gst_applicable' => false]);

        $this->actingAs($this->manager)->patch(route('jobs.update', $job), [
            'travel_charges' => 0, 'discount_type' => 'percent', 'discount_value' => 10, 'discount_reason' => 'Regular',
        ])->assertSessionHasNoErrors();

        $job->refresh();
        $this->assertSame(150.0, (float) $job->discount);
        $this->assertSame(72.0, (float) $job->gst_amount);
        $this->assertSame(1422.0, (float) $job->total_amount);

        $this->actingAs($this->manager)->get(route('jobs.show', $job))->assertOk()
            ->assertSee('Discount (10%)')->assertSee('Regular');
        $this->actingAs($this->manager)->get(route('jobs.quotation', $job))->assertOk()->assertSee('-150.00');

        $this->actingAs($this->manager)->patch(route('jobs.update', $job), [
            'travel_charges' => 0, 'discount_type' => 'amount', 'discount_value' => 100,
        ])->assertSessionHasErrors('discount_reason');

        $this->actingAs($this->manager)->patch(route('jobs.update', $job), [
            'travel_charges' => 0, 'discount_type' => 'amount', 'discount_value' => 0,
        ])->assertSessionHasNoErrors();
        $this->assertSame(1580.0, (float) $job->fresh()->total_amount);
    }

    public function test_gst_report_uses_the_discounted_value(): void
    {
        $log = DailySalesLog::create(['date' => '2026-08-15', 'business_unit' => 'it', 'status' => DailySalesLog::STATUS_INVOICED, 'created_by' => $this->manager->id,
            'discount_type' => 'percent', 'discount_value' => 25, 'discount_reason' => 'Promo']);
        DailySalesLine::create(['daily_sales_log_id' => $log->id, 'description' => 'Service', 'qty' => 1, 'unit_price' => 1000, 'payment_method' => 'cash', 'line_total' => 1000, 'is_stock_item' => false, 'is_gst_applicable' => true, 'gst_amount' => 80]);

        $this->actingAs($this->manager)->get(route('reports.gst', ['period_type' => 'monthly', 'year' => 2026, 'month' => 8]))
            ->assertOk()->assertSee('MVR 60.00')->assertDontSee('MVR 80.00');
    }
}
