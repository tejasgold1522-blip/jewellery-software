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
        $this->post(route('orders.store'), $extra + [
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

    private function deliver(CustomOrder $order, string $book, array $extra = [], string $prefix = 'orders.')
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

        $this->assertMatchesRegularExpression('/^CO-2026-\d{4}$/', $order->order_no);
        $this->assertSame('Order Customer', $order->customer->name);
        $this->assertCount(1, $order->photos);
        Storage::disk('local')->assertExists($order->photos[0]);
        $this->assertNull($order->is_gst);
        $this->assertEquals(20000, $order->advanceTotal());
        $this->assertEquals(55000, $order->pendingAmount());

        $this->get(route('orders.receipt', $order->id))->assertOk()
            ->assertSee('ESTIMATE')
            ->assertSee('CUSTOM ORDER CONFIRMATION')
            ->assertSee('Bridal necklace')
            ->assertSee('PENDING')
            ->assertSee('55,000.00')
            ->assertDontSee('GSTIN');

        $this->get(route('orders.photo', [$order->id, 0]))->assertOk();
        $this->get(route('orders.photo', [$order->id, 5]))->assertNotFound();
        $this->get(route('orders.show', $order->id))->assertOk()->assertSee('Ruby centre stone');

        // Scanning the slip's barcode (order number) opens the order
        $this->get(route('orders.index', ['q' => $order->order_no]))->assertRedirect(route('orders.show', $order->id));
    }

    public function test_more_advance_gets_its_own_receipt(): void
    {
        $order = $this->book();
        $this->post(route('orders.pay', $order->id), ['amount' => 5000, 'method' => 'cash'])->assertRedirect();

        $order->refresh()->load('payments');
        $this->assertCount(2, $order->payments);
        $this->assertEquals(25000, $order->advance_paid);
        $second = $order->payments->last();
        $this->assertNotSame($order->payments->first()->receipt_no, $second->receipt_no);

        $this->get(route('orders.receipt', [$order->id, 'payment' => $second->id]))->assertOk()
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

        $this->get(route('orders.show', $order->id))->assertOk()->assertSee($invoice->invoice_no);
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

        // Main app: gone
        $this->get(route('orders.show', $order->id))->assertNotFound();
        $this->get(route('orders.index', ['status' => 'all']))->assertDontSee($order->order_no);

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

    public function test_advance_larger_than_bill_is_refused(): void
    {
        $order = $this->book();
        $this->deliver($order, 'nongst', ['weight' => 1, 'mc_value' => 0])->assertSessionHasErrors('weight');
        $this->assertNull($order->fresh()->invoice_id);
    }
}
