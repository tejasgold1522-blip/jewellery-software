<?php

namespace Tests\Feature;

use App\Models\BullionEntry;
use App\Models\Customer;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class BullionDeskTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
        $this->actingAs(User::where('email', 'admin@jewelerp.in')->firstOrFail());
        $this->post('/nongst/login', ['username' => 'owner', 'password' => 'Private@2026']); // bullion lives in Private Books
    }

    public function test_new_party_can_be_added_from_the_desk_and_comes_back_selected(): void
    {
        $this->post(route('nongst.bullion.party.store'), ['party_name' => 'Shree Bullion', 'party_phone' => '9000011111'])
            ->assertRedirect(route('nongst.bullion.index'))
            ->assertSessionHas('new_party_id');

        $party = Customer::where('phone', '9000011111')->firstOrFail();
        $this->assertSame('Shree Bullion', $party->name);

        $this->post(route('nongst.bullion.party.store'), ['party_name' => 'Duplicate', 'party_phone' => '9000011111'])
            ->assertSessionHasErrors('party_phone');
    }

    public function test_saving_with_print_goes_to_thermal_slip_showing_balance_to_collect_and_give(): void
    {
        $party = Customer::create(['customer_code' => 'CUST-9001', 'name' => 'Slip Party', 'phone' => '9000022222']);

        // 10g gold sold at ₹7,000 (no GST) = ₹70,000, ₹20,000 received now → ₹50,000 to collect
        $response = $this->post(route('nongst.bullion.store'), [
            'customer_id' => $party->id, 'entry_date' => now()->toDateString(), 'type' => 'sale_fixed',
            'metal' => 'Gold', 'gross_weight' => 10, 'purity_pct' => 100, 'rate' => 7000, 'gst_rate' => 3,
            'settled_now' => 20000, 'payment_method' => 'cash', 'print_slip' => 1,
        ])->assertSessionHasNoErrors();

        $first = BullionEntry::withoutGlobalScope('gst_book')->where('customer_id', $party->id)->orderBy('id')->firstOrFail();
        $response->assertRedirect(route('nongst.bullion.print', ['entry' => $first->id, 'autoprint' => 1]));

        // 2kg silver handed over unpriced → silver to collect; 5g gold received unpriced → gold to give
        $this->post(route('nongst.bullion.store'), ['customer_id' => $party->id, 'entry_date' => now()->toDateString(), 'type' => 'metal_issue', 'metal' => 'Silver', 'gross_weight' => 2000, 'purity_pct' => 100]);
        $this->post(route('nongst.bullion.store'), ['customer_id' => $party->id, 'entry_date' => now()->toDateString(), 'type' => 'metal_receipt', 'metal' => 'Gold', 'gross_weight' => 5, 'purity_pct' => 100]);

        // Slip for the first voucher shows the balance as it stood then
        $this->get(route('nongst.bullion.print', $first->id))->assertOk()
            ->assertSee('BULLION SLIP')->assertSee('size: 80mm', false)
            ->assertSee('Previous balance')->assertSee('NEW BALANCE')
            ->assertSee('+ ₹50,000.00 (added)', false)
            ->assertSee('₹50,000.00 Due from you', false)->assertSee('Received from you (cash)', false);

        // Desk shows the party's live position; statement prints on thermal with closing balances
        $this->get(route('nongst.bullion.index'))->assertOk()->assertSee('+ New Party')->assertSee('"silver":2000', false);
        $this->get(route('nongst.bullion.party', ['customer' => $party->id, 'thermal' => 1]))->assertOk()
            ->assertSee('BULLION STATEMENT')->assertSee('2,000.000 g Due from you', false)->assertSee('5.000 g Due to you', false);

        // Without the tick it stays on the desk
        $this->post(route('nongst.bullion.store'), ['customer_id' => $party->id, 'entry_date' => now()->toDateString(), 'type' => 'cash_receipt', 'amount' => 100, 'payment_method' => 'cash'])
            ->assertRedirect();
        $this->assertStringNotContainsString('/bullion/print', $this->post(route('nongst.bullion.store'), ['customer_id' => $party->id, 'entry_date' => now()->toDateString(), 'type' => 'cash_receipt', 'amount' => 100, 'payment_method' => 'cash'])->headers->get('Location'));
    }

    public function test_impure_to_pure_exchange_moves_only_the_fine_difference_and_adds_charge(): void
    {
        $party = Customer::create(['customer_code' => 'CUST-9002', 'name' => 'Exchange Party', 'phone' => '9000033333']);
        $base = ['customer_id' => $party->id, 'entry_date' => now()->toDateString(), 'type' => 'exchange', 'metal' => 'Gold'];

        // 20g old gold @ 75% = 15g fine; pure 99.5 given back for the full fine (auto weight), ₹500 refining charge
        $this->post(route('nongst.bullion.store'), $base + [
            'gross_weight' => 20, 'purity_pct' => 75, 'pure_purity' => 99.5, 'pure_weight' => '', 'exchange_charge' => 500, 'print_slip' => 1,
        ])->assertSessionHasNoErrors()->assertRedirect();

        $sum = fn ($col) => round((float) BullionEntry::withoutGlobalScope('gst_book')->where('customer_id', $party->id)->sum($col), 3);
        $this->assertEqualsWithDelta(0, $sum('metal_delta'), 0.001);   // 15.075g @ 99.5 = 15.000 fine back
        $this->assertEquals(500, $sum('cash_delta'));
        $this->assertSame(['exchange_in', 'exchange_out', 'exchange_charge'], BullionEntry::withoutGlobalScope('gst_book')->where('customer_id', $party->id)->orderBy('id')->pluck('type')->all());

        $first = BullionEntry::withoutGlobalScope('gst_book')->where('customer_id', $party->id)->orderBy('id')->first();
        $this->get(route('nongst.bullion.print', $first->id))->assertOk()
            ->assertSee('Impure metal received from you')->assertSee('Pure metal given to you')->assertSee('Refining / labour charge');

        // Only 10g pure given back → 5g fine still due to the party
        $this->post(route('nongst.bullion.store'), $base + ['gross_weight' => 20, 'purity_pct' => 75, 'pure_purity' => 100, 'pure_weight' => 10])
            ->assertSessionHasNoErrors();
        $this->assertEqualsWithDelta(-5, $sum('metal_delta'), 0.001);

        $this->post(route('nongst.bullion.store'), $base + ['gross_weight' => 0, 'purity_pct' => 75, 'pure_purity' => 99.5])
            ->assertSessionHasErrors('bars.0.gross_weight');
    }

    public function test_exchange_takes_many_impure_silver_bars(): void
    {
        $party = Customer::create(['customer_code' => 'CUST-9005', 'name' => 'Bars Party', 'phone' => '9000055555']);
        // 3 impure silver bars: 1000g @ 80% = 800, 500g @ 70% = 350, 250.5g @ 90.1% = 225.7005 → rounded to 225.70
        $this->post(route('nongst.bullion.store'), [
            'customer_id' => $party->id, 'entry_date' => now()->toDateString(), 'type' => 'exchange', 'metal' => 'Silver',
            'bars' => [
                ['gross_weight' => 1000, 'purity_pct' => 80, 'fine_override' => ''],
                ['gross_weight' => 500, 'purity_pct' => 70, 'fine_override' => ''],
                ['gross_weight' => 250.5, 'purity_pct' => 90.1, 'fine_override' => 225.70],
                ['gross_weight' => '', 'purity_pct' => 99.9, 'fine_override' => ''], // empty row ignored
            ],
            'pure_purity' => 99.9, 'pure_weight' => '', 'exchange_charge' => 1500, 'print_slip' => 1,
        ])->assertSessionHasNoErrors()->assertRedirect();

        $rows = BullionEntry::withoutGlobalScope('gst_book')->where('customer_id', $party->id)->orderBy('id')->get();
        $in = $rows->where('type', 'exchange_in')->values();
        $this->assertCount(3, $in);
        $this->assertSame(1, $rows->pluck('voucher_no')->unique()->count());
        $this->assertEquals([800, 350, 225.7], $in->pluck('fine_weight')->map(fn ($v) => (float) $v)->all());
        $this->assertEquals(225.7005, (float) $in[2]->calc_fine_weight);
        $this->assertSame('Bar 1', $in[0]->notes);

        $out = $rows->firstWhere('type', 'exchange_out');
        $this->assertEquals(1375.7, (float) $out->fine_weight);               // pure back for the full fine
        $sum = fn ($col) => round((float) $rows->sum($col), 3);
        $this->assertEqualsWithDelta(0, $sum('metal_delta'), 0.002);
        $this->assertEquals(1500, $sum('cash_delta'));

        $this->get(route('nongst.bullion.print', $in[0]->id))->assertOk()
            ->assertSee('Total impure (3 bars) 1,750.500g', false)->assertSee('Fine 1,375.700 g', false)
            ->assertSee('Bar 2')->assertDontSee('225.7005');

        // A bar with no touch is refused
        $this->post(route('nongst.bullion.store'), [
            'customer_id' => $party->id, 'entry_date' => now()->toDateString(), 'type' => 'exchange', 'metal' => 'Silver',
            'bars' => [['gross_weight' => 100, 'purity_pct' => 80], ['gross_weight' => 50, 'purity_pct' => '']],
            'pure_purity' => 99.9,
        ])->assertSessionHasErrors('bars.1.purity_pct');
    }

    public function test_silver_exchange_keeps_metal_charge_per_kg(): void
    {
        $party = Customer::create(['customer_code' => 'CUST-9006', 'name' => 'Kg Party', 'phone' => '9000066666']);
        // 2 bars, fine 1000 + 500 = 1500 g; 13 g per kg kept = 19.5 g; pure 99.9 back for 1480.5 g fine
        $this->post(route('nongst.bullion.store'), [
            'customer_id' => $party->id, 'entry_date' => now()->toDateString(), 'type' => 'exchange', 'metal' => 'Silver',
            'bars' => [['gross_weight' => 1250, 'purity_pct' => 80], ['gross_weight' => 625, 'purity_pct' => 80]],
            'pure_purity' => 99.9, 'pure_weight' => '', 'metal_charge_per_kg' => 13, 'print_slip' => 1,
        ])->assertSessionHasNoErrors();

        $rows = BullionEntry::withoutGlobalScope('gst_book')->where('customer_id', $party->id)->orderBy('id')->get();
        $mc = $rows->firstWhere('type', 'exchange_metal_charge');
        $this->assertEquals(19.5, (float) $mc->fine_weight);
        $this->assertSame('13 g per kg on 1,500.000 g fine', $mc->notes);
        $out = $rows->firstWhere('type', 'exchange_out');
        $this->assertEquals(1481.982, (float) $out->gross_weight);   // 1480.5 / 0.999
        $this->assertEquals(1480.5, (float) $out->fine_weight);
        $this->assertEqualsWithDelta(0, (float) $rows->sum('metal_delta'), 0.002); // even

        $this->get(route('nongst.bullion.print', $rows->first()->id))->assertOk()
            ->assertSee('Metal charge')->assertSee('13 g per kg')->assertSee('Fine 19.500 g', false);
    }

    public function test_exchange_voucher_can_be_edited_keeping_its_number(): void
    {
        $party = Customer::create(['customer_code' => 'CUST-9007', 'name' => 'Edit Party', 'phone' => '9000077777']);
        $base = ['customer_id' => $party->id, 'entry_date' => now()->toDateString(), 'type' => 'exchange', 'metal' => 'Gold',
            'pure_purity' => 99.5, 'pure_weight' => ''];
        // Saved by mistake as Gold with 2 bars
        $this->post(route('nongst.bullion.store'), $base + ['bars' => [['gross_weight' => 1000, 'purity_pct' => 80], ['gross_weight' => 500, 'purity_pct' => 70]]])
            ->assertSessionHasNoErrors();
        $rows = fn () => BullionEntry::withoutGlobalScope('gst_book')->where('customer_id', $party->id)->orderBy('id')->get();
        $voucher = $rows()->first()->voucher_no;

        $this->get(route('nongst.bullion.party', $party->id))->assertSee(route('nongst.bullion.exchange.edit', $voucher), false);
        $this->get(route('nongst.bullion.index'))->assertSee(route('nongst.bullion.exchange.edit', $voucher), false);
        $this->get(route('nongst.bullion.exchange.edit', $voucher))->assertOk()
            ->assertSee('Edit exchange ' . $voucher)->assertSee('"gross":1000', false)->assertSee('"gross":500', false)
            ->assertSee('pureWeight: ""', false); // automatic pure weight follows the bars

        // Change to Silver, 3 bars, 13 g / kg metal charge, ₹500 refining received in UPI
        $this->put(route('nongst.bullion.exchange.update', $voucher), [
            'customer_id' => $party->id, 'entry_date' => now()->subDay()->toDateString(), 'metal' => 'Silver',
            'bars' => [['gross_weight' => 1000, 'purity_pct' => 80], ['gross_weight' => 500, 'purity_pct' => 70], ['gross_weight' => 250, 'purity_pct' => 60]],
            'pure_purity' => 99.9, 'pure_weight' => '', 'metal_charge_per_kg' => 13, 'exchange_charge' => 500,
            'settled_now' => 500, 'payment_method' => 'upi', 'notes' => 'corrected',
        ])->assertSessionHasNoErrors()->assertRedirect(route('nongst.bullion.party', $party->id));

        $after = $rows();
        $this->assertSame([$voucher], $after->pluck('voucher_no')->unique()->values()->all());
        $this->assertSame(['Silver'], $after->whereNotNull('metal')->pluck('metal')->unique()->values()->all());
        $this->assertCount(3, $after->where('type', 'exchange_in'));
        $this->assertEquals(16.9, (float) $after->firstWhere('type', 'exchange_metal_charge')->fine_weight); // 800+350+150 = 1300 g fine × 13 / 1000
        $this->assertEqualsWithDelta(0, (float) $after->sum('metal_delta'), 0.002);
        $this->assertEquals(0, (float) $after->sum('cash_delta'));     // ₹500 charge, ₹500 received
        $this->assertSame(now()->subDay()->toDateString(), $after->first()->entry_date->toDateString());
        $this->assertSame('Bar 1 · corrected', $after->first()->notes);

        // Edit page reads the metal charge back
        $this->get(route('nongst.bullion.exchange.edit', $voucher))->assertSee('perKg: 13', false)->assertSee('"gross":250', false);
        // Not an exchange → 404
        $this->get(route('nongst.bullion.exchange.edit', 'NBL-NOPE'))->assertNotFound();
    }

    public function test_booked_gold_can_be_delivered_without_charging_again(): void
    {
        $party = Customer::create(['customer_code' => 'CUST-9003', 'name' => 'Booking Party', 'phone' => '9000044444']);
        $base = ['customer_id' => $party->id, 'entry_date' => now()->toDateString()];

        // Book 100g at ₹13,000 (no GST) → 100g pending to give, ₹13,00,000 to collect
        $this->post(route('nongst.bullion.store'), $base + ['type' => 'rate_fix_sale', 'metal' => 'Gold', 'gross_weight' => 100, 'purity_pct' => 100, 'rate' => 13000, 'gst_rate' => 3]);
        $this->get(route('nongst.bullion.index', ['party' => $party->id, 'deliver' => 'Gold']))->assertOk()
            ->assertSee('Give Gold')->assertSee('Deliver booked / pending metal');

        // Deliver 40g now, 60g later
        $this->post(route('nongst.bullion.store'), $base + ['type' => 'metal_delivery', 'metal' => 'Gold', 'gross_weight' => 40, 'purity_pct' => 100, 'print_slip' => 1])
            ->assertSessionHasNoErrors();
        $sum = fn ($col) => round((float) BullionEntry::withoutGlobalScope('gst_book')->where('customer_id', $party->id)->sum($col), 3);
        $this->assertEquals(-60, $sum('metal_delta'));
        $this->assertEquals(1300000, $sum('cash_delta')); // no new charge

        $delivery = BullionEntry::withoutGlobalScope('gst_book')->where('customer_id', $party->id)->where('type', 'metal_delivery')->firstOrFail();
        $this->get(route('nongst.bullion.print', $delivery->id))->assertOk()
            ->assertSee('Booked metal delivered to you')->assertSee('100.000 g Due to you', false)->assertSee('60.000 g Due to you', false);

        $this->post(route('nongst.bullion.store'), $base + ['type' => 'metal_delivery', 'metal' => 'Gold', 'gross_weight' => 60, 'purity_pct' => 100]);
        $this->assertEquals(0, $sum('metal_delta'));
    }

    public function test_indian_digit_grouping(): void
    {
        $this->assertSame('1,23,45,678.50', \App\Support\Inr::format(12345678.5));
        $this->assertSame('1,34,275.85', \App\Support\Inr::format(134275.85));
        $this->assertSame('999.00', \App\Support\Inr::format(999));
        $this->assertSame('-1,50,000.00', \App\Support\Inr::format(-150000));
        $this->assertSame('2,000.000', \App\Support\Inr::format(2000, 3));
    }

    public function test_exchange_fine_can_be_rounded_and_exact_fine_is_kept_but_not_printed(): void
    {
        $party = Customer::create(['customer_code' => 'CUST-9004', 'name' => 'Round Party', 'phone' => '9000055555']);
        $base = ['customer_id' => $party->id, 'entry_date' => now()->toDateString(), 'type' => 'exchange', 'metal' => 'Gold',
            'gross_weight' => 10.237, 'purity_pct' => 91.6, 'pure_purity' => 99.5]; // exact fine 9.377092 → 9.3771

        $this->get(route('nongst.bullion.index'))->assertSee('fine_override', false);
        $this->post(route('nongst.bullion.store'), $base + ['fine_override' => 99])->assertSessionHasErrors('bars.0.fine_override');

        // Round 9.3771 up to 9.380 and give pure for that; balance even
        $this->post(route('nongst.bullion.store'), $base + ['fine_override' => 9.38, 'print_slip' => 1])->assertSessionHasNoErrors();
        $in = BullionEntry::withoutGlobalScope('gst_book')->where('customer_id', $party->id)->where('type', 'exchange_in')->firstOrFail();
        $out = BullionEntry::withoutGlobalScope('gst_book')->where('customer_id', $party->id)->where('type', 'exchange_out')->firstOrFail();
        $this->assertEquals(9.38, $in->fine_weight);
        $this->assertEquals(9.3771, $in->calc_fine_weight);
        $this->assertEquals(-9.38, $in->metal_delta);
        $this->assertEquals(9.427, $out->gross_weight); // 9.380 × 100 / 99.5
        $this->assertEqualsWithDelta(0, BullionEntry::withoutGlobalScope('gst_book')->where('customer_id', $party->id)->sum('metal_delta'), 0.0011);

        $this->get(route('nongst.bullion.print', $in->id))->assertOk()->assertSee('Fine 9.380 g', false)
            ->assertDontSee('9.3771')->assertDontSee('9.377 g', false);
        $this->get(route('nongst.bullion.index'))->assertSee('actual 9.3771g', false);

        // Left blank → exact fine (3 decimals) is credited
        $this->post(route('nongst.bullion.store'), $base);
        $plain = BullionEntry::withoutGlobalScope('gst_book')->where('customer_id', $party->id)->where('type', 'exchange_in')->orderByDesc('id')->firstOrFail();
        $this->assertEquals(9.377, $plain->fine_weight);
    }
}
