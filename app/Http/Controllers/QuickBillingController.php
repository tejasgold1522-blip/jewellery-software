<?php

namespace App\Http\Controllers;

use App\Models\Branch;
use App\Models\Customer;
use App\Models\Invoice;
use App\Models\MetalRate;
use App\Services\AuditService;
use App\Services\InvoiceService;
use App\Services\JewelleryPriceCalculator;
use App\Support\Gstin;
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
        $branchId = Auth::user()->branch_id ?? Branch::main()?->id;

        $rates = [];
        foreach (self::PURITIES as $metal => $purities) {
            $base = MetalRate::latestRate($metal, $metal === 'Gold' ? '24K' : '999', $branchId);
            foreach ($purities as $purity) {
                $rate = MetalRate::latestRate($metal, $purity, $branchId);
                $rates[$metal][$purity] = $rate > 0 ? $rate : JewelleryPriceCalculator::deriveRateFrom24K($base, $purity);
            }
        }

        $customers = Customer::orderBy('name')->get(['id', 'name', 'phone', 'address', 'gstin', 'company_name']);

        return view('pos.quick', [
            'rates' => $rates,
            'purities' => self::PURITIES,
            'customers' => $customers,
            'customerMap' => $customers->pluck('name', 'phone'),
            'companies' => $customers->filter(fn ($c) => $c->gstin)->map(fn ($c) => ['phone' => (string) $c->phone, 'gstin' => $c->gstin,
                'company' => (string) $c->company_name, 'address' => (string) $c->address])->values(),
            'shopState' => substr((string) Branch::find($branchId)?->gstin, 0, 2),
        ]);
    }

    public function store(Request $request, InvoiceService $service)
    {
        // Old metal exchange is for estimates only; blank exchange rows are ignored.
        $request->merge(['exchange' => $request->boolean('is_gst') ? [] : array_values(array_filter(
            (array) $request->input('exchange', []),
            fn ($r) => is_array($r) && ((float) ($r['weight'] ?? 0) > 0 || (float) ($r['amount'] ?? 0) > 0)
        ))]);

        // Split payment (several modes) is offered on tax invoices only; zero rows are dropped.
        $request->merge(['payments' => !$request->boolean('is_gst') ? [] : array_values(array_filter(
            (array) $request->input('payments', []),
            fn ($p) => is_array($p) && (float) ($p['amount'] ?? 0) > 0
        ))]);

        // B2B details count only on a tax invoice with "B2B bill" ticked
        $b2b = $request->boolean('is_gst') && $request->boolean('is_b2b');
        $request->merge($b2b
            ? ['buyer_gstin' => Gstin::clean($request->input('buyer_gstin')), 'buyer_name' => trim((string) $request->input('buyer_name')), 'buyer_address' => trim((string) $request->input('buyer_address')) ?: null]
            : ['buyer_gstin' => null, 'buyer_name' => null, 'buyer_address' => null]);

        $data = $request->validate([
            'buyer_gstin' => [Rule::requiredIf($b2b), 'nullable', function ($attr, $value, $fail) {
                if (!Gstin::valid($value)) {
                    $fail('The GST number is not correct. Check all 15 characters.');
                }
            }],
            'buyer_name' => [Rule::requiredIf($b2b), 'nullable', 'string', 'max:150'],
            'buyer_address' => 'nullable|string|max:255',
            'payments' => 'array',
            'payments.*.method' => 'required|in:cash,upi,card,bank_transfer,cheque',
            'payments.*.amount' => 'required|numeric|gt:0',
            'payments.*.reference' => 'nullable|string|max:60',
            'exchange' => 'array',
            'exchange.*.metal_type' => ['required', Rule::in(array_keys(self::PURITIES))],
            'exchange.*.purity' => 'nullable|string|max:10',
            'exchange.*.weight' => 'required|numeric|gt:0',
            'exchange.*.rate' => 'nullable|numeric|min:0',
            'exchange.*.amount' => 'nullable|numeric|min:0',
            'is_gst' => 'nullable|boolean',
            'billed_at' => 'nullable|date|before_or_equal:today',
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
            'items.*.stone_weight' => 'nullable|numeric|min:0',
            'items.*.wastage_type' => 'nullable|in:pct,fixed',
            'items.*.wastage_pct' => 'nullable|numeric|min:0|max:100',
            'items.*.wastage_g' => 'nullable|numeric|min:0',
            'items.*.rate' => 'required|numeric|gt:0',
            'items.*.mc_type' => 'required|in:per_gram,fixed',
            'items.*.mc_value' => 'nullable|numeric|min:0',
        ], [
            'buyer_gstin.required' => 'Enter the GST number of the business.',
            'buyer_name.required' => 'Enter the company name.',
            'items.*.weight.gt' => 'Enter the weight on every line.',
            'items.*.rate.gt' => 'Enter the rate per gram on every line.',
            'exchange.*.weight.gt' => 'Enter the weight of the old metal.',
            'billed_at.before_or_equal' => 'Bill date cannot be in the future.',
        ]);

        foreach ($data['items'] as $i => $row) {
            if ((float) ($row['stone_weight'] ?? 0) >= (float) $row['weight']) {
                return back()->withInput()->withErrors(["items.{$i}.stone_weight" => 'Stone weight must be less than the gross weight.']);
            }
            // Same ceiling as 100 %: catches a percentage or amount typed as grams
            if (($row['wastage_type'] ?? 'pct') === 'fixed' && (float) ($row['wastage_g'] ?? 0) > round((float) $row['weight'] - (float) ($row['stone_weight'] ?? 0), 3)) {
                return back()->withInput()->withErrors(["items.{$i}.wastage_g" => 'Fixed wastage cannot be more than the net weight.']);
            }
        }

        // Value of each old-metal line: the amount typed, else weight × price per gram.
        $exchange = array_map(function ($r) {
            $amount = (float) ($r['amount'] ?? 0) > 0 ? (float) $r['amount'] : (float) $r['weight'] * (float) ($r['rate'] ?? 0);
            return [
                'metal_type' => $r['metal_type'],
                'purity' => trim((string) ($r['purity'] ?? '')) ?: null,
                'weight' => (float) $r['weight'],
                'rate' => isset($r['rate']) && $r['rate'] !== '' ? (float) $r['rate'] : null,
                'amount' => round($amount, 2),
            ];
        }, $data['exchange'] ?? []);

        foreach ($exchange as $i => $line) {
            if ($line['amount'] <= 0) {
                return back()->withInput()->withErrors(["exchange.{$i}.rate" => 'Enter the price per gram or the amount for the old metal.']);
            }
        }

        $exchangeTotal = round(array_sum(array_column($exchange, 'amount')), 2);
        if ($exchangeTotal > 0) {
            $calculator = app(JewelleryPriceCalculator::class);
            $billTotal = array_sum(array_map(fn ($r) => $calculator->calculateItem(self::itemInput($r, false))['taxable_value'], $data['items']))
                - (float) ($data['discount_amount'] ?? 0);
            if ($exchangeTotal > round($billTotal) + 0.5) {
                return back()->withInput()->withErrors(['exchange' => 'Old metal value is more than the bill. Reduce it or add items.']);
            }
        }

        $isGst = $request->boolean('is_gst');
        $customer = $this->resolveCustomer($data['customer_phone'] ?? null, ($data['customer_name'] ?? null) ?: ($data['buyer_name'] ?? null));
        if ($b2b) {
            // No mobile typed: a company billed before is found by its GST number
            $customer ??= Customer::where('gstin', $data['buyer_gstin'])->first();
            $customer?->update(['gstin' => $data['buyer_gstin'], 'company_name' => $data['buyer_name']]
                + ($data['buyer_address'] ? ['address' => $data['buyer_address']] : []));
        }

        $items = array_map(fn ($row) => self::itemInput($row, $isGst), array_values($data['items']));

        $request->merge([
            'branch_id' => Auth::user()->branch_id ?? Branch::main()?->id,
            'customer_id' => $customer?->id,
            'salesperson_id' => Auth::id(),
            'invoice_type' => 'sale',
            'gst_type' => $data['gst_type'] ?? 'intra',
            'items' => $items,
            'old_gold_deduction' => $exchangeTotal,
        ]);
        if (!empty($data['payments'])) {
            $request->merge([
                'paid_amount' => round(array_sum(array_column($data['payments'], 'amount')), 2),
                'payment_method' => count($data['payments']) > 1 ? 'split' : $data['payments'][0]['method'],
            ]);
        }

        $invoice = DB::transaction(function () use ($service, $request, $isGst, $exchange) {
            $invoice = $service->createFromRequest($request, $isGst, Auth::id());
            foreach ($exchange as $line) {
                $invoice->exchangeLines()->create($line);
            }
            return $invoice;
        });

        if ($isGst) {
            AuditService::log('POS', 'quick_invoice', "Fast billing invoice {$invoice->invoice_no} for ₹{$invoice->grand_total}", $invoice);
        } else {
            // Estimates live in the private book; only this session may print the one just made.
            $request->session()->push('quick_print_ids', $invoice->id);
        }

        return redirect()->route('quick.print', ['invoice' => $invoice->id, 'autoprint' => 1]);
    }

    /** One fast-billing line as calculator input: net = gross − stone, wastage % of net, or fixed grams. */
    public static function itemInput(array $row, bool $isGst): array
    {
        $gross = (float) $row['weight'];
        $stone = max(0, (float) ($row['stone_weight'] ?? 0));
        $fixedWastage = ($row['wastage_type'] ?? 'pct') === 'fixed';

        return [
            'product_name' => trim($row['product_name'] ?? '') ?: ($row['metal_type'] . ' Ornament'),
            'metal_type' => $row['metal_type'],
            'purity' => $row['purity'],
            'gross_weight' => $gross,
            'stone_weight' => $stone,
            'net_weight' => round($gross - $stone, 3),
            'metal_rate' => $row['rate'],
            'making_charge_type' => $row['mc_type'],
            'making_charge_rate' => $row['mc_value'] ?? 0,
            'wastage_pct' => $fixedWastage ? 0 : (float) ($row['wastage_pct'] ?? 0),
            'wastage_weight' => $fixedWastage ? round((float) ($row['wastage_g'] ?? 0), 3) : 0,
            'gst_rate' => $isGst ? 3 : 0,
        ];
    }

    public function print(int $invoice, Request $request)
    {
        $invoice = Invoice::allBooks()->with(['branch', 'customer', 'items', 'exchangeLines', 'payments'])->findOrFail($invoice);

        abort_unless(
            $invoice->is_gst
                || in_array($invoice->id, $request->session()->get('quick_print_ids', []), true)
                || Auth::guard('nongst')->check(),
            404
        );

        // Bill of a delivered custom order: offer the WhatsApp thank you note
        $order = \App\Models\CustomOrder::withoutGlobalScope('gst_book')->with('customer')
            ->where('invoice_id', $invoice->id)->where('status', 'delivered')->first();

        return view('pos.quick_print', [
            'thanksUrl' => $order?->whatsappNumber()
                ? route($request->routeIs('nongst.*') ? 'nongst.orders.whatsapp.thanks' : 'orders.whatsapp.thanks', $order->id) : null,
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
    public static function resolveCustomer(?string $phone, ?string $name): ?Customer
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
