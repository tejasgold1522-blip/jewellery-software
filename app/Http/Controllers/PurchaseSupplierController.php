<?php

namespace App\Http\Controllers;

use App\Models\Branch;
use App\Models\PurchaseInvoice;
use App\Models\PurchaseOrder;
use App\Models\Supplier;
use App\Models\SupplierPayment;
use App\Services\AuditService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

/**
 * Purchase desk. GST purchase bills give input tax credit and show in the main app;
 * non-GST purchase bills are kept in Private Books (nongst.purchases.*), which sees both.
 */
class PurchaseSupplierController extends Controller
{
    public const METALS = ['Gold', 'Silver', 'Platinum', 'Other'];
    public const GST_RATES = [0, 0.25, 3, 5, 12, 18, 28];
    public const METHODS = ['bank_transfer' => 'Bank', 'cash' => 'Cash', 'upi' => 'UPI', 'cheque' => 'Cheque', 'metal' => 'Metal'];
    /** HSN suggested for what is bought. */
    public const HSN = ['Gold' => '7108', 'Silver' => '7106', 'Platinum' => '7110', 'Other' => ''];

    private bool $private;

    public function __construct()
    {
        $this->private = request()->routeIs('nongst.*');
    }

    public function index()
    {
        $suppliers = Supplier::withSum('purchaseInvoices', 'total_amount')
            ->withSum('purchaseInvoices', 'paid_amount')
            ->orderBy('name')
            ->get();
        $purchaseOrders = PurchaseOrder::with(['supplier', 'branch'])->latest()->take(15)->get();
        $purchaseInvoices = PurchaseInvoice::with(['supplier', 'branch'])->latest('bill_date')->latest('id')->take(50)->get();
        $branches = Branch::where('is_active', true)->get();

        $month = PurchaseInvoice::where('is_gst', true)->whereDate('bill_date', '>=', now()->startOfMonth()->toDateString())->whereDate('bill_date', '<=', now()->toDateString());
        $itcMonth = (float) (clone $month)->sum(DB::raw('cgst_amount + sgst_amount + igst_amount'));

        return view('purchases.index', [
            'suppliers' => $suppliers,
            'purchaseOrders' => $purchaseOrders,
            'purchaseInvoices' => $purchaseInvoices,
            'branches' => $branches,
            'itcMonth' => $itcMonth,
            'metals' => self::METALS,
            'gstRates' => self::GST_RATES,
            'methods' => self::METHODS,
            'hsn' => self::HSN,
            'privateBooks' => $this->private,
            'rp' => $this->private ? 'nongst.' : '',
            'purchaseLayout' => $this->private ? 'nongst.layout' : 'layouts.app',
        ]);
    }

    public function storeSupplier(Request $request)
    {
        $data = $request->validate([
            'name' => 'required|string',
            'phone' => 'nullable|string',
            'email' => 'nullable|email',
            'gstin' => ['nullable', 'string', 'regex:/^\d{2}[A-Z0-9]{13}$/i'],
            'address' => 'nullable|string',
            'category' => 'required|string',
            'credit_days' => 'nullable|integer|min:0',
            'credit_limit' => 'nullable|numeric|min:0',
        ], ['gstin.regex' => 'GSTIN must be 15 characters, starting with the 2-digit state code.']);

        $data['gstin'] = isset($data['gstin']) ? strtoupper($data['gstin']) : null;
        $supplier = Supplier::create($data + ['code' => 'SUP-' . strtoupper(Str::random(5))]);
        AuditService::log('Suppliers', 'create', "Registered supplier {$supplier->name}", $supplier);

        return back()->with('success', "Supplier {$supplier->name} registered.");
    }

    public function storePurchaseInvoice(Request $request)
    {
        $data = $request->validate([
            'is_gst' => 'required|boolean',
            'supplier_id' => 'nullable|required_without:supplier_name|exists:suppliers,id',
            'supplier_name' => 'nullable|required_without:supplier_id|string|max:120',
            'supplier_gstin' => ['nullable', 'string', 'regex:/^\d{2}[A-Z0-9]{13}$/i'],
            'branch_id' => 'required|exists:branches,id',
            'bill_date' => 'required|date|before_or_equal:today',
            'supplier_bill_no' => 'nullable|required_if:is_gst,1|string|max:40',
            'item_name' => 'nullable|string|max:120',
            'hsn' => 'nullable|string|max:10',
            'metal_type' => ['required', Rule::in(self::METALS)],
            'purity' => 'nullable|string|max:20',
            'metal_weight' => 'nullable|numeric|min:0',
            'metal_rate' => 'nullable|numeric|min:0',
            'making_amount' => 'nullable|numeric|min:0',
            'taxable_value' => 'nullable|required_if:is_gst,1|numeric|gt:0',
            'gst_rate' => 'nullable|numeric|min:0|max:28',
            'gst_type' => 'nullable|in:intra,inter',
            'gst_amount' => 'nullable|numeric|min:0',
            'total_amount' => 'required|numeric|gt:0',
            'paid_amount' => 'nullable|numeric|min:0',
            'payment_method' => ['nullable', Rule::in(array_keys(self::METHODS))],
            'notes' => 'nullable|string|max:500',
        ], [
            'supplier_bill_no.required_if' => "Enter the supplier's bill / invoice number (needed for input tax credit).",
            'taxable_value.required_if' => 'Enter the taxable value from the supplier bill.',
            'supplier_gstin.regex' => 'GSTIN must be 15 characters, starting with the 2-digit state code.',
            'bill_date.before_or_equal' => 'Bill date cannot be in the future.',
        ]);

        $isGst = (bool) $data['is_gst'];
        $supplier = !empty($data['supplier_id'])
            ? Supplier::findOrFail($data['supplier_id'])
            : Supplier::firstOrCreate(['name' => trim($data['supplier_name'])], ['code' => 'SUP-' . strtoupper(Str::random(5)), 'category' => strtolower($data['metal_type']) . '_supplier']);
        if (!empty($data['supplier_gstin']) && !$supplier->gstin) {
            $supplier->update(['gstin' => strtoupper($data['supplier_gstin'])]);
        }
        if ($isGst && !$supplier->gstin) {
            return back()->withInput()->withErrors(['supplier_gstin' => "Enter {$supplier->name}'s GSTIN to claim input tax credit."]);
        }

        $total = round((float) $data['total_amount'], 2);
        $branch = Branch::find($data['branch_id']);
        if ($isGst) {
            $taxable = round((float) $data['taxable_value'], 2);
            $rate = (float) ($data['gst_rate'] ?? 3);
            $gst = isset($data['gst_amount']) && $data['gst_amount'] !== '' ? round((float) $data['gst_amount'], 2) : round($taxable * $rate / 100, 2);
            // Same state as the branch → CGST + SGST, else IGST (from the GSTIN state codes, unless chosen)
            $type = $data['gst_type'] ?? (($branch?->gstin && substr($branch->gstin, 0, 2) !== substr($supplier->gstin, 0, 2)) ? 'inter' : 'intra');
            $half = round($gst / 2, 2);
            $tax = $type === 'inter'
                ? ['cgst_amount' => 0, 'sgst_amount' => 0, 'igst_amount' => $gst]
                : ['cgst_amount' => $half, 'sgst_amount' => round($gst - $half, 2), 'igst_amount' => 0];
            $roundOff = round($total - $taxable - $gst, 2);
            if (abs($roundOff) > 10) {
                return back()->withInput()->withErrors(['total_amount' => 'Total ₹' . number_format($total, 2) . ' does not match taxable ₹' . number_format($taxable, 2) . ' + GST ₹' . number_format($gst, 2) . '. Check the amounts.']);
            }
        } else {
            $taxable = $total;
            $rate = 0;
            $gst = 0;
            $type = 'intra';
            $tax = ['cgst_amount' => 0, 'sgst_amount' => 0, 'igst_amount' => 0];
            $roundOff = 0;
        }

        $paid = min($total, (float) ($data['paid_amount'] ?? 0));
        $status = $paid >= $total ? 'paid' : ($paid > 0 ? 'partial' : 'unpaid');
        $billDate = \Illuminate\Support\Carbon::parse($data['bill_date']);

        $inv = DB::transaction(function () use ($data, $isGst, $supplier, $total, $taxable, $rate, $gst, $type, $tax, $roundOff, $paid, $status, $billDate) {
            $prefix = ($isGst ? 'PUR-' : 'NPU-') . $billDate->format('Y') . '-';
            $last = PurchaseInvoice::withoutGlobalScope('gst_book')->where('bill_no', 'like', $prefix . '%')->lockForUpdate()->pluck('bill_no')
                ->map(fn ($n) => (int) Str::afterLast($n, '-'))->max() ?? 0;

            $inv = PurchaseInvoice::create([
                'bill_no' => $prefix . str_pad($last + 1, 4, '0', STR_PAD_LEFT),
                'is_gst' => $isGst,
                'supplier_bill_no' => $data['supplier_bill_no'] ?? null,
                'supplier_id' => $supplier->id,
                'branch_id' => $data['branch_id'],
                'bill_date' => $billDate->toDateString(),
                'item_name' => $data['item_name'] ?? null,
                'hsn' => $data['hsn'] ?? (self::HSN[$data['metal_type']] ?: null),
                'metal_type' => $data['metal_type'],
                'purity' => $data['purity'] ?? '',
                'metal_weight' => (float) ($data['metal_weight'] ?? 0),
                'metal_rate' => $data['metal_rate'] ?? null,
                'making_amount' => (float) ($data['making_amount'] ?? 0),
                'taxable_value' => $taxable,
                'gst_rate' => $rate,
                'gst_type' => $type,
                'gst_amount' => $gst,
                'round_off' => $roundOff,
                'total_amount' => $total,
                'paid_amount' => $paid,
                'payment_method' => $paid > 0 ? ($data['payment_method'] ?? 'bank_transfer') : null,
                'status' => $status,
                'notes' => $data['notes'] ?? null,
                'created_by' => Auth::id(),
            ] + $tax);

            if ($paid > 0) {
                SupplierPayment::create([
                    'supplier_id' => $supplier->id,
                    'purchase_invoice_id' => $inv->id,
                    'amount' => $paid,
                    'method' => $data['payment_method'] ?? 'bank_transfer',
                    'payment_date' => $billDate->toDateString(),
                ]);
            }
            return $inv;
        });

        AuditService::log('Purchases', 'create', "Recorded " . ($isGst ? 'GST' : 'non-GST') . " purchase bill {$inv->bill_no} ({$supplier->name} #{$inv->supplier_bill_no}) for ₹{$total}" . ($isGst ? ", GST ₹{$gst}" : ''));

        return redirect()->route(($this->private ? 'nongst.' : '') . 'purchases.index')
            ->with('success', "Purchase bill {$inv->bill_no} saved" . ($isGst ? ' — input GST ₹' . number_format($gst, 2) : '') . '.');
    }

    public function paySupplier(Request $request)
    {
        $data = $request->validate([
            'purchase_invoice_id' => 'required|integer',
            'amount' => 'required|numeric|min:1',
            'method' => ['required', Rule::in(array_keys(self::METHODS))],
            'reference_no' => 'nullable|string',
            'payment_date' => 'required|date',
        ]);

        $inv = PurchaseInvoice::findOrFail($data['purchase_invoice_id']);
        SupplierPayment::create([
            'supplier_id' => $inv->supplier_id,
            'purchase_invoice_id' => $inv->id,
            'amount' => $data['amount'],
            'method' => $data['method'],
            'reference_no' => $data['reference_no'] ?? null,
            'payment_date' => $data['payment_date'],
        ]);

        $newPaid = (float) $inv->paid_amount + (float) $data['amount'];
        $inv->update([
            'paid_amount' => $newPaid,
            'status' => $newPaid >= $inv->total_amount ? 'paid' : 'partial',
        ]);

        return back()->with('success', 'Supplier payment recorded.');
    }

    public function destroySupplier(Supplier $supplier)
    {
        if (PurchaseInvoice::withoutGlobalScope('gst_book')->where('supplier_id', $supplier->id)->exists()) {
            return back()->withErrors(['supplier' => "{$supplier->name} has purchase bills — delete those first."]);
        }
        $name = $supplier->name;
        $supplier->delete();

        AuditService::log('Suppliers', 'delete', "Deleted supplier {$name}");
        return back()->with('success', "Supplier {$name} deleted successfully.");
    }

    public function destroyPurchaseInvoice(int $purchaseInvoice)
    {
        $inv = PurchaseInvoice::findOrFail($purchaseInvoice);
        $billNo = $inv->bill_no;
        $inv->payments()->delete();
        $inv->delete();

        AuditService::log('Purchases', 'delete', "Deleted purchase bill {$billNo}");
        return back()->with('success', "Purchase bill {$billNo} deleted.");
    }
}
