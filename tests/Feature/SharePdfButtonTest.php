<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\DailySalesLog;
use App\Models\Job;
use App\Models\PurchaseOrder;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SharePdfButtonTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
    }

    public function test_invoice_and_quotations_have_a_share_pdf_button(): void
    {
        $manager = User::factory()->create(['role' => User::ROLE_MANAGER]);

        $job = Job::create([
            'job_type' => 'ac', 'job_category' => 'general', 'job_date' => now()->toDateString(),
            'title' => 'AC service', 'customer_name' => 'Ahmed / Rasheed', 'customer_phone' => '777 1234',
            'status' => 'completed', 'priority' => 'normal', 'payment_status' => 'unpaid',
            'travel_charges' => 0, 'discount' => 0,
        ]);

        $this->actingAs($manager)->get(route('jobs.invoice', $job))->assertOk()
            ->assertSee('Share PDF')
            ->assertSee('data-filename="Invoice JOB-' . str_pad((string) $job->id, 5, '0', STR_PAD_LEFT) . ' - Ahmed  Rasheed.pdf"', false)
            ->assertSee('data-phone="7771234"', false);

        $this->actingAs($manager)->get(route('jobs.quotation', $job))->assertOk()->assertSee('Share PDF');

        $customer = Customer::create(['name' => 'Island Cafe', 'phone' => '7000001']);
        $log = DailySalesLog::create([
            'date' => now()->toDateString(), 'business_unit' => 'it', 'customer_id' => $customer->id,
            'created_by' => $manager->id, 'status' => DailySalesLog::STATUS_QUOTATION, 'approval_method' => 'not_applicable',
        ]);
        $this->actingAs($manager)->get(route('sales.daily.quotation', $log))->assertOk()
            ->assertSee('Share PDF')->assertSee('data-phone="7000001"', false);

        $po = PurchaseOrder::create([
            'po_number' => 'PO-001', 'business_unit' => 'it', 'vendor_name' => 'Island Suppliers', 'vendor_phone' => '7000002',
            'order_date' => now()->toDateString(), 'status' => PurchaseOrder::STATUS_DRAFT,
            'subtotal' => 0, 'total_amount' => 0, 'created_by' => $manager->id,
        ]);
        $this->actingAs($manager)->get(route('sales.purchase-orders.print', $po))->assertOk()
            ->assertSee('Share PDF')->assertSee('data-target=".sheet"', false);
    }

    public function test_whatsapp_customer_button_and_public_invoice_link(): void
    {
        $manager = User::factory()->create(['role' => User::ROLE_MANAGER]);
        $job = Job::create([
            'job_type' => 'ac', 'job_category' => 'general', 'job_date' => now()->toDateString(),
            'title' => 'AC service', 'customer_name' => 'Ahmed Rasheed', 'customer_phone' => '777 1234',
            'status' => 'completed', 'priority' => 'normal', 'payment_status' => 'unpaid',
            'travel_charges' => 0, 'discount' => 0,
        ]);
        \App\Models\JobItem::create(['job_id' => $job->id, 'item_name' => 'Service', 'is_service' => true, 'quantity' => 1, 'unit_price' => 1000, 'subtotal' => 1000, 'is_gst_applicable' => true]);
        $job->recalculateTotals();

        $html = $this->actingAs($manager)->get(route('jobs.invoice', $job))->assertOk()
            ->assertSee('WhatsApp customer')->getContent();

        preg_match('/href="(https:\/\/wa\.me\/[^"]+)"/', $html, $m);
        $this->assertNotEmpty($m, 'WhatsApp link missing');
        $url = html_entity_decode($m[1]);
        $this->assertStringStartsWith('https://wa.me/9607771234?text=', $url);

        $text = rawurldecode(substr($url, strpos($url, 'text=') + 5));
        $this->assertStringContainsString('Micro Cool - Invoice JOB-' . str_pad((string) $job->id, 5, '0', STR_PAD_LEFT), $text);
        $this->assertStringContainsString('Amount due: MVR 1,080.00', $text);
        $this->assertStringContainsString('Bank transfer: 7730000785866 (Hussain M. Ibrahim)', $text);

        preg_match('/Invoice: (\S+)/', $text, $link);
        auth()->logout();

        // Customer can open the signed link without logging in
        $this->get($link[1])->assertOk()->assertSee('TAX INVOICE')->assertSee('Share PDF')->assertDontSee('WhatsApp customer');

        // Without the signature: refused
        $this->get(route('invoice.public', $job))->assertForbidden();
    }
}
