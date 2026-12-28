<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\Invoice;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class BillCopiesTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
        $this->actingAs(User::where('email', 'admin@jewelerp.in')->firstOrFail());
        Invoice::allBooks()->update(['billed_at' => '2020-01-01 10:00:00']);
        // Same time, made in a mixed order, as in an import
        foreach (['T-0014', 'T-0009', 'T-0015', 'T-0011'] as $no) {
            $this->bill($no, '2026-05-02 12:00:00');
        }
        $this->bill('T-0016', '2026-05-03 09:00:00');
        $this->bill('T-0017', '2026-05-03 08:00:00', ['status' => 'cancelled']);
        $this->bill('N-0001', '2026-05-02 12:00:00', ['is_gst' => false]);
        $this->bill('T-0099', '2026-06-09 12:00:00');
    }

    private function bill(string $no, string $at, array $extra = []): void
    {
        Invoice::create($extra + ['invoice_no' => $no, 'branch_id' => Branch::first()->id, 'customer_name' => 'Test Customer', 'is_gst' => true,
            'invoice_type' => 'sale', 'status' => 'paid', 'grand_total' => 1030, 'subtotal' => 1000, 'paid_amount' => 1030, 'billed_at' => $at]);
    }

    public function test_bills_are_listed_by_date_and_then_number(): void
    {
        $this->get(route('pos.invoices', ['search' => 'T-']))->assertOk()
            ->assertSeeInOrder(['T-0099', 'T-0017', 'T-0016', 'T-0015', 'T-0014', 'T-0011', 'T-0009']);
        $gst = \App\Services\GstReturnData::build('2026-05-01', '2026-05-31');
        $this->assertSame(['T-0009', 'T-0011', 'T-0014', 'T-0015', 'T-0016'], array_column($gst['sales'], 'invoice_no'));
    }

    public function test_one_button_on_gst_filing_prints_all_duplicates_of_the_period(): void
    {
        $period = ['from' => '2026-05-01', 'to' => '2026-05-31'];
        $link = route('pos.copies', $period + ['filing' => 1, 'autoprint' => 1]);
        $this->get(route('finance.gst', $period))->assertOk()->assertSee('Print all duplicate bills')
            ->assertSee('action="' . route('pos.copies') . '"', false)->assertSee('From date')->assertSee('To date')
            ->assertSee('name="from" required value="2026-05-01"', false)->assertSee('name="to" required value="2026-05-31"', false)
            ->assertSee('Yesterday')->assertSee('Last month');
        // A single day of the period
        $day = $this->get(route('pos.copies', ['from' => '2026-05-03', 'to' => '2026-05-03', 'filing' => 1, 'autoprint' => 1, 'size' => 'a4']))->assertOk();
        $this->assertSame(2, substr_count($day->getContent(), 'DUPLICATE COPY'));
        $res = $this->get($link)->assertOk()->assertSee(e(route('finance.gst', $period)), false)->assertDontSee('ESTIMATE');
        $this->assertSame(6, substr_count($res->getContent(), 'DUPLICATE COPY'));
        $this->assertStringContainsString("addEventListener('load'", $res->getContent());
        // Without the button, or with nothing to print, the print window does not open by itself
        $this->get(route('pos.copies', $period))->assertDontSee("addEventListener('load'", false);
        $this->get(route('pos.copies', ['from' => '2025-01-01', 'to' => '2025-01-02', 'autoprint' => 1]))->assertDontSee("addEventListener('load'", false);

        $other = Branch::create(['name' => 'Second Shop', 'code' => 'T2']);
        $this->bill('T-0020', '2026-05-04 12:00:00', ['branch_id' => $other->id]);
        $res = $this->get(route('pos.copies', $period + ['branch_id' => $other->id]))->assertOk()->assertSee('T-0020');
        $this->assertSame(1, substr_count($res->getContent(), 'DUPLICATE COPY'));
    }

    public function test_duplicate_copies_of_all_bills_of_a_period(): void
    {
        $this->get(route('pos.invoices'))->assertSee(route('pos.copies'), false);
        $period = ['from' => '2026-05-01', 'to' => '2026-05-31'];
        $res = $this->get(route('pos.copies', $period))->assertOk()
            ->assertSeeInOrder(['T-0009', 'T-0011', 'T-0014', 'T-0015', 'T-0016'])
            ->assertSee('CANCELLED')->assertDontSee('T-0099')->assertDontSee('ESTIMATE');
        $this->assertSame(6, substr_count($res->getContent(), 'DUPLICATE COPY'));
        $this->assertSame(3, substr_count($this->get(route('pos.copies', $period + ['size' => 'a4']))->assertSee('A4 landscape')->getContent(), 'class="page two"'));
        // Never in the main app, even when asked for
        $this->get(route('pos.copies', $period + ['book' => 'all']))->assertDontSee('ESTIMATE');
        // Dates the wrong way round still give the period
        $this->assertSame(6, substr_count($this->get(route('pos.copies', ['from' => '2026-05-31', 'to' => '2026-05-01']))->assertOk()->getContent(), 'DUPLICATE COPY'));
        $this->get(route('pos.copies', ['from' => '2025-01-01', 'to' => '2025-01-02']))->assertOk()->assertSee('No bills in this period');

        // The customer's own print has no copy label
        $this->get(route('quick.print', Invoice::where('invoice_no', 'T-0009')->value('id')))->assertOk()->assertDontSee('DUPLICATE COPY');

        $this->get(route('nongst.copies'))->assertRedirect();
        $this->post('/nongst/login', ['username' => 'owner', 'password' => 'Private@2026']);
        $this->assertSame(7, substr_count($this->get(route('nongst.copies', $period))->assertOk()->assertSee('ESTIMATE')->getContent(), 'DUPLICATE COPY'));
        $this->get(route('nongst.copies', $period + ['book' => 'nongst']))->assertOk()->assertDontSee('T-0009');
        $this->get(route('nongst.dashboard', $period))->assertOk()->assertSee('Duplicate copies of bills');
    }
}
