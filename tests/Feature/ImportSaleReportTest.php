<?php

namespace Tests\Feature;

use App\Models\Invoice;
use App\Models\User;
use App\Services\GstReturnData;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ImportSaleReportTest extends TestCase
{
    use RefreshDatabase;

    private string $file;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
        $this->file = $this->makeReport([
            ['A' => 'SHOP - Sale Invoice Report'],
            ['A' => 'BILL NO', 'B' => 'CUSTOMER'],
            ['A' => '04-12-2026'],
            $this->row('26270021', 'RAVI', 'Gold 22K', 6.19, 6.19, 0.31, 6.5, 77670, 0, 5, 1165.05, 1165.05, 2330.1, 80000, 80000, 0),
            $this->row('26270028', 'RENUKA', 'Silver', 7.1, 7.1, 0, 7.1, 1199.9, 71, 0, 18, 18, 36, 1236, 500, 736),
            ['A' => 'Total:', 'Q' => '81236.00'],
            ['A' => '01-12-2026'],
            $this->row('26270013', 'THANUJA', 'Silver', 17.339, 17.339, 0, 17.339, 2912.95, 173.39, 0, 43.69, 43.69, 87.38, 3000, 0, 0),
            ['A' => 'Grand Total:', 'Q' => '84236.00'],
        ]);
    }

    private function row($no, $name, $metal, $gr, $net, $wst, $wt, $amt, $mc, $disc, $cgst, $sgst, $gst, $total, $upi, $cash): array
    {
        return ['A' => $no, 'B' => $name, 'D' => $metal, 'E' => 'KRS001', 'F' => $gr, 'G' => $net, 'H' => $wst, 'I' => $wt,
            'J' => $amt, 'K' => $mc, 'L' => $disc, 'M' => $cgst, 'N' => $sgst, 'O' => 0, 'P' => $gst, 'Q' => $total,
            'R' => 0, 'S' => 0, 'T' => $upi, 'U' => $cash, 'V' => 0, 'W' => $upi + $cash, 'X' => $total - $upi - $cash, 'Y' => 'Completed'];
    }

    /** A minimal .xlsx with inline strings, like the old software's export. */
    private function makeReport(array $rows): string
    {
        $xml = '<?xml version="1.0" encoding="UTF-8"?><worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"><sheetData>';
        foreach ($rows as $i => $cells) {
            $r = $i + 1;
            $xml .= "<row r=\"{$r}\">";
            foreach ($cells as $col => $v) {
                $xml .= is_string($v)
                    ? "<c r=\"{$col}{$r}\" t=\"inlineStr\"><is><t>" . htmlspecialchars($v) . '</t></is></c>'
                    : "<c r=\"{$col}{$r}\"><v>{$v}</v></c>";
            }
            $xml .= '</row>';
        }
        $xml .= '</sheetData></worksheet>';

        $path = tempnam(sys_get_temp_dir(), 'rep') . '.xlsx';
        $zip = new \ZipArchive();
        $zip->open($path, \ZipArchive::CREATE | \ZipArchive::OVERWRITE);
        $zip->addFromString('xl/worksheets/sheet1.xml', $xml);
        $zip->close();
        return $path;
    }

    public function test_bills_are_imported_with_their_own_numbers_dates_and_gst(): void
    {
        $this->artisan('bills:import-sale-report', ['file' => $this->file])->assertSuccessful();

        $this->assertSame(3, Invoice::where('notes', 'like', 'Imported from old software%')->count());

        $ravi = Invoice::where('invoice_no', '26270021')->with('items', 'payments')->firstOrFail();
        $this->assertSame('2026-12-04', $ravi->billed_at->toDateString());
        $this->assertSame('RAVI', $ravi->customer_name);
        $this->assertTrue((bool) $ravi->is_gst);
        $this->assertEquals(80000, $ravi->grand_total);
        $this->assertEquals(1165.05, $ravi->cgst_amount);
        $this->assertEquals(77670, $ravi->items->first()->taxable_value);
        $this->assertSame('22K', $ravi->items->first()->purity);
        $this->assertSame('paid', $ravi->status);

        $renuka = Invoice::where('invoice_no', '26270028')->with('payments')->firstOrFail();
        $this->assertEqualsCanonicalizing(['upi', 'cash'], $renuka->payments->pluck('method')->all());
        $this->assertEquals(1236, $renuka->payments->sum('amount'));

        $thanuja = Invoice::where('invoice_no', '26270013')->firstOrFail();
        $this->assertEquals(3000, $thanuja->balance_due);
        $this->assertSame('credit', $thanuja->status);

        // GST filing data adds them up exactly as the report did
        $gst = app(GstReturnData::class)->build('2026-12-01', '2026-12-08', null, true);
        $this->assertEquals(80000 + 1236 + 3000, round($gst['output']['value'], 2));
        $this->assertEquals(2330.1 + 36 + 87.38, round($gst['output']['gst'], 2));

        // Re-running skips bills already in billing
        $this->artisan('bills:import-sale-report', ['file' => $this->file])->assertSuccessful();
        $this->assertSame(3, Invoice::where('notes', 'like', 'Imported from old software%')->count());

        // The bill shows the buyer's name
        $this->actingAs(User::where('email', 'admin@jewelerp.in')->firstOrFail());
        $this->get(route('pos.invoice', $ravi))->assertOk()->assertSee('RAVI');
    }

    public function test_dry_run_and_overrides(): void
    {
        $this->artisan('bills:import-sale-report', ['file' => $this->file, '--dry-run' => true])->assertSuccessful();
        $this->assertSame(0, Invoice::where('notes', 'like', 'Imported%')->count());

        $this->artisan('bills:import-sale-report', ['file' => $this->file, '--metal' => ['26270021=Silver'], '--paid' => ['26270013=cash']])->assertSuccessful();
        $this->assertSame('Silver', Invoice::where('invoice_no', '26270021')->firstOrFail()->items->first()->metal_type);
        $t = Invoice::where('invoice_no', '26270013')->with('payments')->firstOrFail();
        $this->assertSame('paid', $t->status);
        $this->assertSame('cash', $t->payments->first()->method);
    }
}
