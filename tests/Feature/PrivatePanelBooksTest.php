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

    public function test_main_desk_bills_bullion_into_private_book_but_shows_no_transactions(): void
    {
        $admin = User::where('email', 'admin@jewelerp.in')->firstOrFail();
        $this->actingAs($admin);
        $deal = ['customer_id' => $this->party->id, 'entry_date' => now()->toDateString(), 'type' => 'sale_fixed',
            'metal' => 'Gold', 'gross_weight' => 10, 'purity_pct' => 100, 'rate' => 7000, 'gst_rate' => 3,
            'settled_now' => 20000, 'payment_method' => 'cash'];

        // Billing from the main desk: saved non-GST, GST % ignored
        $this->get(route('bullion.index'))->assertOk()->assertSee('New Bullion Transaction')->assertDontSee('GST %');
        $this->post(route('bullion.store'), $deal)->assertSessionHas('success', fn ($m) => !str_contains($m, 'Private Books'));
        $this->cashReceipt('bullion.', 2000, ['book' => 'gst'])->assertRedirect();

        $all = BullionEntry::withoutGlobalScope('gst_book')->orderBy('id')->get();
        $this->assertTrue($all->every(fn ($e) => !$e->is_gst));
        $this->assertStringStartsWith('NBL-', $all[0]->voucher_no);
        $this->assertEquals(0, (float) $all[0]->gst_amount);
        $this->assertEquals(70000, (float) $all[0]->total_amount);

        // Main desk never lists the transactions or balances; old slips can't be opened there
        $this->get(route('bullion.index'))->assertOk()
            ->assertDontSee($all[0]->voucher_no)->assertDontSee('Recent Entries')->assertDontSee('Party Balances')
            ->assertDontSee('Money to collect')->assertDontSee('Everything saved here goes straight to')->assertDontSee('NON-GST');
        $this->get(route('bullion.print', $all[0]->id))->assertNotFound();
        $this->get(route('bullion.party', $this->party->id))->assertRedirect(route('nongst.bullion.party', $this->party->id));

        // ...but the slip prints right after saving with "print"
        $response = $this->post(route('bullion.store'), $deal + ['print_slip' => 1]);
        $slip = BullionEntry::withoutGlobalScope('gst_book')->where('type', 'sale_fixed')->orderByDesc('id')->firstOrFail();
        $response->assertRedirect(route('bullion.print', ['entry' => $slip->id, 'autoprint' => 1]));
        $this->get(route('bullion.print', $slip->id))->assertOk()->assertSee('BULLION SLIP');

        // Exchange with print from the main desk opens its slip (was a 500)
        $response = $this->post(route('bullion.store'), [
            'customer_id' => $this->party->id, 'entry_date' => now()->toDateString(), 'type' => 'exchange', 'metal' => 'Silver',
            'bars' => [['gross_weight' => 1000, 'purity_pct' => 80], ['gross_weight' => 500, 'purity_pct' => 70]],
            'pure_purity' => 99.9, 'print_slip' => 1,
        ])->assertSessionHasNoErrors();
        $exIn = BullionEntry::withoutGlobalScope('gst_book')->where('type', 'exchange_in')->orderBy('id')->firstOrFail();
        $this->assertFalse($exIn->is_gst);
        $response->assertRedirect(route('bullion.print', ['entry' => $exIn->id, 'autoprint' => 1]));
        $this->get(route('bullion.print', $exIn->id))->assertOk()->assertSee('Total impure (2 bars)', false);

        // Private Books shows every transaction
        $this->unlockPanel();
        $this->get(route('nongst.bullion.index'))->assertOk()
            ->assertSee($all[0]->voucher_no)->assertSee($slip->voucher_no)->assertSee('Recent Entries')->assertSee('Money to collect');
    }

    public function test_one_party_bullion_can_be_deleted_with_password_and_backup(): void
    {
        $admin = User::where('email', 'admin@jewelerp.in')->firstOrFail();
        $this->actingAs($admin);
        $other = Customer::create(['customer_code' => 'CUST-PB2', 'name' => 'Other Party', 'phone' => '9000077778']);
        $this->unlockPanel();
        $this->cashReceipt('nongst.bullion.', 2000)->assertRedirect();
        $this->post(route('nongst.bullion.store'), ['customer_id' => $this->party->id, 'entry_date' => now()->toDateString(), 'type' => 'metal_issue', 'metal' => 'Silver', 'gross_weight' => 500, 'purity_pct' => 100]);
        $this->post(route('nongst.bullion.store'), ['customer_id' => $other->id, 'entry_date' => now()->toDateString(), 'type' => 'cash_payment', 'amount' => 700, 'payment_method' => 'cash']);
        $entries = fn ($c) => BullionEntry::withoutGlobalScope('gst_book')->where('customer_id', $c->id)->count();
        $this->assertSame(2, $entries($this->party));

        $this->get(route('nongst.bullion.party', $this->party->id))->assertOk()->assertSee('Delete party bullion');
        $this->get(route('nongst.bullion.index'))->assertSee('#delete-party', false);

        // Wrong password / no DELETE: nothing happens
        $this->delete(route('nongst.bullion.party.destroy', $this->party->id), ['confirm' => 'DELETE', 'password' => 'nope'])->assertSessionHasErrors('password');
        $this->delete(route('nongst.bullion.party.destroy', $this->party->id), ['confirm' => 'delete', 'password' => 'Private@2026'])->assertSessionHasErrors('confirm');
        $this->assertSame(2, $entries($this->party));

        // Party with a bill elsewhere: bullion wiped, party kept
        \App\Models\Invoice::allBooks()->create([
            'invoice_no' => 'INV-TEST-1', 'branch_id' => Branch::firstOrFail()->id, 'customer_id' => $this->party->id,
            'invoice_type' => 'sale', 'status' => 'paid', 'is_gst' => true, 'billed_at' => now(),
            'subtotal' => 1, 'grand_total' => 1,
        ]);
        $this->delete(route('nongst.bullion.party.destroy', $this->party->id), ['confirm' => 'DELETE', 'password' => 'Private@2026', 'remove_party' => 1])
            ->assertRedirect(route('nongst.bullion.index'))
            ->assertSessionHas('success', fn ($m) => str_contains($m, 'Deleted 2 bullion entries') && str_contains($m, 'party was kept'));
        $this->assertSame(0, $entries($this->party));
        $this->assertNotNull($this->party->fresh());
        $this->assertSame(1, $entries($other)); // other parties untouched

        // Backup holds just that party's two entries
        $file = collect(Storage::disk('local')->files('backups/nongst'))->last();
        $json = json_decode(Storage::disk('local')->get($file), true);
        $this->assertCount(2, $json['bullion_entries']);
        $this->assertSame('nongst-bullion', $json['type']);

        // Bullion-only party is removed completely when asked
        $this->delete(route('nongst.bullion.party.destroy', $other->id), ['confirm' => 'DELETE', 'password' => 'Private@2026', 'remove_party' => 1])
            ->assertSessionHas('success', fn ($m) => str_contains($m, 'party was removed'));
        $this->assertNull($other->fresh());

        // Not reachable from the main app
        $this->assertNull(app('router')->getRoutes()->getByName('bullion.party.destroy'));
    }

    public function test_backup_download_and_delete_of_nongst_data(): void
    {
        $this->unlockPanel();
        $this->cashReceipt('nongst.bullion.', 2500, ['book' => 'nongst']);
        $this->cashReceipt('nongst.bullion.', 3000, ['book' => 'gst']); // also non-GST now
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
        $this->assertCount(2, $json['bullion_entries']);
        $this->assertSame('Book Party', $json['customers'][0]['name']);

        // Wrong password / no confirmation: nothing deleted
        $this->post(route('nongst.data.delete', 'bullion'), ['confirm' => 'delete', 'password' => 'Private@2026'])->assertSessionHasErrors('confirm');
        $this->post(route('nongst.data.delete', 'bullion'), ['confirm' => 'DELETE', 'password' => 'wrong'])->assertSessionHasErrors('password');
        $this->assertSame(2, BullionEntry::withoutGlobalScope('gst_book')->where('is_gst', false)->count());

        $this->post(route('nongst.data.delete', 'bullion'), ['confirm' => 'DELETE', 'password' => 'Private@2026'])->assertRedirect(route('nongst.data'));
        $this->assertSame(0, BullionEntry::withoutGlobalScope('gst_book')->where('is_gst', false)->count());
        $this->assertSame(0, BullionEntry::withoutGlobalScope('gst_book')->count());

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
