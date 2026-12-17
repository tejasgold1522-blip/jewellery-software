<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\Customer;
use App\Models\Invoice;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ImportCustomersCsvTest extends TestCase
{
    use RefreshDatabase;

    public function test_customers_are_added_and_old_bills_linked(): void
    {
        $this->seed();
        $existing = Customer::create(['customer_code' => 'CUST-9001', 'name' => 'RAMESH', 'phone' => '9000000001']);
        $bill = fn ($no, $name) => Invoice::create([
            'invoice_no' => $no, 'branch_id' => Branch::main()->id, 'customer_name' => $name, 'invoice_type' => 'sale', 'gst_type' => 'intra',
            'is_gst' => true, 'subtotal' => 100, 'grand_total' => 103, 'paid_amount' => 103, 'balance_due' => 0, 'status' => 'paid',
            'notes' => 'Imported from old software (Sale Invoice Report)', 'billed_at' => '2026-12-04 12:00:00',
        ]);
        $arun = $bill('26270023', 'ARUN');
        $ganga = $bill('26270037', 'GANGA');

        $csv = tempnam(sys_get_temp_dir(), 'cus') . '.csv';
        file_put_contents($csv, implode("\n", [
            '"Customer Name","Customer Mobile","Customer Email","Customer Address","Actions"',
            '"RAMESH","9000000001","","","Edit   Delete"',
            '"ARUN","9000000002","","","Edit   Delete"',
            '"arun","9000000003","","","Edit   Delete"',
            '"GANGA","0","","","Edit   Delete"',
            '"leela","90000000044","","","Edit   Delete"',
        ]));

        $this->artisan('customers:import-csv', ['file' => $csv, '--dry-run' => true])->assertSuccessful();
        $this->assertFalse(Customer::where('phone', '9000000002')->exists());

        $this->artisan('customers:import-csv', ['file' => $csv])->assertSuccessful();

        $this->assertSame(1, Customer::where('phone', '9000000001')->count());
        $this->assertTrue(Customer::where('phone', '9000000003')->where('name', 'arun')->exists());
        $this->assertTrue(Customer::where('phone', '90000000044')->exists());
        $this->assertFalse(Customer::where('name', 'GANGA')->exists());
        $this->assertSame('9000000002', $arun->fresh()->customer->phone);
        $this->assertNull($ganga->fresh()->customer_id);
        $this->assertNotSame($existing->id, $arun->fresh()->customer_id);

        // Running again adds nothing more
        $count = Customer::count();
        $this->artisan('customers:import-csv', ['file' => $csv])->assertSuccessful();
        $this->assertSame($count, Customer::count());
    }
}
