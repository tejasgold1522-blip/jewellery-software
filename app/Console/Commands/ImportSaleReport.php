<?php

namespace App\Console\Commands;

use App\Models\Branch;
use App\Models\Invoice;
use App\Models\InvoiceItem;
use App\Models\InvoicePayment;
use App\Services\AuditService;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Brings bills from the old billing software's "Sale Invoice Report" (.xlsx) into billing as GST tax
 * invoices, keeping each bill's own number, date, amounts, GST and payments exactly as reported.
 * No stock is touched. Bills whose number is already in billing are skipped, so it is safe to re-run.
 */
class ImportSaleReport extends Command
{
    protected $signature = 'bills:import-sale-report {file : Path to Sale_Invoice_Report.xlsx}
        {--dry-run : Only show what would be imported}
        {--metal=* : Override a bill\'s metal, e.g. 26270031=Silver}
        {--paid=* : Treat an unpaid balance as received, e.g. 26270013=cash}';

    protected $description = 'Import bills from the old software\'s Sale Invoice Report into billing';

    public function handle(): int
    {
        $rows = $this->readRows($this->argument('file'));
        if ($rows === null) {
            return self::FAILURE;
        }

        $metalFix = $this->pairs('metal');
        $paidFix = $this->pairs('paid');
        $bills = $this->parse($rows);
        if (!$bills) {
            $this->error('No bills found in the report.');
            return self::FAILURE;
        }

        $existing = Invoice::allBooks()->whereIn('invoice_no', array_column($bills, 'no'))->pluck('invoice_no')->all();
        $table = [];
        $sum = ['total' => 0, 'taxable' => 0, 'gst' => 0, 'due' => 0];
        foreach ($bills as &$b) {
            if (isset($metalFix[$b['no']])) {
                $b['metal'] = $metalFix[$b['no']];
            }
            $b['skip'] = in_array($b['no'], $existing, true);
            $received = $b['upi'] + $b['cash'] + $b['others'];
            $b['extra_method'] = null;
            if ($received < $b['total'] && isset($paidFix[$b['no']])) {
                $b['extra_method'] = $paidFix[$b['no']];
                $received = $b['total'];
            }
            $b['paid'] = min($received, $b['total']);
            $b['due'] = round($b['total'] - $b['paid'], 2);
            if (!$b['skip']) {
                $sum['total'] += $b['total'];
                $sum['taxable'] += $b['taxable'];
                $sum['gst'] += $b['gst'];
                $sum['due'] += $b['due'];
            }
            $table[] = [$b['date'], $b['no'], $b['name'], $b['metal'], $b['weight'], $b['taxable'], $b['gst'], $b['total'],
                $b['upi'], $b['cash'] + ($b['extra_method'] ? $b['due'] : 0), $b['due'] > 0 ? $b['due'] : '', $b['skip'] ? 'already in billing' : ''];
        }
        unset($b);

        $this->table(['Date', 'Bill', 'Customer', 'Metal', 'Wt g', 'Taxable', 'GST', 'Total', 'UPI/Card/Bank', 'Cash', 'Due', ''], $table);
        $new = count(array_filter($bills, fn ($b) => !$b['skip']));
        $this->info(sprintf('%d new bills · taxable ₹%s · GST ₹%s · total ₹%s · unpaid ₹%s',
            $new, number_format($sum['taxable'], 2), number_format($sum['gst'], 2), number_format($sum['total'], 2), number_format($sum['due'], 2)));

        if ($this->option('dry-run') || $new === 0) {
            return self::SUCCESS;
        }

        $branchId = Branch::main()?->id;
        DB::transaction(function () use ($bills, $branchId) {
            foreach ($bills as $b) {
                if ($b['skip']) {
                    continue;
                }
                $billedAt = Carbon::createFromFormat('d-m-Y H:i:s', $b['date'] . ' 12:00:00');
                $gold = str_starts_with(strtolower($b['metal']), 'gold');
                $purity = preg_match('/(\d{2}K)/i', $b['metal'], $m) ? strtoupper($m[1]) : '';
                $metalValue = round($b['taxable'] - $b['making'] + $b['discount'], 2);
                $roundOff = round($b['total'] - $b['taxable'] - $b['gst'], 2);

                $invoice = Invoice::create([
                    'invoice_no' => $b['no'],
                    'branch_id' => $branchId,
                    'customer_id' => null,
                    'customer_name' => $b['name'] ?: null,
                    'invoice_type' => 'sale',
                    'gst_type' => $b['igst'] > 0 ? 'inter' : 'intra',
                    'is_gst' => true,
                    'subtotal' => $metalValue,
                    'making_total' => $b['making'],
                    'stone_total' => 0,
                    'discount_amount' => $b['discount'],
                    'cgst_amount' => $b['cgst'],
                    'sgst_amount' => $b['sgst'],
                    'igst_amount' => $b['igst'],
                    'round_off' => $roundOff,
                    'old_gold_deduction' => 0,
                    'advance_adjusted' => 0,
                    'scheme_adjusted' => 0,
                    'grand_total' => $b['total'],
                    'paid_amount' => $b['paid'],
                    'balance_due' => $b['due'],
                    'status' => $b['due'] <= 0 ? 'paid' : ($b['paid'] > 0 ? 'partial' : 'credit'),
                    'notes' => 'Imported from old software (Sale Invoice Report)',
                    'billed_at' => $billedAt,
                ]);

                InvoiceItem::create([
                    'invoice_id' => $invoice->id,
                    'product_name' => $gold ? 'Gold Ornament' : 'Silver Ornament',
                    'metal_type' => $gold ? 'Gold' : 'Silver',
                    'purity' => $purity,
                    'gross_weight' => $b['gross'],
                    'stone_weight' => 0,
                    'net_weight' => $b['net'],
                    'metal_rate' => $b['weight'] > 0 ? round($metalValue / $b['weight'], 2) : 0,
                    'metal_value' => $metalValue,
                    'wastage_pct' => $b['net'] > 0 ? round($b['wastage'] / $b['net'] * 100, 2) : 0,
                    'wastage_weight' => $b['wastage'],
                    'wastage_value' => 0,
                    'making_charge_type' => 'fixed',
                    'making_charge_rate' => $b['making'],
                    'making_charge_amount' => $b['making'],
                    'stone_charge' => 0, 'diamond_charge' => 0, 'hallmark_charge' => 0, 'other_charge' => 0,
                    'discount' => $b['discount'],
                    'taxable_value' => $b['taxable'],
                    'gst_rate' => 3,
                    'gst_amount' => $b['gst'],
                    'line_total' => round($b['taxable'] + $b['gst'], 2),
                ]);

                // Payments as reported, capped at the bill total (an overpayment is not carried)
                $left = $b['paid'];
                $parts = [['upi', $b['upi']], ['cash', $b['cash']], ['other', $b['others']]];
                if ($b['extra_method']) {
                    $parts[] = [$b['extra_method'], $b['total'] - ($b['upi'] + $b['cash'] + $b['others'])];
                }
                foreach ($parts as [$method, $amount]) {
                    $amount = round(min($amount, $left), 2);
                    if ($amount <= 0) {
                        continue;
                    }
                    InvoicePayment::create([
                        'invoice_id' => $invoice->id,
                        'method' => $method,
                        'amount' => $amount,
                        'reference_no' => $method === 'upi' ? 'Card/Bank/UPI (old software)' : null,
                        'paid_at' => $billedAt,
                        'received_by' => null,
                    ]);
                    $left -= $amount;
                }
            }
        });

        AuditService::log('POS', 'import_sale_report', "{$new} bills imported from the old software's Sale Invoice Report");
        $this->info("Imported {$new} bills.");

        return self::SUCCESS;
    }

    /** @return array<string,string> */
    private function pairs(string $option): array
    {
        $out = [];
        foreach ((array) $this->option($option) as $pair) {
            [$k, $v] = array_pad(explode('=', $pair, 2), 2, '');
            if ($k !== '' && $v !== '') {
                $out[trim($k)] = trim($v);
            }
        }
        return $out;
    }

    /** Bills from the report rows: a date row (dd-mm-yyyy) starts each day; "Total:" rows are skipped. */
    private function parse(array $rows): array
    {
        $num = fn ($v) => round((float) str_replace(',', '', (string) $v), 3);
        $bills = [];
        $date = null;
        foreach ($rows as $r) {
            $a = trim((string) ($r['A'] ?? ''));
            if (preg_match('/^\d{2}-\d{2}-\d{4}$/', $a)) {
                $date = $a;
                continue;
            }
            if ($a === '' || $date === null || str_contains(strtolower($a), 'total') || strtoupper($a) === 'BILL NO') {
                continue;
            }
            if (trim((string) ($r['Q'] ?? '')) === '') {
                continue;
            }
            $bills[] = [
                'date' => $date,
                'no' => $a,
                'name' => trim(preg_replace('/\s+/', ' ', (string) ($r['B'] ?? ''))),
                'metal' => trim((string) ($r['D'] ?? '')) ?: 'Silver',
                'gross' => $num($r['F'] ?? 0),
                'net' => $num($r['G'] ?? 0),
                'wastage' => $num($r['H'] ?? 0),
                'weight' => $num($r['I'] ?? 0),
                'taxable' => round($num($r['J'] ?? 0), 2),
                'making' => round($num($r['K'] ?? 0), 2),
                'discount' => round($num($r['L'] ?? 0), 2),
                'cgst' => round($num($r['M'] ?? 0), 2),
                'sgst' => round($num($r['N'] ?? 0), 2),
                'igst' => round($num($r['O'] ?? 0), 2),
                'gst' => round($num($r['P'] ?? 0), 2),
                'total' => round($num($r['Q'] ?? 0), 2),
                'upi' => round($num($r['T'] ?? 0), 2),
                'cash' => round($num($r['U'] ?? 0), 2),
                'others' => round($num($r['V'] ?? 0), 2),
            ];
        }
        return $bills;
    }

    /** First worksheet as rows of column-letter => value (no spreadsheet library needed). */
    private function readRows(string $path): ?array
    {
        if (!is_file($path)) {
            $this->error("File not found: {$path}");
            return null;
        }
        $zip = new \ZipArchive();
        if ($zip->open($path) !== true) {
            $this->error('Could not open the file as an .xlsx workbook.');
            return null;
        }
        $strings = [];
        if (($xml = $zip->getFromName('xl/sharedStrings.xml')) !== false) {
            $ss = simplexml_load_string($xml);
            foreach ($ss->si as $si) {
                $strings[] = isset($si->t) ? (string) $si->t : implode('', array_map('strval', iterator_to_array($si->xpath('.//*[local-name()="t"]'), false)));
            }
        }
        $sheet = $zip->getFromName('xl/worksheets/sheet1.xml');
        $zip->close();
        if ($sheet === false) {
            $this->error('The workbook has no first sheet.');
            return null;
        }
        $rows = [];
        foreach (simplexml_load_string($sheet)->sheetData->row as $row) {
            $cells = [];
            foreach ($row->c as $c) {
                $col = preg_replace('/\d+/', '', (string) $c['r']);
                $type = (string) $c['t'];
                $val = match ($type) {
                    's' => $strings[(int) $c->v] ?? '',
                    'inlineStr' => (string) ($c->is->t ?? ''),
                    default => (string) $c->v,
                };
                $cells[$col] = $val;
            }
            $rows[] = $cells;
        }
        return $rows;
    }
}
