<?php

namespace Tests\Feature;

use App\Http\Controllers\SalesHeatmapController as Heat;
use App\Models\Branch;
use App\Models\Customer;
use App\Models\CustomOrder;
use App\Models\Invoice;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SalesHeatmapTest extends TestCase
{
    use RefreshDatabase;

    private int $n = 0;

    private function bill(string $at, float $amount, bool $gst = true, string $status = 'paid'): Invoice
    {
        return Invoice::create(['invoice_no' => 'HM-' . ++$this->n, 'branch_id' => Branch::value('id'), 'is_gst' => $gst, 'invoice_type' => 'sale', 'gst_type' => 'intra',
            'subtotal' => $amount, 'grand_total' => $amount, 'paid_amount' => $amount, 'balance_due' => 0, 'status' => $status, 'billed_at' => $at]);
    }

    private function order(array $extra): CustomOrder
    {
        $order = new CustomOrder($extra + ['order_no' => 'HMO-' . ++$this->n, 'branch_id' => Branch::value('id'), 'customer_id' => Customer::value('id'), 'title' => 'Test Ring',
            'metal_type' => 'Gold', 'purity' => '22K', 'estimated_weight' => 5, 'estimated_amount' => 40000, 'status' => 'pending_approval']);
        $order->save();

        return $order;
    }

    public function test_month_is_split_by_day_without_counting_orders_twice(): void
    {
        $this->travelTo('2026-03-20 12:00:00');
        $this->seed();
        Invoice::allBooks()->update(['status' => 'cancelled']);
        CustomOrder::query()->update(['status' => 'cancelled']);

        $this->bill('2026-03-01 00:00:00', 1000);
        $this->bill('2026-03-05 10:00:00', 20000);
        $this->bill('2026-03-05 11:00:00', 30000, false);
        $this->bill('2026-03-05 12:00:00', 99999, true, 'cancelled');
        $this->bill('2026-03-31 23:59:59', 7000);
        $this->bill('2026-04-01 00:00:00', 5555);
        $this->bill('2026-02-28 23:59:59', 6666);
        // Sold for 42,000: 30,000 advance and 2,000 old metal already given, so only 10,000 is left on the bill
        $delivered = $this->bill('2026-03-05 13:00:00', 10000, false);
        $delivered->update(['advance_adjusted' => 30000, 'old_gold_deduction' => 2000]);
        $this->order(['booked_on' => '2026-02-10', 'status' => 'delivered', 'is_gst' => false, 'invoice_id' => $delivered->id]);
        $this->order(['booked_on' => '2026-03-06', 'estimated_amount' => 60000]);
        $this->order(['estimated_amount' => 15000]); // no booking date: the day it was entered
        $this->order(['booked_on' => '2026-03-06', 'estimated_amount' => 80000, 'status' => 'cancelled']);

        $this->get('/nongst/heatmap')->assertRedirect('/nongst/login');
        $this->post('/nongst/login', ['username' => 'owner', 'password' => 'Private@2026']);

        $res = $this->get(route('nongst.heatmap'))->assertOk()->assertSee('Sales Heatmap')->assertSee('March 2026');
        $days = $res->viewData('days');
        $this->assertCount(31, $days);
        $this->assertEquals(['total' => 92000, 'bills' => 50000, 'orders' => 42000, 'booked' => 0, 'bills_n' => 2, 'orders_n' => 1, 'booked_n' => 0], $days['2026-03-05']);
        $this->assertEquals([0, 60000, 1], [$days['2026-03-06']['total'], $days['2026-03-06']['booked'], $days['2026-03-06']['booked_n']]);
        $this->assertEquals(15000, $days['2026-03-20']['booked']);
        $this->assertEquals([1000, 7000], [$days['2026-03-01']['total'], $days['2026-03-31']['total']]);
        $sum = $res->viewData('sum');
        $this->assertEquals([100000, 58000, 42000, 75000], [$sum['total'], $sum['bills'], $sum['orders'], $sum['booked']]);
        $this->assertSame('2026-03-05', $res->viewData('best'));
        $res->assertSee('data-day="2026-03-05" data-level="5"', false)->assertSee('data-day="2026-03-04" data-level="0"', false)->assertDontSee('data-day="2026-03-25"', false);

        // Overview gives the same totals, at full value
        $over = $this->get(route('nongst.dashboard', ['tab' => 'all', 'from' => '2026-03-01', 'to' => '2026-03-31']))->assertOk()->assertSee('Advance / old metal')->assertSee('42,000.00')->assertSee('32,000.00');
        $stats = $over->viewData('stats');
        $this->assertEquals([28000, 72000, 100000, 5], [$stats['gst']['sales'], $stats['nongst']['sales'], $stats['all']['sales'], $stats['all']['bills']]);

        // Every view, a chosen day, another month, and nonsense in the address
        foreach (array_keys(Heat::VIEWS) as $view) {
            $this->get(route('nongst.heatmap', ['view' => $view]))->assertOk()->assertViewHas('view', $view);
        }
        $this->get(route('nongst.heatmap', ['day' => '2026-03-05']))->assertOk()->assertSee('Custom order HMO-')->assertSee($delivered->invoice_no)->assertDontSee('No bills on this day');
        $this->assertEquals(6666, $this->get(route('nongst.heatmap', ['month' => '2026-02']))->viewData('sum')['total']);
        $this->get(route('nongst.heatmap', ['month' => '2026-13', 'view' => 'x', 'day' => 'abc']))->assertOk()->assertSee('March 2026');
        $this->get('/nongst/heatmap?month[]=1&view[]=2&day[]=3')->assertOk();
        $this->get(route('nongst.heatmap', ['month' => '2025-01']))->assertOk()->assertSee('No entries this month');
    }

    public function test_colours_run_light_to_dark(): void
    {
        $steps = Heat::steps(collect([0, 100, 200, 300, 400, 500, 600, 700, 800, 900, 100000]));
        $this->assertSame([200.0, 400.0, 600.0, 800.0, 100000.0], $steps);
        $this->assertSame([0, 1, 2, 5, 5], array_map(fn ($v) => Heat::level($v, $steps), [0.0, 100.0, 300.0, 900.0, 100000.0]));
        $this->assertSame([], Heat::steps(collect([0, 0])));
        $this->assertSame(5, Heat::level(50, Heat::steps(collect([50]))));
    }
}
