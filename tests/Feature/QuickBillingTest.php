<?php

namespace Tests\Feature;

use App\Http\Controllers\QuickBillingController;
use App\Models\Customer;
use App\Models\Invoice;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class QuickBillingTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
        $this->actingAs(User::where('email', 'admin@jewelerp.in')->firstOrFail());
    }

    private function payload(bool $gst, array $extra = []): array
    {
        return $extra + [
            'is_gst' => $gst ? 1 : 0,
            'gst_type' => 'intra',
            'customer_phone' => '9888800001',
            'customer_name' => 'Fast Bill Customer',
            'payment_method' => 'cash',
            'paid_amount' => 0,
            'items' => [
                // 10g gold @ ₹7,000 + ₹500/g MC = 75,000
                ['product_name' => 'Chain', 'metal_type' => 'Gold', 'purity' => '22K', 'weight' => 10, 'rate' => 7000, 'mc_type' => 'per_gram', 'mc_value' => 500],
                // 100g silver @ ₹90 + ₹1,000 fixed MC = 10,000
                ['product_name' => 'Payal', 'metal_type' => 'Silver', 'purity' => '925', 'weight' => 100, 'rate' => 90, 'mc_type' => 'fixed', 'mc_value' => 1000],
            ],
        ];
    }

    public function test_screen_loads_with_rates_for_both_metals(): void
    {
        $this->get(route('quick.index'))->assertOk()->assertSee('Fast Billing')->assertSee('GST Invoice')->assertSee('"Silver"', false);
    }

    public function test_gst_invoice_charges_gst_and_prints_a5_with_shop_details(): void
    {
        $response = $this->post(route('quick.store'), $this->payload(true, ['paid_amount' => 87550]));

        $invoice = Invoice::latest('id')->firstOrFail();
        $response->assertRedirect(route('quick.print', ['invoice' => $invoice->id, 'autoprint' => 1]));

        $this->assertTrue($invoice->is_gst);
        $this->assertEquals(85000, $invoice->subtotal);
        $this->assertEquals(1275, $invoice->cgst_amount);
        $this->assertEquals(1275, $invoice->sgst_amount);
        $this->assertEquals(87550, $invoice->grand_total);
        $this->assertSame('paid', $invoice->status);
        $this->assertEquals('Fast Bill Customer', Customer::where('phone', '9888800001')->value('name'));

        $this->get(route('quick.print', $invoice->id))->assertOk()
            ->assertSee('TAX INVOICE')->assertSee('size: A5', false)->assertSee('GSTIN')
            ->assertSee('Rupees Eighty Seven Thousand Five Hundred Fifty Only');
    }

    public function test_estimate_has_no_gst_and_prints_thermal_without_shop_name(): void
    {
        $this->post(route('quick.store'), $this->payload(false, ['paid_amount' => 50000]))->assertRedirect();

        $estimate = Invoice::allBooks()->where('is_gst', false)->latest('id')->firstOrFail();
        $this->assertEquals(85000, $estimate->grand_total);
        $this->assertEquals(0, $estimate->cgst_amount + $estimate->sgst_amount + $estimate->igst_amount);
        $this->assertEquals(35000, $estimate->balance_due);
        $this->assertNull(Invoice::find($estimate->id)); // hidden from the main books

        $html = $this->get(route('quick.print', $estimate->id))->assertOk()
            ->assertSee('ESTIMATE')->assertSee('size: 80mm', false)
            ->assertDontSee('GSTIN')->assertDontSee('TAX INVOICE')
            ->getContent();
        $shop = \App\Models\Setting::get('business_name', 'JewelERP');
        $this->assertStringNotContainsString(strtoupper($shop), $html);
        $this->assertStringNotContainsString('>' . $shop . '<', $html);
    }

    public function test_estimate_print_is_not_reachable_by_other_sessions(): void
    {
        $this->post(route('quick.store'), $this->payload(false));
        $estimate = Invoice::allBooks()->where('is_gst', false)->latest('id')->firstOrFail();

        $this->flushSession();
        $this->get(route('quick.print', $estimate->id))->assertNotFound();
    }

    public function test_validation_requires_weight_and_rate(): void
    {
        $bad = $this->payload(true);
        $bad['items'][0]['weight'] = 0;
        $this->post(route('quick.store'), $bad)->assertSessionHasErrors('items.0.weight');
    }

    public function test_amount_in_words_uses_indian_numbering(): void
    {
        $this->assertSame('Rupees One Crore Twenty Lakh Five Thousand One Hundred One Only', QuickBillingController::amountInWords(12005101));
        $this->assertSame('Rupees Ninety Nine and Fifty Paise Only', QuickBillingController::amountInWords(99.5));
    }
}
