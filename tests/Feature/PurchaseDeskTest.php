<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\PurchaseInvoice;
use App\Models\Supplier;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PurchaseDeskTest extends TestCase
{
    use RefreshDatabase;

    private Branch $branch;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
        $this->actingAs(User::where('email', 'admin@jewelerp.in')->firstOrFail());
        $this->branch = Branch::main();
        $this->branch->update(['gstin' => '29ADRPR0871Q1ZF']); // Karnataka
    }

    private function buy(array $over = [])
    {
        return $this->post(route('purchases.store'), $over + [
            'is_gst' => 1, 'supplier_name' => 'Sri Bullion', 'supplier_gstin' => '29AAAAA1111A1Z5',
            'branch_id' => $this->branch->id, 'bill_date' => now()->subDays(1)->toDateString(), 'supplier_bill_no' => 'SB/77',
            'item_name' => 'Silver bar', 'metal_type' => 'Silver', 'purity' => '999', 'metal_weight' => 1000, 'metal_rate' => 90,
            'taxable_value' => 90000, 'gst_rate' => 3, 'total_amount' => 92700, 'paid_amount' => 50000, 'payment_method' => 'bank_transfer',
        ]);
    }

    public function test_gst_purchase_gives_input_tax_credit_split_by_state(): void
    {
        $this->buy()->assertRedirect(route('purchases.index'));
        $p = PurchaseInvoice::latest('id')->first();
        $this->assertTrue($p->is_gst);
        $this->assertSame('SB/77', $p->supplier_bill_no);
        $this->assertSame('7106', $p->hsn);
        $this->assertSame('intra', $p->gst_type);
        $this->assertEquals([1350, 1350, 0], [(float) $p->cgst_amount, (float) $p->sgst_amount, (float) $p->igst_amount]);
        $this->assertSame('partial', $p->status);
        $this->assertMatchesRegularExpression('/^PUR-\d{4}-\d{4}$/', $p->bill_no);

        // Supplier from another state → IGST; GST amount typed as on the bill
        $this->buy(['supplier_name' => 'Mumbai Gold', 'supplier_gstin' => '27BBBBB2222B1Z5', 'supplier_bill_no' => 'MG-1',
            'metal_type' => 'Gold', 'taxable_value' => 700000, 'gst_amount' => 21000.40, 'total_amount' => 721000])->assertRedirect();
        $g = PurchaseInvoice::latest('id')->first();
        $this->assertSame('inter', $g->gst_type);
        $this->assertEquals(21000.40, (float) $g->igst_amount);
        $this->assertEquals(-0.40, (float) $g->round_off);

        $this->get(route('purchases.index'))->assertOk()->assertSee('SB/77')->assertSee('MG-1');

        // ITC shows in the GST report with the net payable
        $csv = $this->get(route('finance.gst-sales', ['from' => now()->subDays(1)->toDateString(), 'to' => now()->toDateString()]))->streamedContent();
        $this->assertStringContainsString('PURCHASES — INPUT TAX CREDIT', $csv);
        $this->assertStringContainsString('SB/77', $csv);
        $this->assertStringContainsString('29AAAAA1111A1Z5', $csv);
        $this->assertStringContainsString('"Input tax credit (purchases)",1350.00,1350.00,21000.40,23700.40', $csv);
    }

    public function test_gst_filing_screen_and_invoices_screen_show_output_and_input_gst(): void
    {
        $this->buy(['bill_date' => now()->toDateString()])->assertRedirect();   // ITC ₹2,700
        $out = (float) \App\Models\Invoice::where('status', '!=', 'cancelled')->whereBetween('billed_at', [now()->startOfMonth(), now()->endOfDay()])
            ->get()->sum(fn ($i) => $i->cgst_amount + $i->sgst_amount + $i->igst_amount);
        $fmt = fn ($v) => \App\Support\Inr::format($v, 2);
        $itc = (float) PurchaseInvoice::whereDate('bill_date', '>=', now()->startOfMonth()->toDateString())->whereDate('bill_date', '<=', now()->toDateString())
            ->get()->sum(fn ($p) => $p->totalGst());   // the demo data has a purchase bill too
        $this->assertGreaterThanOrEqual(2700, $itc);

        $this->get(route('finance.gst'))->assertOk()
            ->assertSee('Output GST (sales)')->assertSee('₹' . $fmt($out))
            ->assertSee('Input GST (purchases — ITC)')->assertSee('₹' . $fmt($itc))
            ->assertSee('₹' . $fmt(abs($out - $itc)))->assertSee('SB/77')->assertSee('29AAAAA1111A1Z5');

        $this->get(route('pos.invoices'))->assertOk()
            ->assertSee('Output GST · ' . now()->format('M Y'))->assertSee('Input GST (ITC)')->assertSee('₹' . $fmt($itc))->assertSee('GST filing data');

        // A period without bills
        $this->get(route('finance.gst', ['from' => '2025-01-01', 'to' => '2025-01-31']))->assertOk()->assertSee('No GST purchase bills in this period.');
    }

    public function test_non_gst_purchase_is_kept_in_private_books(): void
    {
        $this->buy(['is_gst' => 0, 'supplier_name' => 'Local Karigar', 'supplier_gstin' => '', 'supplier_bill_no' => '', 'taxable_value' => '', 'total_amount' => 45000])
            ->assertRedirect(route('purchases.index'));
        $p = PurchaseInvoice::withoutGlobalScope('gst_book')->latest('id')->first();
        $this->assertFalse($p->is_gst);
        $this->assertMatchesRegularExpression('/^NPU-\d{4}-0001$/', $p->bill_no);
        $this->assertEquals(0, $p->totalGst());

        // Not in the main app or the GST report; listed in Private Books
        $this->assertNull(PurchaseInvoice::find($p->id));
        $this->get(route('purchases.index'))->assertOk()->assertSee('Purchase bill ' . $p->bill_no . ' saved'); // the one-time "saved" message
        $this->get(route('purchases.index'))->assertOk()->assertDontSee($p->bill_no)->assertDontSee('Local Karigar</div>', false);
        $csv = $this->get(route('finance.gst-sales', ['from' => now()->subDays(1)->toDateString(), 'to' => now()->toDateString()]))->streamedContent();
        $this->assertStringNotContainsString('Local Karigar', $csv);

        $this->post('/nongst/login', ['username' => 'owner', 'password' => 'Private@2026']);
        $this->get(route('nongst.purchases.index'))->assertOk()->assertSee($p->bill_no)->assertSee('NON-GST');
        $this->post(route('nongst.purchases.store'), ['is_gst' => 0, 'supplier_name' => 'Local Karigar', 'branch_id' => $this->branch->id,
            'bill_date' => now()->toDateString(), 'metal_type' => 'Other', 'item_name' => 'Packing boxes', 'total_amount' => 1200])
            ->assertRedirect(route('nongst.purchases.index'));
        $this->assertSame(1, Supplier::where('name', 'Local Karigar')->count());
    }

    public function test_gst_purchase_needs_supplier_gstin_and_bill_no_and_matching_total(): void
    {
        $this->buy(['supplier_gstin' => ''])->assertSessionHasErrors('supplier_gstin');
        $this->buy(['supplier_bill_no' => ''])->assertSessionHasErrors('supplier_bill_no');
        $this->buy(['total_amount' => 95000])->assertSessionHasErrors('total_amount');
        $this->buy(['bill_date' => now()->addDay()->toDateString()])->assertSessionHasErrors('bill_date');
        $this->assertSame(0, PurchaseInvoice::where('supplier_bill_no', 'SB/77')->count());
    }
}
