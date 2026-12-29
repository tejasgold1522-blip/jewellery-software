<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\Customer;
use App\Models\Invoice;
use App\Models\User;
use App\Services\GstReturnData;
use App\Support\Gstin;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class B2bBillingTest extends TestCase
{
    use RefreshDatabase;

    private string $local;
    private string $other;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
        $this->actingAs(User::where('email', 'admin@jewelerp.in')->firstOrFail());
        // Made-up numbers with a correct check character
        $make = fn ($start) => $start . Gstin::checkChar($start . '0');
        $this->local = $make('29AAAAA0000A1Z');
        $this->other = $make('33BBBBB1111B1Z');
        Branch::query()->update(['gstin' => $make('29CCCCC2222C1Z')]);
    }

    private function bill(array $extra = [])
    {
        return $this->post(route('quick.store'), $extra + [
            'is_gst' => 1, 'is_b2b' => 1, 'gst_type' => 'intra', 'buyer_gstin' => $this->local, 'buyer_name' => 'Test Traders Pvt Ltd', 'buyer_address' => '12 Test Road, Mysuru',
            'customer_phone' => '9888800055', 'customer_name' => 'Test Owner', 'payment_method' => 'cash', 'paid_amount' => 77250,
            'items' => [['product_name' => 'Chain', 'metal_type' => 'Gold', 'purity' => '22K', 'weight' => 10, 'rate' => 7000, 'mc_type' => 'per_gram', 'mc_value' => 500]],
        ]);
    }

    public function test_gst_number_check(): void
    {
        $this->assertTrue(Gstin::valid($this->local));
        $this->assertTrue(Gstin::valid(' ' . strtolower(substr($this->local, 0, 5)) . ' ' . substr($this->local, 5)));
        $this->assertSame('Karnataka (29)', Gstin::state($this->local));
        $wrong = $this->local;
        $wrong[8] = '7';
        foreach (['', null, $wrong, substr($this->local, 1), '99' . substr($this->local, 2), "{$this->local}1"] as $g) {
            $this->assertFalse(Gstin::valid($g), (string) $g);
        }
    }

    public function test_b2b_bill_shows_company_and_gst_number(): void
    {
        $this->get(route('quick.index'))->assertOk()->assertSee('B2B bill')->assertSee('Company name');
        $this->bill(['buyer_gstin' => strtolower($this->local)])->assertSessionHasNoErrors()->assertRedirect();
        $inv = Invoice::latest('id')->firstOrFail();
        $this->assertSame([$this->local, 'Test Traders Pvt Ltd', '12 Test Road, Mysuru'], [$inv->buyer_gstin, $inv->buyer_name, $inv->buyer_address]);
        $this->assertEquals([1125, 1125, 0], [$inv->cgst_amount, $inv->sgst_amount, $inv->igst_amount]);

        $this->get(route('quick.print', $inv->id))->assertOk()->assertSeeInOrder(['Test Traders Pvt Ltd', $this->local, '12 Test Road', 'Contact: Test Owner'])
            ->assertSee('Place of supply: Karnataka (29)');
        $this->get(route('pos.invoice', $inv->id))->assertOk()->assertSee('Test Traders Pvt Ltd')->assertSee($this->local);
        $this->get(route('pos.invoices'))->assertOk()->assertSee('B2B')->assertSee($this->local);

        // Remembered for the next bill
        $c = Customer::where('phone', '9888800055')->firstOrFail();
        $this->assertSame([$this->local, 'Test Traders Pvt Ltd', 'Test Owner'], [$c->gstin, $c->company_name, $c->name]);
        $this->get(route('quick.index'))->assertSee($this->local);
        $this->get(route('crm.show', $c))->assertOk()->assertSee('Test Traders Pvt Ltd');

        // No mobile: found by GST number. A changed company name never alters the old bill
        $this->bill(['customer_phone' => '', 'customer_name' => '', 'buyer_name' => 'New Name LLP'])->assertSessionHasNoErrors();
        $this->assertSame($c->id, Invoice::latest('id')->first()->customer_id);
        $this->assertSame('Test Traders Pvt Ltd', $inv->fresh()->buyer_name);
        $this->assertSame('New Name LLP', $c->fresh()->company_name);
    }

    public function test_buyer_of_another_state_pays_igst(): void
    {
        $this->bill(['buyer_gstin' => $this->other, 'gst_type' => 'inter'])->assertSessionHasNoErrors();
        $inv = Invoice::latest('id')->firstOrFail();
        $this->assertEquals([0, 0, 2250], [$inv->cgst_amount, $inv->sgst_amount, $inv->igst_amount]);
        $this->get(route('quick.print', $inv->id))->assertSee('IGST @ 3%')->assertSee('Place of supply: Tamil Nadu (33)');
    }

    public function test_wrong_details_are_refused_and_ordinary_bills_stay_b2c(): void
    {
        $count = Invoice::allBooks()->count();
        $this->bill(['buyer_gstin' => substr($this->local, 0, 14) . ($this->local[14] === 'A' ? 'B' : 'A')])->assertSessionHasErrors('buyer_gstin');
        $this->bill(['buyer_gstin' => ''])->assertSessionHasErrors('buyer_gstin');
        $this->bill(['buyer_name' => ' '])->assertSessionHasErrors('buyer_name');
        $this->assertSame($count, Invoice::allBooks()->count());

        $this->bill(['is_b2b' => 0])->assertSessionHasNoErrors();
        $this->assertNull(Invoice::latest('id')->first()->buyer_gstin);
        $this->get(route('quick.print', Invoice::latest('id')->first()->id))->assertSee('Test Owner')->assertDontSee('Place of supply');
        $this->bill(['is_gst' => 0])->assertSessionHasNoErrors();
        $this->assertNull(Invoice::allBooks()->latest('id')->first()->buyer_gstin);
        $this->assertNull(Customer::where('phone', '9888800055')->first()->gstin);
    }

    public function test_gst_filing_separates_b2b_and_b2c(): void
    {
        $this->bill()->assertSessionHasNoErrors();
        $this->bill(['is_b2b' => 0, 'customer_phone' => '9888800056'])->assertSessionHasNoErrors();
        $today = now()->toDateString();
        $sales = GstReturnData::build($today, $today)['sales'];
        [$b2b, $b2c] = GstReturnData::byBuyerType($sales);
        $this->assertSame([1, 75000.0, 2250.0], [$b2b['invoices'], $b2b['taxable'], $b2b['gst']]);
        $this->assertSame(count($sales) - 1, $b2c['invoices']);

        $this->get(route('finance.gst', ['from' => $today, 'to' => $today]))->assertOk()->assertSee('with GST number')->assertSee($this->local);
        $csv = $this->get(route('finance.gst-sales', ['from' => $today, 'to' => $today]))->streamedContent();
        $rows = array_map(fn ($l) => str_getcsv($l, ',', '"', '\\'), explode("\n", trim($csv)));
        $head = collect($rows)->first(fn ($r) => in_array('Buyer GSTIN', $r));
        $line = collect($rows)->first(fn ($r) => in_array($this->local, $r));
        $total = collect($rows)->first(fn ($r) => $r[0] === 'TOTAL');
        $this->assertCount(count($head), $line);
        $this->assertCount(count($head), $total);
        $row = array_combine($head, $line);
        $this->assertSame(['B2B', 'Test Traders Pvt Ltd', 'Karnataka (29)', '75000.00'], [$row['Type'], $row['Customer'], $row['Place of supply'], $row['Taxable value']]);
        $this->assertSame('75000.00', collect($rows)->first(fn ($r) => $r[0] === 'B2B')[2]);
    }
}
