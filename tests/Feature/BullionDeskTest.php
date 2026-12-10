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
            ->assertSessionHasErrors('gross_weight');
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
        $this->post(route('nongst.bullion.store'), $base + ['fine_override' => 99])->assertSessionHasErrors('fine_override');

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
