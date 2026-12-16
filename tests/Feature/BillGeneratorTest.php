<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\Invoice;
use App\Models\User;
use App\Services\SilverBillGenerator;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class BillGeneratorTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
        $this->actingAs(User::where('email', 'admin@jewelerp.in')->firstOrFail());
        $this->post('/nongst/login', ['username' => 'owner', 'password' => 'Private@2026']); // generator lives in Private Books
    }

    public function test_generator_is_only_in_private_books(): void
    {
        $this->post('/nongst/logout');
        $this->actingAs(User::where('email', 'admin@jewelerp.in')->firstOrFail());
        $this->get('/bill-generator')->assertNotFound();
        $this->assertContains('auth:nongst', app('router')->getRoutes()->getByName('nongst.generator.store')->gatherMiddleware());
        $this->get(route('quick.index'))->assertOk()->assertDontSee('Bill generator');
        $this->get(route('dashboard'))->assertOk()->assertDontSee('Bill Generator');
    }

    public function test_plan_hits_the_exact_amount_for_many_amounts(): void
    {
        $g = app(SilverBillGenerator::class);
        foreach ([150, 999, 1234, 4567, 25000, 87313] as $amount) {
            foreach ([90, 162, 175.5] as $rate) {
                foreach ([0, 10, 25] as $mc) {
                    $p = $g->plan($amount, $rate, $mc, true);
                    $this->assertNotNull($p, "amount {$amount} rate {$rate} mc {$mc}");
                    $this->assertEquals($amount, $p['total']);
                    $this->assertSame(0, $p['item']['wastage_pct']);
                    $this->assertSame(0, $p['item']['stone_weight']);
                }
            }
        }
        $p = $g->plan(5000, 162, 15, true);
        $this->assertEquals(27.425, $p['weight']);
    }

    public function test_generates_back_dated_gst_bills_for_each_person(): void
    {
        $day = now()->subDays(3)->toDateString();
        $this->post(route('nongst.generator.store'), [
            'bill_date' => $day,
            'gst_type' => 'intra',
            'purity' => '925',
            'rate' => 162,
            'mc_per_gram' => 15,
            'item_name' => 'Silver Payal',
            'rows' => [
                ['phone' => '9811100001', 'name' => 'Ramesh', 'amount' => 5000, 'mode' => 'upi', 'reference' => 'UTR123'],
                ['phone' => '9811100002', 'name' => 'Sunita', 'amount' => 1800, 'mode' => 'cash'],
                ['phone' => '', 'name' => '', 'amount' => 750, 'mode' => 'cash'], // walk-in
                ['phone' => '', 'name' => '', 'amount' => '', 'mode' => 'upi'],   // blank row ignored
            ],
        ])->assertRedirect(route('nongst.generator.done'));

        $bills = Invoice::latest('id')->take(3)->get()->sortBy('id')->values();
        $this->assertCount(3, $bills);
        foreach ($bills as $b) {
            $this->assertTrue($b->is_gst);
            $this->assertSame($day, $b->billed_at->toDateString());
            $this->assertSame('paid', $b->status);
            $this->assertSame('Silver', $b->items->first()->metal_type);
            $this->assertEquals(0, $b->items->first()->wastage_value);
        }
        $this->assertEquals([5000, 1800, 750], $bills->pluck('grand_total')->map(fn ($v) => (float) $v)->all());
        $this->assertEquals(27.425, (float) $bills[0]->items->first()->net_weight);
        $this->assertSame('Silver Payal', $bills[0]->items->first()->product_name);
        $this->assertSame('Ramesh', Customer::where('phone', '9811100001')->value('name'));
        $this->assertDatabaseHas('customer_receipts', ['method' => 'upi', 'reference_no' => 'UTR123', 'amount' => 5000]);

        $this->get(route('nongst.generator.done'))->assertOk()->assertSee($bills[0]->invoice_no)->assertSee('27.425 g')->assertSee('UPI');
        $this->get(route('nongst.generator.print'))->assertOk()->assertSee('TAX INVOICE')
            ->assertSee($bills[0]->invoice_no)->assertSee($bills[2]->invoice_no)->assertSee(now()->subDays(3)->format('d-m-Y'));
    }

    public function test_split_payment_part_upi_part_cash(): void
    {
        $base = ['bill_date' => now()->toDateString(), 'gst_type' => 'intra', 'purity' => '925', 'rate' => 162, 'mc_per_gram' => 15];
        $this->post(route('nongst.generator.store'), $base + ['rows' => [
            ['phone' => '9811100009', 'name' => 'Kumar', 'amount' => 12000, 'mode' => 'split', 'upi_amount' => 10000, 'reference' => 'UTR9'],
        ]])->assertRedirect(route('nongst.generator.done'));

        $bill = Invoice::latest('id')->first();
        $this->assertEquals(12000, (float) $bill->grand_total);
        $this->assertSame('paid', $bill->status);
        $this->assertDatabaseHas('customer_receipts', ['method' => 'upi', 'amount' => 10000, 'reference_no' => 'UTR9']);
        $this->assertDatabaseHas('customer_receipts', ['method' => 'cash', 'amount' => 2000]);
        $this->get(route('nongst.generator.done'))->assertOk()->assertSee('UPI, Cash');

        // UPI part missing, or not less than the total, is refused
        $this->post(route('nongst.generator.store'), $base + ['rows' => [['amount' => 5000, 'mode' => 'split']]])
            ->assertSessionHasErrors('rows.0.upi_amount');
        $this->post(route('nongst.generator.store'), $base + ['rows' => [['amount' => 5000, 'mode' => 'split', 'upi_amount' => 5000]]])
            ->assertSessionHasErrors('rows.0.upi_amount');
    }

    public function test_gst_sales_report_downloads_for_filing(): void
    {
        $day = now()->subDays(2)->toDateString();
        $this->post(route('nongst.generator.store'), ['bill_date' => $day, 'gst_type' => 'intra', 'purity' => '925', 'rate' => 162, 'mc_per_gram' => 15,
            'rows' => [
                ['phone' => '9811100011', 'name' => 'Ravi', 'amount' => 10300, 'mode' => 'upi'],
                ['phone' => '', 'name' => '', 'amount' => 12000, 'mode' => 'split', 'upi_amount' => 10000],
            ]])->assertRedirect();
        $bills = Invoice::latest('id')->take(2)->get()->sortBy('id')->values();
        $this->actingAs(User::where('email', 'admin@jewelerp.in')->firstOrFail(), 'web'); // report is in the main app (Finance)

        $res = $this->get(route('finance.gst-sales', ['from' => $day, 'to' => $day]));
        $res->assertOk();
        $this->assertStringContainsString('attachment; filename=GST-Sales-' . $day . '-to-' . $day . '.csv', $res->headers->get('content-disposition'));
        $csv = $res->streamedContent();
        $taxable = $bills->sum(fn ($b) => $b->items->sum('taxable_value'));
        $gst = $bills->sum(fn ($b) => $b->cgst_amount + $b->sgst_amount);

        $this->assertStringContainsString($bills[0]->invoice_no, $csv);
        $this->assertStringContainsString($bills[1]->invoice_no, $csv);
        $this->assertStringContainsString('Ravi', $csv);
        $this->assertStringContainsString('UPI + Cash', $csv);
        $this->assertStringContainsString('TOTAL,"2 invoices"', $csv);
        $this->assertStringContainsString(number_format($taxable, 2, '.', ''), $csv);
        $this->assertStringContainsString(number_format($gst, 2, '.', ''), $csv);
        $this->assertStringContainsString('HSN-WISE SUMMARY', $csv);
        $this->assertStringContainsString('7113,"Silver jewellery",GMS', $csv);
        $this->assertStringContainsString('3.00,2,' . number_format($taxable, 2, '.', ''), $csv);

        // Other days are left out; to-date before from-date is refused
        $this->assertStringNotContainsString($bills[0]->invoice_no, $this->get(route('finance.gst-sales', ['from' => now()->toDateString(), 'to' => now()->toDateString()]))->streamedContent());
        $this->get(route('finance.gst-sales', ['from' => $day, 'to' => now()->subDays(5)->toDateString()]))->assertSessionHasErrors('to');
        $this->get(route('finance.index'))->assertOk()->assertSee('GST sales report for filing');
    }

    public function test_future_date_and_tiny_amounts_are_refused(): void
    {
        $base = ['purity' => '925', 'rate' => 162, 'mc_per_gram' => 15, 'rows' => [['amount' => 1000, 'mode' => 'cash']]];
        $this->post(route('nongst.generator.store'), $base + ['bill_date' => now()->addDay()->toDateString()])->assertSessionHasErrors('bill_date');
        $this->post(route('nongst.generator.store'), ['bill_date' => now()->toDateString(), 'rows' => [['amount' => 0, 'mode' => 'cash']]] + $base)
            ->assertSessionHasErrors();
        $this->assertSame(0, Invoice::where('notes', 'Bill generator')->count());
        $this->get(route('nongst.generator.index'))->assertOk()->assertSee('Bill date')->assertSee('GST Tax Invoices');
    }
}
