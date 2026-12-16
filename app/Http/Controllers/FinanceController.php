<?php

namespace App\Http\Controllers;

use App\Models\Branch;
use App\Models\Expense;
use App\Models\FinancialAccount;
use App\Models\Invoice;
use App\Models\PurchaseInvoice;
use App\Models\Voucher;
use App\Services\AuditService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;

class FinanceController extends Controller
{
    /** HSN for the GST summary: articles of jewellery of precious metal. */
    public const JEWELLERY_HSN = '7113';

    /**
     * Sales report for GST filing (GSTR-1 / GSTR-3B) as a CSV that opens in Excel:
     * every GST tax invoice in the period, then rate-wise and HSN-wise summaries.
     * Only GST bills are read here (the gst_book scope), cancelled bills and estimates left out.
     */
    public function gstSalesReport(Request $request)
    {
        $data = $request->validate([
            'from' => 'required|date',
            'to' => 'required|date|after_or_equal:from',
            'branch_id' => 'nullable|integer|exists:branches,id',
        ], ['to.after_or_equal' => 'The "to" date must be on or after the "from" date.']);

        $invoices = Invoice::with(['customer', 'branch', 'items', 'payments'])
            ->where('status', '!=', 'cancelled')
            ->where('invoice_type', '!=', 'estimate')
            ->whereDate('billed_at', '>=', $data['from'])
            ->whereDate('billed_at', '<=', $data['to'])
            ->when($data['branch_id'] ?? null, fn ($q, $b) => $q->where('branch_id', $b))
            ->orderBy('billed_at')->orderBy('id')
            ->get();

        $receipts = \App\Models\CustomerReceipt::whereIn('notes', $invoices->map(fn ($i) => 'Paid at billing of ' . $i->invoice_no))
            ->get(['notes', 'method'])->groupBy('notes');
        $methodNames = ['cash' => 'Cash', 'upi' => 'UPI', 'card' => 'Card', 'bank_transfer' => 'Bank', 'cheque' => 'Cheque'];

        $n = fn ($v) => number_format((float) $v, 2, '.', '');
        $rows = [];
        $rows[] = ['GST SALES REPORT', '', Branch::main()?->name ?? config('app.name')];
        $rows[] = ['Period', \Carbon\Carbon::parse($data['from'])->format('d-m-Y') . ' to ' . \Carbon\Carbon::parse($data['to'])->format('d-m-Y')];
        $rows[] = [];
        $rows[] = ['Invoice date', 'Invoice no', 'Branch', 'Branch GSTIN', 'Customer', 'Mobile', 'Supply type', 'HSN', 'Items',
            'Net weight (g)', 'Taxable value', 'GST rate %', 'CGST', 'SGST', 'IGST', 'Total GST', 'Round off', 'Invoice value', 'Old gold adjusted', 'Paid by'];

        $tot = ['wt' => 0, 'taxable' => 0, 'cgst' => 0, 'sgst' => 0, 'igst' => 0, 'round' => 0, 'value' => 0, 'old' => 0];
        $byRate = [];
        $byHsn = [];
        foreach ($invoices as $inv) {
            $taxable = (float) $inv->items->sum('taxable_value');
            $gst = (float) $inv->cgst_amount + (float) $inv->sgst_amount + (float) $inv->igst_amount;
            $value = $taxable + $gst + (float) $inv->round_off;
            $wt = (float) $inv->items->sum('net_weight');
            $rates = $inv->items->pluck('gst_rate')->map(fn ($r) => (float) $r)->unique()->implode(' / ');
            $paidBy = $inv->payments->pluck('method')->merge(($receipts['Paid at billing of ' . $inv->invoice_no] ?? collect())->pluck('method'))
                ->unique()->map(fn ($m) => $methodNames[$m] ?? ucfirst((string) $m))->implode(' + ');

            $rows[] = [$inv->billed_at?->format('d-m-Y'), $inv->invoice_no, $inv->branch?->name, $inv->branch?->gstin,
                $inv->customer?->name ?? 'Walk-in', $inv->customer?->phone, $inv->gst_type === 'inter' ? 'Inter-state (IGST)' : 'Intra-state (CGST+SGST)',
                self::JEWELLERY_HSN, $inv->items->pluck('product_name')->unique()->implode(', '),
                number_format($wt, 3, '.', ''), $n($taxable), $rates, $n($inv->cgst_amount), $n($inv->sgst_amount), $n($inv->igst_amount),
                $n($gst), $n($inv->round_off), $n($value), $n($inv->old_gold_deduction), $paidBy];

            foreach (['wt' => $wt, 'taxable' => $taxable, 'cgst' => $inv->cgst_amount, 'sgst' => $inv->sgst_amount, 'igst' => $inv->igst_amount,
                         'round' => $inv->round_off, 'value' => $value, 'old' => $inv->old_gold_deduction] as $k => $v) {
                $tot[$k] += (float) $v;
            }

            // Rate-wise and HSN/metal-wise: the bill's own CGST / SGST / IGST shared over its items by taxable value,
            // so the summaries always add up to the invoice-wise totals above
            foreach ($inv->items as $it) {
                $rate = (float) $it->gst_rate;
                $share = $taxable > 0 ? (float) $it->taxable_value / $taxable : 1 / max(1, $inv->items->count());
                $split = [(float) $inv->cgst_amount * $share, (float) $inv->sgst_amount * $share, (float) $inv->igst_amount * $share];
                foreach ([['r' => &$byRate, 'k' => $n($rate)], ['r' => &$byHsn, 'k' => self::JEWELLERY_HSN . '|' . ($it->metal_type ?: 'Other')]] as $bucket) {
                    $b = &$bucket['r'][$bucket['k']];
                    $b ??= ['count' => [], 'wt' => 0, 'taxable' => 0, 'cgst' => 0, 'sgst' => 0, 'igst' => 0];
                    $b['count'][$inv->id] = true;
                    $b['wt'] += (float) $it->net_weight;
                    $b['taxable'] += (float) $it->taxable_value;
                    $b['cgst'] += $split[0];
                    $b['sgst'] += $split[1];
                    $b['igst'] += $split[2];
                    unset($b);
                }
            }
        }
        $rows[] = ['TOTAL', $invoices->count() . ' invoices', '', '', '', '', '', '', '', number_format($tot['wt'], 3, '.', ''), $n($tot['taxable']), '',
            $n($tot['cgst']), $n($tot['sgst']), $n($tot['igst']), $n($tot['cgst'] + $tot['sgst'] + $tot['igst']), $n($tot['round']), $n($tot['value']), $n($tot['old']), ''];

        $rows[] = [];
        $rows[] = ['RATE-WISE SUMMARY'];
        $rows[] = ['GST rate %', 'Invoices', 'Taxable value', 'CGST', 'SGST', 'IGST', 'Total GST'];
        ksort($byRate);
        foreach ($byRate as $rate => $b) {
            $rows[] = [$rate, count($b['count']), $n($b['taxable']), $n($b['cgst']), $n($b['sgst']), $n($b['igst']), $n($b['cgst'] + $b['sgst'] + $b['igst'])];
        }

        $rows[] = [];
        $rows[] = ['HSN-WISE SUMMARY'];
        $rows[] = ['HSN', 'Description', 'UQC', 'Total quantity (g)', 'Taxable value', 'CGST', 'SGST', 'IGST', 'Total GST'];
        ksort($byHsn);
        foreach ($byHsn as $key => $b) {
            [$hsn, $metal] = explode('|', $key);
            $rows[] = [$hsn, "{$metal} jewellery", 'GMS', number_format($b['wt'], 3, '.', ''), $n($b['taxable']),
                $n($b['cgst']), $n($b['sgst']), $n($b['igst']), $n($b['cgst'] + $b['sgst'] + $b['igst'])];
        }

        // Input tax credit: GST purchase bills in the same period
        $purchases = PurchaseInvoice::with('supplier')
            ->where('is_gst', true)
            ->whereDate('bill_date', '>=', $data['from'])
            ->whereDate('bill_date', '<=', $data['to'])
            ->when($data['branch_id'] ?? null, fn ($q, $b) => $q->where('branch_id', $b))
            ->orderBy('bill_date')->orderBy('id')
            ->get();
        $rows[] = [];
        $rows[] = ['PURCHASES — INPUT TAX CREDIT'];
        $rows[] = ['Bill date', 'Supplier bill no', 'Our ref', 'Supplier', 'Supplier GSTIN', 'Supply type', 'HSN', 'Item', 'Weight (g)',
            'Taxable value', 'GST rate %', 'CGST', 'SGST', 'IGST', 'Total GST', 'Bill total'];
        $itc = ['taxable' => 0, 'cgst' => 0, 'sgst' => 0, 'igst' => 0, 'total' => 0];
        foreach ($purchases as $p) {
            $rows[] = [$p->bill_date?->format('d-m-Y'), $p->supplier_bill_no, $p->bill_no, $p->supplier?->name, $p->supplier?->gstin,
                $p->gst_type === 'inter' ? 'Inter-state (IGST)' : 'Intra-state (CGST+SGST)', $p->hsn, $p->item_name ?: trim($p->metal_type . ' ' . $p->purity),
                number_format((float) $p->metal_weight, 3, '.', ''), $n($p->taxable_value), $n($p->gst_rate),
                $n($p->cgst_amount), $n($p->sgst_amount), $n($p->igst_amount), $n($p->totalGst()), $n($p->total_amount)];
            $itc['taxable'] += (float) $p->taxable_value;
            $itc['cgst'] += (float) $p->cgst_amount;
            $itc['sgst'] += (float) $p->sgst_amount;
            $itc['igst'] += (float) $p->igst_amount;
            $itc['total'] += (float) $p->total_amount;
        }
        $rows[] = ['TOTAL', $purchases->count() . ' bills', '', '', '', '', '', '', '', $n($itc['taxable']), '',
            $n($itc['cgst']), $n($itc['sgst']), $n($itc['igst']), $n($itc['cgst'] + $itc['sgst'] + $itc['igst']), $n($itc['total'])];

        // Net GST: output on sales less input tax credit on purchases (before any cross-utilisation)
        $rows[] = [];
        $rows[] = ['NET GST'];
        $rows[] = ['', 'CGST', 'SGST', 'IGST', 'Total'];
        $rows[] = ['Output GST (sales)', $n($tot['cgst']), $n($tot['sgst']), $n($tot['igst']), $n($tot['cgst'] + $tot['sgst'] + $tot['igst'])];
        $rows[] = ['Input tax credit (purchases)', $n($itc['cgst']), $n($itc['sgst']), $n($itc['igst']), $n($itc['cgst'] + $itc['sgst'] + $itc['igst'])];
        $net = ($tot['cgst'] + $tot['sgst'] + $tot['igst']) - ($itc['cgst'] + $itc['sgst'] + $itc['igst']);
        $rows[] = ['Net GST ' . ($net >= 0 ? 'payable' : 'credit carried forward'), $n($tot['cgst'] - $itc['cgst']), $n($tot['sgst'] - $itc['sgst']), $n($tot['igst'] - $itc['igst']), $n(abs($net))];

        AuditService::log('Finance', 'gst_sales_report', "GST sales report downloaded for {$data['from']} to {$data['to']} ({$invoices->count()} invoices)");

        $file = 'GST-Sales-' . $data['from'] . '-to-' . $data['to'] . '.csv';
        return response()->streamDownload(function () use ($rows) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF"); // so Excel reads ₹ and names correctly
            foreach ($rows as $r) {
                fputcsv($out, $r);
            }
            fclose($out);
        }, $file, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    public function index()
    {
        $accounts = FinancialAccount::all();
        $vouchers = Voucher::with(['account', 'contraAccount', 'branch'])->latest('voucher_date')->take(25)->get();
        $expenses = Expense::with('branch')->latest('expense_date')->take(20)->get();
        $branches = Branch::where('is_active', true)->get();

        $totalSales = Invoice::where('status', '!=', 'cancelled')->sum('grand_total');
        $totalMakingRevenue = Invoice::where('status', '!=', 'cancelled')->sum('making_total');
        $totalPurchases = PurchaseInvoice::sum('total_amount');
        $totalExpenses = Expense::sum('amount');
        $totalCgst = Invoice::where('status', '!=', 'cancelled')->sum('cgst_amount');
        $totalSgst = Invoice::where('status', '!=', 'cancelled')->sum('sgst_amount');
        $totalIgst = Invoice::where('status', '!=', 'cancelled')->sum('igst_amount');
        $inputGst = PurchaseInvoice::sum(\Illuminate\Support\Facades\DB::raw('cgst_amount + sgst_amount + igst_amount'));
        $netReceivables = Invoice::where('status', '!=', 'cancelled')->sum('balance_due');
        $netPayables = PurchaseInvoice::selectRaw('COALESCE(SUM(total_amount - paid_amount), 0) as due')->value('due');

        return view('finance.index', compact(
            'accounts', 'vouchers', 'expenses', 'branches',
            'totalSales', 'totalMakingRevenue', 'totalPurchases', 'totalExpenses',
            'totalCgst', 'totalSgst', 'totalIgst', 'inputGst', 'netReceivables', 'netPayables'
        ));
    }

    public function storeVoucher(Request $request)
    {
        $data = $request->validate([
            'branch_id' => 'required|exists:branches,id',
            'type' => 'required|in:payment,receipt,journal,contra',
            'account_id' => 'required|exists:financial_accounts,id',
            'contra_account_id' => 'nullable|exists:financial_accounts,id',
            'amount' => 'required|numeric|min:1',
            'voucher_date' => 'required|date',
            'narration' => 'required|string',
        ]);

        $voucher = Voucher::create($data + [
            'voucher_no' => 'VCH-' . strtoupper(Str::random(6)),
            'created_by' => Auth::id(),
        ]);

        $acc = FinancialAccount::find($data['account_id']);
        if ($data['type'] === 'receipt') {
            $acc->increment('balance', $data['amount']);
        } elseif ($data['type'] === 'payment') {
            $acc->decrement('balance', $data['amount']);
        }

        return back()->with('success', "Voucher {$voucher->voucher_no} posted.");
    }

    public function storeExpense(Request $request)
    {
        $data = $request->validate([
            'branch_id' => 'required|exists:branches,id',
            'category' => 'required|string',
            'amount' => 'required|numeric|min:1',
            'expense_date' => 'required|date',
            'paid_via' => 'required|string',
            'description' => 'required|string',
        ]);

        Expense::create($data + ['created_by' => Auth::id()]);
        return back()->with('success', 'Expense recorded.');
    }

    public function destroyVoucher(Voucher $voucher)
    {
        $vchNo = $voucher->voucher_no;
        $voucher->delete();
        AuditService::log('Finance', 'delete_voucher', "Deleted voucher {$vchNo}");

        return back()->with('success', "Voucher {$vchNo} deleted.");
    }

    public function destroyExpense(Expense $expense)
    {
        $category = $expense->category;
        $amount = $expense->amount;
        $expense->delete();
        AuditService::log('Finance', 'delete_expense', "Deleted expense {$category} (₹{$amount})");

        return back()->with('success', "Expense {$category} (₹{$amount}) deleted.");
    }
}

