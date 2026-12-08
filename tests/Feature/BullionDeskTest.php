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
    }

    public function test_new_party_can_be_added_from_the_desk_and_comes_back_selected(): void
    {
        $this->post(route('bullion.party.store'), ['party_name' => 'Shree Bullion', 'party_phone' => '9000011111'])
            ->assertRedirect(route('bullion.index'))
            ->assertSessionHas('new_party_id');

        $party = Customer::where('phone', '9000011111')->firstOrFail();
        $this->assertSame('Shree Bullion', $party->name);

        $this->post(route('bullion.party.store'), ['party_name' => 'Duplicate', 'party_phone' => '9000011111'])
            ->assertSessionHasErrors('party_phone');
    }

    public function test_saving_with_print_goes_to_thermal_slip_showing_balance_to_collect_and_give(): void
    {
        $party = Customer::create(['customer_code' => 'CUST-9001', 'name' => 'Slip Party', 'phone' => '9000022222']);

        // 10g gold sold at ₹7,000, ₹20,000 received now → ₹50,000 to collect
        $response = $this->post(route('bullion.store'), [
            'customer_id' => $party->id, 'entry_date' => now()->toDateString(), 'type' => 'sale_fixed',
            'metal' => 'Gold', 'gross_weight' => 10, 'purity_pct' => 100, 'rate' => 7000, 'gst_rate' => 0,
            'settled_now' => 20000, 'payment_method' => 'cash', 'print_slip' => 1,
        ])->assertSessionHasNoErrors();

        $first = BullionEntry::where('customer_id', $party->id)->orderBy('id')->firstOrFail();
        $response->assertRedirect(route('bullion.print', ['entry' => $first->id, 'autoprint' => 1]));

        // 2kg silver handed over unpriced → silver to collect; 5g gold received unpriced → gold to give
        $this->post(route('bullion.store'), ['customer_id' => $party->id, 'entry_date' => now()->toDateString(), 'type' => 'metal_issue', 'metal' => 'Silver', 'gross_weight' => 2000, 'purity_pct' => 100]);
        $this->post(route('bullion.store'), ['customer_id' => $party->id, 'entry_date' => now()->toDateString(), 'type' => 'metal_receipt', 'metal' => 'Gold', 'gross_weight' => 5, 'purity_pct' => 100]);

        // Slip for the first voucher shows the balance as it stood then
        $this->get(route('bullion.print', $first->id))->assertOk()
            ->assertSee('BULLION SLIP')->assertSee('size: 80mm', false)
            ->assertSee('₹50,000.00 COLLECT', false)->assertSee('Received (cash)', false);

        // Desk shows the party's live position; statement prints on thermal with closing balances
        $this->get(route('bullion.index'))->assertOk()->assertSee('+ New Party')->assertSee('"silver":2000', false);
        $this->get(route('bullion.party', ['customer' => $party->id, 'thermal' => 1]))->assertOk()
            ->assertSee('BULLION STATEMENT')->assertSee('2,000.000g COLLECT', false)->assertSee('5.000g GIVE', false);

        // Without the tick it stays on the desk
        $this->post(route('bullion.store'), ['customer_id' => $party->id, 'entry_date' => now()->toDateString(), 'type' => 'cash_receipt', 'amount' => 100, 'payment_method' => 'cash'])
            ->assertRedirect();
        $this->assertStringNotContainsString('/bullion/print', $this->post(route('bullion.store'), ['customer_id' => $party->id, 'entry_date' => now()->toDateString(), 'type' => 'cash_receipt', 'amount' => 100, 'payment_method' => 'cash'])->headers->get('Location'));
    }
}
