<?php

namespace App\Http\Controllers;

use App\Models\Invoice;
use App\Models\InvoiceModification;
use App\Models\SalesReturn;
use App\Services\AuditService;
use App\Services\InvoiceService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;
use Illuminate\Support\Str;

class PosController extends Controller
{
    public function index(InvoiceService $service)
    {
        $data = $service->posViewData(true, Auth::user()->branch_id);
        $data['recentInvoices'] = Invoice::with(['customer', 'branch'])->inNumberOrder('desc')->take(10)->get();

        return view('pos.index', $data);
    }

    public function calculatePreview(Request $request, JewelleryPriceCalculator $calculator)
    {
        $items = $request->input('items', []);
        $options = $request->only(['discount_amount', 'gst_type', 'rounding_mode', 'old_gold_deduction', 'advance_adjusted', 'scheme_adjusted']);
        return response()->json($calculator->calculateInvoice($items, $options));
    }

    public function store(Request $request, InvoiceService $service)
    {
        $request->validate([
            'branch_id' => 'required|exists:branches,id',
            'items' => 'required|array|min:1',
            'payment_method' => 'required|string',
            'paid_amount' => 'required|numeric|min:0',
        ]);

        $invoice = $service->createFromRequest($request, true, Auth::id());
        AuditService::log('POS', 'create_invoice', "Generated invoice {$invoice->invoice_no} for ₹{$invoice->grand_total}", $invoice);

        return redirect()->route('pos.invoice', ['invoice' => $invoice->id])
            ->with('success', "Invoice {$invoice->invoice_no} generated successfully!");
    }

    public function showInvoice(Invoice $invoice, Request $request)
    {
        $invoice->load(['branch', 'customer', 'salesperson', 'cashier', 'items.inventoryItem', 'payments']);
        $format = $request->get('format', 'a4');
        return view('pos.invoice', compact('invoice', 'format'));
    }

    public function invoices(Request $request)
    {
        $invoices = Invoice::with(['customer', 'branch', 'salesperson'])
            ->when($request->status, fn ($q, $s) => $q->where('status', $s))
            ->when($request->search, fn ($q, $s) => $q->where('invoice_no', 'like', "%{$s}%"))
            ->inNumberOrder('desc')
            ->paginate(25)->withQueryString();

        $returns = SalesReturn::with(['invoice', 'customer', 'branch'])->latest()->take(15)->get();

        // Output GST on sales vs input GST on purchases for the month (the GST filing screen has the detail)
        $gstMonth = \App\Services\GstReturnData::build(now()->startOfMonth()->toDateString(), now()->toDateString(), null, false);

        return view('pos.invoices_list', compact('invoices', 'returns', 'gstMonth'));
    }

    public function cancelInvoice(Invoice $invoice, Request $request, InvoiceService $service)
    {
        $service->cancel($invoice);
        InvoiceModification::create([
            'invoice_id' => $invoice->id,
            'user_id' => Auth::id(),
            'action' => 'cancelled',
            'details' => $request->input('reason', 'Cancelled by user'),
        ]);
        AuditService::log('POS', 'cancel', "Cancelled invoice {$invoice->invoice_no}", $invoice);

        return back()->with('success', "Invoice {$invoice->invoice_no} cancelled and stock restored.");
    }

    public function storeReturn(Request $request)
    {
        $data = $request->validate([
            'invoice_id' => ['required', Rule::exists('invoices', 'id')->where('is_gst', true)],
            'return_type' => 'required|in:return,exchange,refund',
            'return_weight' => 'required|numeric|min:0',
            'tested_purity' => 'nullable|string',
            'return_value' => 'required|numeric|min:0',
            'refund_amount' => 'required|numeric|min:0',
            'condition' => 'required|string',
            'reason' => 'required|string',
        ]);

        $invoice = Invoice::findOrFail($data['invoice_id']);
        $ret = SalesReturn::create($data + [
            'return_no' => 'RET-' . strtoupper(Str::random(6)),
            'customer_id' => $invoice->customer_id,
            'branch_id' => $invoice->branch_id,
            'status' => Auth::user()->hasRole(['admin', 'manager']) ? 'approved' : 'pending_approval',
            'approved_by' => Auth::user()->hasRole(['admin', 'manager']) ? Auth::id() : null,
        ]);

        if ($ret->status === 'approved') {
            $invoice->update(['status' => 'returned']);
        }

        AuditService::log('SalesReturn', 'create', "Registered {$data['return_type']} {$ret->return_no}", $ret);
        return back()->with('success', "Sales return {$ret->return_no} recorded.");
    }

    public function destroyInvoice(Invoice $invoice, InvoiceService $service)
    {
        $invNo = $invoice->invoice_no;
        $service->delete($invoice);

        AuditService::log('POS', 'delete_invoice', "Deleted invoice {$invNo}");
        return back()->with('success', "Invoice {$invNo} deleted and stock restored.");
    }

    public function destroyReturn(SalesReturn $salesReturn)
    {
        $retNo = $salesReturn->return_no;
        $salesReturn->delete();

        AuditService::log('SalesReturn', 'delete', "Deleted return {$retNo}");
        return back()->with('success', "Sales return {$retNo} deleted.");
    }
}

