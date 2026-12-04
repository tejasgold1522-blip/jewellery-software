<?php

namespace App\Http\Controllers;

use App\Models\Branch;
use App\Models\Customer;
use App\Models\Invoice;
use App\Models\MetalRate;
use App\Services\AuditService;
use App\Services\InvoiceService;
use App\Services\JewelleryPriceCalculator;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/**
 * Fast counter billing: pick Gold/Silver, type weight, purity, rate and making charge per line.
 * GST ticked → tax invoice (GST book, A5 print). Unticked → estimate in the private
 * non-GST book, printed on thermal paper with no shop name or GSTIN.
 */
class QuickBillingController extends Controller
{
    public const PURITIES = [
        'Gold' => ['24K', '22K', '20K', '18K', '14K'],
        'Silver' => ['999', '925'],
    ];

    public function index()
    {
        $branchId = Auth::user()->branch_id ?? Branch::first()?->id;

        $rates = [];
        foreach (self::PURITIES as $metal => $purities) {
            $base = MetalRate::latestRate($metal, $metal === 'Gold' ? '24K' : '999', $branchId);
            foreach ($purities as $purity) {
                $rate = MetalRate::latestRate($metal, $purity, $branchId);
                $rates[$metal][$purity] = $rate > 0 ? $rate : JewelleryPriceCalculator::deriveRateFrom24K($base, $purity);
            }
        }

        $customers = Customer::orderBy('name')->get(['id', 'name', 'phone']);

        return view('pos.quick', [
            'rates' => $rates,
            'purities' => self::PURITIES,
            'customers' => $customers,
            'customerMap' => $customers->pluck('name', 'phone'),
        ]);
    }

    public function store(Request $request, InvoiceService $service)
    {
        $data = $request->validate([
            'is_gst' => 'nullable|boolean',
            'gst_type' => 'nullable|in:intra,inter',
            'customer_phone' => 'nullable|string|max:30',
            'customer_name' => 'nullable|string|max:120',
            'payment_method' => 'required|string|max:30',
            'paid_amount' => 'required|numeric|min:0',
            'discount_amount' => 'nullable|numeric|min:0',
            'items' => 'required|array|min:1',
            'items.*.product_name' => 'nullable|string|max:120',
            'items.*.metal_type' => ['required', Rule::in(array_keys(self::PURITIES))],
            'items.*.purity' => 'required|string|max:10',
            'items.*.weight' => 'required|numeric|gt:0',
            'items.*.rate' => 'required|numeric|gt:0',
            'items.*.mc_type' => 'required|in:per_gram,fixed',
            'items.*.mc_value' => 'nullable|numeric|min:0',
        ], [
            'items.*.weight.gt' => 'Enter the weight on every line.',
            'items.*.rate.gt' => 'Enter the rate per gram on every line.',
        ]);

        $isGst = $request->boolean('is_gst');
        $customer = $this->resolveCustomer($data['customer_phone'] ?? null, $data['customer_name'] ?? null);

        $items = array_map(fn ($row) => [
            'product_name' => trim($row['product_name'] ?? '') ?: ($row['metal_type'] . ' Ornament'),
            'metal_type' => $row['metal_type'],
            'purity' => $row['purity'],
            'gross_weight' => $row['weight'],
            'stone_weight' => 0,
            'net_weight' => $row['weight'],
            'metal_rate' => $row['rate'],
            'making_charge_type' => $row['mc_type'],
            'making_charge_rate' => $row['mc_value'] ?? 0,
            'wastage_pct' => 0,
            'gst_rate' => $isGst ? 3 : 0,
        ], array_values($data['items']));

        $request->merge([
            'branch_id' => Auth::user()->branch_id ?? Branch::first()?->id,
            'customer_id' => $customer?->id,
            'salesperson_id' => Auth::id(),
            'invoice_type' => 'sale',
            'gst_type' => $data['gst_type'] ?? 'intra',
            'items' => $items,
        ]);

        $invoice = $service->createFromRequest($request, $isGst, Auth::id());

        if ($isGst) {
            AuditService::log('POS', 'quick_invoice', "Fast billing invoice {$invoice->invoice_no} for ₹{$invoice->grand_total}", $invoice);
        } else {
            // Estimates live in the private book; only this session may print the one just made.
            $request->session()->push('quick_print_ids', $invoice->id);
        }

        return redirect()->route('quick.print', ['invoice' => $invoice->id, 'autoprint' => 1]);
    }

    public function print(int $invoice, Request $request)
    {
        $invoice = Invoice::allBooks()->with(['branch', 'customer', 'items'])->findOrFail($invoice);

        abort_unless(
            $invoice->is_gst
                || in_array($invoice->id, $request->session()->get('quick_print_ids', []), true)
                || Auth::guard('nongst')->check(),
            404
        );

        return view('pos.quick_print', [
            'invoice' => $invoice,
            'autoprint' => $request->boolean('autoprint'),
            'amountInWords' => self::amountInWords((float) $invoice->grand_total),
            'backUrl' => $request->routeIs('nongst.*') ? route('nongst.invoice', $invoice->id) : route('quick.index'),
        ]);
    }

    /** "Rupees One Lakh Twenty Thousand Five Hundred Only", Indian numbering. */
    public static function amountInWords(float $amount): string
    {
        $ones = ['', 'One', 'Two', 'Three', 'Four', 'Five', 'Six', 'Seven', 'Eight', 'Nine', 'Ten', 'Eleven', 'Twelve',
            'Thirteen', 'Fourteen', 'Fifteen', 'Sixteen', 'Seventeen', 'Eighteen', 'Nineteen'];
        $tens = ['', '', 'Twenty', 'Thirty', 'Forty', 'Fifty', 'Sixty', 'Seventy', 'Eighty', 'Ninety'];
        $two = fn (int $n) => $n < 20 ? $ones[$n] : trim($tens[intdiv($n, 10)] . ' ' . $ones[$n % 10]);
        $three = fn (int $n) => trim(($n >= 100 ? $ones[intdiv($n, 100)] . ' Hundred ' : '') . $two($n % 100));

        $rupees = (int) floor($amount);
        $paise = (int) round(($amount - $rupees) * 100);
        if ($rupees === 0 && $paise === 0) {
            return 'Rupees Zero Only';
        }

        $parts = [];
        foreach ([[10000000, 'Crore'], [100000, 'Lakh'], [1000, 'Thousand']] as [$unit, $label]) {
            if ($rupees >= $unit) {
                $chunk = intdiv($rupees, $unit);
                $parts[] = $three($chunk) . " {$label}";
                $rupees %= $unit;
            }
        }
        if ($rupees > 0) {
            $parts[] = $three($rupees);
        }

        $words = 'Rupees ' . trim(implode(' ', $parts));
        if ($paise > 0) {
            $words .= ' and ' . $two($paise) . ' Paise';
        }
        return $words . ' Only';
    }

    /** Find a customer by phone, or register them on the spot when a name is given too. */
    private function resolveCustomer(?string $phone, ?string $name): ?Customer
    {
        $phone = trim((string) $phone);
        if ($phone === '') {
            return null;
        }

        return DB::transaction(function () use ($phone, $name) {
            $customer = Customer::where('phone', $phone)->first();
            if ($customer) {
                return $customer;
            }

            $next = (Customer::max('id') ?? 0) + 1;
            return Customer::create([
                'customer_code' => 'CUST-' . str_pad($next, 4, '0', STR_PAD_LEFT),
                'name' => trim((string) $name) ?: 'Customer ' . $phone,
                'phone' => $phone,
            ]);
        });
    }
}
