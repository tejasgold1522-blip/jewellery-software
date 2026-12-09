<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\BullionEntry;
use App\Models\Customer;
use App\Models\CustomerReceipt;
use App\Models\Invoice;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class PrivatePanelBooksTest extends TestCase
{
    use RefreshDatabase;

    private Customer $party;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
        Storage::fake('local');
        $this->party = Customer::create(['customer_code' => 'CUST-PB', 'name' => 'Book Party', 'phone' => '9000077777']);
    }

    /** Press "Save backup" and return the JSON written on this computer. */
    private function saveBackup(string $what): string
    {
        $response = $this->post(route('nongst.data.backup', $what));
        $response->assertRedirect(route('nongst.data'))->assertSessionHas('auto_download');
        $name = session('auto_download');
        $this->get(route('nongst.data'))->assertSee($name)->assertSee(route('nongst.data.file', $name), false);
        $this->get(route('nongst.data.file', $name))->assertOk()->assertDownload($name);
        return Storage::disk('local')->get('backups/nongst/' . $name);
    }

    private function unlockPanel(): void
    {
        $this->post('/nongst/login', ['username' => 'owner', 'password' => 'Private@2026']);
    }

    private function cashReceipt(string $routePrefix, float $amount, array $extra = [])
    {
        return $this->post(route($routePrefix . 'store'), $extra + [
            'customer_id' => $this->party->id, 'entry_date' => now()->toDateString(),
            'type' => 'cash_payment', 'amount' => $amount, 'payment_method' => 'cash',
        ]);
    }

    public function test_main_bullion_desk_shows_only_gst_book_private_panel_shows_both(): void
    {
        $admin = User::where('email', 'admin@jewelerp.in')->firstOrFail();
        $this->actingAs($admin);
        $this->cashReceipt('bullion.', 1000, ['book' => 'nongst'])->assertRedirect(); // main app ignores "book": always GST
        $this->unlockPanel();
        $this->cashReceipt('nongst.bullion.', 2000, ['book' => 'nongst'])->assertRedirect();
        $this->cashReceipt('nongst.bullion.', 4000, ['book' => 'gst'])->assertRedirect();

        $all = BullionEntry::withoutGlobalScope('gst_book')->orderBy('id')->get();
        $this->assertSame([true, false, true], $all->pluck('is_gst')->all());
        $nonGst = $all[1];
        $this->assertStringStartsWith('NBL-', $nonGst->voucher_no);

        // Private panel: both books together
        $this->get(route('nongst.bullion.index'))->assertOk()
            ->assertSee($nonGst->voucher_no)->assertSee('NON-GST VIEW')->assertSee('Book');
        $this->get(route('nongst.bullion.print', $nonGst->id))->assertOk();

        // Main app: GST only, balance ignores the non-GST entry
        $this->post('/nongst/logout');
        $this->actingAs($admin);
        $this->get(route('bullion.index'))->assertOk()->assertDontSee($nonGst->voucher_no)->assertDontSee('NON-GST VIEW');
        $this->get(route('bullion.print', $nonGst->id))->assertNotFound();
        $this->assertEquals(5000, BullionEntry::where('customer_id', $this->party->id)->sum('cash_delta'));
    }

    public function test_backup_download_and_delete_of_nongst_data(): void
    {
        $this->unlockPanel();
        $this->cashReceipt('nongst.bullion.', 2500, ['book' => 'nongst']);
        $this->cashReceipt('nongst.bullion.', 3000, ['book' => 'gst']);
        $this->post(route('nongst.pos.store'), [
            'branch_id' => Branch::firstOrFail()->id, 'customer_id' => $this->party->id, 'invoice_type' => 'sale', 'gst_type' => 'intra',
            'payment_method' => 'cash', 'paid_amount' => 1000,
            'items' => [['product_name' => 'Ring', 'metal_type' => 'Gold', 'purity' => '22K', 'gross_weight' => 1, 'net_weight' => 1,
                'metal_rate' => 7000, 'making_charge_type' => 'fixed', 'making_charge_rate' => 0, 'gst_rate' => 0]],
        ])->assertRedirect();
        $this->assertSame(1, Invoice::allBooks()->where('is_gst', false)->count());
        $gstInvoices = Invoice::count();

        $this->get(route('nongst.data'))->assertOk()->assertSee('Non-GST Bills')->assertSee('Non-GST Bullion');

        $json = json_decode($this->saveBackup('bullion'), true);
        $this->assertCount(1, $json['bullion_entries']);
        $this->assertSame('Book Party', $json['customers'][0]['name']);

        // Wrong password / no confirmation: nothing deleted
        $this->post(route('nongst.data.delete', 'bullion'), ['confirm' => 'delete', 'password' => 'Private@2026'])->assertSessionHasErrors('confirm');
        $this->post(route('nongst.data.delete', 'bullion'), ['confirm' => 'DELETE', 'password' => 'wrong'])->assertSessionHasErrors('password');
        $this->assertSame(1, BullionEntry::withoutGlobalScope('gst_book')->where('is_gst', false)->count());

        $this->post(route('nongst.data.delete', 'bullion'), ['confirm' => 'DELETE', 'password' => 'Private@2026'])->assertRedirect(route('nongst.data'));
        $this->assertSame(0, BullionEntry::withoutGlobalScope('gst_book')->where('is_gst', false)->count());
        $this->assertSame(1, BullionEntry::withoutGlobalScope('gst_book')->where('is_gst', true)->count());

        $this->post(route('nongst.data.delete', 'bills'), ['confirm' => 'DELETE', 'password' => 'Private@2026'])->assertRedirect();
        $this->assertSame(0, Invoice::allBooks()->where('is_gst', false)->count());
        $this->assertSame(0, CustomerReceipt::where('is_gst', false)->count());
        $this->assertSame($gstInvoices, Invoice::count());

        // Both safety backups were written and can be downloaded again
        $files = Storage::disk('local')->files('backups/nongst');
        $this->assertCount(3, $files); // the one saved by hand + one before each delete
        $billsFile = collect($files)->first(fn ($f) => str_contains($f, 'bills'));
        $this->assertCount(1, json_decode(Storage::disk('local')->get($billsFile), true)['invoices']);
        $this->get(route('nongst.data.file', basename($billsFile)))->assertOk();
        $this->get(route('nongst.data'))->assertSee(basename($billsFile));
    }

    public function test_main_app_screens_are_not_tinted(): void
    {
        $this->actingAs(User::where('email', 'admin@jewelerp.in')->firstOrFail());
        $this->get(route('quick.index'))->assertOk()->assertDontSee('nongst-mode');
        $this->get(route('dashboard'))->assertOk()->assertDontSee('nongst-mode');
    }

    public function test_backup_and_delete_need_the_panel_login(): void
    {
        $this->actingAs(User::where('email', 'admin@jewelerp.in')->firstOrFail());
        $this->get(route('nongst.data'))->assertRedirect('/nongst/login');
        $this->get(route('nongst.bullion.index'))->assertRedirect('/nongst/login');
        $this->post(route('nongst.data.delete', 'bills'), ['confirm' => 'DELETE', 'password' => 'Private@2026'])->assertRedirect('/nongst/login');
    }

    private function upload(string $json): UploadedFile
    {
        return UploadedFile::fake()->createWithContent('backup.json', $json);
    }

    public function test_restore_brings_back_deleted_bills_and_bullion_without_doubling(): void
    {
        $this->unlockPanel();
        $this->cashReceipt('nongst.bullion.', 2500, ['book' => 'nongst']);
        $this->post(route('nongst.pos.store'), [
            'branch_id' => Branch::firstOrFail()->id, 'customer_id' => $this->party->id, 'invoice_type' => 'sale', 'gst_type' => 'intra',
            'payment_method' => 'upi', 'paid_amount' => 3000,
            'items' => [['product_name' => 'Ring', 'metal_type' => 'Gold', 'purity' => '22K', 'gross_weight' => 1, 'net_weight' => 1,
                'metal_rate' => 7000, 'making_charge_type' => 'fixed', 'making_charge_rate' => 0, 'gst_rate' => 0]],
        ])->assertRedirect();
        $bill = Invoice::allBooks()->where('is_gst', false)->with(['items', 'payments'])->firstOrFail();
        $receipt = CustomerReceipt::where('is_gst', false)->firstOrFail();

        $billsJson = $this->saveBackup('bills');
        $bullionJson = $this->saveBackup('bullion');
        $this->post(route('nongst.data.delete', 'bills'), ['confirm' => 'DELETE', 'password' => 'Private@2026']);
        $this->post(route('nongst.data.delete', 'bullion'), ['confirm' => 'DELETE', 'password' => 'Private@2026']);
        $this->party->delete(); // even the party is gone

        // Wrong password / wrong file are refused
        $this->post(route('nongst.data.restore'), ['backup' => $this->upload($billsJson), 'password' => 'nope'])->assertSessionHasErrors('password');
        $this->post(route('nongst.data.restore'), ['backup' => $this->upload('{"type":"other"}'), 'password' => 'Private@2026'])->assertSessionHasErrors('backup');

        $this->post(route('nongst.data.restore'), ['backup' => $this->upload($billsJson), 'password' => 'Private@2026'])
            ->assertRedirect(route('nongst.data'))->assertSessionHas('success');
        $this->post(route('nongst.data.restore'), ['backup' => $this->upload($bullionJson), 'password' => 'Private@2026'])->assertSessionHas('success');

        $party = Customer::where('phone', '9000077777')->firstOrFail();
        $restored = Invoice::allBooks()->where('invoice_no', $bill->invoice_no)->with(['items', 'payments'])->firstOrFail();
        $this->assertFalse($restored->is_gst);
        $this->assertSame($party->id, $restored->customer_id);
        $this->assertEquals($bill->grand_total, $restored->grand_total);
        $this->assertEquals($bill->balance_due, $restored->balance_due);
        $this->assertSame($bill->billed_at->toDateTimeString(), $restored->billed_at->toDateTimeString());
        $this->assertCount(1, $restored->items);
        $this->assertEquals($bill->payments->sum('amount'), $restored->payments->sum('amount'));
        $newReceipt = CustomerReceipt::where('receipt_no', $receipt->receipt_no)->firstOrFail();
        $this->assertSame($newReceipt->id, $restored->payments->first()->receipt_id);

        $entry = BullionEntry::withoutGlobalScope('gst_book')->where('is_gst', false)->firstOrFail();
        $this->assertSame($party->id, $entry->customer_id);
        $this->assertEquals(2500, $entry->cash_delta);
        $this->get(route('nongst.bullion.index'))->assertOk()->assertSee($entry->voucher_no);
        $this->get(route('nongst.invoice', $restored->id))->assertOk();

        // Restoring again changes nothing
        $this->post(route('nongst.data.restore'), ['backup' => $this->upload($billsJson), 'password' => 'Private@2026'])->assertSessionHas('success');
        $this->post(route('nongst.data.restore'), ['backup' => $this->upload($bullionJson), 'password' => 'Private@2026'])->assertSessionHas('success');
        $this->assertSame(1, Invoice::allBooks()->where('is_gst', false)->count());
        $this->assertSame(1, CustomerReceipt::where('is_gst', false)->count());
        $this->assertSame(1, BullionEntry::withoutGlobalScope('gst_book')->where('is_gst', false)->count());
    }

    public function test_zero_gst_bullion_deal_goes_to_the_nongst_book(): void
    {
        $admin = User::where('email', 'admin@jewelerp.in')->firstOrFail();
        $this->actingAs($admin);
        $deal = ['customer_id' => $this->party->id, 'entry_date' => now()->toDateString(), 'type' => 'sale_fixed',
            'metal' => 'Gold', 'gross_weight' => 10, 'purity_pct' => 100, 'rate' => 7000, 'settled_now' => 5000, 'payment_method' => 'cash'];

        // 0% from the main desk: saved in the non-GST book (with its cash received), hidden from the desk
        $this->get(route('bullion.index'))->assertSee('GST 0% = Non-GST deal');
        $this->post(route('bullion.store'), $deal + ['gst_rate' => 0])->assertSessionHas('success', fn ($m) => str_contains($m, 'Non-GST book'));
        $entries = BullionEntry::withoutGlobalScope('gst_book')->orderBy('id')->get();
        $this->assertCount(2, $entries);
        $this->assertTrue($entries->every(fn ($e) => !$e->is_gst));
        $this->assertStringStartsWith('NBL-', $entries[0]->voucher_no);
        $this->get(route('bullion.index'))->assertSee('Non-GST book'); // one-time notice after saving
        $this->get(route('bullion.index'))->assertDontSee($entries[0]->voucher_no);
        $this->get(route('bullion.print', $entries[0]->id))->assertNotFound();

        // Its slip still prints straight after saving, from the main desk, with its balance
        $response = $this->post(route('bullion.store'), $deal + ['gst_rate' => 0, 'print_slip' => 1]);
        $slipEntry = BullionEntry::withoutGlobalScope('gst_book')->where('type', 'sale_fixed')->orderByDesc('id')->firstOrFail();
        $response->assertRedirect(route('bullion.print', ['entry' => $slipEntry->id, 'autoprint' => 1]));
        $this->get(route('bullion.print', $slipEntry->id))->assertOk()->assertSee('₹1,30,000.00 Due from you', false);

        // 3% stays in the GST book on the main desk
        $this->post(route('bullion.store'), $deal + ['gst_rate' => 3]);
        $gst = BullionEntry::where('type', 'sale_fixed')->firstOrFail();
        $this->assertTrue($gst->is_gst);
        $this->assertStringStartsWith('BUL-', $gst->voucher_no);

        // Private panel: GST % wins over the book choice for sales/purchases
        $this->unlockPanel();
        $this->post(route('nongst.bullion.store'), $deal + ['gst_rate' => 0, 'book' => 'gst']);
        $this->post(route('nongst.bullion.store'), $deal + ['gst_rate' => 3, 'book' => 'nongst']);
        $last = BullionEntry::withoutGlobalScope('gst_book')->where('type', 'sale_fixed')->orderByDesc('id')->take(2)->get();
        $this->assertTrue($last[0]->is_gst);
        $this->assertFalse($last[1]->is_gst);
    }

    public function test_restore_straight_from_a_backup_saved_on_this_computer(): void
    {
        $this->unlockPanel();
        $this->cashReceipt('nongst.bullion.', 2500, ['book' => 'nongst']);
        $this->post(route('nongst.data.delete', 'bullion'), ['confirm' => 'DELETE', 'password' => 'Private@2026']);
        $this->assertSame(0, BullionEntry::withoutGlobalScope('gst_book')->where('is_gst', false)->count());

        $name = basename(Storage::disk('local')->files('backups/nongst')[0]);
        $this->get(route('nongst.data'))->assertSee(route('nongst.data.restore.saved', $name), false);

        $this->post(route('nongst.data.restore.saved', $name), ['password' => 'wrong'])->assertSessionHasErrors('password');
        $this->post(route('nongst.data.restore.saved', 'evil.php'), ['password' => 'Private@2026'])->assertNotFound();
        $this->post(route('nongst.data.restore.saved', $name), ['password' => 'Private@2026'])->assertSessionHas('success');
        $this->assertSame(1, BullionEntry::withoutGlobalScope('gst_book')->where('is_gst', false)->count());
    }
}
