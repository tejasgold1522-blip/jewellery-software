<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\BullionEntry;
use App\Models\Customer;
use App\Models\CustomerReceipt;
use App\Models\Invoice;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class NonGstBullionReceiptsTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;
    private Customer $customer;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
        $this->admin = User::where('email', 'admin@jewelerp.in')->firstOrFail();
        $this->customer = Customer::create([
            'customer_code' => 'CUST-T1', 'name' => 'Test Khata', 'phone' => '9000000001',
        ]);
    }

    /** One manual line: $grams × ₹10,000, no making, no GST → bill total = $grams × 10,000. */
    private function billPayload(float $grams, float $paid, array $extra = []): array
    {
        return $extra + [
            'branch_id' => Branch::firstOrFail()->id,
            'customer_id' => $this->customer->id,
            'invoice_type' => 'sale',
            'gst_type' => 'intra',
            'payment_method' => 'cash',
            'paid_amount' => $paid,
            'items' => [[
                'product_name' => 'Test Chain', 'metal_type' => 'Gold', 'purity' => '22K',
                'gross_weight' => $grams, 'stone_weight' => 0, 'net_weight' => $grams,
                'metal_rate' => 10000, 'making_charge_type' => 'fixed', 'making_charge_rate' => 0,
                'wastage_pct' => 0, 'stone_charge' => 0, 'diamond_charge' => 0, 'hallmark_charge' => 0,
                'other_charge' => 0, 'discount' => 0, 'gst_rate' => 0,
            ]],
        ];
    }

    private function bills()
    {
        return Invoice::allBooks()->where('customer_id', $this->customer->id)->orderBy('id')->get();
    }

    public function test_payment_closes_oldest_bill_first_and_keeps_dated_receipt(): void
    {
        $this->actingAs($this->admin);

        $this->post(route('pos.store'), $this->billPayload(1, 0))->assertRedirect();       // bill 1: ₹10,000 unpaid
        $this->post(route('pos.store'), $this->billPayload(5, 30000))->assertRedirect();   // bill 2: ₹50,000, pays ₹30,000

        [$b1, $b2] = $this->bills();
        $this->assertSame('paid', $b1->status);
        $this->assertEquals(0, $b1->balance_due);
        $this->assertEquals(20000, $b2->paid_amount);
        $this->assertEquals(30000, $b2->balance_due);
        $this->assertSame('partial', $b2->status);

        $receipt = CustomerReceipt::where('customer_id', $this->customer->id)->sole();
        $this->assertEquals(30000, $receipt->amount);
        $this->assertCount(2, $receipt->allocations);
        $this->assertEquals(30000, $this->customer->fresh()->outstanding_balance);

        // Paying more than all dues: bill 2 closes, excess kept as advance
        $this->post(route('crm.receipts.store', $this->customer), ['amount' => 40000, 'method' => 'upi'])->assertRedirect();
        $this->assertSame('paid', $this->bills()[1]->status);
        $this->assertEquals(10000, CustomerReceipt::where('customer_id', $this->customer->id)->sum('unallocated_amount'));

        // The advance settles the next bill automatically
        $this->post(route('pos.store'), $this->billPayload(1, 0))->assertRedirect();
        $this->assertSame('paid', $this->bills()[2]->status);
        $this->assertEquals(0, CustomerReceipt::where('customer_id', $this->customer->id)->sum('unallocated_amount'));

        // Reversing the ₹40,000 receipt reopens what it settled
        $big = CustomerReceipt::where('customer_id', $this->customer->id)->where('amount', 40000)->sole();
        $this->delete(route('crm.receipts.destroy', $big))->assertRedirect();
        [, $b2, $b3] = $this->bills();
        $this->assertEquals(30000, $b2->balance_due);
        $this->assertEquals(10000, $b3->balance_due);
        $this->assertEquals(40000, $this->customer->fresh()->outstanding_balance);

        $this->get(route('crm.show', $this->customer))->assertOk()->assertSee($receipt->receipt_no);
    }

    public function test_unticking_fifo_settles_current_bill_first(): void
    {
        $this->actingAs($this->admin);
        $this->post(route('pos.store'), $this->billPayload(1, 0));
        $this->post(route('pos.store'), $this->billPayload(2, 20000, ['adjust_old_dues' => '0']));

        [$b1, $b2] = $this->bills();
        $this->assertEquals(10000, $b1->balance_due);
        $this->assertSame('paid', $b2->status);
    }

    public function test_cancelling_a_bill_frees_its_payment_for_other_dues(): void
    {
        $this->actingAs($this->admin);
        $this->post(route('pos.store'), $this->billPayload(1, 10000));   // bill 1 paid
        $this->post(route('pos.store'), $this->billPayload(2, 0));       // bill 2 due ₹20,000

        [$b1, $b2] = $this->bills();
        $this->post(route('pos.cancel', $b1))->assertRedirect();

        $this->assertSame('cancelled', $b1->fresh()->status);
        $this->assertEquals(10000, $b2->fresh()->balance_due);
        $this->assertEquals(10000, $this->customer->fresh()->outstanding_balance);
    }

    public function test_nongst_panel_requires_its_own_login(): void
    {
        $this->get('/nongst')->assertRedirect('/nongst/login');

        // A staff login alone does not open the panel, and the staff password does not work there
        $this->actingAs($this->admin);
        $this->get('/nongst')->assertRedirect('/nongst/login');
        $this->post('/nongst/login', ['username' => 'owner', 'password' => 'password'])->assertSessionHasErrors('username');
        $this->assertGuest('nongst');

        $this->post('/nongst/login', ['username' => 'owner', 'password' => 'Private@2026'])->assertRedirect(route('nongst.dashboard'));
        $this->assertAuthenticated('nongst');
        $this->get('/nongst')->assertOk();

        // Locking the panel keeps the staff session
        $this->post('/nongst/logout')->assertRedirect('/nongst/login');
        $this->assertGuest('nongst');
        $this->assertAuthenticatedAs($this->admin, 'web');
    }

    public function test_nongst_bill_is_tax_free_and_hidden_from_main_app(): void
    {
        $this->post('/nongst/login', ['username' => 'owner', 'password' => 'Private@2026']);

        $payload = $this->billPayload(2, 5000);
        $payload['items'][0]['gst_rate'] = 3; // must be ignored
        $this->post(route('nongst.pos.store'), $payload)->assertRedirect();

        $bill = Invoice::allBooks()->where('is_gst', false)->sole();
        $this->assertStringStartsWith('NG-', $bill->invoice_no);
        $this->assertEquals(0, $bill->cgst_amount + $bill->sgst_amount + $bill->igst_amount);
        $this->assertEquals(20000, $bill->grand_total);
        $this->assertEquals(15000, $bill->balance_due);
        $this->assertNull(Invoice::find($bill->id));
        $this->assertEquals(0, $this->customer->fresh()->outstanding_balance);

        $this->get(route('nongst.dashboard', ['tab' => 'nongst']))->assertOk()->assertSee($bill->invoice_no);
        $this->get(route('nongst.dashboard', ['tab' => 'all']))->assertOk()->assertSee($bill->invoice_no)->assertSee('INV-2026-0001');
        $this->get(route('nongst.dashboard', ['tab' => 'customers']))->assertOk()->assertSee('Test Khata');
        $this->get(route('nongst.dashboard', ['tab' => 'receipts']))->assertOk();
        $this->get(route('nongst.customer', $this->customer))->assertOk()->assertSee($bill->invoice_no);
        $this->get(route('nongst.invoice', $bill->id))->assertOk()->assertSee('Estimate');
        $this->get(route('nongst.pos'))->assertOk();

        // Non-GST receipt settles only the non-GST book
        $this->post(route('nongst.receipts.store', $this->customer), ['book' => 'nongst', 'amount' => 15000, 'method' => 'cash'])->assertRedirect();
        $this->assertSame('paid', $bill->fresh()->status);

        // Main app never shows it
        $this->actingAs($this->admin);
        $this->get('/invoices')->assertOk()->assertDontSee($bill->invoice_no);
        $this->get('/invoices/' . $bill->id)->assertNotFound();
        $this->get(route('crm.show', $this->customer))->assertOk()->assertDontSee($bill->invoice_no);
        $this->get('/')->assertOk();
        $this->get('/reports')->assertOk();
    }

    public function test_bullion_booking_delivery_and_balances(): void
    {
        $this->actingAs($this->admin);
        $this->post('/nongst/login', ['username' => 'owner', 'password' => 'Private@2026']);
        $today = now()->toDateString();
        $base = ['customer_id' => $this->customer->id, 'entry_date' => $today];

        // Advance booking: fix 10g fine @ ₹7,000 (no GST) = ₹70,000, ₹20,000 advance received
        $this->post(route('nongst.bullion.store'), $base + [
            'type' => 'rate_fix_sale', 'metal' => 'Gold', 'gross_weight' => 10, 'purity_pct' => 100,
            'rate' => 7000, 'gst_rate' => 3, 'settled_now' => 20000, 'payment_method' => 'cash',
        ])->assertSessionHasNoErrors();

        $sum = fn ($col, $metal = null) => (float) BullionEntry::withoutGlobalScope('gst_book')->where('customer_id', $this->customer->id)
            ->when($metal, fn ($q) => $q->where('metal', $metal))->sum($col);
        $this->assertEquals(50000, $sum('cash_delta'));            // still to collect
        $this->assertEquals(-10, $sum('metal_delta', 'Gold'));      // 10g to give

        // Deliver the booked metal, then collect the balance
        $this->post(route('nongst.bullion.store'), $base + ['type' => 'metal_issue', 'metal' => 'Gold', 'gross_weight' => 10, 'purity_pct' => 100]);
        $this->post(route('nongst.bullion.store'), $base + ['type' => 'cash_receipt', 'amount' => 50000, 'payment_method' => 'bank_transfer']);
        $this->assertEquals(0, $sum('cash_delta'));
        $this->assertEquals(0, $sum('metal_delta', 'Gold'));

        // Silver given on credit at 92.5 touch, price to be fixed later
        $this->post(route('nongst.bullion.store'), $base + ['type' => 'metal_issue', 'metal' => 'Silver', 'gross_weight' => 1000, 'purity_pct' => 92.5]);
        $this->assertEquals(925, $sum('metal_delta', 'Silver'));

        // Opening balance dated earlier shows up as opening in the period
        $this->post(route('nongst.bullion.opening'), [
            'customer_id' => $this->customer->id, 'entry_date' => now()->subYear()->toDateString(),
            'cash_amount' => 1000, 'cash_side' => 'payable', 'gold_fine' => 5, 'gold_side' => 'collect',
            'silver_fine' => 0, 'silver_side' => 'collect',
        ])->assertSessionHasNoErrors();

        $this->get(route('nongst.bullion.index'))->assertOk()->assertSee('Test Khata');
        $this->get(route('nongst.bullion.party', ['customer' => $this->customer, 'from' => now()->startOfMonth()->toDateString()]))
            ->assertOk()
            ->assertSee('1,000.00')   // opening ₹ (we owe)
            ->assertSee('925.000g');  // silver to collect
    }
}
