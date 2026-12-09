<?php

namespace App\Http\Controllers;

use App\Models\Branch;
use App\Models\CustomOrder;
use App\Models\CustomOrderPayment;
use App\Models\MetalRate;
use App\Services\AuditService;
use App\Services\InvoiceService;
use App\Services\JewelleryPriceCalculator;
use App\Services\ReceivableAllocator;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;

/**
 * Custom design orders (gold / silver): description + photos, advance receipts printed as
 * an estimate on thermal paper. The GST question is only answered at delivery: billed with
 * GST → tax invoice in the main books; without → estimate in the private non-GST book, and
 * the order then shows only on the private panel.
 */
class CustomOrderController extends Controller
{
    public const METHODS = ['cash' => 'Cash', 'upi' => 'UPI', 'card' => 'Card', 'bank_transfer' => 'Bank', 'cheque' => 'Cheque'];

    private const PHOTO_DIR = 'orders';

    private bool $private;

    public function __construct()
    {
        $this->private = CustomOrder::showingAllBooks();
        view()->share([
            'privateBooks' => $this->private,
            'rp' => $this->private ? 'nongst.orders.' : 'orders.',
            'ordersLayout' => $this->private ? 'nongst.layout' : 'layouts.app',
        ]);
    }

    private function route(string $name, $params = []): string
    {
        return route(($this->private ? 'nongst.orders.' : 'orders.') . $name, $params);
    }

    public function index(Request $request)
    {
        $q = trim((string) $request->query('q', ''));
        $status = $request->query('status', 'open');

        // A scanned slip barcode is the exact order number: open it straight away
        if ($q !== '' && ($hit = CustomOrder::where('order_no', $q)->first())) {
            return redirect($this->route('show', $hit->id));
        }

        $orders = CustomOrder::with(['customer', 'payments'])
            ->when($q !== '', fn ($query) => $query->where(fn ($w) => $w
                ->where('order_no', 'like', "%{$q}%")
                ->orWhere('title', 'like', "%{$q}%")
                ->orWhereHas('customer', fn ($c) => $c->where('phone', 'like', "%{$q}%")->orWhere('name', 'like', "%{$q}%"))))
            ->when($status === 'open', fn ($query) => $query->whereNotIn('status', ['delivered', 'cancelled']))
            ->when(array_key_exists($status, CustomOrder::STATUSES), fn ($query) => $query->where('status', $status))
            ->latest('id')
            ->paginate(30)
            ->withQueryString();

        return view('orders.index', compact('orders', 'q', 'status'));
    }

    public function create()
    {
        $branchId = Auth::user()?->branch_id ?? Branch::first()?->id;
        $rates = [];
        foreach (QuickBillingController::PURITIES as $metal => $purities) {
            $base = MetalRate::latestRate($metal, $metal === 'Gold' ? '24K' : '999', $branchId);
            foreach ($purities as $purity) {
                $rate = MetalRate::latestRate($metal, $purity, $branchId);
                $rates[$metal][$purity] = $rate > 0 ? $rate : JewelleryPriceCalculator::deriveRateFrom24K($base, $purity);
            }
        }

        $customers = \App\Models\Customer::orderBy('name')->get(['id', 'name', 'phone']);

        return view('orders.create', [
            'rates' => $rates,
            'customers' => $customers,
            'customerMap' => $customers->whereNotNull('phone')->pluck('name', 'phone'),
            'purities' => QuickBillingController::PURITIES,
            'methods' => self::METHODS,
        ]);
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'customer_phone' => 'required|string|max:30',
            'customer_name' => 'nullable|string|max:120',
            'metal_type' => ['required', Rule::in(array_keys(QuickBillingController::PURITIES))],
            'purity' => 'required|string|max:10',
            'title' => 'required|string|max:120',
            'design_notes' => 'nullable|string|max:3000',
            'estimated_weight' => 'nullable|numeric|min:0',
            'locked_rate' => 'nullable|numeric|min:0',
            'making_charge' => 'nullable|numeric|min:0',
            'estimated_amount' => 'required|numeric|gt:0',
            'expected_delivery' => 'nullable|date',
            'photos' => 'nullable|array|max:8',
            'photos.*' => 'image|mimes:jpg,jpeg,png,webp|max:8192',
            'advance' => 'nullable|numeric|min:0',
            'method' => ['nullable', Rule::in(array_keys(self::METHODS))],
            'reference' => 'nullable|string|max:60',
        ], [
            'customer_phone.required' => 'Enter the customer mobile number.',
            'estimated_amount.gt' => 'Enter the estimated amount of the order.',
        ]);

        $customer = QuickBillingController::resolveCustomer($data['customer_phone'], $data['customer_name'] ?? null);

        $order = DB::transaction(function () use ($data, $customer, $request) {
            $order = CustomOrder::create([
                'order_no' => ReceivableAllocator::nextNumber(CustomOrder::class, 'order_no', 'CO-' . date('Y') . '-'),
                'branch_id' => Auth::user()?->branch_id ?? Branch::first()?->id,
                'customer_id' => $customer->id,
                'title' => $data['title'],
                'design_notes' => $data['design_notes'] ?? null,
                'metal_type' => $data['metal_type'],
                'purity' => $data['purity'],
                'estimated_weight' => $data['estimated_weight'] ?? 0,
                'locked_rate' => $data['locked_rate'] ?? null,
                'making_charge' => $data['making_charge'] ?? 0,
                'estimated_amount' => $data['estimated_amount'],
                'expected_delivery' => $data['expected_delivery'] ?? null,
                'status' => 'pending_approval',
                'created_by' => Auth::id(),
            ]);

            $this->savePhotos($order, $request->file('photos', []));

            if ((float) ($data['advance'] ?? 0) > 0) {
                $this->addPayment($order, (float) $data['advance'], $data['method'] ?? 'cash', $data['reference'] ?? null);
            }

            return $order;
        });

        AuditService::log('CustomOrder', 'create', "Custom order {$order->order_no} booked for ₹{$order->estimated_amount}", $order);

        return redirect($this->route('receipt', ['order' => $order->id, 'autoprint' => 1]))
            ->with('success', "Order {$order->order_no} booked.");
    }

    public function show(int $order)
    {
        $order = CustomOrder::with(['customer', 'payments', 'invoice'])->findOrFail($order);

        return view('orders.show', [
            'order' => $order,
            'methods' => self::METHODS,
            'statuses' => CustomOrder::STATUSES,
        ]);
    }

    /** Another advance / part payment: own receipt number, prints the estimate receipt. */
    public function pay(int $order, Request $request)
    {
        $order = CustomOrder::with('payments')->findOrFail($order);
        abort_unless($order->isOpen(), 422, 'This order is closed.');

        $data = $request->validate([
            'amount' => 'required|numeric|gt:0',
            'method' => ['required', Rule::in(array_keys(self::METHODS))],
            'reference' => 'nullable|string|max:60',
        ]);

        $payment = $this->addPayment($order, (float) $data['amount'], $data['method'], $data['reference'] ?? null);

        return redirect($this->route('receipt', ['order' => $order->id, 'payment' => $payment->id, 'autoprint' => 1]))
            ->with('success', "₹{$payment->amount} received on {$order->order_no}.");
    }

    public function status(int $order, Request $request)
    {
        $order = CustomOrder::findOrFail($order);
        abort_unless($order->isOpen(), 422, 'This order is closed.');

        $status = $request->validate(['status' => ['required', Rule::in(['pending_approval', 'in_production', 'ready', 'cancelled'])]])['status'];
        $order->update(['status' => $status]);

        return redirect($this->route('show', $order->id))->with('success', "{$order->order_no}: {$order->statusLabel()}.");
    }

    public function addPhotos(int $order, Request $request)
    {
        $order = CustomOrder::findOrFail($order);
        $request->validate([
            'photos' => 'required|array|max:8',
            'photos.*' => 'image|mimes:jpg,jpeg,png,webp|max:8192',
        ]);
        $this->savePhotos($order, $request->file('photos', []));

        return redirect($this->route('show', $order->id))->with('success', 'Photo added.');
    }

    public function photo(int $order, int $index)
    {
        $order = CustomOrder::findOrFail($order);
        $path = $order->photos[$index] ?? null;
        abort_unless($path && Storage::disk('local')->exists($path), 404);

        return Storage::disk('local')->response($path, null, ['Cache-Control' => 'private, max-age=86400']);
    }

    /** Thermal estimate: order confirmation, or the receipt of one payment. */
    public function receipt(int $order, Request $request)
    {
        $order = CustomOrder::with(['customer', 'payments'])->findOrFail($order);
        $payment = $request->query('payment')
            ? $order->payments->firstWhere('id', (int) $request->query('payment'))
            : null;

        return view('orders.receipt', [
            'order' => $order,
            'payment' => $payment,
            'methods' => self::METHODS,
            'autoprint' => $request->boolean('autoprint'),
            'backUrl' => $this->route('show', $order->id),
        ]);
    }

    /**
     * Deliver the piece and make the final bill. GST → tax invoice (main books);
     * non-GST → estimate in the private book. Advances are adjusted on the bill.
     */
    public function deliver(int $order, Request $request, InvoiceService $service)
    {
        $order = CustomOrder::with(['customer', 'payments'])->findOrFail($order);
        abort_unless($order->isOpen(), 422, 'This order is closed.');

        $data = $request->validate([
            'bill_type' => 'required|in:gst,nongst',
            'gst_type' => 'nullable|in:intra,inter',
            'weight' => 'required|numeric|gt:0',
            'stone_weight' => 'nullable|numeric|min:0',
            'wastage_pct' => 'nullable|numeric|min:0|max:100',
            'rate' => 'required|numeric|gt:0',
            'mc_type' => 'required|in:per_gram,fixed',
            'mc_value' => 'nullable|numeric|min:0',
            'paid_amount' => 'nullable|numeric|min:0',
            'method' => ['required', Rule::in(array_keys(self::METHODS))],
            'reference' => 'nullable|string|max:60',
        ], [
            'weight.gt' => 'Enter the final weight of the piece.',
            'rate.gt' => 'Enter the rate per gram.',
        ]);

        if ((float) ($data['stone_weight'] ?? 0) >= (float) $data['weight']) {
            return back()->withInput()->withErrors(['stone_weight' => 'Stone weight must be less than the gross weight.']);
        }

        $isGst = $data['bill_type'] === 'gst';
        $item = QuickBillingController::itemInput([
            'product_name' => $order->title,
            'metal_type' => $order->metal_type,
            'purity' => $order->purity,
            'weight' => $data['weight'],
            'stone_weight' => $data['stone_weight'] ?? 0,
            'wastage_pct' => $data['wastage_pct'] ?? 0,
            'rate' => $data['rate'],
            'mc_type' => $data['mc_type'],
            'mc_value' => $data['mc_value'] ?? 0,
        ], $isGst);

        $advance = $order->advanceTotal();
        $calc = app(JewelleryPriceCalculator::class)->calculateInvoice([$item], ['gst_type' => $data['gst_type'] ?? 'intra']);
        if ($advance > (float) $calc['grand_total'] + 0.5) {
            return back()->withInput()->withErrors(['weight' => 'The advance (₹' . number_format($advance, 2) . ') is more than the final bill. Check the weight and rate.']);
        }

        $request->merge([
            'branch_id' => $order->branch_id,
            'customer_id' => $order->customer_id,
            'salesperson_id' => Auth::id(),
            'invoice_type' => 'sale',
            'gst_type' => $data['gst_type'] ?? 'intra',
            'items' => [$item],
            'advance_adjusted' => $advance,
            'paid_amount' => (float) ($data['paid_amount'] ?? 0),
            'payment_method' => $data['method'],
            'payment_reference' => $data['reference'] ?? null,
            'payments' => [],
            'notes' => "Custom order {$order->order_no}",
        ]);

        $invoice = DB::transaction(function () use ($service, $request, $isGst, $order) {
            $invoice = $service->createFromRequest($request, $isGst, Auth::id());
            $order->update([
                'is_gst' => $isGst,
                'invoice_id' => $invoice->id,
                'status' => 'delivered',
                'delivered_at' => now(),
            ]);
            return $invoice;
        });

        if ($isGst) {
            AuditService::log('CustomOrder', 'deliver', "Custom order {$order->order_no} billed on {$invoice->invoice_no}", $order);
        } else {
            $request->session()->push('quick_print_ids', $invoice->id);
        }

        $printRoute = $this->private ? 'nongst.invoice.print' : 'quick.print';
        $flash = $isGst || $this->private
            ? "Order {$order->order_no} delivered — bill {$invoice->invoice_no}."
            : "Order {$order->order_no} delivered as non-GST — it is now kept in the private panel only.";

        return redirect()->route($printRoute, ['invoice' => $invoice->id, 'autoprint' => 1])->with('success', $flash);
    }

    public function destroy(int $order)
    {
        $order = CustomOrder::findOrFail($order);
        abort_if($order->status === 'delivered', 422, 'A delivered order has a bill; cancel the bill instead.');

        foreach ((array) $order->photos as $path) {
            Storage::disk('local')->delete($path);
        }
        $no = $order->order_no;
        $order->delete();
        AuditService::log('CustomOrder', 'delete', "Deleted custom order {$no}");

        return redirect($this->route('index'))->with('success', "Order {$no} deleted.");
    }

    private function addPayment(CustomOrder $order, float $amount, string $method, ?string $reference): CustomOrderPayment
    {
        $payment = $order->payments()->create([
            'receipt_no' => ReceivableAllocator::nextNumber(CustomOrderPayment::class, 'receipt_no', 'OA-' . date('Y') . '-'),
            'amount' => round($amount, 2),
            'method' => $method,
            'reference' => $reference,
            'paid_at' => now(),
            'user_id' => Auth::id(),
        ]);
        $order->update(['advance_paid' => round((float) $order->payments()->sum('amount'), 2)]);
        $order->unsetRelation('payments');

        return $payment;
    }

    private function savePhotos(CustomOrder $order, array $files): void
    {
        if (!$files) {
            return;
        }
        $paths = (array) $order->photos;
        foreach ($files as $file) {
            $paths[] = $file->store(self::PHOTO_DIR . '/' . $order->id, 'local');
        }
        $order->update(['photos' => array_values($paths)]);
    }
}
