<?php

namespace Tests\Feature;

use App\Models\CustomOrder;
use App\Models\Customer;
use App\Models\NonGstAccount;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Custom design orders open only in the private book. */
class OrdersInPrivateBookTest extends TestCase
{
    use RefreshDatabase;

    public function test_orders_are_gone_from_the_main_screens_and_open_in_the_private_book(): void
    {
        $this->seed();
        $admin = User::where('email', 'admin@jewelerp.in')->firstOrFail();
        $this->actingAs($admin);
        $order = CustomOrder::create(['order_no' => 'CO-TEST-1', 'branch_id' => 1, 'customer_id' => Customer::firstOrFail()->id, 'title' => 'Test bangle',
            'metal_type' => 'Gold', 'purity' => '22K', 'estimated_weight' => 10, 'estimated_amount' => 50000, 'status' => 'in_production']);

        foreach (['/', '/workshop', '/staff', '/wages'] as $page) {
            $this->get($page)->assertOk()->assertDontSee('Custom Design Order')->assertDontSee('CO-TEST-1')->assertDontSee(route('orders.index') . '"', false);
        }

        // Old addresses lead to the same page in the private book, which asks for its own password
        $this->get("/orders/{$order->id}?a=1")->assertRedirect(url("/nongst/orders/{$order->id}?a=1"));
        $this->get('/orders/karigars')->assertRedirect(url('/nongst/orders/karigars'));
        $this->get("/nongst/orders/{$order->id}")->assertRedirect(route('nongst.login'));

        // Nothing can be changed from the main side
        $this->delete("/orders/{$order->id}")->assertRedirect(route('nongst.orders.index'));
        $this->post("/orders/{$order->id}/status", ['status' => 'cancelled'])->assertRedirect(route('nongst.orders.index'));
        $this->post("/orders/{$order->id}/pay", ['amount' => 500, 'method' => 'cash'])->assertRedirect(route('nongst.orders.index'));
        $this->assertSame('in_production', $order->fresh()->status);
        $this->assertSame(0, $order->payments()->count());

        $this->actingAs(NonGstAccount::firstOrFail(), 'nongst');
        $this->get(route('nongst.orders.index', ['status' => 'all']))->assertOk()->assertSee('CO-TEST-1')->assertSee('Custom Orders');
        $this->get(route('nongst.orders.show', $order->id))->assertOk()->assertSee('Test bangle');
        $this->travel(16)->minutes();
        $this->get(route('nongst.orders.index'))->assertRedirect(route('nongst.login'));     // locks when left idle
    }
}
