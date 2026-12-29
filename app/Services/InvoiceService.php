<?php

namespace App\Services;

use App\Models\Branch;
use App\Models\Customer;
use App\Models\InventoryItem;
use App\Models\Invoice;
use App\Models\InvoiceItem;
use App\Models\InvoicePayment;
use App\Models\LoyaltyTransaction;
use App\Models\MetalRate;
use App\Models\OldGoldPurchase;
use App\Models\StockMovement;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class InvoiceService
{
    public function __construct(
        private JewelleryPriceCalculator $calculator,
        private ReceivableAllocator $allocator,
    ) {
    }

    /** Data shared by the GST POS and the non-GST billing screen. */
    public function posViewData(bool $isGst, ?int $userBranchId = null): array
    {
        $branchId = $userBranchId ?? Branch::main()?->id;
        $customers = Customer::orderBy('name')->get();

        $availableItems = InventoryItem::with('product')
            ->where('status', 'available')
            ->get()
            ->map(function ($item) use ($isGst) {
                $metal = $item->product->metal_type ?? 'Gold';
                $rate = MetalRate::latestRate($metal, $item->purity, $item->branch_id);
                return [
                    'id' => $item->id,
                    'item_code' => $item->item_code,
                    'barcode' => $item->barcode,
                    'huid' => $item->huid,
                    'name' => $item->product->name ?? $item->item_code,
                    'metal_type' => $metal,
                    'purity' => $item->purity,
                    'gross_weight' => (float) $item->gross_weight,
                    'stone_weight' => (float) $item->stone_weight,
                    'net_weight' => (float) $item->net_weight,
                    'metal_rate' => $rate,
                    'making_charge_type' => $item->product->making_charge_type ?? 'per_gram',
                    'making_charge_rate' => (float) ($item->product->making_charge_value ?? 600),
                    'wastage_pct' => (float) ($item->product->wastage_pct ?? 0),
                    'stone_charge' => (float) $item->stone_charge,
                    'diamond_charge' => (float) $item->diamond_charge,
                    'hallmark_charge' => (float) $item->hallmark_charge,
                    'other_charge' => (float) $item->other_charge,
                    'gst_rate' => $isGst ? (float) ($item->product->gst_rate ?? 3.0) : 0.0,
                ];
            });

        // Previous dues / advance per customer in this book, shown at checkout
        $customerDues = $customers->mapWithKeys(fn ($c) => [$c->id => [
            'due' => round($this->allocator->dueFor($c, $isGst), 2),
            'advance' => round($this->allocator->advanceFor($c, $isGst), 2),
        ]])->filter(fn ($d) => $d['due'] > 0 || $d['advance'] > 0);

        return [
            'branchId' => $branchId,
            'branches' => Branch::where('is_active', true)->get(),
            'customers' => $customers,
            'salespersons' => User::whereIn('role', ['salesperson', 'manager', 'admin'])->get(),
            'availableItems' => $availableItems,
            'oldGoldAvailable' => OldGoldPurchase::with('customer')->where('status', 'approved')->whereNull('invoice_id')->get(),
            'customerDues' => $customerDues,
            'nonGst' => !$isGst,
        ];
    }

    /**
     * Create a bill from the POS form. With a customer selected, the payment is recorded as a
     * dated receipt and settled FIFO: older open bills close first, the rest goes to this bill,
     * any excess is kept as advance.
     */
    public function createFromRequest(Request $request, bool $isGst, ?int $userId): Invoice
    {
        $items = $request->input('items');
        if (!$isGst) {
            $items = array_map(fn ($i) => array_merge($i, ['gst_rate' => 0]), $items);
        }

        return DB::transaction(function () use ($request, $items, $isGst, $userId) {
            $calc = $this->calculator->calculateInvoice(
                $items,
                $request->only(['discount_amount', 'gst_type', 'rounding_mode', 'old_gold_deduction', 'advance_adjusted', 'scheme_adjusted'])
            );

            $paidAmount = (float) $request->input('paid_amount', 0);
            $grandTotal = (float) $calc['grand_total'];
            $invoiceType = $request->input('invoice_type', 'sale');
            $customer = $request->customer_id ? Customer::find($request->customer_id) : null;
            $useLedger = $customer && $invoiceType !== 'estimate';

            if ($useLedger) {
                // Payment is applied below through a receipt
                $invoicePaid = 0;
                $balanceDue = $grandTotal;
                $status = $balanceDue <= 0 ? 'paid' : 'credit';
            } else {
                $invoicePaid = $paidAmount;
                $balanceDue = max(0, round($grandTotal - $paidAmount, 2));
                $status = $invoiceType === 'estimate' ? 'estimate' : ($balanceDue <= 0 ? 'paid' : ($paidAmount > 0 ? 'partial' : 'credit'));
            }

            // Back billing: a past date keeps today's clock time; today (or none) is simply now
            $billedAt = now();
            if ($request->filled('billed_at')) {
                $day = \Illuminate\Support\Carbon::parse($request->input('billed_at'))->startOfDay();
                if (!$day->isToday() && $day->lt(today())) {
                    $billedAt = $day->setTimeFrom(now());
                }
            }

            $prefix = ($isGst ? 'INV-' : 'NG-') . $billedAt->format('Y') . '-';
            $invoiceNo = ReceivableAllocator::nextNumber(Invoice::class, 'invoice_no', $prefix);

            // B2B: the buyer's GST number, company name and address are kept on the bill itself
            $b2b = $isGst && \App\Support\Gstin::valid($request->input('buyer_gstin'));

            $invoice = Invoice::create([
                'invoice_no' => $invoiceNo,
                'buyer_gstin' => $b2b ? \App\Support\Gstin::clean($request->input('buyer_gstin')) : null,
                'buyer_name' => $b2b ? $request->input('buyer_name') : null,
                'buyer_address' => $b2b ? $request->input('buyer_address') : null,
                'branch_id' => $request->branch_id,
                'customer_id' => $customer?->id,
                'salesperson_id' => $request->salesperson_id ?: $userId,
                'cashier_id' => $userId,
                'invoice_type' => $invoiceType,
                'gst_type' => $request->input('gst_type', 'intra'),
                'is_gst' => $isGst,
                'subtotal' => $calc['subtotal'],
                'making_total' => $calc['making_total'],
                'stone_total' => $calc['stone_total'],
                'discount_amount' => $calc['discount_amount'],
                'cgst_amount' => $calc['cgst_amount'],
                'sgst_amount' => $calc['sgst_amount'],
                'igst_amount' => $calc['igst_amount'],
                'round_off' => $calc['round_off'],
                'old_gold_deduction' => $calc['old_gold_deduction'],
                'advance_adjusted' => $calc['advance_adjusted'],
                'scheme_adjusted' => $calc['scheme_adjusted'],
                'grand_total' => $grandTotal,
                'paid_amount' => $invoicePaid,
                'balance_due' => $balanceDue,
                'status' => $status,
                'notes' => $request->notes,
                'billed_at' => $billedAt,
            ]);

            foreach ($items as $idx => $rawItem) {
                $ci = $calc['items'][$idx];
                $invItemId = $rawItem['inventory_item_id'] ?? null;

                InvoiceItem::create([
                    'invoice_id' => $invoice->id,
                    'inventory_item_id' => $invItemId ?: null,
                    'product_name' => $rawItem['product_name'] ?? 'Jewellery Item',
                    'metal_type' => $rawItem['metal_type'] ?? 'Gold',
                    'purity' => $rawItem['purity'] ?? '22K',
                    'gross_weight' => $ci['gross_weight'],
                    'stone_weight' => $ci['stone_weight'],
                    'net_weight' => $ci['net_weight'],
                    'metal_rate' => $ci['metal_rate'],
                    'metal_value' => $ci['metal_value'],
                    'wastage_pct' => $ci['wastage_pct'],
                    'wastage_weight' => $ci['wastage_weight'],
                    'wastage_value' => $ci['wastage_value'],
                    'making_charge_type' => $ci['making_charge_type'],
                    'making_charge_rate' => $ci['making_charge_rate'],
                    'making_charge_amount' => $ci['making_charge_amount'],
                    'stone_charge' => $ci['stone_charge'],
                    'diamond_charge' => $ci['diamond_charge'],
                    'hallmark_charge' => $ci['hallmark_charge'],
                    'other_charge' => $ci['other_charge'],
                    'discount' => $ci['discount'],
                    'taxable_value' => $ci['taxable_value'],
                    'gst_rate' => $ci['gst_rate'],
                    'gst_amount' => $ci['gst_amount'],
                    'line_total' => $ci['line_total'],
                ]);

                if ($invItemId && $invoiceType !== 'estimate') {
                    InventoryItem::where('id', $invItemId)->update(['status' => 'sold']);
                    StockMovement::create([
                        'inventory_item_id' => $invItemId,
                        'branch_id' => $request->branch_id,
                        'type' => 'sale',
                        'reference' => $invoiceNo,
                        'notes' => "Sold via {$invoiceNo}",
                        'user_id' => $userId,
                    ]);
                }
            }

            // One entry per payment mode (split payment), else the single mode/amount
            $payments = collect((array) $request->input('payments', []))
                ->map(fn ($p) => ['method' => $p['method'] ?? 'cash', 'amount' => round((float) ($p['amount'] ?? 0), 2), 'reference' => $p['reference'] ?? null])
                ->filter(fn ($p) => $p['amount'] > 0)->values();
            if ($payments->isEmpty() && $paidAmount > 0) {
                $payments = collect([['method' => $request->payment_method, 'amount' => $paidAmount, 'reference' => $request->payment_reference]]);
            }

            if ($useLedger) {
                foreach ($payments as $p) {
                    $receipt = $this->allocator->createReceipt($customer, $isGst, $p['amount'], [
                        'branch_id' => $request->branch_id,
                        'method' => $p['method'],
                        'reference_no' => $p['reference'],
                        'notes' => "Paid at billing of {$invoiceNo}",
                        'received_by' => $userId,
                        'received_at' => $billedAt,
                    ]);
                    // Unticked: settle this bill first, only the excess goes to older dues
                    if (!$request->boolean('adjust_old_dues', true)) {
                        $this->allocator->applyReceiptToInvoice($receipt, $invoice);
                    }
                }
                // Also picks up any earlier advance the customer left with us
                $this->allocator->allocate($customer, $isGst);
            } else {
                foreach ($payments as $p) {
                    InvoicePayment::create([
                        'invoice_id' => $invoice->id,
                        'method' => $p['method'],
                        'amount' => $p['amount'],
                        'reference_no' => $p['reference'],
                        'paid_at' => $billedAt,
                        'received_by' => $userId,
                    ]);
                }
            }

            if ($customer && $isGst && $invoiceType !== 'estimate') {
                $earnedPoints = (int) floor($grandTotal / 500);
                if ($earnedPoints > 0) {
                    $customer->increment('loyalty_points', $earnedPoints);
                    LoyaltyTransaction::create([
                        'customer_id' => $customer->id,
                        'points' => $earnedPoints,
                        'type' => 'earn',
                        'reference' => $invoiceNo,
                        'description' => "Earned on invoice {$invoiceNo}",
                    ]);
                }
            }

            return $invoice->refresh();
        });
    }

    /** Cancel a bill: restore stock and send any allocated payment back to the customer's receipts. */
    public function cancel(Invoice $invoice): void
    {
        DB::transaction(function () use ($invoice) {
            $this->allocator->release($invoice);
            $invoice->update(['status' => 'cancelled']);
            $this->restoreStock($invoice);
            if ($invoice->customer) {
                $this->allocator->allocate($invoice->customer, $invoice->is_gst);
            }
        });
    }

    public function delete(Invoice $invoice): void
    {
        DB::transaction(function () use ($invoice) {
            $customer = $invoice->customer;
            $this->allocator->release($invoice);
            $this->restoreStock($invoice);
            $invoice->items()->delete();
            $invoice->payments()->delete();
            $invoice->modifications()->delete();
            $invoice->delete();
            if ($customer) {
                $this->allocator->allocate($customer, $invoice->is_gst);
            }
        });
    }

    private function restoreStock(Invoice $invoice): void
    {
        foreach ($invoice->items as $item) {
            if ($item->inventory_item_id) {
                InventoryItem::where('id', $item->inventory_item_id)->update(['status' => 'available']);
            }
        }
    }
}
