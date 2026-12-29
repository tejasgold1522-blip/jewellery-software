<?php

namespace App\Http\Controllers;

use App\Models\Branch;
use App\Models\Expense;
use App\Models\FinancialAccount;
use App\Models\Invoice;
use App\Models\PurchaseInvoice;
use App\Models\Voucher;
use App\Services\AuditService;
use App\Services\GstReturnData;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;

class FinanceController extends Controller
{
    /** Period, branch and GST figures shared by the GST filing screen and the download. */
    private function gstPeriod(Request $request): array
    {
        $data = $request->validate([
            'from' => 'nullable|date',
            'to' => 'nullable|date|after_or_equal:from',
            'branch_id' => 'nullable|integer|exists:branches,id',
        ], ['to.after_or_equal' => 'The "to" date must be on or after the "from" date.']);

        $from = $data['from'] ?? now()->startOfMonth()->toDateString();
        $to = $data['to'] ?? now()->toDateString();
        return [GstReturnData::build($from, $to, $data['branch_id'] ?? null), $data['branch_id'] ?? null];
    }

    /** GST filing screen: outward supplies, HSN / rate summaries, input tax credit and net GST for a period. */
    public function gst(Request $request)
    {
        [$gst, $branchId] = $this->gstPeriod($request);

        return view('finance.gst', [
            'gst' => $gst,
            'branchId' => $branchId,
            'branches' => Branch::where('is_active', true)->get(),
        ]);
    }

    /**
     * The same GST data as a CSV that opens in Excel, to send for GSTR-1 / GSTR-3B filing.
     */
    public function gstSalesReport(Request $request)
    {
        $request->validate(['from' => 'required|date', 'to' => 'required|date']);
        [$g] = $this->gstPeriod($request);

        $n = fn ($v) => number_format((float) $v, 2, '.', '');
        $w = fn ($v) => number_format((float) $v, 3, '.', '');
        $supply = fn ($t) => $t === 'inter' ? 'Inter-state (IGST)' : 'Intra-state (CGST+SGST)';
        $o = $g['output'];
        $itc = $g['itc'];

        $rows = [];
        $rows[] = ['GST SALES REPORT', '', Branch::main()?->name ?? config('app.name')];
        $rows[] = ['Period', \Carbon\Carbon::parse($g['from'])->format('d-m-Y') . ' to ' . \Carbon\Carbon::parse($g['to'])->format('d-m-Y')];
        $rows[] = [];
        $rows[] = ['Invoice date', 'Invoice no', 'Branch', 'Branch GSTIN', 'Customer', 'Mobile', 'Type', 'Buyer GSTIN', 'Place of supply', 'Supply type', 'HSN', 'Items',
            'Net weight (g)', 'Taxable value', 'GST rate %', 'CGST', 'SGST', 'IGST', 'Total GST', 'Round off', 'Invoice value', 'Old gold adjusted', 'Paid by'];
        foreach ($g['sales'] as $r) {
            $rows[] = [$r['date']?->format('d-m-Y'), $r['invoice_no'], $r['branch'], $r['branch_gstin'], $r['customer'], $r['phone'], $r['type'], $r['buyer_gstin'], $r['place'], $supply($r['gst_type']),
                $r['hsn'], $r['items'], $w($r['weight']), $n($r['taxable']), $r['rates'], $n($r['cgst']), $n($r['sgst']), $n($r['igst']),
                $n($r['gst']), $n($r['round']), $n($r['value']), $n($r['old_gold']), $r['paid_by']];
        }
        $rows[] = ['TOTAL', $o['count'] . ' invoices', '', '', '', '', '', '', '', '', '', '', $w($o['weight']), $n($o['taxable']), '',
            $n($o['cgst']), $n($o['sgst']), $n($o['igst']), $n($o['gst']), $n($o['round']), $n($o['value']), $n($o['old_gold']), ''];

        $rows[] = [];
        $rows[] = ['B2B / B2C SUMMARY'];
        $rows[] = ['Type', 'Invoices', 'Taxable value', 'CGST', 'SGST', 'IGST', 'Total GST', 'Invoice value'];
        foreach (GstReturnData::byBuyerType($g['sales']) as $r) {
            $rows[] = [$r['type'], $r['invoices'], $n($r['taxable']), $n($r['cgst']), $n($r['sgst']), $n($r['igst']), $n($r['gst']), $n($r['value'])];
        }

        $rows[] = [];
        $rows[] = ['RATE-WISE SUMMARY'];
        $rows[] = ['GST rate %', 'Invoices', 'Taxable value', 'CGST', 'SGST', 'IGST', 'Total GST'];
        foreach ($g['rateWise'] as $r) {
            $rows[] = [$n($r['rate']), $r['invoices'], $n($r['taxable']), $n($r['cgst']), $n($r['sgst']), $n($r['igst']), $n($r['gst'])];
        }

        $rows[] = [];
        $rows[] = ['HSN-WISE SUMMARY'];
        $rows[] = ['HSN', 'Description', 'UQC', 'Total quantity (g)', 'Taxable value', 'CGST', 'SGST', 'IGST', 'Total GST'];
        foreach ($g['hsnWise'] as $r) {
            $rows[] = [$r['hsn'], $r['description'], $r['uqc'], $w($r['weight']), $n($r['taxable']), $n($r['cgst']), $n($r['sgst']), $n($r['igst']), $n($r['gst'])];
        }

        $rows[] = [];
        $rows[] = ['PURCHASES — INPUT TAX CREDIT'];
        $rows[] = ['Bill date', 'Supplier bill no', 'Our ref', 'Supplier', 'Supplier GSTIN', 'Supply type', 'HSN', 'Item', 'Weight (g)',
            'Taxable value', 'GST rate %', 'CGST', 'SGST', 'IGST', 'Total GST', 'Bill total'];
        foreach ($g['purchases'] as $r) {
            $rows[] = [$r['date']?->format('d-m-Y'), $r['supplier_bill_no'], $r['bill_no'], $r['supplier'], $r['gstin'], $supply($r['gst_type']), $r['hsn'],
                $r['item'], $w($r['weight']), $n($r['taxable']), $n($r['rate']), $n($r['cgst']), $n($r['sgst']), $n($r['igst']), $n($r['gst']), $n($r['total'])];
        }
        $rows[] = ['TOTAL', $itc['count'] . ' bills', '', '', '', '', '', '', '', $n($itc['taxable']), '',
            $n($itc['cgst']), $n($itc['sgst']), $n($itc['igst']), $n($itc['gst']), $n($itc['total'])];

        $rows[] = [];
        $rows[] = ['NET GST'];
        $rows[] = ['', 'CGST', 'SGST', 'IGST', 'Total'];
        $rows[] = ['Output GST (sales)', $n($o['cgst']), $n($o['sgst']), $n($o['igst']), $n($o['gst'])];
        $rows[] = ['Input tax credit (purchases)', $n($itc['cgst']), $n($itc['sgst']), $n($itc['igst']), $n($itc['gst'])];
        $net = $g['net'];
        $rows[] = ['Net GST ' . ($net['total'] >= 0 ? 'payable' : 'credit carried forward'), $n($net['cgst']), $n($net['sgst']), $n($net['igst']), $n(abs($net['total']))];

        AuditService::log('Finance', 'gst_sales_report', "GST report downloaded for {$g['from']} to {$g['to']} ({$o['count']} invoices, {$itc['count']} purchase bills)");

        $file = 'GST-Sales-' . $g['from'] . '-to-' . $g['to'] . '.csv';
        return response()->streamDownload(function () use ($rows) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF"); // so Excel reads names correctly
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

