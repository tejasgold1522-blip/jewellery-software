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

    public function test_old_metal_exchange_on_estimate_is_deducted_and_kept_in_non_gst_book_only(): void
    {
        $this->post(route('quick.store'), $this->payload(false, [
            'paid_amount' => 0,
            'exchange' => [
                // 5g old gold, no purity, @ ₹6,000 = 30,000
                ['metal_type' => 'Gold', 'purity' => '', 'weight' => 5, 'rate' => 6000, 'amount' => ''],
                // old silver at an agreed value
                ['metal_type' => 'Silver', 'purity' => '', 'weight' => 50, 'rate' => '', 'amount' => 4000],
                // blank row is ignored
                ['metal_type' => 'Gold', 'purity' => '', 'weight' => '', 'rate' => '', 'amount' => ''],
            ],
        ]))->assertRedirect()->assertSessionHasNoErrors();

        $estimate = Invoice::allBooks()->where('is_gst', false)->latest('id')->firstOrFail();
        $this->assertEquals(34000, $estimate->old_gold_deduction);
        $this->assertEquals(51000, $estimate->grand_total); // 85,000 - 34,000
        $this->assertCount(2, $estimate->exchangeLines);
        $this->assertNull($estimate->exchangeLines->firstWhere('metal_type', 'Gold')->purity);
        $this->assertNull(Invoice::find($estimate->id)); // not in the main books
        $this->assertEquals(0, Invoice::sum('old_gold_deduction'));

        $this->get(route('quick.print', $estimate->id))->assertOk()->assertSee('Old metal exchange')->assertSee('- 30,000.00');
    }

    public function test_exchange_is_ignored_on_gst_invoice_and_rejected_when_above_bill(): void
    {
        $this->post(route('quick.store'), $this->payload(true, [
            'exchange' => [['metal_type' => 'Gold', 'weight' => 5, 'rate' => 6000]],
        ]))->assertSessionHasNoErrors();
        $invoice = Invoice::latest('id')->firstOrFail();
        $this->assertEquals(0, $invoice->old_gold_deduction);
        $this->assertCount(0, $invoice->exchangeLines);

        $count = Invoice::allBooks()->count();
        $this->post(route('quick.store'), $this->payload(false, [
            'exchange' => [['metal_type' => 'Gold', 'weight' => 20, 'rate' => 7000]],
        ]))->assertSessionHasErrors('exchange');
        $this->assertSame($count, Invoice::allBooks()->count());
    }

    public function test_back_billing_uses_the_chosen_date(): void
    {
        $day = now()->subDays(5)->toDateString();
        $this->post(route('quick.store'), $this->payload(true, ['billed_at' => $day, 'paid_amount' => 1000]))->assertRedirect();

        $invoice = Invoice::latest('id')->firstOrFail();
        $this->assertSame($day, $invoice->billed_at->toDateString());
        // Payment of a ledger customer is dated the bill date too
        $receipt = \App\Models\CustomerReceipt::latest('id')->firstOrFail();
        $this->assertSame($day, $receipt->received_at->toDateString());

        $this->get(route('quick.print', $invoice->id))->assertOk()->assertSee(now()->subDays(5)->format('d-m-Y'));
        $this->get(route('quick.index'))->assertOk()->assertSee('Bill date');
    }

    public function test_bill_date_in_the_future_is_refused_and_blank_means_today(): void
    {
        $this->post(route('quick.store'), $this->payload(true, ['billed_at' => now()->addDay()->toDateString()]))
            ->assertSessionHasErrors('billed_at');

        $this->post(route('quick.store'), $this->payload(true))->assertRedirect();
        $this->assertTrue(Invoice::latest('id')->firstOrFail()->billed_at->isToday());
    }

    public function test_back_dated_bill_from_last_year_gets_last_years_number(): void
    {
        $day = now()->subYear()->startOfYear()->addDays(10)->toDateString();
        $this->post(route('quick.store'), $this->payload(false, ['billed_at' => $day]))->assertRedirect();
        $estimate = Invoice::allBooks()->latest('id')->firstOrFail();
        $this->assertStringStartsWith('NG-' . now()->subYear()->format('Y') . '-', $estimate->invoice_no);
    }

    public function test_amount_in_words_uses_indian_numbering(): void
    {
        $this->assertSame('Rupees One Crore Twenty Lakh Five Thousand One Hundred One Only', QuickBillingController::amountInWords(12005101));
        $this->assertSame('Rupees Ninety Nine and Fifty Paise Only', QuickBillingController::amountInWords(99.5));
    }

    public function test_stone_weight_is_deducted_and_wastage_charged_on_net_weight(): void
    {
        $this->post(route('quick.store'), $this->payload(false, ['items' => [
            // gross 10g − stone 1g = 9g net; 9 × 7,000 = 63,000; wastage 10% = 0.9g × 7,000 = 6,300; MC 9 × 500 = 4,500
            ['product_name' => 'Ring', 'metal_type' => 'Gold', 'purity' => '22K', 'weight' => 10, 'stone_weight' => 1, 'wastage_pct' => 10, 'rate' => 7000, 'mc_type' => 'per_gram', 'mc_value' => 500],
        ]]))->assertRedirect();

        $invoice = Invoice::allBooks()->latest('id')->firstOrFail();
        $item = $invoice->items()->firstOrFail();
        $this->assertEquals(10, $item->gross_weight);
        $this->assertEquals(1, $item->stone_weight);
        $this->assertEquals(9, $item->net_weight);
        $this->assertEquals(0.9, $item->wastage_weight);
        $this->assertEquals(6300, $item->wastage_value);
        $this->assertEquals(73800, $invoice->grand_total);

        $this->get(route('quick.print', $invoice->id))->assertOk()->assertSee('Stone 1.000', false)->assertSee('Wastage 10%', false);
    }

    public function test_wastage_can_be_fixed_grams_or_a_percentage_per_item(): void
    {
        $base = ['metal_type' => 'Gold', 'purity' => '22K', 'weight' => 10, 'rate' => 7000, 'mc_type' => 'per_gram', 'mc_value' => 0];
        $items = [
            ['product_name' => 'Ring', 'wastage_type' => 'fixed', 'wastage_g' => 0.26] + $base,   // 70,000 + 1,820
            ['product_name' => 'Chain', 'wastage_type' => 'pct', 'wastage_pct' => 10] + $base,    // 70,000 + 7,000
        ];
        foreach ([false => 148820, true => 153285] as $gst => $total) { // with GST: 148,820 + 3% = 153,284.60
            $this->post(route('quick.store'), $this->payload((bool) $gst, ['items' => $items]))->assertSessionHasNoErrors()->assertRedirect();
            $invoice = Invoice::allBooks()->latest('id')->firstOrFail();
            [$ring, $chain] = $invoice->items()->orderBy('id')->get()->all();
            $this->assertEquals(0.26, $ring->wastage_weight);
            $this->assertEquals(1820, $ring->wastage_value);
            $this->assertEquals(1, $chain->wastage_weight);
            $this->assertEquals(7000, $chain->wastage_value);
            $this->assertEquals($total, $invoice->grand_total);
            $this->get(route('quick.print', $invoice->id))->assertOk()
                ->assertSee('Wastage (0.260', false)->assertSee('Wastage 10%', false)->assertDontSee('Wastage 0%', false);
        }

        // 12 typed as grams on a 10 g piece
        $this->post(route('quick.store'), $this->payload(false, ['items' => [['wastage_type' => 'fixed', 'wastage_g' => 12] + $base]]))
            ->assertSessionHasErrors('items.0.wastage_g');
    }

    public function test_stone_weight_cannot_reach_gross_weight(): void
    {
        $this->post(route('quick.store'), $this->payload(false, ['items' => [
            ['metal_type' => 'Gold', 'purity' => '22K', 'weight' => 2, 'stone_weight' => 2, 'rate' => 7000, 'mc_type' => 'per_gram', 'mc_value' => 0],
        ]]))->assertSessionHasErrors('items.0.stone_weight');
    }

    public function test_gst_invoice_takes_split_payment_modes(): void
    {
        $this->post(route('quick.store'), $this->payload(true, [
            'customer_phone' => '', 'customer_name' => '',
            'payments' => [
                ['method' => 'cash', 'amount' => 50000],
                ['method' => 'upi', 'amount' => 30000, 'reference' => 'UTR123'],
                ['method' => 'card', 'amount' => 0],
            ],
        ]))->assertRedirect();

        $invoice = Invoice::latest('id')->firstOrFail();
        $this->assertEquals(80000, $invoice->paid_amount);
        $this->assertEquals(7550, $invoice->balance_due);
        $this->assertEquals(['cash' => 50000, 'upi' => 30000], $invoice->payments()->pluck('amount', 'method')->map(fn ($v) => (float) $v)->all());

        $this->get(route('quick.print', $invoice->id))->assertOk()->assertSee('UPI (UTR123)', false);
    }

    public function test_split_payment_with_customer_goes_through_receipts(): void
    {
        $this->post(route('quick.store'), $this->payload(true, [
            'payments' => [['method' => 'cash', 'amount' => 47550], ['method' => 'upi', 'amount' => 40000]],
        ]))->assertRedirect();

        $invoice = Invoice::latest('id')->firstOrFail();
        $this->assertSame('paid', $invoice->status);
        $this->assertEquals(2, \App\Models\CustomerReceipt::where('customer_id', $invoice->customer_id)->count());
    }

    public function test_split_payment_is_ignored_on_estimates(): void
    {
        $this->post(route('quick.store'), $this->payload(false, [
            'paid_amount' => 100, 'customer_phone' => '', 'customer_name' => '',
            'payments' => [['method' => 'upi', 'amount' => 999]],
        ]))->assertRedirect();

        $invoice = Invoice::allBooks()->latest('id')->firstOrFail();
        $this->assertEquals(100, $invoice->paid_amount);
    }
}
