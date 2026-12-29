<?php

namespace App\Services;

use App\Models\CustomerReceipt;
use App\Models\Invoice;
use App\Models\PurchaseInvoice;

/**
 * GST figures for a period, for the GST filing screen, the invoices screen and the Excel download:
 * outward supplies (GST tax invoices), rate-wise and HSN-wise summaries, input tax credit from
 * GST purchase bills, and the net GST payable. Only the GST book is read.
 */
class GstReturnData
{
    public const JEWELLERY_HSN = '7113';
    private const METHODS = ['cash' => 'Cash', 'upi' => 'UPI', 'card' => 'Card', 'bank_transfer' => 'Bank', 'cheque' => 'Cheque'];

    public static function build(string $from, string $to, ?int $branchId = null, bool $withRows = true): array
    {
        $invoices = Invoice::with($withRows ? ['customer', 'branch', 'items', 'payments'] : ['items'])
            ->where('is_gst', true)
            ->where('status', '!=', 'cancelled')
            ->where('invoice_type', '!=', 'estimate')
            ->whereDate('billed_at', '>=', $from)
            ->whereDate('billed_at', '<=', $to)
            ->when($branchId, fn ($q, $b) => $q->where('branch_id', $b))
            ->inNumberOrder()
            ->get();

        $receipts = $withRows
            ? CustomerReceipt::whereIn('notes', $invoices->map(fn ($i) => 'Paid at billing of ' . $i->invoice_no))->get(['notes', 'method'])->groupBy('notes')
            : collect();

        $sales = [];
        $out = ['count' => $invoices->count(), 'weight' => 0, 'taxable' => 0, 'cgst' => 0, 'sgst' => 0, 'igst' => 0, 'round' => 0, 'value' => 0, 'old_gold' => 0];
        $byRate = [];
        $byHsn = [];
        foreach ($invoices as $inv) {
            // Taxable value is after the bill discount. Bills made here keep it apart from the items;
            // bills imported from the old software already have it taken out of the item value.
            $itemsTotal = (float) $inv->items->sum('taxable_value');
            $imported = str_starts_with((string) $inv->notes, 'Imported from old software');
            $taxable = $imported ? $itemsTotal : max(0, round($itemsTotal - (float) $inv->discount_amount, 2));
            $gst = (float) $inv->cgst_amount + (float) $inv->sgst_amount + (float) $inv->igst_amount;
            $value = $taxable + $gst + (float) $inv->round_off;
            $wt = (float) $inv->items->sum('net_weight');

            if ($withRows) {
                $paidBy = $inv->payments->pluck('method')->merge(($receipts['Paid at billing of ' . $inv->invoice_no] ?? collect())->pluck('method'))
                    ->unique()->map(fn ($m) => self::METHODS[$m] ?? ucfirst((string) $m))->implode(' + ');
                $sales[] = [
                    'id' => $inv->id, 'date' => $inv->billed_at, 'invoice_no' => $inv->invoice_no,
                    'branch' => $inv->branch?->name, 'branch_gstin' => $inv->branch?->gstin,
                    'customer' => $inv->billedToName('Walk-in'), 'buyer_gstin' => $inv->buyer_gstin, 'type' => $inv->isB2b() ? 'B2B' : 'B2C',
                    'place' => $inv->placeOfSupply(), 'phone' => $inv->customer?->phone,
                    'gst_type' => $inv->gst_type === 'inter' ? 'inter' : 'intra', 'hsn' => self::JEWELLERY_HSN,
                    'items' => $inv->items->pluck('product_name')->unique()->implode(', '),
                    'weight' => $wt, 'taxable' => $taxable, 'rates' => $inv->items->pluck('gst_rate')->map(fn ($r) => (float) $r)->unique()->implode(' / '),
                    'cgst' => (float) $inv->cgst_amount, 'sgst' => (float) $inv->sgst_amount, 'igst' => (float) $inv->igst_amount,
                    'gst' => $gst, 'round' => (float) $inv->round_off, 'value' => $value, 'old_gold' => (float) $inv->old_gold_deduction, 'paid_by' => $paidBy,
                ];
            }

            foreach (['weight' => $wt, 'taxable' => $taxable, 'cgst' => $inv->cgst_amount, 'sgst' => $inv->sgst_amount, 'igst' => $inv->igst_amount,
                         'round' => $inv->round_off, 'value' => $value, 'old_gold' => $inv->old_gold_deduction] as $k => $v) {
                $out[$k] += (float) $v;
            }

            // Rate-wise and HSN/metal-wise: the bill's own tax shared over its items by taxable value,
            // so the summaries always add up to the invoice totals
            foreach ($inv->items as $it) {
                $share = $itemsTotal > 0 ? (float) $it->taxable_value / $itemsTotal : 1 / max(1, $inv->items->count());
                $split = [(float) $inv->cgst_amount * $share, (float) $inv->sgst_amount * $share, (float) $inv->igst_amount * $share];
                $keys = [
                    'rate' => number_format((float) $it->gst_rate, 2, '.', ''),
                    'hsn' => self::JEWELLERY_HSN . '|' . ($it->metal_type ?: 'Other'),
                ];
                foreach ($keys as $which => $key) {
                    $bucket = $which === 'rate' ? $byRate : $byHsn;
                    $b = $bucket[$key] ?? ['invoices' => [], 'weight' => 0, 'taxable' => 0, 'cgst' => 0, 'sgst' => 0, 'igst' => 0];
                    $b['invoices'][$inv->id] = true;
                    $b['weight'] += (float) $it->net_weight;
                    $b['taxable'] += $taxable * $share;
                    $b['cgst'] += $split[0];
                    $b['sgst'] += $split[1];
                    $b['igst'] += $split[2];
                    $bucket[$key] = $b;
                    if ($which === 'rate') { $byRate = $bucket; } else { $byHsn = $bucket; }
                }
            }
        }
        ksort($byRate);
        ksort($byHsn);
        $rateWise = [];
        foreach ($byRate as $rate => $b) {
            $rateWise[] = ['rate' => (float) $rate, 'invoices' => count($b['invoices'])] + self::money($b);
        }
        $hsnWise = [];
        foreach ($byHsn as $key => $b) {
            [$hsn, $metal] = explode('|', $key);
            $hsnWise[] = ['hsn' => $hsn, 'description' => "{$metal} jewellery", 'uqc' => 'GMS', 'weight' => $b['weight']] + self::money($b);
        }

        // Input tax credit: GST purchase bills in the period
        $purchases = PurchaseInvoice::with('supplier')
            ->where('is_gst', true)
            ->whereDate('bill_date', '>=', $from)
            ->whereDate('bill_date', '<=', $to)
            ->when($branchId, fn ($q, $b) => $q->where('branch_id', $b))
            ->orderBy('bill_date')->orderBy('id')
            ->get();
        $itc = ['count' => $purchases->count(), 'taxable' => 0, 'cgst' => 0, 'sgst' => 0, 'igst' => 0, 'total' => 0];
        $purchaseRows = [];
        foreach ($purchases as $p) {
            $purchaseRows[] = [
                'id' => $p->id, 'date' => $p->bill_date, 'supplier_bill_no' => $p->supplier_bill_no, 'bill_no' => $p->bill_no,
                'supplier' => $p->supplier?->name, 'gstin' => $p->supplier?->gstin, 'gst_type' => $p->gst_type === 'inter' ? 'inter' : 'intra',
                'hsn' => $p->hsn, 'item' => $p->item_name ?: trim($p->metal_type . ' ' . $p->purity), 'weight' => (float) $p->metal_weight,
                'taxable' => (float) $p->taxable_value, 'rate' => (float) $p->gst_rate,
                'cgst' => (float) $p->cgst_amount, 'sgst' => (float) $p->sgst_amount, 'igst' => (float) $p->igst_amount,
                'gst' => $p->totalGst(), 'total' => (float) $p->total_amount,
            ];
            foreach (['taxable' => $p->taxable_value, 'cgst' => $p->cgst_amount, 'sgst' => $p->sgst_amount, 'igst' => $p->igst_amount, 'total' => $p->total_amount] as $k => $v) {
                $itc[$k] += (float) $v;
            }
        }

        $out['gst'] = $out['cgst'] + $out['sgst'] + $out['igst'];
        $itc['gst'] = $itc['cgst'] + $itc['sgst'] + $itc['igst'];
        $net = [
            'cgst' => $out['cgst'] - $itc['cgst'],
            'sgst' => $out['sgst'] - $itc['sgst'],
            'igst' => $out['igst'] - $itc['igst'],
            'total' => $out['gst'] - $itc['gst'],
        ];

        return [
            'from' => $from, 'to' => $to,
            'sales' => $sales, 'output' => $out, 'rateWise' => $rateWise, 'hsnWise' => $hsnWise,
            'purchases' => $purchaseRows, 'itc' => $itc, 'net' => $net,
        ];
    }

    /** Totals of B2B (buyer's GST number on the bill) and B2C sales, from the 'sales' rows. */
    public static function byBuyerType(array $sales): array
    {
        $sum = fn (string $type) => collect($sales)->where('type', $type)->pipe(fn ($r) => ['type' => $type, 'invoices' => $r->count()]
            + collect(['taxable', 'cgst', 'sgst', 'igst', 'gst', 'value'])->mapWithKeys(fn ($k) => [$k => round((float) $r->sum($k), 2)])->all());

        return [$sum('B2B'), $sum('B2C')];
    }

    private static function money(array $b): array
    {
        return ['taxable' => $b['taxable'], 'cgst' => $b['cgst'], 'sgst' => $b['sgst'], 'igst' => $b['igst'], 'gst' => $b['cgst'] + $b['sgst'] + $b['igst']];
    }
}
