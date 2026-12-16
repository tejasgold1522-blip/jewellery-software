<?php

namespace App\Http\Controllers;

use App\Models\Branch;
use App\Models\Invoice;
use App\Models\MetalRate;
use App\Services\AuditService;
use App\Services\InvoiceService;
use App\Services\JewelleryPriceCalculator;
use App\Services\SilverBillGenerator;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/**
 * Bill generator for missed silver sales: enter who paid how much (UPI / cash) and the bills are
 * made with weight and making charge worked out so each total equals the amount received.
 */
class BillGeneratorController extends Controller
{
    public const MODES = ['upi' => 'UPI', 'cash' => 'Cash', 'card' => 'Card', 'bank_transfer' => 'Bank'];

    public function index()
    {
        $branchId = Auth::user()?->branch_id ?? Branch::main()?->id;
        $base = MetalRate::latestRate('Silver', '999', $branchId);
        $rates = [];
        foreach (QuickBillingController::PURITIES['Silver'] as $purity) {
            $rate = MetalRate::latestRate('Silver', $purity, $branchId);
            $rates[$purity] = $rate > 0 ? $rate : JewelleryPriceCalculator::deriveRateFrom24K($base, $purity);
        }

        $customers = \App\Models\Customer::whereNotNull('phone')->orderBy('name')->get(['name', 'phone']);

        return view('pos.generator', [
            'rates' => $rates,
            'customerMap' => $customers->pluck('name', 'phone'),
            'purities' => QuickBillingController::PURITIES['Silver'],
            'modes' => self::MODES,
        ]);
    }

    public function store(Request $request, InvoiceService $service, SilverBillGenerator $generator)
    {
        $request->merge(['rows' => array_values(array_filter(
            (array) $request->input('rows', []),
            fn ($r) => is_array($r) && (trim((string) ($r['amount'] ?? '')) !== '' || trim((string) ($r['phone'] ?? '')) !== '')
        ))]);

        $data = $request->validate([
            'bill_date' => 'required|date|before_or_equal:today',
            'gst_type' => 'nullable|in:intra,inter',
            'purity' => ['required', Rule::in(QuickBillingController::PURITIES['Silver'])],
            'rate' => 'required|numeric|gt:0',
            'mc_per_gram' => 'nullable|numeric|min:0',
            'item_name' => 'nullable|string|max:60',
            'rows' => 'required|array|min:1|max:200',
            'rows.*.phone' => 'nullable|string|max:30',
            'rows.*.name' => 'nullable|string|max:120',
            'rows.*.amount' => 'required|integer|min:1',
            'rows.*.mode' => ['required', Rule::in(array_merge(array_keys(self::MODES), ['split']))],
            // Split: part by UPI, the rest in cash
            'rows.*.upi_amount' => 'nullable|required_if:rows.*.mode,split|integer|min:1',
            'rows.*.reference' => 'nullable|string|max:60',
        ], [
            'rows.required' => 'Add at least one person with the amount received.',
            'rows.*.amount.required' => 'Enter the amount on every row.',
            'rows.*.amount.integer' => 'Enter amounts in whole rupees.',
            'bill_date.before_or_equal' => 'Bill date cannot be in the future.',
            'rows.*.upi_amount.required_if' => 'Enter the UPI part on every split row.',
        ]);

        foreach ($data['rows'] as $i => $row) {
            if ($row['mode'] === 'split' && (int) $row['upi_amount'] >= (int) $row['amount']) {
                return back()->withInput()->withErrors(["rows.{$i}.upi_amount" => 'Row ' . ($i + 1) . ': the UPI part must be less than the total (the rest is cash).']);
            }
        }

        $isGst = true; // generated bills are always GST tax invoices
        $mc = (float) ($data['mc_per_gram'] ?? 0);
        $itemName = trim((string) ($data['item_name'] ?? '')) ?: 'Silver Ornament';

        $plans = [];
        foreach ($data['rows'] as $i => $row) {
            $plan = $generator->plan((float) $row['amount'], (float) $data['rate'], $mc, $isGst, $data['purity'], $itemName);
            if (!$plan) {
                return back()->withInput()->withErrors(["rows.{$i}.amount" => "Row " . ($i + 1) . ": amount ₹{$row['amount']} is too small for the rate."]);
            }
            $plans[$i] = $plan;
        }

        $branchId = Auth::user()?->branch_id ?? Branch::main()?->id;

        // One bill date for the whole batch (can be back-dated); all bills are made or none
        $ids = DB::transaction(function () use ($data, $plans, $isGst, $branchId, $service) {
            $ids = [];
            foreach ($data['rows'] as $i => $row) {
                $customer = QuickBillingController::resolveCustomer($row['phone'] ?? null, $row['name'] ?? null);
                $req = Request::create('/', 'POST', [
                    'branch_id' => $branchId,
                    'customer_id' => $customer?->id,
                    'salesperson_id' => Auth::id(),
                    'invoice_type' => 'sale',
                    'gst_type' => $data['gst_type'] ?? 'intra',
                    'items' => [$plans[$i]['item']],
                    'paid_amount' => (int) $row['amount'],
                    'payment_method' => $row['mode'],
                    'payment_reference' => $row['reference'] ?? null,
                    'payments' => $row['mode'] === 'split' ? [
                        ['method' => 'upi', 'amount' => (int) $row['upi_amount'], 'reference' => $row['reference'] ?? null],
                        ['method' => 'cash', 'amount' => (int) $row['amount'] - (int) $row['upi_amount'], 'reference' => null],
                    ] : [],
                    'billed_at' => $data['bill_date'],
                    'adjust_old_dues' => 0,
                    'notes' => 'Bill generator',
                ]);
                $invoice = $service->createFromRequest($req, $isGst, Auth::id());
                $ids[] = $invoice->id;
            }
            return $ids;
        });

        AuditService::log('POS', 'bill_generator', count($ids) . " silver tax invoices dated {$data['bill_date']} made with the bill generator");
        $request->session()->put('bill_generator_ids', $ids);

        return redirect()->route('nongst.generator.done')->with('success', count($ids) . ' bills generated.');
    }

    /** The bills just made: list with weights, and print one by one or all together. */
    public function done(Request $request)
    {
        $invoices = $this->batch($request);
        return view('pos.generator_done', ['invoices' => $invoices, 'modes' => self::MODES]);
    }

    public function printAll(Request $request)
    {
        $invoices = $this->batch($request);
        abort_if($invoices->isEmpty(), 404);

        return view('pos.generator_print', [
            'invoices' => $invoices,
            'words' => $invoices->mapWithKeys(fn ($inv) => [$inv->id => QuickBillingController::amountInWords((float) $inv->grand_total)]),
        ]);
    }

    private function batch(Request $request)
    {
        $ids = (array) $request->session()->get('bill_generator_ids', []);
        return Invoice::allBooks()->with(['branch', 'customer', 'items', 'exchangeLines', 'payments'])
            ->whereIn('id', $ids)->orderBy('billed_at')->orderBy('id')->get()
            ->filter(fn ($inv) => $inv->is_gst)->values();
    }
}
