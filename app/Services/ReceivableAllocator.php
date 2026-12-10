<?php

namespace App\Services;

use App\Models\Customer;
use App\Models\CustomerReceipt;
use App\Models\Invoice;
use App\Models\InvoicePayment;
use Illuminate\Support\Collection;

/**
 * Settles customer receipts against open invoices, oldest first (FIFO).
 *
 * A receipt is the record of what the customer paid on a date. Its money is split
 * into invoice_payments rows (one per invoice it settles); anything left over stays
 * on the receipt as unallocated advance and is applied automatically to the next bill.
 * GST and non-GST books are settled independently.
 */
class ReceivableAllocator
{
    public const CLOSED_STATUSES = ['cancelled', 'estimate', 'returned'];

    public static function nextNumber(string $modelClass, string $column, string $prefix): string
    {
        // Numbers must be unique across both books, so look past the GST-book scopes
        $query = match ($modelClass) {
            Invoice::class => Invoice::allBooks(),
            \App\Models\BullionEntry::class => \App\Models\BullionEntry::withoutGlobalScope('gst_book'),
            \App\Models\CustomOrder::class => \App\Models\CustomOrder::withoutGlobalScope('gst_book'),
            default => $modelClass::query(),
        };
        $next = (clone $query)->where($column, 'like', "{$prefix}%")->count() + 1;
        do {
            $number = $prefix . str_pad($next++, 4, '0', STR_PAD_LEFT);
        } while ((clone $query)->where($column, $number)->exists());

        return $number;
    }

    public function createReceipt(Customer $customer, bool $isGst, float $amount, array $attrs = []): CustomerReceipt
    {
        $year = isset($attrs['received_at']) ? \Illuminate\Support\Carbon::parse($attrs['received_at'])->format('Y') : date('Y');
        $prefix = ($isGst ? 'RCP-' : 'NRC-') . $year . '-';

        return CustomerReceipt::create($attrs + [
            'receipt_no' => self::nextNumber(CustomerReceipt::class, 'receipt_no', $prefix),
            'customer_id' => $customer->id,
            'is_gst' => $isGst,
            'amount' => round($amount, 2),
            'unallocated_amount' => round($amount, 2),
            'method' => 'cash',
            'received_at' => now(),
        ]);
    }

    /** Apply as much of the receipt as possible to one specific invoice. */
    public function applyReceiptToInvoice(CustomerReceipt $receipt, Invoice $invoice): float
    {
        $apply = round(min((float) $receipt->unallocated_amount, (float) $invoice->balance_due), 2);
        if ($apply <= 0) {
            return 0;
        }

        InvoicePayment::create([
            'invoice_id' => $invoice->id,
            'receipt_id' => $receipt->id,
            'method' => $receipt->method,
            'amount' => $apply,
            'reference_no' => $receipt->receipt_no . ($receipt->reference_no ? " / {$receipt->reference_no}" : ''),
            'paid_at' => $receipt->received_at,
            'received_by' => $receipt->received_by,
        ]);

        $this->adjustInvoice($invoice, $apply);
        $receipt->update(['unallocated_amount' => round($receipt->unallocated_amount - $apply, 2)]);

        return $apply;
    }

    /** Match every unallocated receipt against open invoices, oldest first. */
    public function allocate(Customer $customer, bool $isGst): void
    {
        $receipts = CustomerReceipt::where('customer_id', $customer->id)
            ->where('is_gst', $isGst)
            ->where('unallocated_amount', '>', 0)
            ->orderBy('received_at')->orderBy('id')
            ->get();

        if ($receipts->isNotEmpty()) {
            $invoices = $this->openInvoices($customer, $isGst);
            $i = 0;
            foreach ($receipts as $receipt) {
                while ($receipt->unallocated_amount > 0 && $i < $invoices->count()) {
                    $this->applyReceiptToInvoice($receipt, $invoices[$i]);
                    if ($invoices[$i]->balance_due <= 0) {
                        $i++;
                    }
                }
            }
        }

        $this->syncOutstanding($customer);
    }

    /** Undo receipt allocations on an invoice (cancel / delete); the money returns to the receipts. */
    public function release(Invoice $invoice): void
    {
        foreach (InvoicePayment::where('invoice_id', $invoice->id)->whereNotNull('receipt_id')->get() as $payment) {
            CustomerReceipt::where('id', $payment->receipt_id)->increment('unallocated_amount', $payment->amount);
            $this->adjustInvoice($invoice, -(float) $payment->amount);
            $payment->delete();
        }
    }

    /** Reverse a receipt entirely and re-settle the remaining receipts FIFO. */
    public function reverseReceipt(CustomerReceipt $receipt): void
    {
        foreach ($receipt->allocations as $payment) {
            $invoice = Invoice::allBooks()->find($payment->invoice_id);
            if ($invoice) {
                $this->adjustInvoice($invoice, -(float) $payment->amount);
            }
            $payment->delete();
        }

        $customer = $receipt->customer;
        $isGst = $receipt->is_gst;
        $receipt->delete();

        // Later receipts may have been sitting as advance; let them flow into the reopened invoices.
        $this->allocate($customer, $isGst);
    }

    public function openInvoices(Customer $customer, bool $isGst): Collection
    {
        return Invoice::allBooks()
            ->where('customer_id', $customer->id)
            ->where('is_gst', $isGst)
            ->whereNotIn('status', self::CLOSED_STATUSES)
            ->where('balance_due', '>', 0)
            ->orderBy('billed_at')->orderBy('id')
            ->get()
            ->values();
    }

    public function dueFor(Customer $customer, bool $isGst): float
    {
        return (float) Invoice::allBooks()
            ->where('customer_id', $customer->id)
            ->where('is_gst', $isGst)
            ->whereNotIn('status', self::CLOSED_STATUSES)
            ->sum('balance_due');
    }

    public function advanceFor(Customer $customer, bool $isGst): float
    {
        return (float) CustomerReceipt::where('customer_id', $customer->id)->where('is_gst', $isGst)->sum('unallocated_amount');
    }

    /** customers.outstanding_balance tracks the GST book only, so the main app never reflects non-GST dues. */
    public function syncOutstanding(Customer $customer): void
    {
        $customer->update(['outstanding_balance' => $this->dueFor($customer, true)]);
    }

    /**
     * Date-wise account statement: bills as debit, payments as credit, with running balance.
     * $isGst = null merges both books (non-GST panel only).
     */
    public function statement(Customer $customer, ?bool $isGst): Collection
    {
        $invoices = Invoice::allBooks()
            ->where('customer_id', $customer->id)
            ->when($isGst !== null, fn ($q) => $q->where('is_gst', $isGst))
            ->whereNotIn('status', ['cancelled', 'estimate'])
            ->get();

        $rows = collect();
        foreach ($invoices as $inv) {
            $rows->push([
                'date' => $inv->billed_at, 'sort' => $inv->billed_at->timestamp . '-0-' . str_pad($inv->id, 10, '0', STR_PAD_LEFT),
                'type' => 'Bill', 'ref' => $inv->invoice_no, 'is_gst' => $inv->is_gst,
                'debit' => (float) $inv->grand_total, 'credit' => 0.0, 'details' => ucfirst($inv->status),
                'invoice' => $inv,
            ]);
        }

        $receipts = CustomerReceipt::with('allocations')
            ->where('customer_id', $customer->id)
            ->when($isGst !== null, fn ($q) => $q->where('is_gst', $isGst))
            ->get();
        $invoiceNos = Invoice::allBooks()->whereIn('id', $receipts->pluck('allocations')->flatten()->pluck('invoice_id'))->pluck('invoice_no', 'id');

        foreach ($receipts as $r) {
            $settled = $r->allocations->map(fn ($a) => ($invoiceNos[$a->invoice_id] ?? '#' . $a->invoice_id) . ' ₹' . number_format($a->amount, 2))->implode(', ');
            $rows->push([
                'date' => $r->received_at, 'sort' => $r->received_at->timestamp . '-1-' . str_pad($r->id, 10, '0', STR_PAD_LEFT),
                'type' => 'Payment', 'ref' => $r->receipt_no, 'is_gst' => $r->is_gst,
                'debit' => 0.0, 'credit' => (float) $r->amount,
                'details' => strtoupper($r->method) . ($settled ? " → {$settled}" : '') . ($r->unallocated_amount > 0 ? ' · Advance ₹' . number_format($r->unallocated_amount, 2) : ''),
                'receipt' => $r,
            ]);
        }

        // Payments taken directly on a bill (walk-in / legacy, not via a receipt)
        $direct = InvoicePayment::whereNull('receipt_id')->whereIn('invoice_id', $invoices->pluck('id'))->get();
        foreach ($direct as $p) {
            $inv = $invoices->firstWhere('id', $p->invoice_id);
            $rows->push([
                'date' => $p->paid_at, 'sort' => $p->paid_at->timestamp . '-2-' . str_pad($p->id, 10, '0', STR_PAD_LEFT),
                'type' => 'Payment', 'ref' => $inv->invoice_no, 'is_gst' => $inv->is_gst,
                'debit' => 0.0, 'credit' => (float) $p->amount, 'details' => strtoupper($p->method) . ' at billing',
            ]);
        }

        $balance = 0;
        return $rows->sortBy('sort')->values()->map(function ($row) use (&$balance) {
            $balance = round($balance + $row['debit'] - $row['credit'], 2);
            $row['balance'] = $balance;
            return $row;
        });
    }

    private function adjustInvoice(Invoice $invoice, float $delta): void
    {
        $paid = round((float) $invoice->paid_amount + $delta, 2);
        $balance = max(0, round((float) $invoice->grand_total - $paid, 2));
        $invoice->paid_amount = $paid;
        $invoice->balance_due = $balance;
        if (!in_array($invoice->status, self::CLOSED_STATUSES, true)) {
            $invoice->status = $balance <= 0 ? 'paid' : ($paid > 0 ? 'partial' : 'credit');
        }
        $invoice->save();
    }
}
