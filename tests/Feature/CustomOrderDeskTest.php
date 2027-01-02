<?php

namespace Tests\Feature;

use App\Models\CustomOrder;
use App\Models\Customer;
use App\Models\Invoice;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class CustomOrderDeskTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
        Storage::fake('local');
        $this->admin = User::where('email', 'admin@jewelerp.in')->firstOrFail();
        // Orders are kept in the private book; its idle lock is checked in OrdersInPrivateBookTest
        $this->actingAs(\App\Models\NonGstAccount::firstOrFail(), 'nongst');
        $this->withoutMiddleware(\App\Http\Middleware\NonGstSessionTimeout::class);
        $this->actingAs($this->admin);
    }

    private function png(string $name = 'design.png'): UploadedFile
    {
        return UploadedFile::fake()->createWithContent($name, base64_decode(
            'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNkYPhfDwAChwGA60e6kgAAAABJRU5ErkJggg=='
        ));
    }

    private function book(array $extra = []): CustomOrder
    {
        $this->post(route('nongst.orders.store'), $extra + [
            'customer_phone' => '9888800001',
            'customer_name' => 'Order Customer',
            'metal_type' => 'Gold',
            'purity' => '22K',
            'title' => 'Bridal necklace',
            'design_notes' => 'Ruby centre stone, antique finish',
            'estimated_weight' => 10,
            'locked_rate' => 7000,
            'making_charge' => 500,
            'estimated_amount' => 75000,
            'expected_delivery' => '2026-12-25',
            'photos' => [$this->png()],
            'advance' => 20000,
            'method' => 'upi',
        ])->assertRedirect();

        return CustomOrder::withoutGlobalScope('gst_book')->latest('id')->firstOrFail();
    }

    private function deliver(CustomOrder $order, string $book, array $extra = [], string $prefix = 'nongst.orders.')
    {
        return $this->post(route($prefix . 'deliver', $order->id), $extra + [
            'bill_type' => $book,
            'weight' => 10,
            'rate' => 7000,
            'mc_type' => 'per_gram',
            'mc_value' => 500,
            'method' => 'cash',
        ]);
    }

    public function test_booking_saves_photo_and_advance_and_prints_estimate_receipt(): void
    {
        $order = $this->book();

        $this->assertMatchesRegularExpression('/^CO-' . date('Y') . '-\d{4}$/', $order->order_no);
        $this->assertSame('Order Customer', $order->customer->name);
        $this->assertCount(1, $order->photos);
        Storage::disk('local')->assertExists($order->photos[0]);
        $this->assertNull($order->is_gst);
        $this->assertEquals(20000, $order->advanceTotal());
        $this->assertEquals(55000, $order->pendingAmount());

        // Order confirmation is A5 with photos and the booking advance on the same sheet
        $payment = $order->payments->first();
        $this->get(route('nongst.orders.receipt', $order->id))->assertOk()
            ->assertSee('size: A5', false)
            ->assertSee('CUSTOM ORDER CONFIRMATION')
            ->assertSee('Bridal necklace')
            ->assertSee(route('nongst.orders.photo', [$order->id, 0]), false)
            ->assertSee('Estimated amount')->assertSee('75,000.00')
            ->assertSee('Advance paid')->assertSee($payment->receipt_no)->assertSee('20,000.00')->assertSee('Balance (estimate)')->assertSee('55,000.00')
            ->assertDontSee('(thermal)')
            ->assertDontSee('GSTIN');

        // The booking advance reprints on A5; only a later one has a thermal receipt
        $this->assertSame($payment->id, $order->bookingAdvance()?->id);
        $this->travel(2)->days();
        $this->post(route('nongst.orders.pay', $order->id), ['amount' => 5000, 'method' => 'cash']);
        $later = $order->fresh()->payments->last();
        $this->get(route('nongst.orders.show', $order->id))->assertSee('A5 confirmation')
            ->assertSee(route('nongst.orders.receipt', [$order->id, 'payment' => $later->id]), false)
            ->assertDontSee(route('nongst.orders.receipt', [$order->id, 'payment' => $payment->id]), false);
        $this->get(route('nongst.orders.receipt', $order->id))->assertSee("Advance receipt {$later->receipt_no} (thermal)")->assertSee('25,000.00')->assertSee('50,000.00');
        $this->delete(route('nongst.orders.payments.destroy', [$order->id, $later->id]));
        $this->travelBack();

        // Thermal receipt of one advance
        $this->get(route('nongst.orders.receipt', [$order->id, 'payment' => $payment->id]))->assertOk()
            ->assertSee('size: 80mm', false)
            ->assertSee('ORDER ADVANCE RECEIPT')
            ->assertSee('AMOUNT RECEIVED')
            ->assertSee('20,000.00')
            ->assertSee('55,000.00');

        $this->get(route('nongst.orders.photo', [$order->id, 0]))->assertOk();
        $this->get(route('nongst.orders.photo', [$order->id, 5]))->assertNotFound();
        $this->get(route('nongst.orders.show', $order->id))->assertOk()->assertSee('Ruby centre stone');

        // Scanning the slip's barcode (order number) opens the order
        $this->get(route('nongst.orders.index', ['q' => $order->order_no]))->assertRedirect(route('nongst.orders.show', $order->id));
    }

    public function test_order_keeps_wastage_and_fixed_or_per_gram_making(): void
    {
        $order = $this->book(['wastage_pct' => 8, 'making_charge_type' => 'fixed', 'making_charge' => 3500]);
        $this->assertEquals(8, (float) $order->wastage_pct);
        $this->assertSame('fixed', $order->making_charge_type);

        $this->get(route('nongst.orders.create'))->assertOk()->assertSee('Fixed g')->assertSee('Fixed ₹', false)->assertSee('Add another item');
        // Delivery form starts from the order's wastage and making type
        $this->get(route('nongst.orders.show', $order->id))->assertOk()
            ->assertSee('Wastage 8%')->assertSee('₹3,500 fixed', false)
            ->assertSee('wastage: 8', false)->assertSee('mcType: "fixed"', false);
        $this->get(route('nongst.orders.receipt', $order->id))->assertOk()
            ->assertSee('Wastage')->assertSee('8%')->assertSee('(fixed)')
            ->assertSee('70% of the estimated amount')->assertSee('fixed at the time of ordering')->assertSee('₹7,000.00/g', false)->assertSee('Thank you!');

        // Default is per gram
        $perGram = $this->book(['making_charge' => 450]);
        $this->assertSame('per_gram', $perGram->making_charge_type);
        $this->get(route('nongst.orders.receipt', $perGram->id))->assertSee('/ g');
    }

    public function test_old_metal_of_any_purity_can_be_given_as_advance(): void
    {
        // 67% old gold matched to 22K at 91.6: 10 g × 67 / 91.6 = 7.314 g of 22K × ₹7,000 (order rate) = ₹51,198
        $order = $this->book(['advance' => 999999, 'method' => 'old_metal',
            'om_metal' => 'Gold', 'om_weight' => 10, 'om_purity' => 67, 'om_calc' => 91.6, 'om_rate' => 7000]);
        $p = $order->payments->first();
        $this->assertSame('old_metal', $p->method);
        $this->assertEquals(6.7, (float) $p->fine_weight);
        $this->assertEquals(7.314, $p->creditedWeight());
        $this->assertEquals(51198, (float) $p->amount);                 // worked out on the server, typed amount ignored

        $this->get(route('nongst.orders.receipt', [$order->id, 'payment' => $p->id]))->assertOk()
            ->assertSee('OLD GOLD RECEIVED')->assertSee('10.000 g')->assertSee('67%')
            ->assertSee('7.314 g 22K')->assertSee('51,198.00')->assertDontSee('91.6');
        $this->get(route('nongst.orders.show', $order->id))->assertOk()
            ->assertSee('Old Gold 10.000 g @ 67% = 7.314 g of 22K', false)
            ->assertSee('Match to %');                                   // only in the form

        // Shop edits the match to 93 → credits less (7.204 g of 22K = ₹50,428); 93 is never printed
        $this->post(route('nongst.orders.pay', $order->id), ['method' => 'old_metal', 'om_metal' => 'Gold', 'om_weight' => 10, 'om_purity' => 67, 'om_calc' => 93, 'om_rate' => 7000])
            ->assertRedirect();
        $p2 = $order->fresh()->payments->sortByDesc('id')->first();
        $this->assertEquals(7.204, $p2->creditedWeight());
        $this->assertEquals(50428, (float) $p2->amount);
        $this->get(route('nongst.orders.receipt', [$order->id, 'payment' => $p2->id]))->assertSee('7.204 g 22K')->assertDontSee('93%')->assertDontSee('>93<', false);

        // Old silver against a gold order is valued as fine at the given rate
        $this->post(route('nongst.orders.pay', $order->id), ['method' => 'old_metal', 'om_metal' => 'Silver', 'om_weight' => 100, 'om_purity' => 60, 'om_calc' => 100, 'om_rate' => 90])
            ->assertRedirect();
        $this->assertEquals(51198 + 50428 + 5400, $order->fresh()->advanceTotal());

        // Missing touch is refused; delivery can't be "paid" in old metal
        $this->post(route('nongst.orders.pay', $order->id), ['method' => 'old_metal', 'om_metal' => 'Gold', 'om_weight' => 5])->assertSessionHasErrors('om_purity');
        $this->deliver($order, 'gst', ['method' => 'old_metal'])->assertSessionHasErrors('method');
    }

    public function test_advance_receipt_can_be_edited(): void
    {
        $order = $this->book();
        $p = $order->payments->first();
        $edit = route('nongst.orders.payments.edit', [$order->id, $p->id]);
        $save = route('nongst.orders.payments.update', [$order->id, $p->id]);
        $this->get(route('nongst.orders.show', $order->id))->assertSee($edit, false);
        $this->get(route('nongst.orders.receipt', [$order->id, 'payment' => $p->id]))->assertSee($edit, false);
        $this->get($edit)->assertOk()->assertSee($p->receipt_no)->assertSee('"amount":20000', false);

        // Amount, mode, date and reference; the receipt number stays
        $day = now()->subDays(3)->toDateString();
        $this->put($save, ['amount' => 25000, 'method' => 'cash', 'reference' => 'Slip 9', 'paid_on' => $day, 'print' => 1])
            ->assertRedirect(route('nongst.orders.receipt', ['order' => $order->id, 'autoprint' => 1]));          // booking advance: on the A5 sheet
        $new = $p->fresh();
        $this->assertSame([$p->receipt_no, 'cash', 'Slip 9', $day], [$new->receipt_no, $new->method, $new->reference, $new->paid_at->toDateString()]);
        $this->assertSame($p->paid_at->format('H:i:s'), $new->paid_at->format('H:i:s'));
        $this->assertEquals(25000, (float) $order->fresh()->advance_paid);
        $this->assertEquals(50000, $order->fresh()->pendingAmount());

        // To old metal (value worked out on the server), and back to cash
        $this->put($save, ['method' => 'old_metal', 'paid_on' => $day, 'om_metal' => 'Gold', 'om_weight' => 10])->assertSessionHasErrors('om_purity');
        $this->put($save, ['method' => 'old_metal', 'paid_on' => $day, 'om_metal' => 'Gold', 'om_weight' => 10, 'om_purity' => 67, 'om_calc' => 91.6, 'om_rate' => 7000])
            ->assertRedirect(route('nongst.orders.show', $order->id));
        $this->assertEquals(51198, $order->fresh()->advanceTotal());
        $this->get($edit)->assertOk()->assertSee('"purity":67', false)->assertSee('"calc":91.6', false);
        $this->put($save, ['amount' => 30000, 'method' => 'upi', 'paid_on' => $day])->assertSessionHasNoErrors();
        $this->assertNull($p->fresh()->gross_weight);
        $this->assertEquals(30000, (float) $order->fresh()->advance_paid);

        // Bad values, and a receipt of another order
        $this->put($save, ['amount' => 0, 'method' => 'upi', 'paid_on' => $day])->assertSessionHasErrors('amount');
        $this->put($save, ['amount' => 5, 'method' => 'upi', 'paid_on' => now()->addDay()->toDateString()])->assertSessionHasErrors('paid_on');
        $other = $this->book();
        $this->put(route('nongst.orders.payments.update', [$other->id, $p->id]), ['amount' => 5, 'method' => 'upi', 'paid_on' => $day])->assertNotFound();

        // After delivery the advance is in the final bill: no more editing
        $this->deliver($order, 'gst', ['paid_amount' => 47250])->assertSessionHasNoErrors();
        $this->get(route('nongst.orders.show', $order->id))->assertOk()->assertDontSee($edit, false);
        $this->get($edit)->assertStatus(422);
        $this->put($save, ['amount' => 5, 'method' => 'upi', 'paid_on' => $day])->assertStatus(422);
        $this->assertEquals(30000, (float) $p->fresh()->amount);
    }

    public function test_advance_receipt_can_be_deleted(): void
    {
        $order = $this->book();
        $this->post(route('nongst.orders.pay', $order->id), ['amount' => 5000, 'method' => 'cash'])->assertRedirect();
        [$first, $second] = $order->fresh()->payments->sortBy('id')->values()->all();
        $this->get(route('nongst.orders.show', $order->id))->assertSee("Delete advance receipt {$second->receipt_no}");

        $other = $this->book();
        $this->delete(route('nongst.orders.payments.destroy', [$other->id, $second->id]))->assertNotFound();
        $this->delete(route('nongst.orders.payments.destroy', [$order->id, $second->id]))->assertRedirect(route('nongst.orders.show', $order->id));
        $this->assertNull($second->fresh());
        $this->assertNotNull($first->fresh());
        $this->assertEquals(20000, (float) $order->fresh()->advance_paid);
        $this->assertEquals(55000, $order->fresh()->pendingAmount());
        $this->assertTrue(\App\Models\ActivityLog::where('action', 'delete_advance')->exists());

        // In the final bill after delivery: can't be removed any more
        $this->deliver($order, 'gst', ['paid_amount' => 57250])->assertSessionHasNoErrors();
        $this->get(route('nongst.orders.show', $order->id))->assertDontSee('Delete advance receipt');
        $this->delete(route('nongst.orders.payments.destroy', [$order->id, $first->id]))->assertStatus(422);
        $this->assertNotNull($first->fresh());
    }

    public function test_more_advance_gets_its_own_receipt(): void
    {
        $order = $this->book();
        $this->post(route('nongst.orders.pay', $order->id), ['amount' => 5000, 'method' => 'cash'])->assertRedirect();

        $order->refresh()->load('payments');
        $this->assertCount(2, $order->payments);
        $this->assertEquals(25000, $order->advance_paid);
        $second = $order->payments->last();
        $this->assertNotSame($order->payments->first()->receipt_no, $second->receipt_no);

        $this->get(route('nongst.orders.receipt', [$order->id, 'payment' => $second->id]))->assertOk()
            ->assertSee('ORDER ADVANCE RECEIPT')
            ->assertSee($second->receipt_no)
            ->assertSee('50,000.00');
    }

    public function test_gst_delivery_makes_tax_invoice_with_advance_adjusted(): void
    {
        $order = $this->book();
        $this->deliver($order, 'gst', ['paid_amount' => 57250])->assertRedirect();

        $order->refresh();
        $invoice = Invoice::allBooks()->findOrFail($order->invoice_id);
        $this->assertTrue($invoice->is_gst);
        $this->assertStringStartsWith('INV-', $invoice->invoice_no);
        $this->assertEquals(20000, $invoice->advance_adjusted);
        $this->assertEquals(57250, $invoice->grand_total); // 75,000 + 3% GST − 20,000 advance
        $this->assertTrue($order->is_gst);
        $this->assertSame('delivered', $order->status);

        $this->get(route('nongst.orders.show', $order->id))->assertOk()->assertSee($invoice->invoice_no);
        $this->get(route('quick.print', $invoice->id))->assertOk()->assertSee('Less advance received')->assertSee('Net payable');
    }

    public function test_non_gst_delivery_moves_order_to_private_panel(): void
    {
        $order = $this->book();
        $this->deliver($order, 'nongst', ['paid_amount' => 55000])->assertRedirect();

        $order = CustomOrder::withoutGlobalScope('gst_book')->findOrFail($order->id);
        $invoice = Invoice::allBooks()->findOrFail($order->invoice_id);
        $this->assertFalse($invoice->is_gst);
        $this->assertStringStartsWith('NG-', $invoice->invoice_no);
        $this->assertEquals(55000, $invoice->grand_total);
        $this->assertFalse($order->is_gst);

        // Private panel: visible together with GST orders
        $gstOrder = $this->book(['customer_phone' => '9888800002', 'title' => 'Silver anklet', 'metal_type' => 'Silver', 'purity' => '925']);
        $this->post('/nongst/login', ['username' => 'owner', 'password' => 'Private@2026']);
        $this->get(route('nongst.orders.index', ['status' => 'all']))->assertOk()
            ->assertSee($order->order_no)->assertSee($gstOrder->order_no);
        $this->get(route('nongst.orders.show', $order->id))->assertOk()->assertSee($invoice->invoice_no);
        $this->get(route('nongst.invoice.print', $invoice->id))->assertOk()->assertSee('Less advance');
    }

    public function test_private_panel_can_book_and_bill_orders(): void
    {
        $this->post('/nongst/login', ['username' => 'owner', 'password' => 'Private@2026']);
        $this->actingAs($this->admin);
        $this->post(route('nongst.orders.store'), [
            'customer_phone' => '9888800003', 'metal_type' => 'Silver', 'purity' => '925',
            'title' => 'Silver plate', 'estimated_amount' => 9000, 'advance' => 2000, 'method' => 'cash',
        ])->assertRedirect();
        $order = CustomOrder::latest('id')->firstOrFail();
        $this->assertSame('Customer 9888800003', Customer::find($order->customer_id)->name);

        $this->deliver($order, 'nongst', ['weight' => 100, 'rate' => 90, 'mc_value' => 0, 'paid_amount' => 7000], 'nongst.orders.')
            ->assertRedirect(route('nongst.invoice.print', ['invoice' => $order->fresh()->invoice_id, 'autoprint' => 1]));
    }

    private function metal(CustomOrder $order, array $data, string $prefix = 'nongst.orders.')
    {
        return $this->post(route($prefix . 'metal', $order->id), $data + ['move_metal' => 'Gold', 'move_form' => 'Fine bar / bullion']);
    }

    public function test_assign_karigar_and_issue_metal_of_any_purity(): void
    {
        $order = $this->book();

        // Metal can't go out before a karigar is assigned
        $this->metal($order, ['type' => 'issue', 'move_weight' => 10, 'move_purity' => 99.5])->assertSessionHasErrors('karigar_id');

        // New karigar added on the spot
        $this->post(route('nongst.orders.assign', $order->id), ['new_karigar_name' => 'Karigar Salim', 'new_karigar_phone' => '9000000011'])->assertRedirect();
        $order->refresh();
        $karigar = User::findOrFail($order->karigar_id);
        $this->assertSame('artisan', $karigar->role);
        $this->assertSame('in_production', $order->status);

        // 5 g fine bar + 6 g old gold at an odd purity (87.5 %)
        $this->metal($order, ['type' => 'issue', 'move_weight' => 5, 'move_purity' => 99.5])->assertRedirect();
        $this->metal($order, ['type' => 'issue', 'move_weight' => 6, 'move_purity' => 87.5, 'move_form' => 'Old gold / exchange'])->assertRedirect();
        $order->load('metalMoves');
        $this->assertEquals(4.975 + 5.25, $order->karigarFineBalance()['Gold']); // 10.225 g fine

        // Order is 22K: fine shown as weight of 91.6 purity — 4.975 / 0.916 = 5.431 g
        $this->assertSame(91.6, $order->orderPurityPct());
        $this->assertEquals(5.431, $order->inOrderPurity(4.975));
        $this->assertEquals(11.163, $order->inOrderPurity(10.225));

        $issue = $order->metalMoves->first();
        $this->assertMatchesRegularExpression('/^MI-' . date('Y') . '-\d{4}$/', $issue->voucher_no);
        $this->get(route('nongst.orders.voucher', [$order->id, $issue->id]))->assertOk()
            ->assertSee('METAL ISSUE TO KARIGAR')->assertSee('Karigar Salim')->assertSee('99.5%')->assertSee('4.975 g')->assertSee('22K (91.6%)')->assertSee('5.431 g')->assertDontSee('10.225 g')
            ->assertSee('Karigar sign');

        // Can't take back more than the karigar holds
        $this->metal($order, ['type' => 'return', 'move_weight' => 20, 'move_purity' => 99.5])->assertSessionHasErrors('move_weight');
        $this->metal($order, ['type' => 'return', 'move_weight' => 0.5, 'move_purity' => 99.5])->assertRedirect();

        // Can't switch karigar while he holds metal
        $rahim = User::where('role', 'artisan')->where('id', '!=', $karigar->id)->firstOrFail();
        $this->post(route('nongst.orders.assign', $order->id), ['karigar_id' => $rahim->id])->assertSessionHasErrors('karigar_id');

        // Piece received: 10.5 g gross, 0.4 g stone, 91.6 %, 2 % wastage → fine 9.252, wastage 0.202
        $this->metal($order, ['type' => 'receive', 'move_weight' => 10.5, 'move_stone' => 0.4, 'move_purity' => 91.6,
            'move_wastage' => 2, 'move_labour' => 1500])->assertRedirect();
        $order = $order->fresh()->load('metalMoves');
        $this->assertSame('ready', $order->status);
        $piece = $order->pieceReceived();
        $this->assertEquals(9.252, (float) $piece->fine_weight);
        $this->assertEquals(0.202, (float) $piece->wastage_fine);
        // Added unrounded: 10.225 − 0.4975 returned − 9.2516 − 0.202
        $this->assertEqualsWithDelta(0.2739, $order->karigarFineBalance()['Gold'], 0.00001);

        $this->get(route('nongst.orders.show', $order->id))->assertOk()->assertSee('Karigar Salim')->assertSee('Piece received')->assertSee('22K wt');
        $this->get(route('nongst.orders.karigars'))->assertOk()->assertSee('Karigar Salim')->assertSee($order->order_no)->assertSee('0.274 g');

        // Wrong entry can be removed
        $this->delete(route('nongst.orders.metal.destroy', [$order->id, $piece->id]))->assertRedirect();
        $this->assertCount(3, $order->fresh()->metalMoves);
    }

    public function test_silver_metal_and_karigar_balances_follow_book_privacy(): void
    {
        $order = $this->book(['customer_phone' => '9888800009', 'metal_type' => 'Silver', 'purity' => '925', 'title' => 'Silver glass']);
        $rahim = User::where('role', 'artisan')->firstOrFail();
        $this->post(route('nongst.orders.assign', $order->id), ['karigar_id' => $rahim->id]);
        $this->metal($order, ['type' => 'issue', 'move_metal' => 'Silver', 'move_weight' => 200, 'move_purity' => 80])->assertRedirect();
        $this->assertEquals(160, $order->fresh()->load('metalMoves')->karigarFineBalance()['Silver']);

        // Billed without GST: the karigar still holds the metal
        $this->deliver($order, 'nongst', ['weight' => 150, 'rate' => 200, 'mc_value' => 0, 'paid_amount' => 0])->assertSessionHasNoErrors();
        $this->post('/nongst/login', ['username' => 'owner', 'password' => 'Private@2026']);
        $this->get(route('nongst.orders.karigars'))->assertOk()->assertSee('160.000 g');
    }

    public function test_advance_larger_than_bill_is_refused(): void
    {
        $order = $this->book();
        $this->deliver($order, 'nongst', ['weight' => 1, 'mc_value' => 0])->assertSessionHasErrors('weight');
        $this->assertNull($order->fresh()->invoice_id);
    }

    public function test_metal_can_be_given_after_the_piece_and_even_after_delivery(): void
    {
        $order = $this->book();
        $rahim = User::where('role', 'artisan')->firstOrFail();
        $this->post(route('nongst.orders.assign', $order->id), ['karigar_id' => $rahim->id])->assertSessionHasNoErrors();

        // Karigar makes it from own metal: piece received first, nothing issued → shop owes metal
        $this->metal($order, ['type' => 'receive', 'move_weight' => 10, 'move_purity' => 91.6])->assertRedirect();
        $order = $order->fresh()->load('metalMoves');
        $this->assertEquals(-9.16, $order->karigarFineBalance()['Gold']);
        $this->get(route('nongst.orders.show', $order->id))->assertOk()->assertSee('Fine Gold to give karigar')->assertSee('used their own metal');
        $this->get(route('nongst.orders.karigars'))->assertOk()->assertSee('Gold fine owed to karigar')->assertSee('9.160 g');

        // Can't switch karigar while metal is owed
        $other = User::create(['name' => 'Other K', 'email' => 'otherk@karigar.local', 'password' => 'x', 'role' => 'artisan', 'phone' => '9000000099']);
        $this->post(route('nongst.orders.assign', $order->id), ['karigar_id' => $other->id])->assertSessionHasErrors('karigar_id');

        // Delivered to the customer before paying the karigar
        $this->deliver($order, 'gst', ['paid_amount' => 55000])->assertSessionHasNoErrors();
        $order = $order->fresh()->load('metalMoves');
        $this->assertSame('delivered', $order->status);
        $this->assertTrue($order->canMoveMetal());
        $this->get(route('nongst.orders.karigars'))->assertOk()->assertSee('metal to settle');

        // A second piece can't be received after delivery, but metal can be given
        $this->metal($order, ['type' => 'receive', 'move_weight' => 1, 'move_purity' => 91.6])->assertSessionHasErrors('move_weight');
        $this->metal($order, ['type' => 'issue', 'move_weight' => 9.206, 'move_purity' => 99.5])->assertRedirect();
        $order = $order->fresh()->load('metalMoves');
        $this->assertEquals(0, $order->karigarFineBalance()['Gold']);
        $this->assertSame('delivered', $order->status);

        // Settled → closed for metal again
        $this->assertFalse($order->canMoveMetal());
        $this->metal($order, ['type' => 'issue', 'move_weight' => 1, 'move_purity' => 99.5])->assertStatus(422);
    }

    public function test_sample_ring_given_to_karigar_and_received_back(): void
    {
        $order = $this->book();

        // Needs a karigar first
        $this->post(route('nongst.orders.samples.store', $order->id), ['sample_description' => 'Sample ring'])->assertSessionHasErrors('sample_description');

        $rahim = User::where('role', 'artisan')->firstOrFail();
        $this->post(route('nongst.orders.assign', $order->id), ['karigar_id' => $rahim->id]);
        $this->post(route('nongst.orders.samples.store', $order->id), ['sample_description' => 'Sample ring', 'sample_weight' => 3.25, 'sample_notes' => 'Copy the flower'])
            ->assertSessionHasNoErrors();

        $order = $order->fresh()->load('samples', 'metalMoves');
        $sample = $order->samples->first();
        $this->assertTrue($sample->isOut());
        $this->assertEquals(3.25, (float) $sample->weight);
        $this->assertSame([], $order->karigarFineBalance()); // samples don't touch the metal balance

        $this->get(route('nongst.orders.show', $order->id))->assertOk()->assertSee('Sample ring')->assertSee('With karigar')->assertSee('Copy the flower');
        $this->get(route('nongst.orders.karigars'))->assertOk()->assertSee('Sample with karigar');

        // Can't change karigar while the sample is with the current one
        $other = User::create(['name' => 'Other K', 'email' => 'otherk2@karigar.local', 'password' => 'x', 'role' => 'artisan', 'phone' => '9000000098']);
        $this->post(route('nongst.orders.assign', $order->id), ['karigar_id' => $other->id])->assertSessionHasErrors('karigar_id');

        $this->post(route('nongst.orders.samples.return', [$order->id, $sample->id]))->assertRedirect();
        $this->assertFalse($sample->fresh()->isOut());
        $this->get(route('nongst.orders.karigars'))->assertOk()->assertDontSee('Sample with karigar');
        $this->post(route('nongst.orders.assign', $order->id), ['karigar_id' => $other->id])->assertSessionHasNoErrors();

        // Undo and remove
        $this->post(route('nongst.orders.samples.return', [$order->id, $sample->id]), ['undo' => 1]);
        $this->assertTrue($sample->fresh()->isOut());
        $this->delete(route('nongst.orders.samples.destroy', [$order->id, $sample->id]))->assertRedirect();
        $this->assertSame(0, $order->samples()->count());
    }

    public function test_karigar_job_slip_shows_design_and_work_details_but_no_prices_or_customer(): void
    {
        $order = $this->book(['stone_details' => '1 ruby 4mm, 12 CZ']);
        $rahim = User::where('role', 'artisan')->firstOrFail();
        $rahim->update(['specialization' => 'Stone setting']);

        // Assigning opens the job slip to print
        $this->post(route('nongst.orders.assign', $order->id), ['karigar_id' => $rahim->id])
            ->assertRedirect(route('nongst.orders.jobslip', ['order' => $order->id, 'karigar' => $rahim->id]));
        $this->post(route('nongst.orders.samples.store', $order->id), ['sample_description' => 'Sample ring', 'sample_weight' => 3.2]);

        $this->get(route('nongst.orders.jobslip', $order->id))->assertOk()
            ->assertSee('KARIGAR JOB SLIP')->assertSee('size: 80mm', false)->assertDontSee('Karigar sign')->assertDontSee('<svg', false)->assertSee($order->order_no)
            ->assertSee($rahim->name)->assertSee('Stone setting')
            ->assertSee('Bridal necklace')->assertSee('Ruby centre stone, antique finish')
            ->assertSee(route('nongst.orders.photo', [$order->id, 0]))
            ->assertSee('Gold 22K (91.6%)')->assertSee('10.000 g')->assertSee('1 ruby 4mm, 12 CZ')
            ->assertSee('Sample ring')->assertSee('25-12-2026')
            ->assertSee('Metal not given yet')
            ->assertDontSee('Order Customer')->assertDontSee('9888800001')->assertDontSee('75,000')->assertDontSee('7,000');

        // A5 sheet on request: same details, large photos, no barcode / signatures, no prices
        $this->get(route('nongst.orders.jobslip', [$order->id, 'size' => 'a5']))->assertOk()
            ->assertSee('size: A5', false)->assertSee('KARIGAR JOB SLIP')->assertSee($order->order_no)
            ->assertSee('Ruby centre stone, antique finish')->assertSee(route('nongst.orders.photo', [$order->id, 0]))->assertSee('1 ruby 4mm, 12 CZ')
            ->assertDontSee('<svg', false)->assertDontSee('Karigar sign')->assertDontSee('Order Customer')->assertDontSee('75,000');
        $this->get(route('nongst.orders.show', $order->id))->assertSee('A5 job sheet')->assertSee('Job slip (thermal)');

        // After metal is given, the slip lists it; the thermal voucher carries the design too
        $this->metal($order, ['type' => 'issue', 'move_weight' => 5, 'move_purity' => 99.5])->assertRedirect();
        $move = $order->fresh()->metalMoves->first();
        $this->get(route('nongst.orders.jobslip', $order->id))->assertOk()->assertSee($move->voucher_no)->assertSee('Fine Gold with karigar')->assertDontSee('Metal not given yet');
        $this->get(route('nongst.orders.voucher', [$order->id, $move->id]))->assertOk()
            ->assertSee('Ruby centre stone, antique finish')->assertSee(route('nongst.orders.photo', [$order->id, 0]))
            ->assertSee('1 ruby 4mm, 12 CZ')->assertSee('Sample ring')->assertSee('Job slip with design')
            ->assertDontSee('Order Customer');
    }

    public function test_piece_from_karigar_goes_to_hallmark_with_thermal_slip(): void
    {
        $order = $this->book();
        $rahim = User::where('role', 'artisan')->firstOrFail();
        $this->post(route('nongst.orders.assign', $order->id), ['karigar_id' => $rahim->id]);

        // Not before the karigar hands over the piece
        $this->get(route('nongst.orders.show', $order->id))->assertDontSee('Send to hallmark');
        $this->post(route('nongst.orders.hallmark', $order->id))->assertSessionHasErrors('hallmark');

        $this->metal($order, ['type' => 'receive', 'move_weight' => 10.25, 'move_purity' => 91.6])->assertRedirect();
        $this->get(route('nongst.orders.show', $order->id))->assertSee('Send to hallmark');

        $this->post(route('nongst.orders.hallmark', $order->id))
            ->assertRedirect(route('nongst.orders.hallmarkslip', ['order' => $order->id, 'autoprint' => 1]));
        $order->refresh();
        $this->assertSame('at_hallmark', $order->status);
        $this->assertSame('At hallmark', $order->statusLabel());

        $this->get(route('nongst.orders.hallmarkslip', $order->id))->assertOk()
            ->assertSee('size: 80mm', false)
            ->assertSeeInOrder([$order->order_no, 'Order Customer', '9888800001', 'Bridal necklace'])
            ->assertDontSee('75,000')->assertDontSee($rahim->name);

        // Back with HUID → ready for delivery
        $this->post(route('nongst.orders.hallmark.back', $order->id), ['huid' => 'ab12'])->assertSessionHasErrors('huid');
        $this->post(route('nongst.orders.hallmark.back', $order->id), ['huid' => 'ab12cd'])->assertSessionHasNoErrors();
        $order->refresh();
        $this->assertSame('ready', $order->status);
        $this->assertSame('AB12CD', $order->huid);
        $this->get(route('nongst.orders.show', $order->id))->assertSee('Hallmarked')->assertSee('HUID AB12CD');
    }

    public function test_marking_at_hallmark_by_hand_prints_the_slip(): void
    {
        $order = $this->book();
        $this->get(route('nongst.orders.hallmarkslip', $order->id))->assertNotFound();

        $this->post(route('nongst.orders.status', $order->id), ['status' => 'at_hallmark'])
            ->assertRedirect(route('nongst.orders.hallmarkslip', ['order' => $order->id, 'autoprint' => 1]));
        $this->assertNotNull($order->fresh()->hallmark_sent_at);
        $this->get(route('nongst.orders.hallmarkslip', $order->id))->assertOk()
            ->assertSeeInOrder([$order->order_no, 'Order Customer', '9888800001']);
        $this->get(route('nongst.orders.show', $order->id))->assertSee('Reprint hallmark slip');
    }

    public function test_customer_can_fix_rate_today_or_pay_delivery_day_rate(): void
    {
        // Fixed: the default, as before
        $fixed = $this->book();
        $this->assertSame('fixed', $fixed->rate_type);
        $this->get(route('nongst.orders.receipt', $fixed->id))->assertSee('fixed at the time of ordering')->assertSee('Rate / g (fixed at ordering)');

        // Delivery-day rate: booking rate is only for the estimate
        \App\Models\MetalRate::create(['metal_type' => 'Gold', 'purity' => '22K', 'rate_per_gram' => 7400, 'effective_at' => now(), 'branch_id' => null]);
        $order = $this->book(['customer_phone' => '9888800002', 'rate_type' => 'delivery']);
        $this->assertSame('delivery', $order->rate_type);
        $this->assertTrue($order->rateOnDelivery());

        $this->get(route('nongst.orders.receipt', $order->id))->assertOk()
            ->assertSee('on the day of delivery')->assertDontSee('fixed at the time of ordering')->assertSee('final at delivery-day rate');
        $this->get(route('nongst.orders.receipt', [$order->id, 'payment' => $order->payments()->first()->id]))->assertOk()
            ->assertSee('on the day of delivery')->assertSee('rate / g (est.)');

        // Order page: delivery form uses today's rate, not the booking rate; customer can fix the rate later
        $page = $this->get(route('nongst.orders.show', $order->id))->assertOk()->assertSee('Rate on delivery day')->assertSee('Fix rate now');
        $this->assertStringContainsString('rate: 7400', $page->getContent());

        $this->post(route('nongst.orders.fixrate', $order->id), ['fix_rate' => 7350])->assertSessionHasNoErrors();
        $order->refresh();
        $this->assertSame('fixed', $order->rate_type);
        $this->assertEquals(7350, $order->locked_rate);
        $this->get(route('nongst.orders.show', $order->id))->assertDontSee('Fix rate now')->assertSee('Rate fixed');
    }

    private function editData(CustomOrder $order, array $over = []): array
    {
        return $over + [
            'customer_phone' => $order->customer->phone, 'customer_name' => $order->customer->name,
            'metal_type' => $order->metal_type, 'purity' => $order->purity, 'title' => $order->title,
            'design_notes' => $order->design_notes, 'estimated_weight' => $order->estimated_weight,
            'locked_rate' => $order->locked_rate, 'rate_type' => $order->rate_type, 'wastage_pct' => $order->wastage_pct,
            'making_charge_type' => $order->making_charge_type, 'making_charge' => $order->making_charge,
            'estimated_amount' => $order->estimated_amount, 'expected_delivery' => $order->expected_delivery?->toDateString(),
        ];
    }

    public function test_open_order_can_be_edited(): void
    {
        $order = $this->book();
        $advance = $order->advanceTotal();
        $firstPhoto = $order->photos[0];

        $this->get(route('nongst.orders.show', $order->id))->assertSee('Edit order');
        $this->get(route('nongst.orders.edit', $order->id))->assertOk()
            ->assertSee('Edit Order ' . $order->order_no)->assertSee('Bridal necklace')->assertSee('Save changes')
            ->assertSee('Remove')->assertDontSee('Book order');

        $this->put(route('nongst.orders.update', $order->id), $this->editData($order, [
            'customer_name' => 'Order Customer Renamed', 'title' => 'Bridal necklace set', 'design_notes' => 'Emerald now',
            'stone_details' => '3 emeralds', 'purity' => '18K', 'estimated_weight' => 12, 'rate_type' => 'delivery',
            'estimated_amount' => 90000, 'expected_delivery' => '2026-12-30', 'remove_photos' => [0],
            'photos' => [$this->png('second.png')],
        ]))->assertRedirect(route('nongst.orders.show', $order->id))->assertSessionHasNoErrors();

        $order = $order->fresh(['customer', 'payments']);
        $this->assertSame('Bridal necklace set', $order->title);
        $this->assertSame('18K', $order->purity);
        $this->assertSame('delivery', $order->rate_type);
        $this->assertEquals(90000, $order->estimated_amount);
        $this->assertSame('2026-12-30', $order->expected_delivery->toDateString());
        $this->assertSame('Order Customer Renamed', $order->customer->name);
        $this->assertCount(1, $order->photos);
        $this->assertNotSame($firstPhoto, $order->photos[0]);
        Storage::disk('local')->assertMissing($firstPhoto);
        Storage::disk('local')->assertExists($order->photos[0]);
        $this->assertEquals($advance, $order->advanceTotal()); // advances untouched

        // New mobile number → order moves to that (new) customer
        $this->put(route('nongst.orders.update', $order->id), $this->editData($order, ['customer_phone' => '9888800077', 'customer_name' => 'Other Person']))->assertSessionHasNoErrors();
        $this->assertSame('9888800077', $order->fresh()->customer->phone);
    }

    public function test_edit_guards(): void
    {
        $order = $this->book();
        $rahim = User::where('role', 'artisan')->firstOrFail();
        $this->post(route('nongst.orders.assign', $order->id), ['karigar_id' => $rahim->id]);
        $this->metal($order, ['type' => 'issue', 'move_weight' => 5, 'move_purity' => 99.5]);

        // Metal can't change once karigar metal is recorded
        $this->put(route('nongst.orders.update', $order->id), $this->editData($order->fresh('customer'), ['metal_type' => 'Silver', 'purity' => '925']))
            ->assertSessionHasErrors('metal_type');
        $this->assertSame('Gold', $order->fresh()->metal_type);

        // Delivered orders can't be edited
        $this->metal($order, ['type' => 'return', 'move_weight' => 5, 'move_purity' => 99.5]);
        $this->deliver($order, 'gst', ['paid_amount' => 55000])->assertSessionHasNoErrors();
        $this->get(route('nongst.orders.edit', $order->id))->assertStatus(422);
        $this->get(route('nongst.orders.show', $order->id))->assertDontSee('Edit order');
    }

    public function test_karigar_wastage_can_be_fixed_grams_instead_of_percent(): void
    {
        $order = $this->book();
        $rahim = User::where('role', 'artisan')->firstOrFail();
        $this->post(route('nongst.orders.assign', $order->id), ['karigar_id' => $rahim->id]);
        $this->metal($order, ['type' => 'issue', 'move_weight' => 10, 'move_purity' => 99.5])->assertRedirect(); // 9.950 fine

        // Piece 10 g at 91.6 → 9.160 fine, fixed wastage 0.350 g of 22K = 0.321 fine (the % box is ignored)
        $this->metal($order, ['type' => 'receive', 'move_weight' => 10, 'move_purity' => 91.6,
            'move_wastage_type' => 'fixed', 'move_wastage_g' => 0.35, 'move_wastage' => 5])->assertRedirect();
        $order = $order->fresh()->load('metalMoves');
        $piece = $order->pieceReceived();
        $this->assertEqualsWithDelta(0.3206, (float) $piece->wastage_fine, 0.00001);
        $this->assertEquals(0, (float) $piece->wastage_pct);
        $this->assertEqualsWithDelta(9.95 - 9.16 - 0.3206, $order->karigarFineBalance()['Gold'], 0.00001);

        $this->get(route('nongst.orders.show', $order->id))->assertSee('Wastage fixed 0.350 g (91.6%) = 0.321 g fine');
        $this->get(route('nongst.orders.voucher', [$order->id, $piece->id]))->assertSee('Wastage (fixed 0.350 g @ 91.6%)')->assertSee('0.321 g');

        // Percent still works as before
        $this->delete(route('nongst.orders.metal.destroy', [$order->id, $piece->id]));
        $this->metal($order, ['type' => 'receive', 'move_weight' => 10, 'move_purity' => 91.6, 'move_wastage_type' => 'pct', 'move_wastage' => 2]);
        $piece = $order->fresh()->load('metalMoves')->pieceReceived();
        $this->assertEquals(0.2, (float) $piece->wastage_fine);
        $this->assertEquals(2, (float) $piece->wastage_pct);
    }

    public function test_order_with_several_items_and_fixed_wastage(): void
    {
        $order = $this->book([
            'items' => [
                ['name' => 'Ring', 'weight' => 4, 'notes' => 'size 12'],
                ['name' => 'Chain', 'weight' => 10, 'notes' => ''],
                ['name' => '', 'weight' => 2], // empty row ignored
                ['name' => 'Earrings', 'weight' => 3],
            ],
            'wastage_type' => 'fixed', 'wastage_g' => 1.5, 'wastage_pct' => 8,
        ]);
        $this->assertCount(3, $order->items);
        $this->assertSame('Ring, Chain, Earrings', $order->title);
        $this->assertEquals(17, (float) $order->estimated_weight);
        $this->assertSame('fixed', $order->wastage_type);
        $this->assertEquals(1.5, (float) $order->wastage_g);
        $this->assertEquals(0, (float) $order->wastage_pct);
        $this->assertSame('Wastage 1.500 g', $order->wastageLabel());

        $this->get(route('nongst.orders.show', $order->id))->assertOk()->assertSee('Wastage 1.500 g')
            ->assertSeeInOrder(['Ring', 'size 12', 'Chain', 'Earrings']);
        $this->get(route('nongst.orders.receipt', $order->id))->assertOk()->assertSee('3 items')->assertSee('1.500 g (fixed)');
        $this->post(route('nongst.orders.assign', $order->id), ['karigar_id' => User::where('role', 'artisan')->firstOrFail()->id]);
        $this->get(route('nongst.orders.jobslip', $order->id))->assertOk()->assertSeeInOrder(['1. Ring', 'size 12', '2. Chain', '3. Earrings']);
        $this->get(route('nongst.orders.edit', $order->id))->assertOk()->assertSee('"name":"Earrings"', false);

        // No item at all is refused
        $this->post(route('nongst.orders.store'), ['customer_phone' => '9888800001', 'metal_type' => 'Gold', 'purity' => '22K',
            'items' => [['name' => '']], 'estimated_amount' => 1000])->assertSessionHasErrors('items');

        // Bill: one line per item; fixed 1.700 g wastage and fixed ₹3,000 making shared by net weight
        $this->deliver($order, 'gst', [
            'lines' => [['weight' => 4], ['weight' => 10.5, 'stone' => 0.5], ['weight' => 3]],
            'wastage_type' => 'fixed', 'wastage_g' => 1.7, 'mc_type' => 'fixed', 'mc_value' => 3000, 'paid_amount' => 200000,
        ])->assertSessionHasNoErrors();
        $invoice = Invoice::allBooks()->with('items')->findOrFail($order->fresh()->invoice_id);
        $this->assertSame(['Ring', 'Chain', 'Earrings'], $invoice->items->pluck('product_name')->all());
        $this->assertEquals(17, round($invoice->items->sum('net_weight'), 3));
        $this->assertEquals(1.7, round($invoice->items->sum('wastage_weight'), 3));
        $this->assertEquals(3000, round($invoice->items->sum('making_charge_amount'), 2));
        $this->assertEquals((17 + 1.7) * 7000 + 3000, round($invoice->items->sum('taxable_value'), 2));
    }

    public function test_delivery_with_percent_wastage_on_each_item(): void
    {
        $order = $this->book(['items' => [['name' => 'Ring', 'weight' => 4], ['name' => 'Chain', 'weight' => 6]], 'wastage_pct' => 10]);
        $this->deliver($order, 'gst', ['lines' => [['weight' => 4], ['weight' => 6]], 'wastage_pct' => 10, 'paid_amount' => 100000])->assertSessionHasNoErrors();
        $invoice = Invoice::allBooks()->with('items')->findOrFail($order->fresh()->invoice_id);
        $this->assertCount(2, $invoice->items);
        $this->assertEquals(1.0, round($invoice->items->sum('wastage_weight'), 3));

        // A missing weight on any item is refused
        $other = $this->book(['items' => [['name' => 'Ring'], ['name' => 'Chain']]]);
        $this->deliver($other, 'gst', ['lines' => [['weight' => 4], ['weight' => '']]])->assertSessionHasErrors('lines.1.weight');
    }

    public function test_each_item_can_go_to_a_different_karigar(): void
    {
        $order = $this->book(['items' => [
            ['name' => 'Chain', 'weight' => 10], ['name' => 'Ring', 'weight' => 3, 'notes' => 'size 12'], ['name' => 'Pendant', 'weight' => 1],
        ]]);
        $chainK = User::where('role', 'artisan')->firstOrFail();
        $ringK = User::create(['name' => 'Ring Karigar', 'email' => 'ringk@karigar.local', 'password' => bcrypt('x'), 'role' => 'artisan', 'phone' => '9000000123']);

        // Chain + pendant to one karigar, ring to another
        $this->post(route('nongst.orders.assign', $order->id), ['item' => '0', 'karigar_id' => $chainK->id])
            ->assertRedirect(route('nongst.orders.jobslip', ['order' => $order->id, 'karigar' => $chainK->id]));
        $this->post(route('nongst.orders.assign', $order->id), ['item' => '1', 'karigar_id' => $ringK->id])->assertSessionHasNoErrors();
        $this->post(route('nongst.orders.assign', $order->id), ['item' => '2', 'karigar_id' => $chainK->id])->assertSessionHasNoErrors();
        $order = $order->fresh(['metalMoves', 'samples']);
        $this->assertSame([$chainK->id, $ringK->id, $chainK->id], [$order->itemKarigarId(0), $order->itemKarigarId(1), $order->itemKarigarId(2)]);
        $this->assertSame($chainK->id, (int) $order->karigar_id);
        $this->assertSame('in_production', $order->status);
        $this->assertEqualsCanonicalizing([$chainK->id, $ringK->id], $order->karigarIds());

        $this->get(route('nongst.orders.index')); // clear the "assigned" flash message
        // Each job slip shows only that karigar's items
        $this->get(route('nongst.orders.jobslip', ['order' => $order->id, 'karigar' => $ringK->id]))->assertOk()
            ->assertSee('Ring Karigar')->assertSee('2. Ring')->assertSee('size 12')->assertDontSee('Chain')->assertDontSee('Pendant')->assertSee('3.000 g');
        $this->get(route('nongst.orders.jobslip', ['order' => $order->id, 'karigar' => $chainK->id, 'size' => 'a5']))->assertOk()
            ->assertSee('1. Chain')->assertSee('3. Pendant')->assertDontSee('size 12')->assertSee('11.000 g');
        $this->get(route('nongst.orders.show', $order->id))->assertOk()->assertSee('Ring Karigar')->assertSee('Assign items to karigars');

        // Metal and samples per karigar; balances kept apart
        $this->metal($order, ['type' => 'issue', 'move_weight' => 10, 'move_purity' => 99.5, 'move_karigar_id' => $chainK->id])->assertSessionHasNoErrors();
        $this->metal($order, ['type' => 'issue', 'move_weight' => 3, 'move_purity' => 91.6, 'move_karigar_id' => $ringK->id])->assertSessionHasNoErrors();
        $this->post(route('nongst.orders.samples.store', $order->id), ['sample_description' => 'Sample ring', 'sample_karigar_id' => $ringK->id]);
        $order = $order->fresh(['metalMoves', 'samples']);
        $this->assertEquals(9.95, $order->karigarBalanceFor($chainK->id)['Gold']);
        $this->assertEquals(2.748, $order->karigarBalanceFor($ringK->id)['Gold']);
        $this->assertSame($ringK->id, (int) $order->samples->first()->karigar_id);

        // Taking back more than that karigar holds is refused
        $this->metal($order, ['type' => 'return', 'move_weight' => 5, 'move_purity' => 91.6, 'move_karigar_id' => $ringK->id])->assertSessionHasErrors('move_weight');

        // Ring piece received from its karigar, marked against item 2
        $this->metal($order, ['type' => 'receive', 'move_weight' => 3, 'move_purity' => 91.6, 'move_karigar_id' => $ringK->id, 'move_item' => 1])->assertSessionHasNoErrors();
        $piece = $order->fresh('metalMoves')->pieceReceived();
        $this->assertSame(1, (int) $piece->item_index);
        $this->assertSame($ringK->id, (int) $piece->karigar_id);
        $this->get(route('nongst.orders.show', $order->id))->assertSee('"name":"Ring","weight":3', false);

        // Moving the ring away from its karigar: blocked while the sample is out
        $this->post(route('nongst.orders.assign', $order->id), ['item' => '1', 'karigar_id' => $chainK->id])->assertSessionHasErrors('karigar_id');

        // A karigar outside the order can't get metal
        $stranger = User::create(['name' => 'Other', 'email' => 'otherk@karigar.local', 'password' => bcrypt('x'), 'role' => 'artisan', 'phone' => '9000000124']);
        $this->metal($order, ['type' => 'issue', 'move_weight' => 1, 'move_purity' => 99.5, 'move_karigar_id' => $stranger->id])->assertSessionHasErrors('karigar_id');

        // Karigars page lists the order under both, with their own items
        $this->get(route('nongst.orders.karigars'))->assertOk()->assertSee('Chain, Pendant')->assertSee($order->order_no);
    }

    public function test_karigar_balance_shows_order_weight_and_prints_fine_gold(): void
    {
        $k = User::create(['name' => 'Weight Karigar', 'email' => 'weightk@karigar.local', 'password' => 'x', 'role' => 'artisan', 'phone' => '9000000125']);
        $two = $this->book(['items' => [['name' => 'Chain', 'weight' => 10], ['name' => 'Ring', 'weight' => 3]]]);
        $one = $this->book(['purity' => '18K', 'title' => 'Bracelet', 'estimated_weight' => 4]);
        foreach ([$two, $one] as $o) {
            $this->post(route('nongst.orders.assign', $o->id), ['item' => 'all', 'karigar_id' => $k->id])->assertSessionHasNoErrors();
        }
        $this->metal($two, ['type' => 'issue', 'move_weight' => 10, 'move_purity' => 99.5])->assertSessionHasNoErrors();

        // 13 g of 22K + 4 g of 18K = 17 g; fine 11.908 + 3 = 14.908 g. Metal held: 9.95 g fine
        $row = fn () => $this->get(route('nongst.orders.karigars'))->assertOk()->viewData('rows')->first(fn ($r) => $r['karigar']->id === $k->id);
        $this->assertEqualsWithDelta(17, $row()['totals']['Gold']['weight'], 0.0001);
        $this->assertEqualsWithDelta(14.908, $row()['totals']['Gold']['fine'], 0.0001);
        $this->get(route('nongst.orders.karigars'))->assertSee('17.000 g')->assertSee('14.908 g fine');

        $slip = route('nongst.orders.karigars.print', ['karigar' => $k->id]);
        $this->get($slip)->assertOk()->assertSee('KARIGAR BALANCE')->assertSee('Weight Karigar')->assertSee($two->order_no)->assertSee('Bracelet')
            ->assertSee('17.000 g')->assertSee('14.908 g')->assertSee('Fine Gold with karigar')->assertSee('9.950 g')
            ->assertDontSee('Order Customer')->assertDontSee('₹');
        $this->get(route('nongst.orders.karigars.print'))->assertOk()->assertSee('Weight Karigar')->assertSee('TOTAL');
        $this->get(route('nongst.orders.karigars.print', ['karigar' => 999999]))->assertNotFound();

        // A piece handed over no longer counts; the metal balance follows it (9.95 - 2.748)
        $this->metal($two, ['type' => 'receive', 'move_weight' => 3, 'move_purity' => 91.6, 'move_item' => 1])->assertSessionHasNoErrors();
        $this->assertEqualsWithDelta(14, $row()['totals']['Gold']['weight'], 0.0001);
        $this->get($slip)->assertSee('7.202 g')->assertDontSee('Ring');

        // The rest handed over as a whole lot: only the 18K order is left
        $this->metal($two, ['type' => 'receive', 'move_weight' => 7, 'move_purity' => 91.6])->assertSessionHasNoErrors();
        $this->assertEqualsWithDelta(4, $row()['totals']['Gold']['weight'], 0.0001);
        $this->assertSame(1, $row()['totals']['Gold']['count']);

        // Private Books has the same slip
        $this->post('/nongst/login', ['username' => 'owner', 'password' => 'Private@2026']);
        $this->get(route('nongst.orders.karigars.print', ['karigar' => $k->id]))->assertOk()->assertSee('4.000 g');
    }

    public function test_order_stays_with_karigar_until_all_items_are_received(): void
    {
        $order = $this->book(['items' => [['name' => 'Chain', 'weight' => 10], ['name' => 'Ring', 'weight' => 3], ['name' => 'Pendant', 'weight' => 1]]]);
        $a = User::where('role', 'artisan')->firstOrFail();
        $b = User::create(['name' => 'Second Karigar', 'email' => 'secondk@karigar.local', 'password' => 'x', 'role' => 'artisan', 'phone' => '9000000126']);
        foreach ([[0, $a], [1, $b], [2, $a]] as [$i, $k]) {
            $this->post(route('nongst.orders.assign', $order->id), ['item' => (string) $i, 'karigar_id' => $k->id])->assertSessionHasNoErrors();
        }
        $receive = fn ($k, $g, $extra = []) => $this->metal($order, ['type' => 'receive', 'move_weight' => $g, 'move_purity' => 91.6, 'move_karigar_id' => $k->id] + $extra)->assertSessionHasNoErrors();

        // Ring back first: the order is not ready and can't be hallmarked
        $receive($b, 3, ['move_item' => 1])->assertSessionHas('success', fn ($m) => str_contains($m, 'Still to receive: Chain, Pendant.'));
        $this->assertSame('in_production', $order->fresh()->status);
        $this->get(route('nongst.orders.show', $order->id))->assertOk()->assertSee('Still to receive from the karigar')->assertDontSee('Order is ready')->assertDontSee('Send to hallmark');
        $this->post(route('nongst.orders.hallmark', $order->id))->assertSessionHasErrors('hallmark');
        $this->assertSame('in_production', $order->fresh()->status);

        // The other karigar's whole lot covers both of their items
        $receive($a, 11);
        $this->assertSame('ready', $order->fresh()->status);
        $this->get(route('nongst.orders.show', $order->id))->assertOk()->assertSee('Order is ready')->assertSee('Send to hallmark');

        // Wrong receipt removed: back with the karigar
        $this->delete(route('nongst.orders.metal.destroy', [$order->id, $order->fresh('metalMoves')->pieceReceived()->id]))->assertRedirect();
        $this->assertSame('in_production', $order->fresh()->status);

        // Item by item: ready with the last one
        $receive($a, 10, ['move_item' => 0]);
        $this->assertSame('in_production', $order->fresh()->status);
        $receive($a, 1, ['move_item' => 2]);
        $this->assertSame('ready', $order->fresh()->status);
        $this->post(route('nongst.orders.hallmark', $order->id))->assertSessionHasNoErrors();
        $this->assertSame('at_hallmark', $order->fresh()->status);
    }

    public function test_order_list_shows_pending_orders_advance_and_balance_totals(): void
    {
        $totals = fn (array $p = []) => $this->get(route('nongst.orders.index', $p))->assertOk()->viewData('totals');
        $start = $totals();
        $first = $this->book();
        $second = $this->book(['title' => 'Bangle', 'estimated_amount' => 50000, 'advance' => 5000]);
        $done = $this->book(['title' => 'Old order']);
        $this->post(route('nongst.orders.status', $done->id), ['status' => 'cancelled']);

        // 75,000 + 50,000 = 1,25,000 less 20,000 + 5,000; the cancelled order is left out
        $t = $totals();
        $this->assertSame([2, 125000.0, 25000.0, 100000.0], [$t['count'] - $start['count'], (float) ($t['estimate'] - $start['estimate']),
            (float) ($t['advance'] - $start['advance']), (float) ($t['pending'] - $start['pending'])]);
        $this->assertSame($t, $totals(['status' => 'all']));
        $this->assertSame($t, $totals(['page' => 2])); // whole list, not one page

        // Totals follow the search, and disappear when nothing is pending
        $this->get(route('nongst.orders.index', ['q' => 'Bangle']))->assertSee('Total advance paid')->assertSee('₹50,000')->assertSee('₹45,000');
        $this->get(route('nongst.orders.index', ['status' => 'cancelled']))->assertOk()->assertDontSee('Pending to be paid');
    }

    public function test_karigar_total_metal_over_all_orders_shows_on_every_order(): void
    {
        $k = User::create(['name' => 'Total Karigar', 'email' => 'totalk@karigar.local', 'password' => 'x', 'role' => 'artisan', 'phone' => '9000000127']);
        $a = $this->book();
        $b = $this->book(['title' => 'Bangle']);
        $this->post(route('nongst.orders.assign', $a->id), ['karigar_id' => $k->id])->assertSessionHasNoErrors();
        $this->metal($a, ['type' => 'issue', 'move_weight' => 50, 'move_purity' => 100])->assertSessionHasNoErrors();

        // Seen while assigning the next order, and on that order once assigned. 50 g fine = 54.585 g of 22K
        $this->get(route('nongst.orders.show', $b->id))->assertOk()->assertSee('has 50.000 g fine Gold');
        $this->post(route('nongst.orders.assign', $b->id), ['karigar_id' => $k->id])->assertSessionHasNoErrors();
        $this->get(route('nongst.orders.show', $b->id))->assertOk()->assertSee('Total Gold with Total Karigar')->assertSee('50.000 g')->assertSee('54.585 g')->assertSee($a->order_no);
        foreach (['thermal', 'a5'] as $size) {
            $this->get(route('nongst.orders.jobslip', [$b->id, 'karigar' => $k->id, 'size' => $size]))->assertOk()->assertSee('TOTAL fine Gold with karigar')->assertSee('54.585 g');
        }

        // Second order made from that metal: the total falls, nothing is asked to be given
        $this->metal($b, ['type' => 'receive', 'move_weight' => 10, 'move_purity' => 91.6])->assertSessionHasNoErrors();
        $this->get(route('nongst.orders.show', $b->id))->assertOk()->assertSee('40.840 g')->assertSee('already holds from other orders')->assertDontSee('used their own metal');
        $this->get(route('nongst.orders.show', $a->id))->assertOk()->assertSee('40.840 g');
        $this->assertEqualsWithDelta(40.84, CustomOrder::karigarHoldings()[$k->id]['totals']['Gold'], 0.0001);
        $row = $this->get(route('nongst.orders.karigars'))->viewData('rows')->first(fn ($r) => $r['karigar']->id === $k->id);
        $this->assertEqualsWithDelta(40.84, $row['gold'], 0.0001);

        // Vouchers keep the total as it stood at that entry
        $give = $a->fresh('metalMoves')->metalMoves->first();
        $this->get(route('nongst.orders.voucher', [$a->id, $give->id]))->assertOk()->assertSee('all orders, after this voucher')->assertSee('54.585 g')->assertDontSee('40.840 g');
        $this->get(route('nongst.orders.voucher', [$b->id, $b->fresh('metalMoves')->pieceReceived()->id]))->assertOk()->assertSee('40.840 g');
    }

    public function test_existing_order_is_added_with_its_old_bill_number(): void
    {
        $this->get(route('nongst.orders.index'))->assertOk()->assertSee('Add existing order');
        $this->get(route('nongst.orders.create', ['existing' => 1]))->assertOk()->assertSee('existing: true', false);
        $this->get(route('nongst.orders.create'))->assertOk()->assertSee('existing: false', false);

        $form = ['customer_phone' => '9888800021', 'customer_name' => 'Old Book Customer', 'metal_type' => 'Gold', 'purity' => '22K', 'title' => 'Haram',
            'estimated_weight' => 20, 'locked_rate' => 6500, 'estimated_amount' => 140000, 'advance' => 60000, 'method' => 'cash', 'existing' => 1];
        $this->post(route('nongst.orders.store'), $form)->assertSessionHasErrors(['old_bill_no', 'booked_on']);
        $this->post(route('nongst.orders.store'), $form + ['old_bill_no' => 'A-512', 'booked_on' => now()->addDay()->toDateString()])->assertSessionHasErrors('booked_on');

        $day = now()->subDays(40);
        $this->post(route('nongst.orders.store'), $form + ['old_bill_no' => 'A-512', 'booked_on' => $day->toDateString()])->assertSessionHasNoErrors();
        $order = CustomOrder::where('old_bill_no', 'A-512')->firstOrFail();
        $this->assertSame($day->toDateString(), $order->orderDate()->toDateString());
        $this->assertSame($day->toDateString(), $order->payments->first()->paid_at->toDateString());
        $this->assertEquals(80000, $order->pendingAmount());

        $shown = $day->format('d-m-Y');
        $this->get(route('nongst.orders.show', $order->id))->assertOk()->assertSee('Old bill A-512')->assertSee('Booked ' . $shown)->assertDontSee('12:00 AM');
        $this->get(route('nongst.orders.receipt', $order->id))->assertOk()->assertSee('A-512')->assertSee($shown);
        $this->get(route('nongst.orders.receipt', ['order' => $order->id, 'payment' => $order->payments->first()->id]))->assertOk()->assertSee('A-512')->assertSee($shown)->assertDontSee('12:00 AM');
        $this->get(route('nongst.orders.index', ['q' => 'A-512']))->assertOk()->assertSee($order->order_no)->assertSee('Old Book Customer');

        // The same old bill can't be entered twice
        $this->post(route('nongst.orders.store'), $form + ['old_bill_no' => 'A-512', 'booked_on' => $day->toDateString()])->assertSessionHasErrors('old_bill_no');

        // Corrected on the edit page; a new order can also be given one there, but not a used one
        $edit = array_diff_key($form, ['existing' => 1, 'advance' => 1, 'method' => 1]);
        $this->put(route('nongst.orders.update', $order->id), $edit + ['old_bill_no' => 'A-513', 'booked_on' => $day->toDateString()])->assertSessionHasNoErrors();
        $this->assertSame('A-513', $order->fresh()->old_bill_no);
        $new = $this->book();
        $this->assertNull($new->old_bill_no);
        $this->put(route('nongst.orders.update', $new->id), $edit + ['old_bill_no' => 'A-513'])->assertSessionHasErrors('old_bill_no');

        // Delivered and billed like any other order
        $this->deliver($order, 'gst', ['weight' => 20, 'rate' => 6500, 'paid_amount' => 0])->assertSessionHasNoErrors();
        $this->assertStringContainsString('old bill A-513', Invoice::allBooks()->findOrFail($order->fresh()->invoice_id)->notes);
    }

    public function test_actual_metal_to_give_and_given_taken_ledger(): void
    {
        $k = User::create(['name' => 'Ledger Karigar', 'email' => 'ledgerk@karigar.local', 'password' => 'x', 'role' => 'artisan', 'phone' => '9000000128']);
        $a = $this->book(['estimated_weight' => 20]);
        $b = $this->book(['title' => 'Bangle', 'estimated_weight' => 10]);
        foreach ([$a, $b] as $o) {
            $this->post(route('nongst.orders.assign', $o->id), ['karigar_id' => $k->id])->assertSessionHasNoErrors();
        }
        $row = fn () => $this->get(route('nongst.orders.karigars'))->assertOk()->viewData('rows')->first(fn ($r) => $r['karigar']->id === $k->id);

        // Orders need 30 g x 91.6% = 27.48 g fine. Less given: 20 g short by 7.48
        $this->assertEqualsWithDelta(27.48, $row()['give']['Gold'], 0.0001);
        $this->travelTo(now()->subDays(3), fn () => $this->metal($a, ['type' => 'issue', 'move_weight' => 20, 'move_purity' => 100])->assertSessionHasNoErrors());
        $this->assertEqualsWithDelta(7.48, $row()['give']['Gold'], 0.0001);
        $this->get(route('nongst.orders.karigars'))->assertSee('Actual Gold to give')->assertSee('7.480 g')->assertSee('8.166 g of 22K');
        $this->get(route('nongst.orders.karigars.print', ['karigar' => $k->id]))->assertOk()->assertSee('ACTUAL TO GIVE')->assertSee('7.480 g');

        // More given than needed: 2.52 g extra
        $this->metal($b, ['type' => 'issue', 'move_weight' => 10, 'move_purity' => 100, 'move_notes' => '=1+1'])->assertSessionHasNoErrors();
        $this->assertEqualsWithDelta(-2.52, $row()['give']['Gold'], 0.0001);
        $this->get(route('nongst.orders.karigars'))->assertSee('Extra Gold with karigar')->assertSee('2.520 g');
        $this->get(route('nongst.orders.karigars.print'))->assertOk()->assertSee('EXTRA WITH KARIGAR');

        // Piece in with 0.5 g wastage: 30 - 9.16 - 0.458 = 20.382 held; the other order needs 18.32, so 2.062 extra
        $this->metal($b, ['type' => 'receive', 'move_weight' => 10, 'move_purity' => 91.6, 'move_wastage_type' => 'fixed', 'move_wastage_g' => 0.5])->assertSessionHasNoErrors();
        $this->assertEqualsWithDelta(-2.062, $row()['give']['Gold'], 0.0001);

        $url = fn (array $p = []) => route('nongst.orders.karigars.ledger', ['karigar' => $k->id] + $p);
        $all = $this->get($url())->assertOk()->assertSee('KARIGAR METAL LEDGER')->assertSee('Piece received: Bangle')->assertSee('20.382')->assertSee('2.062 g')
            ->assertDontSee('Order Customer')->assertDontSee('₹')->viewData('ledger')['Gold'];
        $this->assertCount(3, $all['rows']);
        $this->assertEqualsWithDelta(30, $all['given'], 0.0001);
        $this->assertEqualsWithDelta(9.16, $all['taken'], 0.0001);
        $this->assertEqualsWithDelta(0.458, $all['wastage'], 0.0001);
        $this->assertEqualsWithDelta($row()['gold'], $all['closing'], 0.000001);

        // Today only: what was given earlier is the opening balance
        $today = $this->get($url(['from' => now()->toDateString()]))->assertOk()->viewData('ledger')['Gold'];
        $this->assertCount(2, $today['rows']);
        $this->assertEqualsWithDelta(20, $today['opening'], 0.0001);
        $this->assertEqualsWithDelta(20.382, $today['closing'], 0.0001);
        // An earlier period has no "to give now"
        $this->get($url(['to' => now()->subDay()->toDateString()]))->assertOk()->assertDontSee('Extra with karigar')->assertDontSee('Actual fine to give');
        $this->get($url(['from' => now()->toDateString(), 'to' => now()->subDay()->toDateString()]))->assertSessionHasErrors('to');

        $file = $this->get($url(['download' => 1]))->assertOk()->assertDownload('karigar-ledger-ledger-karigar-' . now()->format('d-m-Y') . '.csv')->streamedContent();
        $this->assertStringContainsString('Ledger Karigar', $file);
        $this->assertStringContainsString('Total,,,30.000,9.160,0.458,20.382', $file);
        $this->assertStringContainsString('Extra metal with karigar', $file);
        $this->assertStringNotContainsString(',=1+1', $file);
        $this->get(route('nongst.orders.karigars.ledger', ['karigar' => $this->admin->id]))->assertNotFound();

        $this->post('/nongst/login', ['username' => 'owner', 'password' => 'Private@2026']);
        $this->get(route('nongst.orders.karigars.ledger', ['karigar' => $k->id]))->assertOk()->assertSee('20.382');
    }

    public function test_all_items_to_one_karigar(): void
    {
        $order = $this->book(['items' => [['name' => 'Chain'], ['name' => 'Ring']]]);
        $k = User::where('role', 'artisan')->firstOrFail();
        $this->post(route('nongst.orders.assign', $order->id), ['item' => 'all', 'karigar_id' => $k->id])->assertSessionHasNoErrors();
        $order = $order->fresh('metalMoves');
        $this->assertSame([$k->id, $k->id], [$order->itemKarigarId(0), $order->itemKarigarId(1)]);
        $this->get(route('nongst.orders.jobslip', ['order' => $order->id, 'karigar' => $k->id]))->assertOk()->assertSee('1. Chain')->assertSee('2. Ring');
    }

    public function test_whatsapp_message_when_order_is_ready(): void
    {
        $order = $this->book(['items' => [['name' => 'Chain'], ['name' => 'Ring']]]);
        $this->get(route('nongst.orders.show', $order->id))->assertDontSee('Send on WhatsApp');

        $this->post(route('nongst.orders.status', $order->id), ['status' => 'ready']);
        $this->get(route('nongst.orders.show', $order->id))->assertSee('Order is ready')->assertSee('Send on WhatsApp');

        $res = $this->get(route('nongst.orders.whatsapp.ready', $order->id));
        $url = $res->headers->get('Location');
        $this->assertStringStartsWith('https://wa.me/919888800001?text=', $url);
        $text = rawurldecode(substr($url, strpos($url, '=') + 1));
        $this->assertStringContainsString('Dear Order Customer', $text);
        $this->assertStringContainsString($order->order_no, $text);
        $this->assertStringContainsString('Items: Chain, Ring', $text);
        $this->assertStringContainsString('Please collect it within 5 days.', $text);
        $this->assertStringNotContainsString('Advance', $text);
        $this->assertStringNotContainsString('20,000', $text);
        $this->assertNotNull($order->fresh()->ready_notified_at);
        $this->get(route('nongst.orders.show', $order->id))->assertSee('WhatsApp message sent')->assertSee('Send again');

        // No usable number → back with a message
        $order->customer->update(['phone' => '0']);
        $this->get(route('nongst.orders.whatsapp.ready', $order->id))->assertRedirect(route('nongst.orders.show', $order->id))->assertSessionHasErrors('whatsapp');
    }

    public function test_whatsapp_design_and_work_details_to_karigar(): void
    {
        $order = $this->book(['items' => [['name' => 'Chain', 'weight' => 6, 'notes' => 'Rope style'], ['name' => 'Ring', 'weight' => 4]], 'design_notes' => 'Peacock motif']);
        $chainK = User::create(['name' => 'Chain Karigar', 'email' => 'chaink@karigar.local', 'password' => 'x', 'role' => 'artisan', 'phone' => '9000000124']);
        $ringK = User::create(['name' => 'Ring Karigar', 'email' => 'ringk2@karigar.local', 'password' => 'x', 'role' => 'artisan', 'phone' => null]);
        $this->get(route('nongst.orders.show', $order->id))->assertOk()->assertDontSee('WhatsApp karigar');
        $this->get(route('nongst.orders.whatsapp.karigar', [$order->id, 'karigar' => $chainK->id]))->assertNotFound();

        $this->post(route('nongst.orders.assign', $order->id), ['item' => '0', 'karigar_id' => $chainK->id])->assertSessionHasNoErrors();
        $this->post(route('nongst.orders.assign', $order->id), ['item' => '1', 'karigar_id' => $ringK->id])->assertSessionHasNoErrors();
        $link = route('nongst.orders.whatsapp.karigar', [$order->id, 'karigar' => $chainK->id]);
        $this->get(route('nongst.orders.show', $order->id))->assertOk()->assertSee($link, false);
        foreach (['thermal', 'a5'] as $size) {
            $this->get(route('nongst.orders.jobslip', [$order->id, 'karigar' => $chainK->id, 'size' => $size]))->assertOk()->assertSee($link, false);
        }

        $url = $this->get($link)->headers->get('Location');
        $this->assertStringStartsWith('https://wa.me/919000000124?text=', $url);
        $text = rawurldecode(substr($url, strpos($url, '=') + 1));
        foreach ([$order->order_no, 'Chain Karigar', '1. Chain* - 6.000 g', 'Rope style', 'Peacock motif', '22K (91.6%)', 'Approx. weight: 6.000 g'] as $part) {
            $this->assertStringContainsString($part, $text);
        }
        // Only their own item; never the customer or any amount
        foreach (['2. Ring', 'Order Customer', '9888800001', '20,000', '7,000'] as $part) {
            $this->assertStringNotContainsString($part, $text);
        }

        // No mobile number → back with a message
        $this->get(route('nongst.orders.whatsapp.karigar', [$order->id, 'karigar' => $ringK->id]))
            ->assertRedirect(route('nongst.orders.show', $order->id))->assertSessionHasErrors('whatsapp');
        $this->get(route('nongst.orders.whatsapp.karigar', [$order->id, 'karigar' => $chainK->id]))->assertRedirect();
    }

    public function test_discount_on_the_delivery_bill(): void
    {
        // 10 g x 7000 + 10 g x 500 making = 75,000; less 2,000 = 73,000 taxable; advance 20,000
        $order = $this->book();
        $this->get(route('nongst.orders.show', $order->id))->assertOk()->assertSee('name="discount_amount"', false);
        $this->deliver($order, 'gst', ['discount_amount' => 75000])->assertSessionHasErrors('discount_amount');
        $this->deliver($order, 'gst', ['discount_amount' => 60000])->assertSessionHasErrors('weight'); // advance would exceed the bill
        $this->assertNull($order->fresh()->invoice_id);

        $this->deliver($order, 'gst', ['discount_amount' => 2000, 'paid_amount' => 55190])->assertSessionHasNoErrors();
        $inv = Invoice::allBooks()->findOrFail($order->fresh()->invoice_id);
        $this->assertEquals(75000, (float) $inv->subtotal);
        $this->assertEquals(2000, (float) $inv->discount_amount);
        $this->assertEquals(2190, (float) $inv->cgst_amount + (float) $inv->sgst_amount);
        $this->assertEquals(73000 + 2190 - 20000, (float) $inv->grand_total);
        $this->assertEquals(0, (float) $inv->balance_due);
        $this->get(route('quick.print', $inv->id))->assertOk()->assertSee('iscount')->assertSee('2,000.00');

        // GST report: taxable value after the discount, so 3% of it is the tax charged
        $day = $inv->billed_at->toDateString();
        $gst = \App\Services\GstReturnData::build($day, $day);
        $row = collect($gst['sales'])->firstWhere('invoice_no', $inv->invoice_no);
        $this->assertEquals(73000, $row['taxable']);
        $this->assertEquals(2190, $row['gst']);
        $this->assertEquals(75190, $row['value']);
        $this->assertEqualsWithDelta(collect($gst['sales'])->sum('taxable'), collect($gst['rateWise'])->sum('taxable'), 0.01);
        $this->assertEqualsWithDelta(collect($gst['sales'])->sum('taxable'), collect($gst['hsnWise'])->sum('taxable'), 0.01);

        // Without GST: no tax, discount straight off the amount
        $plain = $this->book();
        $this->deliver($plain, 'nongst', ['discount_amount' => 1500, 'paid_amount' => 53500])->assertSessionHasNoErrors();
        $inv = Invoice::allBooks()->findOrFail($plain->fresh()->invoice_id);
        $this->assertEquals(1500, (float) $inv->discount_amount);
        $this->assertEquals(75000 - 1500 - 20000, (float) $inv->grand_total);
    }

    public function test_community_link_is_added_to_customer_whatsapp_messages_only(): void
    {
        $order = $this->book();
        $this->assertStringNotContainsString('community', $order->readyMessage('Shop') . $order->thankYouMessage('Shop'));

        $link = 'https://chat.whatsapp.com/TestInvite123?s=cl&p=a';
        $this->post(route('settings.update'), ['business_name' => 'Shop', 'community_link' => 'not a link'])->assertSessionHasErrors('community_link');
        $this->post(route('settings.update'), ['business_name' => 'Shop', 'community_link' => $link])->assertSessionHasNoErrors();
        $this->get(route('settings.index'))->assertOk()->assertSee($link);

        $this->post(route('nongst.orders.status', $order->id), ['status' => 'ready']);
        $url = $this->get(route('nongst.orders.whatsapp.ready', $order->id))->headers->get('Location');
        $this->assertStringEndsWith("Join our WhatsApp community to get updates:\n{$link}", rawurldecode($url));
        $this->assertStringEndsWith($link, $order->thankYouMessage('Shop'));
        $k = User::where('role', 'artisan')->firstOrFail();
        $this->assertStringNotContainsString('chat.whatsapp.com', $order->karigarMessage($k, 'Shop'));

        $order->customer->update(['dob' => now()->subYears(30)->toDateString()]);
        $this->get(route('crm.index'))->assertOk()->assertSee(rawurlencode($link), false);

        $this->post(route('settings.update'), ['business_name' => 'Shop', 'community_link' => ''])->assertSessionHasNoErrors();
        $this->assertStringNotContainsString('community', $order->thankYouMessage('Shop'));
    }

    public function test_whatsapp_thank_you_note_after_delivery(): void
    {
        $order = $this->book(['items' => [['name' => 'Chain'], ['name' => 'Ring']]]);
        $this->get(route('nongst.orders.show', $order->id))->assertDontSee('Send thank you');
        $this->get(route('orders.whatsapp.thanks', $order->id))->assertNotFound(); // not billed yet

        $this->deliver($order, 'gst', ['lines' => [['weight' => 6], ['weight' => 4]], 'paid_amount' => 57250])->assertSessionHasNoErrors();
        $this->get(route('nongst.orders.show', $order->id))->assertOk()->assertSee('Send thank you');
        $this->get(route('quick.print', $order->fresh()->invoice_id))->assertOk()->assertSee(route('orders.whatsapp.thanks', $order->id), false);

        $url = $this->get(route('orders.whatsapp.thanks', $order->id))->headers->get('Location');
        $this->assertStringStartsWith('https://wa.me/919888800001?text=', $url);
        $text = rawurldecode(substr($url, strpos($url, '=') + 1));
        $this->assertStringContainsString('Dear Order Customer', $text);
        $this->assertStringContainsString('Thank you for choosing', $text);
        $this->assertStringContainsString('Chain, Ring', $text);
        $this->assertStringNotContainsString('57,250', $text);
        $this->assertStringNotContainsString('INV-', $text);
        $this->assertNotNull($order->fresh()->thanked_at);
        $this->get(route('nongst.orders.show', $order->id))->assertSee('Send again');

        // Billed without GST: offered on the print page just after delivery, hidden from the main app otherwise
        $plain = $this->book();
        $this->deliver($plain, 'nongst', ['paid_amount' => 55000])->assertSessionHasNoErrors();
        $id = CustomOrder::withoutGlobalScope('gst_book')->findOrFail($plain->id)->invoice_id;
        $this->get(route('quick.print', $id))->assertOk()->assertSee('Send thank you');
        $this->assertStringStartsWith('https://wa.me/', $this->get(route('orders.whatsapp.thanks', $plain->id))->headers->get('Location'));
        session()->forget('quick_print_ids');
        $this->get(route('orders.whatsapp.thanks', $plain->id))->assertNotFound();
    }

    public function test_print_only_prints_final_amount_and_delivers_later(): void
    {
        $order = $this->book();
        $bills = Invoice::allBooks()->count();
        $extra = ['print_only' => 1, 'weight' => 10.5, 'discount_amount' => 1000, 'paid_amount' => 5000];
        $this->deliver($order, 'gst', $extra)->assertRedirect(route('nongst.orders.finalprint', ['order' => $order->id, 'autoprint' => 1]));

        // Nothing billed or paid, order still open. 10.5 x 7500 = 78,750 - 1,000 + 3% = 80,082.50 -> less 20,000
        $order->refresh();
        $this->assertTrue($order->isOpen());
        $this->assertNull($order->invoice_id);
        $this->assertNull($order->is_gst);
        $this->assertSame($bills, Invoice::allBooks()->count());
        $this->assertEquals(20000, $order->advanceTotal());
        $total = (float) $order->final_draft['calc']['grand_total'];
        $this->assertEqualsWithDelta(80082.5, $total, 0.51);
        $this->get(route('nongst.orders.finalprint', $order->id))->assertOk()->assertSee('ESTIMATE')->assertSee('Bridal necklace')
            ->assertSee('TO PAY')->assertSee(\App\Support\Inr::format($total - 20000, 2))->assertSee('GST 3%')->assertDontSee('INV-');

        // The figures come back in the delivery form, and delivery then bills the same amount
        $this->get(route('nongst.orders.show', $order->id))->assertOk()->assertSee('Print only')->assertSee('open again')
            ->assertSee('"weight":10.5', false)->assertSee('discount: 1000', false);
        $this->deliver($order, 'gst', ['weight' => 10.5, 'discount_amount' => 1000])->assertSessionHasNoErrors();
        $order->refresh();
        $this->assertSame('delivered', $order->status);
        $this->assertNull($order->final_draft);
        $this->assertEquals($total - 20000, (float) Invoice::allBooks()->findOrFail($order->invoice_id)->grand_total);
        $this->get(route('nongst.orders.finalprint', $order->id))->assertNotFound();
    }

    public function test_print_only_without_gst_and_figures_cleared_when_order_is_edited(): void
    {
        $order = $this->book();
        $this->deliver($order, 'nongst', ['print_only' => 1, 'weight' => 0])->assertSessionHasErrors('weight');
        $this->deliver($order, 'nongst', ['print_only' => 1, 'wastage_type' => 'fixed', 'wastage_g' => 0.5])->assertSessionHasNoErrors();
        $this->get(route('nongst.orders.finalprint', $order->id))->assertOk()->assertDontSee('GST')->assertSee('0.500 g')->assertSee('58,500.00');

        $order->refresh()->update(['locked_rate' => 7100]);
        $this->assertNull($order->fresh()->final_draft);
        $this->get(route('nongst.orders.finalprint', $order->id))->assertNotFound();
        $this->get(route('nongst.orders.show', $order->id))->assertOk()->assertDontSee('open again');
    }

    public function test_metal_given_at_the_order_purity_shows_the_same_grams(): void
    {
        $order = $this->book();
        $k = User::where('role', 'artisan')->firstOrFail();
        $this->post(route('nongst.orders.assign', $order->id), ['karigar_id' => $k->id]);
        $this->metal($order, ['type' => 'issue', 'move_weight' => 0.685, 'move_purity' => 91.6])->assertRedirect();
        $move = $order->metalMoves()->firstOrFail();

        // 0.685 g of 22K is 0.627 g fine and must come back as 0.685 g of 22K, not 0.684 g
        foreach ([route('nongst.orders.voucher', [$order->id, $move->id]), route('nongst.orders.show', $order->id), route('nongst.orders.jobslip', $order->id),
            route('nongst.orders.jobslip', ['order' => $order->id, 'size' => 'a5'])] as $url) {
            $this->get($url)->assertOk()->assertSee('0.627 g')->assertSee('0.685')->assertDontSee('0.684');
        }

        // Every weight up to 3 g converts back to itself
        for ($mg = 1; $mg <= 3000; $mg++) {
            $m = new \App\Models\CustomOrderMetalMove(['type' => 'issue', 'metal_type' => 'Gold', 'weight' => $mg / 1000, 'stone_weight' => 0, 'purity_pct' => 91.6]);
            $this->assertEquals($mg / 1000, $order->inOrderPurity($m->signedFine()));
        }

        // Many small entries add up without drift: 0.685 + 3 × 0.105 = piece 0.980 + wastage 0.020
        foreach ([1, 2, 3] as $_) {
            $this->metal($order, ['type' => 'issue', 'move_weight' => 0.105, 'move_purity' => 91.6]);
        }
        $this->metal($order, ['type' => 'receive', 'move_weight' => 0.98, 'move_purity' => 91.6, 'move_wastage_type' => 'fixed', 'move_wastage_g' => 0.02]);
        $this->assertEquals(0.0, $order->fresh('metalMoves')->karigarFineBalance()['Gold']);
    }
}
