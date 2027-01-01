<?php

namespace App\Http\Controllers;

use App\Models\Branch;
use App\Models\CustomOrder;
use App\Models\CustomOrderMetalMove;
use App\Models\CustomOrderPayment;
use App\Models\User;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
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
    public const METHODS = ['cash' => 'Cash', 'upi' => 'UPI', 'card' => 'Card', 'bank_transfer' => 'Bank', 'cheque' => 'Cheque', 'old_metal' => 'Old metal'];

    /** Rules for an advance paid in old metal (fields om_*), any purity. */
    private const OLD_METAL_RULES = [
        'om_metal' => 'required_if:method,old_metal|nullable|in:Gold,Silver',
        'om_weight' => 'required_if:method,old_metal|nullable|numeric|gt:0',
        'om_purity' => 'required_if:method,old_metal|nullable|numeric|gt:0|max:100',
        'om_rate' => 'required_if:method,old_metal|nullable|numeric|gt:0',
        'om_calc' => 'nullable|numeric|gt:0|max:100', // purity the old metal is matched to (e.g. 91.6 for 22K), editable, never printed
    ];
    private const OLD_METAL_MESSAGES = [
        'om_weight.required_if' => 'Enter the weight of the old metal.',
        'om_purity.required_if' => 'Enter the touch / purity of the old metal.',
        'om_rate.required_if' => 'Enter the rate per gram of fine metal.',
    ];

    /**
     * Old metal value. weight × touch = fine; matched to a purity (default the order's, e.g. 91.6 for 22K)
     * → grams of that purity credited; × rate per gram of that purity, in whole rupees.
     * The match % may be raised by the shop to credit less; it is stored but never printed.
     */
    private static function oldMetal(array $data): ?array
    {
        if (($data['method'] ?? null) !== 'old_metal') {
            return null;
        }
        $match = (float) ($data['om_calc'] ?? 0) > 0 ? (float) $data['om_calc'] : 100.0;
        $fine = round((float) $data['om_weight'] * (float) $data['om_purity'] / 100, 3);
        $credited = round((float) $data['om_weight'] * (float) $data['om_purity'] / $match, 3);
        return [
            'metal_type' => $data['om_metal'],
            'gross_weight' => round((float) $data['om_weight'], 3),
            'purity_pct' => (float) $data['om_purity'],
            'calc_pct' => $match,
            'fine_weight' => $fine,
            'metal_rate' => round((float) $data['om_rate'], 2),
            'amount' => round($credited * (float) $data['om_rate']),
        ];
    }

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

        $query = CustomOrder::query()
            ->when($q !== '', fn ($query) => $query->where(fn ($w) => $w
                ->where('order_no', 'like', "%{$q}%")
                ->orWhere('title', 'like', "%{$q}%")
                ->orWhere('old_bill_no', 'like', "%{$q}%")
                ->orWhereHas('customer', fn ($c) => $c->where('phone', 'like', "%{$q}%")->orWhere('name', 'like', "%{$q}%"))))
            ->when($status === 'open', fn ($query) => $query->whereNotIn('status', ['delivered', 'cancelled']))
            ->when(array_key_exists($status, CustomOrder::STATUSES), fn ($query) => $query->where('status', $status));

        // Money totals of every pending (not delivered / cancelled) order in the list, on all its pages
        $pending = (clone $query)->with('payments')->whereNotIn('status', ['delivered', 'cancelled'])->get();
        $totals = [
            'count' => $pending->count(),
            'estimate' => $pending->sum(fn ($o) => (float) $o->estimated_amount),
            'advance' => $pending->sum(fn ($o) => $o->advanceTotal()),
            'pending' => $pending->sum(fn ($o) => $o->pendingAmount()),
        ];

        $orders = $query->with(['customer', 'payments', 'karigar'])->latest('id')->paginate(30)->withQueryString();

        return view('orders.index', compact('orders', 'q', 'status', 'totals'));
    }

    public function create()
    {
        return view('orders.create', $this->formData());
    }

    /** Change an open order: customer, design, photos, rate choice and estimate. Advances are untouched. */
    public function edit(int $order)
    {
        $order = CustomOrder::with(['customer', 'metalMoves'])->findOrFail($order);
        abort_unless($order->isOpen(), 422, 'This order is closed.');

        return view('orders.create', $this->formData() + ['edit' => $order]);
    }

    public function update(int $order, Request $request)
    {
        $order = CustomOrder::with(['customer', 'metalMoves', 'payments'])->findOrFail($order);
        abort_unless($order->isOpen(), 422, 'This order is closed.');

        $data = $request->validate([
            'customer_phone' => 'required|string|max:30',
            'customer_name' => 'nullable|string|max:120',
            'metal_type' => ['required', Rule::in(array_keys(QuickBillingController::PURITIES))],
            'purity' => 'required|string|max:10',
            'title' => 'nullable|string|max:120',
            'items' => 'nullable|array|max:20',
            'items.*.name' => 'nullable|string|max:80',
            'items.*.weight' => 'nullable|numeric|min:0',
            'items.*.notes' => 'nullable|string|max:200',
            'design_notes' => 'nullable|string|max:3000',
            'stone_details' => 'nullable|string|max:255',
            'estimated_weight' => 'nullable|numeric|min:0',
            'locked_rate' => 'nullable|numeric|min:0',
            'rate_type' => 'nullable|in:fixed,delivery',
            'wastage_pct' => 'nullable|numeric|min:0|max:100',
            'wastage_type' => 'nullable|in:pct,fixed',
            'wastage_g' => 'nullable|numeric|min:0',
            'making_charge_type' => 'nullable|in:per_gram,fixed',
            'making_charge' => 'nullable|numeric|min:0',
            'estimated_amount' => 'required|numeric|gt:0',
            'expected_delivery' => 'nullable|date',
            'old_bill_no' => 'nullable|string|max:40',
            'booked_on' => 'nullable|date|before_or_equal:today',
            'remove_photos' => 'nullable|array',
            'remove_photos.*' => 'integer|min:0',
            'photos' => 'nullable|array|max:8',
            'photos.*' => 'image|mimes:jpg,jpeg,png,webp|max:8192',
        ], [
            'customer_phone.required' => 'Enter the customer mobile number.',
            'estimated_amount.gt' => 'Enter the estimated amount of the order.',
            'old_bill_no.required_if_accepted' => 'Enter the old bill number.',
            'booked_on.required_if_accepted' => 'Enter the date on the old bill.',
            'booked_on.before_or_equal' => 'The order date can\'t be after today.',
        ]);

        if (!$data = self::withItems($data)) {
            return back()->withInput()->withErrors(['items' => 'Add at least one item.']);
        }

        if ($taken = self::oldBillTaken($data['old_bill_no'] ?? null, $order->id)) {
            return back()->withInput()->withErrors(['old_bill_no' => $taken]);
        }

        // The karigar's metal is counted in the order's metal: don't switch metal once metal has moved
        if ($data['metal_type'] !== $order->metal_type && $order->metalMoves->isNotEmpty()) {
            return back()->withInput()->withErrors(['metal_type' => "Metal can't be changed: karigar metal entries are already recorded in {$order->metal_type}."]);
        }

        $keep = array_values(array_diff_key((array) $order->photos, array_flip(array_map('intval', $data['remove_photos'] ?? []))));
        if (count($keep) + count($request->file('photos', [])) > 8) {
            return back()->withInput()->withErrors(['photos' => 'An order can have up to 8 photos. Remove some first.']);
        }

        $customer = QuickBillingController::resolveCustomer($data['customer_phone'], $data['customer_name'] ?? null);
        // Name typed for an existing customer number updates that customer's name
        if ($customer && !empty($data['customer_name']) && trim($data['customer_name']) !== $customer->name) {
            $customer->update(['name' => trim($data['customer_name'])]);
        }

        $before = $order->only(['title', 'metal_type', 'purity', 'estimated_amount', 'locked_rate', 'rate_type', 'expected_delivery']);
        $removed = array_diff((array) $order->photos, $keep);

        DB::transaction(function () use ($order, $data, $customer, $keep, $request) {
            $order->update([
                'customer_id' => $customer->id,
                'title' => $data['title'],
                'items' => $data['items'],
                'design_notes' => $data['design_notes'] ?? null,
                'stone_details' => $data['stone_details'] ?? null,
                'metal_type' => $data['metal_type'],
                'purity' => $data['purity'],
                'estimated_weight' => $data['estimated_weight'] ?? 0,
                'locked_rate' => $data['locked_rate'] ?? null,
                'rate_type' => $data['rate_type'] ?? 'fixed',
                'wastage_type' => $data['wastage_type'],
                'wastage_pct' => $data['wastage_type'] === 'fixed' ? 0 : ($data['wastage_pct'] ?? 0),
                'wastage_g' => $data['wastage_type'] === 'fixed' ? round((float) ($data['wastage_g'] ?? 0), 3) : 0,
                'making_charge_type' => $data['making_charge_type'] ?? 'per_gram',
                'making_charge' => $data['making_charge'] ?? 0,
                'estimated_amount' => $data['estimated_amount'],
                'expected_delivery' => $data['expected_delivery'] ?? null,
                'photos' => $keep,
            ] + array_intersect_key($data, array_flip(['old_bill_no', 'booked_on'])));
            $this->savePhotos($order, $request->file('photos', []));
        });
        foreach ($removed as $path) {
            Storage::disk('local')->delete($path);
        }

        $changes = collect($before)->filter(fn ($v, $k) => (string) $v !== (string) $order->fresh()->{$k})->keys()->implode(', ');
        AuditService::log('CustomOrder', 'edit', "Edited {$order->order_no}" . ($changes ? " ({$changes})" : ''), $order);

        return redirect($this->route('show', $order->id))->with('success', "Order {$order->order_no} updated.");
    }

    /** Message when an old bill number is already on another order (cancelled ones don't count). */
    private static function oldBillTaken(?string $no, ?int $exceptId = null): ?string
    {
        $no = trim((string) $no);
        $other = $no === '' ? null : CustomOrder::where('old_bill_no', $no)->where('status', '!=', 'cancelled')
            ->when($exceptId, fn ($q) => $q->where('id', '!=', $exceptId))->first();

        return $other ? "Old bill {$no} is already added as {$other->order_no}." : null;
    }

    /**
     * Item rows → items, title ("Ring, Chain") and total approx. weight. A single "title" (older form) is one item.
     * Returns null when there is no item.
     */
    private static function withItems(array $data): ?array
    {
        $items = collect($data['items'] ?? [])
            ->map(fn ($i) => ['name' => trim((string) ($i['name'] ?? '')), 'weight' => round((float) ($i['weight'] ?? 0), 3), 'notes' => trim((string) ($i['notes'] ?? '')) ?: null])
            ->filter(fn ($i) => $i['name'] !== '')->values()->all();
        if (!$items && trim((string) ($data['title'] ?? '')) !== '') {
            $items = [['name' => trim($data['title']), 'weight' => round((float) ($data['estimated_weight'] ?? 0), 3), 'notes' => null]];
        }
        if (!$items) {
            return null;
        }
        $data['items'] = $items;
        $data['title'] = mb_strimwidth(implode(', ', array_column($items, 'name')), 0, 120, '…');
        $sum = array_sum(array_column($items, 'weight'));
        if ($sum > 0) {
            $data['estimated_weight'] = round($sum, 3);
        }
        $data['wastage_type'] = ($data['wastage_type'] ?? 'pct') === 'fixed' ? 'fixed' : 'pct';

        return $data;
    }

    /** Rates, customers and lists for the booking / edit form. */
    private function formData(): array
    {
        $branchId = Auth::user()?->branch_id ?? Branch::main()?->id;
        $rates = [];
        foreach (QuickBillingController::PURITIES as $metal => $purities) {
            $base = MetalRate::latestRate($metal, $metal === 'Gold' ? '24K' : '999', $branchId);
            foreach ($purities as $purity) {
                $rate = MetalRate::latestRate($metal, $purity, $branchId);
                $rates[$metal][$purity] = $rate > 0 ? $rate : JewelleryPriceCalculator::deriveRateFrom24K($base, $purity);
            }
        }

        $customers = \App\Models\Customer::orderBy('name')->get(['id', 'name', 'phone']);

        return [
            'rates' => $rates,
            'customers' => $customers,
            'customerMap' => $customers->whereNotNull('phone')->pluck('name', 'phone'),
            'purities' => QuickBillingController::PURITIES,
            'methods' => self::METHODS,
        ];
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'customer_phone' => 'required|string|max:30',
            'customer_name' => 'nullable|string|max:120',
            'metal_type' => ['required', Rule::in(array_keys(QuickBillingController::PURITIES))],
            'purity' => 'required|string|max:10',
            'title' => 'nullable|string|max:120',
            'items' => 'nullable|array|max:20',
            'items.*.name' => 'nullable|string|max:80',
            'items.*.weight' => 'nullable|numeric|min:0',
            'items.*.notes' => 'nullable|string|max:200',
            'design_notes' => 'nullable|string|max:3000',
            'stone_details' => 'nullable|string|max:255',
            'estimated_weight' => 'nullable|numeric|min:0',
            'locked_rate' => 'nullable|numeric|min:0',
            'rate_type' => 'nullable|in:fixed,delivery',
            'wastage_pct' => 'nullable|numeric|min:0|max:100',
            'wastage_type' => 'nullable|in:pct,fixed',
            'wastage_g' => 'nullable|numeric|min:0',
            'making_charge_type' => 'nullable|in:per_gram,fixed',
            'making_charge' => 'nullable|numeric|min:0',
            'estimated_amount' => 'required|numeric|gt:0',
            'expected_delivery' => 'nullable|date',
            // Order already booked in the old bill book, entered here now
            'existing' => 'nullable|boolean',
            'old_bill_no' => 'required_if_accepted:existing|nullable|string|max:40',
            'booked_on' => 'required_if_accepted:existing|nullable|date|before_or_equal:today',
            'photos' => 'nullable|array|max:8',
            'photos.*' => 'image|mimes:jpg,jpeg,png,webp|max:8192',
            'advance' => 'nullable|numeric|min:0',
            'method' => ['nullable', Rule::in(array_keys(self::METHODS))],
            'reference' => 'nullable|string|max:60',
        ] + self::OLD_METAL_RULES, self::OLD_METAL_MESSAGES + [
            'customer_phone.required' => 'Enter the customer mobile number.',
            'estimated_amount.gt' => 'Enter the estimated amount of the order.',
            'old_bill_no.required_if_accepted' => 'Enter the old bill number.',
            'booked_on.required_if_accepted' => 'Enter the date on the old bill.',
            'booked_on.before_or_equal' => 'The order date can\'t be after today.',
        ]);

        if (!$data = self::withItems($data)) {
            return back()->withInput()->withErrors(['items' => 'Add at least one item.']);
        }
        $existing = !empty($data['existing']);
        if ($existing && $taken = self::oldBillTaken($data['old_bill_no'])) {
            return back()->withInput()->withErrors(['old_bill_no' => $taken]);
        }
        $customer = QuickBillingController::resolveCustomer($data['customer_phone'], $data['customer_name'] ?? null);

        $order = DB::transaction(function () use ($data, $customer, $request, $existing) {
            // Advance of an existing order was taken on the old bill's date
            $paidOn = $existing ? \Illuminate\Support\Carbon::parse($data['booked_on'])->startOfDay() : null;
            $order = CustomOrder::create([
                'old_bill_no' => $existing ? trim($data['old_bill_no']) : null,
                'booked_on' => $paidOn?->toDateString(),
                'order_no' => ReceivableAllocator::nextNumber(CustomOrder::class, 'order_no', 'CO-' . date('Y') . '-'),
                'branch_id' => Auth::user()?->branch_id ?? Branch::main()?->id,
                'customer_id' => $customer->id,
                'title' => $data['title'],
                'items' => $data['items'],
                'design_notes' => $data['design_notes'] ?? null,
                'stone_details' => $data['stone_details'] ?? null,
                'metal_type' => $data['metal_type'],
                'purity' => $data['purity'],
                'estimated_weight' => $data['estimated_weight'] ?? 0,
                'locked_rate' => $data['locked_rate'] ?? null,
                'rate_type' => $data['rate_type'] ?? 'fixed',
                'wastage_type' => $data['wastage_type'],
                'wastage_pct' => $data['wastage_type'] === 'fixed' ? 0 : ($data['wastage_pct'] ?? 0),
                'wastage_g' => $data['wastage_type'] === 'fixed' ? round((float) ($data['wastage_g'] ?? 0), 3) : 0,
                'making_charge_type' => $data['making_charge_type'] ?? 'per_gram',
                'making_charge' => $data['making_charge'] ?? 0,
                'estimated_amount' => $data['estimated_amount'],
                'expected_delivery' => $data['expected_delivery'] ?? null,
                'status' => 'pending_approval',
                'created_by' => Auth::id(),
            ]);

            $this->savePhotos($order, $request->file('photos', []));

            if ($old = self::oldMetal($data)) {
                $this->addPayment($order, $old['amount'], 'old_metal', $data['reference'] ?? null, $old, $paidOn);
            } elseif ((float) ($data['advance'] ?? 0) > 0) {
                $this->addPayment($order, (float) $data['advance'], $data['method'] ?? 'cash', $data['reference'] ?? null, null, $paidOn);
            }

            return $order;
        });

        AuditService::log('CustomOrder', 'create', "Custom order {$order->order_no} booked for ₹{$order->estimated_amount}" . ($existing ? " (existing order, old bill {$order->old_bill_no})" : ''), $order);

        // Already confirmed on the old bill: nothing to print, straight to the order
        if ($existing) {
            return redirect($this->route('show', $order->id))
                ->with('success', "Existing order added as {$order->order_no} (old bill {$order->old_bill_no}).");
        }

        return redirect($this->route('receipt', ['order' => $order->id, 'autoprint' => 1]))
            ->with('success', "Order {$order->order_no} booked.");
    }

    public function show(int $order)
    {
        $order = CustomOrder::with(['customer', 'payments', 'invoice', 'karigar', 'metalMoves.karigar', 'samples.karigar'])->findOrFail($order);

        [$pureRates, $orderRate, $todayRate] = self::advanceRates($order);

        return view('orders.show', [
            'order' => $order,
            'pureRates' => $pureRates,
            'orderRate' => $orderRate,
            'todayRate' => $todayRate,
            'methods' => self::METHODS,
            'statuses' => CustomOrder::STATUSES,
            'karigars' => User::where('role', 'artisan')->orderBy('name')->get(['id', 'name', 'phone', 'specialization']),
            'purityChips' => self::PURITY_CHIPS,
            'holdings' => CustomOrder::karigarHoldings(),
            'forms' => self::METAL_FORMS,
        ]);
    }

    /** Another advance / part payment: own receipt number, prints the estimate receipt. */
    public function pay(int $order, Request $request)
    {
        $order = CustomOrder::with('payments')->findOrFail($order);
        abort_unless($order->isOpen(), 422, 'This order is closed.');

        $data = $request->validate([
            'amount' => 'required_unless:method,old_metal|nullable|numeric|gt:0',
            'method' => ['required', Rule::in(array_keys(self::METHODS))],
            'reference' => 'nullable|string|max:60',
        ] + self::OLD_METAL_RULES, self::OLD_METAL_MESSAGES);

        $old = self::oldMetal($data);
        if ($old && $old['amount'] < 1) {
            return back()->withInput()->withErrors(['om_weight' => 'The old metal value is too small.']);
        }
        $payment = $old
            ? $this->addPayment($order, $old['amount'], 'old_metal', $data['reference'] ?? null, $old)
            : $this->addPayment($order, (float) $data['amount'], $data['method'], $data['reference'] ?? null);

        return redirect($this->route('receipt', ['order' => $order->id, 'payment' => $payment->id, 'autoprint' => 1]))
            ->with('success', "₹{$payment->amount} received on {$order->order_no}.");
    }

    /** Rates for the old metal form: [pure rates by metal, rate / g of the order's purity, today's rate for it]. */
    private static function advanceRates(CustomOrder $order): array
    {
        // Old metal advance: today's 24K / 999 rates for metal other than the order's
        $branchId = $order->branch_id ?? Branch::main()?->id;
        $pureRates = [
            'Gold' => round((float) MetalRate::latestRate('Gold', '24K', $branchId)),
            'Silver' => round((float) MetalRate::latestRate('Silver', '999', $branchId)),
        ];
        // Rate per gram of the order's purity: the rate fixed at ordering; delivery-day-rate orders
        // (or no rate given) use today's rate for that purity
        $todayRate = round((float) MetalRate::latestRate($order->metal_type, $order->purity, $branchId)) ?: round($pureRates[$order->metal_type] * $order->orderPurityPct() / 100);
        $orderRate = (float) $order->locked_rate > 0 && !$order->rateOnDelivery() ? round((float) $order->locked_rate, 2) : $todayRate;

        return [$pureRates, $orderRate, $todayRate];
    }

    /** Correct an advance receipt (open orders only: after delivery the advance is part of the final bill). */
    public function editPayment(int $order, int $payment)
    {
        $order = CustomOrder::with(['customer', 'payments'])->findOrFail($order);
        abort_unless($order->isOpen(), 422, 'This order is closed.');
        $payment = $order->payments()->findOrFail($payment);

        [$pureRates, $orderRate] = self::advanceRates($order);
        $num = fn ($v) => (float) $v > 0 ? (float) $v : null;
        $isOld = $payment->isOldMetal();

        return view('orders.payment_edit', [
            'order' => $order,
            'payment' => $payment,
            'methods' => self::METHODS,
            'form' => [
                'method' => old('method', $payment->method),
                'amount' => $num(old('amount', $payment->amount)),
                'om' => [
                    'metal' => old('om_metal', $isOld ? $payment->metal_type : $order->metal_type),
                    'weight' => $num(old('om_weight', $payment->gross_weight)),
                    'purity' => $num(old('om_purity', $payment->purity_pct)),
                    'calc' => $num(old('om_calc', $isOld ? ($payment->calc_pct ?: 100) : $order->orderPurityPct())),
                    'rate' => $num(old('om_rate', $isOld ? $payment->metal_rate : $orderRate)),
                ],
                'order' => ['metal' => $order->metal_type, 'purity' => $order->purity, 'touch' => $order->orderPurityPct(), 'rate' => $orderRate],
                'pure' => $pureRates,
            ],
        ]);
    }

    public function updatePayment(int $order, int $payment, Request $request)
    {
        $data = $request->validate([
            'amount' => 'required_unless:method,old_metal|nullable|numeric|min:0.01',
            'method' => ['required', Rule::in(array_keys(self::METHODS))],
            'reference' => 'nullable|string|max:60',
            'paid_on' => 'required|date_format:Y-m-d|before_or_equal:today',
        ] + self::OLD_METAL_RULES, self::OLD_METAL_MESSAGES + [
            'amount.required_unless' => 'Enter the amount received.',
            'paid_on.before_or_equal' => 'The date received cannot be in the future.',
        ]);
        $old = self::oldMetal($data);
        if ($old && $old['amount'] < 1) {
            return back()->withInput()->withErrors(['om_weight' => 'The old metal value is too small.']);
        }

        [$order, $payment] = DB::transaction(function () use ($order, $payment, $data, $old) {
            // Locked so a delivery bill can't be made from the old amount at the same moment
            $order = CustomOrder::lockForUpdate()->findOrFail($order);
            abort_unless($order->isOpen(), 422, 'This order is closed.');
            $payment = $order->payments()->findOrFail($payment);
            $before = $payment->amount . ' ' . $payment->method . ' ' . $payment->paid_at->format('d-m-Y');

            $metal = array_fill_keys(['metal_type', 'gross_weight', 'purity_pct', 'calc_pct', 'fine_weight', 'metal_rate'], null);
            $payment->update(array_intersect_key($old ?? $metal, $metal) + [
                'amount' => round($old ? $old['amount'] : (float) $data['amount'], 2),
                'method' => $data['method'],
                'reference' => $data['reference'] ?? null,
                'paid_at' => $payment->paid_at->copy()->setDateFrom(\Illuminate\Support\Carbon::parse($data['paid_on'])),
            ]);
            $order->update(['advance_paid' => round((float) $order->payments()->sum('amount'), 2)]);
            AuditService::log('CustomOrder', 'edit_advance', "Advance receipt {$payment->receipt_no} of {$order->order_no} changed: {$before} → {$payment->amount} {$payment->method} " . $payment->paid_at->format('d-m-Y'), $order);

            return [$order, $payment];
        });

        $order->load('payments');
        $booking = $order->bookingAdvance()?->id === $payment->id;

        return redirect($request->boolean('print')
            ? $this->route('receipt', ['order' => $order->id] + ($booking ? [] : ['payment' => $payment->id]) + ['autoprint' => 1])
            : $this->route('show', $order->id))->with('success', "Receipt {$payment->receipt_no} updated.");
    }

    /** Remove an advance receipt entered by mistake (open orders only); the details stay in the activity log. */
    public function destroyPayment(int $order, int $payment)
    {
        [$order, $no] = DB::transaction(function () use ($order, $payment) {
            $order = CustomOrder::lockForUpdate()->findOrFail($order);
            abort_unless($order->isOpen(), 422, 'This order is closed.');
            $payment = $order->payments()->findOrFail($payment);
            $details = trim("{$payment->amount} {$payment->method} " . $payment->paid_at->format('d-m-Y') . " {$payment->reference} " . $payment->oldMetalLine());

            $payment->delete();
            $order->update(['advance_paid' => round((float) $order->payments()->sum('amount'), 2)]);
            AuditService::log('CustomOrder', 'delete_advance', "Advance receipt {$payment->receipt_no} of {$order->order_no} deleted: {$details}", $order);

            return [$order, $payment->receipt_no];
        });

        return redirect($this->route('show', $order->id))->with('success', "Receipt {$no} deleted.");
    }

    public function status(int $order, Request $request)
    {
        $order = CustomOrder::findOrFail($order);
        abort_unless($order->isOpen(), 422, 'This order is closed.');

        $status = $request->validate(['status' => ['required', Rule::in(['pending_approval', 'in_production', 'at_hallmark', 'ready', 'cancelled'])]])['status'];
        $order->update(['status' => $status]);
        // Marked "At hallmark" by hand: note the date so the hallmark slip can be printed
        if ($status === 'at_hallmark' && !$order->hallmark_sent_at) {
            $order->forceFill(['hallmark_sent_at' => now()])->save();

            return redirect($this->route('hallmarkslip', ['order' => $order->id, 'autoprint' => 1]))->with('success', "{$order->order_no}: At hallmark.");
        }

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

    /** A5 order confirmation with the advance paid, or the thermal receipt of one later advance. */
    public function receipt(int $order, Request $request)
    {
        $order = CustomOrder::with(['customer', 'payments', 'branch'])->findOrFail($order);
        $payment = $request->query('payment')
            ? $order->payments->firstWhere('id', (int) $request->query('payment'))
            : null;

        // Confirmation with the booking advance prints on A5; each later advance gets its own thermal receipt
        return view($payment ? 'orders.receipt' : 'orders.confirmation', [
            'order' => $order,
            'payment' => $payment,
            'methods' => self::METHODS,
            'autoprint' => $request->boolean('autoprint'),
            'backUrl' => $this->route('show', $order->id),
            'editUrl' => $payment && $order->isOpen() ? $this->route('payments.edit', ['order' => $order->id, 'payment' => $payment->id]) : null,
        ]);
    }

    /** Job slip for the karigar (thermal, or A5): design photos and everything needed to make the piece; no prices, no customer details. */
    public function jobSlip(int $order, Request $request)
    {
        $order = CustomOrder::with(['karigar', 'branch', 'metalMoves', 'samples'])->findOrFail($order);
        $ids = $order->karigarIds();
        abort_unless($ids, 404);
        // Several karigars on one order: each gets a slip with only their items
        $karigarId = (int) $request->query('karigar', $order->karigar_id ?: $ids[0]);
        abort_unless(in_array($karigarId, $ids, true), 404);
        $slipItems = $order->karigarItems($karigarId) ?: $order->itemList();

        // Thermal 80mm by default; ?size=a5 for the A5 sheet with large photos
        return view($request->query('size') === 'a5' ? 'orders.jobslip_a5' : 'orders.jobslip', [
            'order' => $order,
            'slipKarigar' => User::findOrFail($karigarId),
            'slipItems' => $slipItems,
            'karigarTotal' => CustomOrder::karigarHoldings([$karigarId])[$karigarId]['totals'] ?? [],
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
            // One row per item of the order (older form: a single weight / stone_weight)
            'lines' => 'nullable|array',
            'lines.*.weight' => 'nullable|numeric|min:0',
            'lines.*.stone' => 'nullable|numeric|min:0',
            'weight' => 'nullable|numeric|gt:0',
            'stone_weight' => 'nullable|numeric|min:0',
            'wastage_type' => 'nullable|in:pct,fixed',
            'wastage_pct' => 'nullable|numeric|min:0|max:100',
            'wastage_g' => 'nullable|numeric|min:0',
            'rate' => 'required|numeric|gt:0',
            'mc_type' => 'required|in:per_gram,fixed',
            'mc_value' => 'nullable|numeric|min:0',
            'discount_amount' => 'nullable|numeric|min:0',
            'paid_amount' => 'nullable|numeric|min:0',
            'method' => ['required', Rule::in(array_diff(array_keys(self::METHODS), ['old_metal']))],
            'reference' => 'nullable|string|max:60',
        ], [
            'weight.gt' => 'Enter the final weight of the piece.',
            'rate.gt' => 'Enter the rate per gram.',
        ]);

        $names = array_column($order->itemList(), 'name');
        $rows = [];
        if (!empty($data['lines'])) {
            foreach ($names as $i => $name) {
                $w = (float) ($data['lines'][$i]['weight'] ?? 0);
                $st = (float) ($data['lines'][$i]['stone'] ?? 0);
                if ($w <= 0) {
                    return back()->withInput()->withErrors(["lines.{$i}.weight" => "Enter the final weight of {$name}."]);
                }
                $rows[] = ['name' => $name, 'weight' => $w, 'stone' => $st];
            }
        } elseif ((float) ($data['weight'] ?? 0) > 0) {
            $rows[] = ['name' => $order->title, 'weight' => (float) $data['weight'], 'stone' => (float) ($data['stone_weight'] ?? 0)];
        } else {
            return back()->withInput()->withErrors(['weight' => 'Enter the final weight of the piece.']);
        }
        foreach ($rows as $i => $r) {
            if ($r['stone'] >= $r['weight']) {
                return back()->withInput()->withErrors([empty($data['lines']) ? 'stone_weight' : "lines.{$i}.stone" => "Stone weight of {$r['name']} must be less than its gross weight."]);
            }
        }

        // Overall wastage (% or fixed grams) and a fixed making charge are shared out by net weight
        $isGst = $data['bill_type'] === 'gst';
        $fixedWastage = ($data['wastage_type'] ?? 'pct') === 'fixed';
        $totalNet = array_sum(array_map(fn ($r) => $r['weight'] - $r['stone'], $rows));
        $wastageG = round((float) ($data['wastage_g'] ?? 0), 3);
        $mcFixed = $data['mc_type'] === 'fixed';
        $mcTotal = round((float) ($data['mc_value'] ?? 0), 2);
        $items = [];
        $wLeft = $wastageG;
        $mcLeft = $mcTotal;
        $last = count($rows) - 1;
        foreach ($rows as $i => $r) {
            $share = $totalNet > 0 ? ($r['weight'] - $r['stone']) / $totalNet : 0;
            $wShare = $i === $last ? $wLeft : round($wastageG * $share, 3);
            $mcShare = $i === $last ? $mcLeft : round($mcTotal * $share, 2);
            $wLeft = round($wLeft - $wShare, 3);
            $mcLeft = round($mcLeft - $mcShare, 2);

            $item = QuickBillingController::itemInput([
                'product_name' => $r['name'],
                'metal_type' => $order->metal_type,
                'purity' => $order->purity,
                'weight' => $r['weight'],
                'stone_weight' => $r['stone'],
                'wastage_pct' => $fixedWastage ? 0 : ($data['wastage_pct'] ?? 0),
                'rate' => $data['rate'],
                'mc_type' => $data['mc_type'],
                'mc_value' => $mcFixed ? $mcShare : ($data['mc_value'] ?? 0),
            ], $isGst);
            if ($fixedWastage && $wShare > 0) {
                $item['wastage_weight'] = $wShare;
            }
            $items[] = $item;
        }

        $advance = $order->advanceTotal();
        // Discount on the whole bill, before GST (same as Fast Bill)
        $discount = round((float) ($data['discount_amount'] ?? 0), 2);
        $calc = app(JewelleryPriceCalculator::class)->calculateInvoice($items, ['gst_type' => $data['gst_type'] ?? 'intra', 'discount_amount' => $discount]);
        if ($discount > 0 && $discount >= (float) $calc['subtotal']) {
            return back()->withInput()->withErrors(['discount_amount' => 'The discount must be less than the bill amount before GST (₹' . number_format($calc['subtotal'], 2) . ').']);
        }
        if ($advance > (float) $calc['grand_total'] + 0.5) {
            return back()->withInput()->withErrors(['weight' => 'The advance (₹' . number_format($advance, 2) . ') is more than the final bill. Check the weight, rate and discount.']);
        }

        // Print only: keep the figures for the delivery form; no bill, no payment, order stays open
        if ($request->boolean('print_only')) {
            $order->update(['final_draft' => [
                'date' => today()->toDateString(),
                'names' => array_column($rows, 'name'),
                'input' => ['lines' => array_map(fn ($r) => ['weight' => $r['weight'], 'stone' => $r['stone']], $rows)]
                    + collect($data)->only(['bill_type', 'wastage_type', 'wastage_pct', 'wastage_g', 'rate', 'mc_type', 'mc_value', 'discount_amount'])->all(),
                'calc' => $calc,
            ]]);

            return redirect($this->route('finalprint', ['order' => $order->id, 'autoprint' => 1]));
        }

        $request->merge([
            'branch_id' => $order->branch_id,
            'customer_id' => $order->customer_id,
            'salesperson_id' => Auth::id(),
            'invoice_type' => 'sale',
            'gst_type' => $data['gst_type'] ?? 'intra',
            'items' => $items,
            'discount_amount' => $discount,
            'advance_adjusted' => $advance,
            'paid_amount' => (float) ($data['paid_amount'] ?? 0),
            'payment_method' => $data['method'],
            'payment_reference' => $data['reference'] ?? null,
            'payments' => [],
            'notes' => "Custom order {$order->order_no}" . ($order->old_bill_no ? " (old bill {$order->old_bill_no})" : ''),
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
            : "Order {$order->order_no} delivered.";

        return redirect()->route($printRoute, ['invoice' => $invoice->id, 'autoprint' => 1])->with('success', $flash);
    }

    /** Final amount printed before delivery (thermal estimate). */
    public function finalPrint(int $order, Request $request)
    {
        $order = CustomOrder::with(['customer', 'payments'])->findOrFail($order);
        abort_unless($order->isOpen() && $order->final_draft, 404);

        return view('orders.final_estimate', [
            'order' => $order,
            'draft' => $order->final_draft,
            'autoprint' => $request->boolean('autoprint'),
            'backUrl' => $this->route('show', $order->id),
        ]);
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

    /** Customer on a delivery-day-rate order decides to fix the rate now. */
    public function fixRate(int $order, Request $request)
    {
        $order = CustomOrder::findOrFail($order);
        abort_unless($order->isOpen(), 422, 'This order is closed.');
        $data = $request->validate(['fix_rate' => 'required|numeric|gt:0'], ['fix_rate.required' => 'Enter the rate per gram to fix.']);
        $order->update(['rate_type' => 'fixed', 'locked_rate' => round((float) $data['fix_rate'], 2)]);
        AuditService::log('CustomOrder', 'fix_rate', "{$order->order_no}: rate fixed at ₹{$order->locked_rate}/g", $order);

        return redirect($this->route('show', $order->id))->with('success', "{$order->order_no}: rate fixed at ₹" . \App\Support\Inr::format((float) $order->locked_rate, 2) . '/g.');
    }

    /** Common purities offered as one-tap chips; any other % can be typed. */
    public const PURITY_CHIPS = [
        'Gold' => ['99.9' => '24K 999', '99.5' => '995', '91.6' => '22K', '84' => '20K', '75' => '18K', '58.5' => '14K'],
        'Silver' => ['99.9' => '999', '92.5' => '925', '80' => '80%', '70' => '70%'],
    ];

    public const METAL_FORMS = ['Fine bar / bullion', 'Old gold / exchange', 'Scrap / cuttings', 'Wire / sheet', 'Other'];

    /** Give the design to a karigar (existing, or added on the spot). */
    public function assign(int $order, Request $request)
    {
        $order = CustomOrder::with(['metalMoves', 'samples'])->findOrFail($order);
        abort_unless($order->isOpen(), 422, 'This order is closed.');

        $data = $request->validate([
            // Several-item orders: 'all' or the index of one item
            'item' => 'nullable|string|max:5',
            'karigar_id' => ['nullable', Rule::exists('users', 'id')->where('role', 'artisan')],
            'new_karigar_name' => 'nullable|required_without:karigar_id|string|max:120',
            'new_karigar_phone' => 'nullable|string|max:30',
            'new_karigar_work' => 'nullable|string|max:120',
        ], ['new_karigar_name.required_without' => 'Pick a karigar or type the new karigar name.']);

        $karigarId = $data['karigar_id'] ?? null;
        if (!$karigarId) {
            $karigarId = self::createKarigar($data['new_karigar_name'], $data['new_karigar_phone'] ?? null, $data['new_karigar_work'] ?? null, $order->branch_id)->id;
        }

        $karigarId = (int) $karigarId;

        $itemList = $order->itemList();
        $which = $data['item'] ?? 'all';
        $targets = $which === 'all' || $which === '' ? array_keys($itemList) : [(int) $which];
        if (array_diff($targets, array_keys($itemList))) {
            return back()->withErrors(['karigar_id' => 'Pick an item of this order.']);
        }

        // A karigar who loses all their items must first settle metal and give back samples
        $before = [];
        foreach (array_keys($itemList) as $i) {
            $before[$i] = $order->itemKarigarId($i);
        }
        $after = $before;
        foreach ($targets as $i) {
            $after[$i] = $karigarId;
        }
        foreach (array_diff(array_filter(array_unique($before)), array_filter($after)) as $oldId) {
            $old = User::find($oldId);
            $held = array_sum($order->karigarBalanceFor($oldId));
            if (abs($held) > 0.0005) {
                return back()->withErrors(['karigar_id' => $held > 0
                    ? "{$old?->name} still holds " . round($held, 3) . ' g fine metal for this order. Take it back first.'
                    : "You still owe {$old?->name} " . round(-$held, 3) . ' g fine metal for this order. Give it first.']);
            }
            $out = $order->samples->whereNull('returned_at')->where('karigar_id', $oldId)->pluck('description');
            if ($out->isNotEmpty()) {
                return back()->withErrors(['karigar_id' => "{$old?->name} still has the sample: " . $out->implode(', ') . '. Take it back first.']);
            }
        }

        $update = [
            'assigned_at' => $order->assigned_at ?? now(),
            'status' => $order->status === 'pending_approval' ? 'in_production' : $order->status,
        ];
        if ($order->items) {
            $items = (array) $order->items;
            foreach ($targets as $i) {
                $items[$i]['karigar_id'] = $karigarId;
                $items[$i]['assigned_at'] = now()->toDateString();
            }
            $update['items'] = $items;
            // The order's karigar (lists, status) = karigar of the first assigned item
            $update['karigar_id'] = collect($after)->filter()->first();
        } else {
            $update['karigar_id'] = $karigarId;
            $update['assigned_at'] = now();
        }
        $order->update($update);

        $name = User::find($karigarId)?->name;
        $what = count($itemList) > 1 ? implode(', ', array_map(fn ($i) => $itemList[$i]['name'], $targets)) : $order->order_no;

        return redirect($this->route('jobslip', ['order' => $order->id, 'karigar' => $karigarId]))->with('success', "{$what} assigned to {$name}.");
    }

    /** Metal issued to / returned by the karigar, or the finished piece received. Any purity. */
    public function metal(int $order, Request $request)
    {
        $order = CustomOrder::with('metalMoves')->findOrFail($order);
        // Metal may be given later: after the piece is received, or even after delivery while still owed
        abort_unless($order->canMoveMetal(), 422, 'This order is closed.');
        $karigarIds = $order->karigarIds();
        if (!$karigarIds) {
            return back()->withErrors(['karigar_id' => 'Assign a karigar first.']);
        }
        $moveKarigar = (int) $request->input('move_karigar_id', $order->karigar_id ?: $karigarIds[0]);
        if (!in_array($moveKarigar, $karigarIds, true)) {
            return back()->withInput()->withErrors(['karigar_id' => 'Pick a karigar of this order.']);
        }
        if (!$order->isOpen() && $request->input('type') === 'receive') {
            return back()->withErrors(['move_weight' => 'The piece is already delivered.']);
        }

        $data = $request->validate([
            'type' => 'required|in:issue,return,receive',
            'move_metal' => ['required', Rule::in(array_keys(QuickBillingController::PURITIES))],
            'move_form' => 'nullable|string|max:40',
            'move_weight' => 'required|numeric|gt:0',
            'move_stone' => 'nullable|numeric|min:0',
            'move_purity' => 'required|numeric|gt:0|max:100',
            'move_wastage' => 'nullable|numeric|min:0|max:50',
            // Karigar wastage as % of the net weight, or fixed grams of the piece's own purity (e.g. 0.260 g of 22K)
            'move_wastage_type' => 'nullable|in:pct,fixed',
            'move_wastage_g' => 'nullable|numeric|min:0',
            'move_labour' => 'nullable|numeric|min:0',
            'move_notes' => 'nullable|string|max:200',
            'move_item' => 'nullable|integer|min:0',
        ], [
            'move_weight.gt' => 'Enter the weight.',
            'move_purity.required' => 'Enter the purity % (e.g. 91.6, 75, 99.5).',
        ]);

        $isReceive = $data['type'] === 'receive';
        $stone = $isReceive ? (float) ($data['move_stone'] ?? 0) : 0.0;
        if ($stone >= (float) $data['move_weight']) {
            return back()->withInput()->withErrors(['move_stone' => 'Stone weight must be less than the gross weight.']);
        }
        $net = (float) $data['move_weight'] - $stone;
        $fine = round($net * (float) $data['move_purity'] / 100, 3);
        $fixedWastage = $isReceive && ($data['move_wastage_type'] ?? 'pct') === 'fixed';
        $wastageFine = !$isReceive ? 0.0 : ($fixedWastage
            ? round((float) ($data['move_wastage_g'] ?? 0) * (float) $data['move_purity'] / 100, 7)
            : round($net * (float) ($data['move_wastage'] ?? 0) / 100, 7));

        if ($data['type'] === 'return') {
            $held = $order->karigarBalanceFor($moveKarigar)[$data['move_metal']] ?? 0;
            if ($net * (float) $data['move_purity'] / 100 > $held + 0.0005) {
                return back()->withInput()->withErrors(['move_weight' => "Karigar holds only " . number_format($held, 3) . " g fine {$data['move_metal']} for this order."]);
            }
        }

        $move = $order->metalMoves()->create([
            'karigar_id' => $moveKarigar,
            'item_index' => $isReceive && isset($data['move_item']) && array_key_exists((int) $data['move_item'], $order->itemList()) ? (int) $data['move_item'] : null,
            'voucher_no' => ReceivableAllocator::nextNumber(CustomOrderMetalMove::class, 'voucher_no', strtoupper(['issue' => 'MI', 'return' => 'MR', 'receive' => 'PR'][$data['type']]) . '-' . date('Y') . '-'),
            'type' => $data['type'],
            'metal_type' => $data['move_metal'],
            'form' => $isReceive ? 'Finished piece' : ($data['move_form'] ?? null),
            'weight' => round((float) $data['move_weight'], 3),
            'stone_weight' => round($stone, 3),
            'purity_pct' => $data['move_purity'],
            'fine_weight' => $fine,
            'wastage_pct' => $isReceive && !$fixedWastage ? (float) ($data['move_wastage'] ?? 0) : 0,
            'wastage_fine' => $wastageFine,
            'labour_charge' => $isReceive ? (float) ($data['move_labour'] ?? 0) : 0,
            'notes' => $data['move_notes'] ?? null,
            'moved_at' => now(),
            'user_id' => Auth::id(),
        ]);

        // Ready only once every item is in; until then the order stays with the karigar
        $pending = $isReceive ? array_column($order->load('metalMoves')->itemsNotReceived(), 'name') : [];
        $status = !$order->isOpen() ? $order->status : match ($data['type']) {
            'issue' => in_array($order->status, ['pending_approval'], true) ? 'in_production' : $order->status,
            'receive' => $pending ? 'in_production' : 'ready',
            default => $order->status,
        };
        $order->update(['status' => $status]);

        AuditService::log('CustomOrder', 'metal_' . $data['type'], "{$move->voucher_no}: {$move->weight} g {$move->metal_type} @ {$move->purity_pct}% on {$order->order_no}", $order);

        return redirect($this->route('voucher', ['order' => $order->id, 'move' => $move->id, 'autoprint' => 1]))
            ->with('success', CustomOrderMetalMove::TYPES[$move->type] . " — {$move->voucher_no}." . ($pending ? ' Still to receive: ' . implode(', ', $pending) . '.' : ''));
    }

    public function voucher(int $order, int $move, Request $request)
    {
        $order = CustomOrder::with(['customer', 'karigar', 'metalMoves', 'samples'])->findOrFail($order);
        $move = $order->metalMoves->firstWhere('id', $move) ?? abort(404);
        $move->load('karigar');

        return view('orders.voucher', [
            'order' => $order,
            'move' => $move,
            'karigarTotal' => CustomOrder::karigarHoldings([$move->karigar_id], $move->id)[$move->karigar_id]['totals'][$move->metal_type] ?? 0.0,
            'autoprint' => $request->boolean('autoprint'),
            'backUrl' => $this->route('show', $order->id),
        ]);
    }

    /** A sample / model piece (e.g. a ring to copy) given to the karigar with this order. */
    public function giveSample(int $order, Request $request)
    {
        $order = CustomOrder::with('metalMoves')->findOrFail($order);
        abort_unless($order->isOpen(), 422, 'This order is closed.');
        $karigarIds = $order->karigarIds();
        if (!$karigarIds) {
            return back()->withErrors(['sample_description' => 'Assign a karigar first.']);
        }
        $sampleKarigar = (int) $request->input('sample_karigar_id', $order->karigar_id ?: $karigarIds[0]);
        if (!in_array($sampleKarigar, $karigarIds, true)) {
            return back()->withErrors(['sample_description' => 'Pick a karigar of this order.']);
        }
        $data = $request->validate([
            'sample_description' => 'required|string|max:150',
            'sample_weight' => 'nullable|numeric|gt:0',
            'sample_notes' => 'nullable|string|max:200',
        ], ['sample_description.required' => 'Say what the sample is (e.g. Sample ring).']);

        $sample = $order->samples()->create([
            'karigar_id' => $sampleKarigar,
            'description' => trim($data['sample_description']),
            'weight' => isset($data['sample_weight']) ? round((float) $data['sample_weight'], 3) : null,
            'notes' => $data['sample_notes'] ?? null,
            'given_at' => now(),
            'user_id' => Auth::id(),
        ]);
        $sample->load('karigar');
        AuditService::log('CustomOrder', 'sample_given', "Sample \"{$sample->description}\" given to {$sample->karigar?->name} for {$order->order_no}", $order);

        return redirect($this->route('show', $order->id) . '#karigar')->with('success', "Sample \"{$sample->description}\" given to {$sample->karigar?->name}.");
    }

    /** Sample back from the karigar (or undo: mark it as still with the karigar). */
    public function returnSample(int $order, int $sample, Request $request)
    {
        $order = CustomOrder::findOrFail($order);
        $sample = $order->samples()->findOrFail($sample);
        if ($request->boolean('undo')) {
            $sample->update(['returned_at' => null]);
        } else {
            $sample->update(['returned_at' => now()]);
        }
        AuditService::log('CustomOrder', 'sample_returned', "Sample \"{$sample->description}\" " . ($sample->returned_at ? 'back' : 'marked as still out') . " on {$order->order_no}", $order);

        return redirect($this->route('show', $order->id) . '#karigar')->with('success', $sample->returned_at ? "Sample \"{$sample->description}\" received back." : 'Marked as still with the karigar.');
    }

    public function destroySample(int $order, int $sample)
    {
        $order = CustomOrder::findOrFail($order);
        $sample = $order->samples()->findOrFail($sample);
        $sample->delete();

        return redirect($this->route('show', $order->id) . '#karigar')->with('success', 'Sample entry removed.');
    }

    /** Opens WhatsApp with the "order ready" message for the customer and notes when it was sent. */
    public function whatsappReady(int $order)
    {
        $order = CustomOrder::with(['customer', 'payments', 'branch'])->findOrFail($order);
        $number = $order->whatsappNumber();
        if (!$number) {
            return redirect($this->route('show', $order->id))->withErrors(['whatsapp' => 'The customer has no valid mobile number. Edit the order to add it.']);
        }
        $text = $order->readyMessage(...self::shopNameAndPhone($order));

        $order->forceFill(['ready_notified_at' => now()])->save();
        AuditService::log('CustomOrder', 'whatsapp_ready', "Ready message sent on WhatsApp for {$order->order_no}", $order);

        return redirect()->away('https://wa.me/' . $number . '?text=' . rawurlencode($text));
    }

    /** Opens WhatsApp to a karigar with the design and work details of their items. */
    public function whatsappKarigar(int $order, Request $request)
    {
        $order = CustomOrder::with(['branch', 'metalMoves', 'samples'])->findOrFail($order);
        abort_unless($order->isOpen(), 422, 'This order is closed.');
        $karigarId = (int) $request->query('karigar');
        abort_unless(in_array($karigarId, $order->karigarIds(), true), 404);

        $karigar = User::findOrFail($karigarId);
        $number = CustomOrder::toWhatsappNumber($karigar->phone);
        if (!$number) {
            return redirect($this->route('show', $order->id))->withErrors(['whatsapp' => "{$karigar->name} has no valid mobile number. Add it to the karigar first."]);
        }
        $text = $order->karigarMessage($karigar, ...self::shopNameAndPhone($order));
        AuditService::log('CustomOrder', 'whatsapp_karigar', "Work details of {$order->order_no} opened on WhatsApp for {$karigar->name}", $order);

        return redirect()->away('https://wa.me/' . $number . '?text=' . rawurlencode($text));
    }

    /** Opens WhatsApp with the thank you note for a delivered order and notes when it was sent. */
    public function whatsappThanks(int $order, Request $request)
    {
        // Same rule as the bill print: an order just billed without GST can be thanked from its print page
        $order = CustomOrder::withoutGlobalScope('gst_book')->with(['customer', 'branch'])->findOrFail($order);
        abort_unless(
            $this->private || $order->is_gst || in_array($order->invoice_id, $request->session()->get('quick_print_ids', []), true),
            404
        );
        abort_unless($order->status === 'delivered', 422, 'This order is not delivered yet.');

        $number = $order->whatsappNumber();
        if (!$number) {
            return redirect($this->route('show', $order->id))->withErrors(['whatsapp' => 'The customer has no valid mobile number. Add it to the customer first.']);
        }
        $text = $order->thankYouMessage(...self::shopNameAndPhone($order));

        $order->forceFill(['thanked_at' => now()])->save();
        if ($order->is_gst) {
            AuditService::log('CustomOrder', 'whatsapp_thanks', "Thank you note opened on WhatsApp for {$order->order_no}", $order);
        }

        return redirect()->away('https://wa.me/' . $number . '?text=' . rawurlencode($text));
    }

    /** [shop name, phone] signed under WhatsApp messages. */
    private static function shopNameAndPhone(CustomOrder $order): array
    {
        $branch = $order->branch ?? \App\Models\Branch::main();

        return [\App\Models\Setting::get('business_name') ?: ($branch->name ?? config('app.name')), $branch?->phone];
    }

    /** Piece handed over by the karigar goes to the hallmarking centre; prints the thermal hallmark slip. */
    public function sendToHallmark(int $order)
    {
        $order = CustomOrder::with('metalMoves')->findOrFail($order);
        abort_unless($order->isOpen(), 422, 'This order is closed.');
        if (!$order->pieceReceived()) {
            return back()->withErrors(['hallmark' => 'Receive the piece from the karigar first.']);
        }
        if ($pending = array_column($order->itemsNotReceived(), 'name')) {
            return back()->withErrors(['hallmark' => 'Receive all items first. Still to receive: ' . implode(', ', $pending) . '.']);
        }
        $order->update(['status' => 'at_hallmark', 'hallmark_sent_at' => now(), 'hallmark_back_at' => null]);
        AuditService::log('CustomOrder', 'hallmark_sent', "{$order->order_no} sent for hallmarking", $order);

        return redirect($this->route('hallmarkslip', ['order' => $order->id, 'autoprint' => 1]))
            ->with('success', "{$order->order_no} sent for hallmarking.");
    }

    /** Back from hallmarking, with the HUID if given. */
    public function hallmarkBack(int $order, Request $request)
    {
        $order = CustomOrder::findOrFail($order);
        abort_unless($order->isOpen() && $order->hallmark_sent_at, 422, 'This order is not at hallmarking.');
        $data = $request->validate(['huid' => ['nullable', 'regex:/^[A-Za-z0-9]{6}$/']], ['huid.regex' => 'HUID is 6 letters / numbers.']);
        $order->update(['status' => 'ready', 'hallmark_back_at' => now(), 'huid' => isset($data['huid']) ? strtoupper($data['huid']) : $order->huid]);
        AuditService::log('CustomOrder', 'hallmark_back', "{$order->order_no} back from hallmarking" . ($order->huid ? " (HUID {$order->huid})" : ''), $order);

        return redirect($this->route('show', $order->id) . '#hallmark')->with('success', "{$order->order_no} back from hallmarking — ready for delivery.");
    }

    /** Thermal slip that goes with the piece to the hallmarking centre: item, customer name and order number only. */
    public function hallmarkSlip(int $order, Request $request)
    {
        $order = CustomOrder::with(['customer', 'metalMoves'])->findOrFail($order);
        abort_unless($order->hallmark_sent_at || $order->status === 'at_hallmark', 404);

        return view('orders.hallmark_slip', [
            'order' => $order,
            'piece' => $order->pieceReceived(),
            'autoprint' => $request->boolean('autoprint'),
            'backUrl' => $this->route('show', $order->id),
        ]);
    }

    /** Undo a wrong metal entry (open orders only). */
    public function destroyMove(int $order, int $move)
    {
        $order = CustomOrder::with('metalMoves')->findOrFail($order);
        abort_unless($order->isOpen(), 422, 'This order is closed.');
        $move = $order->metalMoves->firstWhere('id', $move) ?? abort(404);
        $no = $move->voucher_no;
        $move->delete();
        // A receipt taken out: the piece is with the karigar again
        if ($move->type === 'receive' && $order->status === 'ready' && !$order->hallmark_sent_at && $order->load('metalMoves')->itemsNotReceived()) {
            $order->update(['status' => 'in_production']);
        }
        AuditService::log('CustomOrder', 'metal_delete', "Removed {$no} from {$order->order_no}", $order);

        return redirect($this->route('show', $order->id))->with('success', "{$no} removed.");
    }

    /** Every karigar with the fine metal they hold (orders visible in this panel) and their open work. */
    public function karigars()
    {
        $rows = $this->karigarRows();

        return view('orders.karigars', ['rows' => $rows, 'totals' => self::karigarTotals($rows), 'works' => self::KARIGAR_WORKS]);
    }

    /** Thermal slip: order weight and fine metal of one karigar (?karigar=), or of every karigar with work or a balance. */
    public function karigarsPrint(Request $request)
    {
        $id = $request->integer('karigar');
        $rows = $this->karigarRows()->filter(fn ($r) => $id
            ? $r['karigar']->id === $id
            : $r['work'] || abs($r['gold']) > 0.0005 || abs($r['silver']) > 0.0005)->values();
        abort_if($id && $rows->isEmpty(), 404);

        return view('orders.karigars_print', [
            'rows' => $rows,
            'one' => (bool) $id,
            'totals' => self::karigarTotals($rows),
            'autoprint' => $request->boolean('autoprint'),
            'backUrl' => $this->route('karigars'),
        ]);
    }

    /** Given and taken metal account of one karigar: A4 page to print or save as PDF, or ?download=1 for an Excel (CSV) file. */
    public function karigarLedger(int $karigar, Request $request)
    {
        $row = $this->karigarRows()->first(fn ($r) => $r['karigar']->id === $karigar) ?? abort(404);
        $data = $request->validate([
            'from' => 'nullable|date',
            'to' => 'nullable|date|after_or_equal:from',
        ], ['to.after_or_equal' => 'The end date must be after the start date.']);
        $from = !empty($data['from']) ? \Illuminate\Support\Carbon::parse($data['from']) : null;
        $to = !empty($data['to']) ? \Illuminate\Support\Carbon::parse($data['to']) : null;
        $ledger = \App\Services\KarigarLedger::build($karigar, $from, $to);
        // Orders in hand are as of now, so they only belong on a ledger that runs up to today
        $current = !$to || $to->toDateString() >= now()->toDateString();

        if ($request->boolean('download')) {
            return $this->karigarLedgerCsv($row, $ledger, $from, $to, $current);
        }

        return view('orders.karigar_ledger', [
            'row' => $row,
            'karigar' => $row['karigar'],
            'ledger' => $ledger,
            'from' => $from,
            'to' => $to,
            'current' => $current,
            'backUrl' => $this->route('karigars'),
        ]);
    }

    private function karigarLedgerCsv(array $row, array $ledger, $from, $to, bool $current)
    {
        $g = fn ($v) => number_format((float) $v, 3, '.', '');
        // Typed text can't start a formula when the file is opened in Excel
        $t = fn ($v) => preg_match('/^[=+\-@\t\r]/', (string) $v) ? "'" . $v : (string) $v;
        $k = $row['karigar'];
        $lines = [
            ['Karigar metal ledger'],
            ['Karigar', $t($k->name)],
            ['Mobile', $t($k->phone)],
            ['Period', ($from ? $from->format('d-m-Y') : 'Beginning') . ' to ' . ($to ?? now())->format('d-m-Y')],
        ];
        foreach ($ledger as $metal => $s) {
            array_push($lines, [], [strtoupper($metal)],
                ['Date', 'Voucher', 'Order', 'Details', 'Weight (g)', 'Purity %', 'Given fine (g)', 'Taken fine (g)', 'Wastage fine (g)', 'Balance fine (g)'],
                ['', '', '', 'Opening balance', '', '', '', '', '', $g($s['opening'])]);
            foreach ($s['rows'] as $r) {
                $m = $r['move'];
                $lines[] = [$m->moved_at->format('d-m-Y'), $m->voucher_no, $m->order->order_no, $t($r['details']), $g($m->weight), (float) $m->purity_pct,
                    $r['given'] > 0 ? $g($r['given']) : '', $r['taken'] > 0 ? $g($r['taken']) : '', $r['wastage'] > 0 ? $g($r['wastage']) : '', $g($r['balance'])];
            }
            $lines[] = ['', '', '', 'Total', '', '', $g($s['given']), $g($s['taken']), $g($s['wastage']), $g($s['closing'])];
            if ($current) {
                $give = $row['give'][$metal];
                $lines[] = ['', '', '', 'Fine needed for orders in hand', '', '', '', '', '', $g($row['totals'][$metal]['fine'])];
                $lines[] = ['', '', '', $give < 0 ? 'Extra metal with karigar' : 'Actual fine to give', '', '', '', '', '', $g(abs($give))];
            }
        }
        $lines[] = [];
        $lines[] = ['Balance: plus = our metal with karigar, minus = metal owed to karigar.'];

        return response()->streamDownload(function () use ($lines) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\u{FEFF}");
            foreach ($lines as $line) {
                fputcsv($out, $line, ',', '"', '');
            }
            fclose($out);
        }, 'karigar-ledger-' . (Str::slug($k->name) ?: $k->id) . '-' . ($to ?? now())->format('d-m-Y') . '.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    /** All karigars together, per metal. What they hold and what we owe are kept apart, not netted. */
    private static function karigarTotals($rows): array
    {
        $out = [];
        foreach (['Gold', 'Silver'] as $mt) {
            $bal = $rows->pluck(strtolower($mt));
            $out[$mt] = [
                'count' => $rows->flatMap(fn ($r) => $r['work'])->filter(fn ($w) => $w['order']->metal_type === $mt)->unique(fn ($w) => $w['order']->id)->count(),
                'weight' => $rows->sum(fn ($r) => $r['totals'][$mt]['weight']),
                'fine' => $rows->sum(fn ($r) => $r['totals'][$mt]['fine']),
                'with' => $bal->filter(fn ($v) => $v > 0)->sum(),
                'give' => abs($bal->filter(fn ($v) => $v < 0)->sum()),
                'toGive' => $rows->sum(fn ($r) => max(0, $r['give'][$mt])),
                'extra' => $rows->sum(fn ($r) => max(0, -$r['give'][$mt])),
            ];
        }

        return $out;
    }

    private function karigarRows()
    {
        $karigars = User::where('role', 'artisan')->orderBy('name')->get(['id', 'name', 'phone', 'specialization']);
        $samplesOut = \App\Models\CustomOrderSample::with('order')->whereNull('returned_at')->whereNotNull('karigar_id')
            ->whereHas('order')->get()->groupBy('karigar_id');
        // An order with several karigars (one per item) is listed under each of them
        $orders = collect();
        CustomOrder::with(['customer', 'metalMoves'])
            ->where(fn ($q) => $q->whereNotNull('karigar_id')->orWhereNotNull('items'))
            ->where(fn ($q) => $q->whereNotIn('status', ['delivered', 'cancelled'])->orWhereHas('metalMoves'))
            ->latest('id')->get()
            ->each(function ($o) use ($orders) {
                foreach ($o->karigarIds() as $kid) {
                    $orders->put($kid, $orders->get($kid, collect())->push($o));
                }
            });

        return $karigars->map(function ($k) use ($orders, $samplesOut) {
            $list = $orders->get($k->id, collect());
            $moves = [];
            $labour = 0.0;
            $work = $balances = [];
            $totals = array_fill_keys(['Gold', 'Silver'], ['count' => 0, 'weight' => 0.0, 'fine' => 0.0, 'unweighed' => 0]);
            foreach ($list as $o) {
                if ($items = $o->itemsBeingMadeBy($k->id)) {
                    $weight = array_sum(array_map(fn ($it) => (float) ($it['weight'] ?? 0), $items));
                    if ($weight <= 0 && count($items) === count($o->itemList())) {
                        $weight = (float) $o->estimated_weight; // only the whole order's weight was entered
                    }
                    $fine = $weight * $o->orderPurityPct() / 100;
                    $work[] = ['order' => $o, 'names' => implode(', ', array_column($items, 'name')), 'weight' => $weight, 'fine' => $fine];
                    if (isset($totals[$o->metal_type])) {
                        $totals[$o->metal_type]['count']++;
                        $totals[$o->metal_type]['weight'] += $weight;
                        $totals[$o->metal_type]['fine'] += $fine;
                        $totals[$o->metal_type]['unweighed'] += $weight > 0 ? 0 : 1;
                    }
                }
                foreach ($o->karigarBalanceFor($k->id) as $mt => $v) {
                    if ($v != 0) {
                        $balances[] = ['order' => $o, 'metal' => $mt, 'fine' => $v];
                    }
                }
                foreach ($o->metalMoves->where('karigar_id', $k->id) as $m) {
                    $moves[] = $m;
                    $labour += (float) $m->labour_charge;
                }
            }
            $bal = CustomOrder::fineBalances($moves) + ['Gold' => 0.0, 'Silver' => 0.0];
            // Metal the orders in hand need, less what the karigar already holds (or plus what we owe): minus = extra with karigar
            $give = [];
            foreach (['Gold', 'Silver'] as $mt) {
                $v = $totals[$mt]['fine'] - $bal[$mt];
                $give[$mt] = abs($v) <= 0.0005 ? 0.0 : $v;
            }
            return [
                'karigar' => $k,
                'give' => $give,
                'gold' => $bal['Gold'],
                'silver' => $bal['Silver'],
                'labour' => round($labour, 2),
                'work' => $work,
                'totals' => $totals,
                'balances' => $balances,
                'open' => $list->filter->isOpen()->values(),
                // Delivered orders where metal is still to be settled with this karigar
                'settle' => $list->reject->isOpen()->filter(fn ($o) => abs(array_sum($o->karigarBalanceFor($k->id))) > 0.0005)->values(),
                'samples' => $samplesOut->get($k->id, collect()),
            ];
        });
    }

    /** Suggestions for a karigar's line of work (any text may be typed). */
    public const KARIGAR_WORKS = ['Gold ornaments', 'Silver ornaments', 'Silver articles', 'Stone setting', 'Casting', 'Chain making',
        'Bangles', 'Polishing', 'Engraving', 'Enamel / Meena', 'Antique / Temple jewellery', 'Repairs'];

    /** A karigar is a user with role artisan who never signs in; only name, mobile and work are needed. */
    public static function createKarigar(string $name, ?string $phone, ?string $work, ?int $branchId = null): User
    {
        return User::create([
            'branch_id' => $branchId ?? Auth::user()?->branch_id ?? Branch::main()?->id,
            'name' => trim($name),
            'phone' => ($phone = trim((string) $phone)) !== '' ? $phone : null,
            'specialization' => ($work = trim((string) $work)) !== '' ? $work : null,
            'email' => 'karigar-' . Str::lower(Str::random(10)) . '@karigar.local',
            'password' => Hash::make(Str::random(40)),
            'role' => 'artisan',
        ]);
    }

    private function karigarRules(?int $ignoreId = null): array
    {
        return [
            'name' => 'required|string|max:120',
            'phone' => ['required', 'regex:/^[6-9]\d{9}$/', Rule::unique('users', 'phone')->where('role', 'artisan')->ignore($ignoreId)],
            'specialization' => 'nullable|string|max:120',
        ];
    }

    private const KARIGAR_MESSAGES = [
        'name.required' => 'Enter the karigar\'s name.',
        'phone.required' => 'Enter the karigar\'s mobile number.',
        'phone.regex' => 'Enter a 10-digit mobile number.',
        'phone.unique' => 'A karigar with this mobile number is already added.',
    ];

    public function storeKarigar(Request $request)
    {
        $data = $request->validateWithBag('karigar', $this->karigarRules(), self::KARIGAR_MESSAGES);
        $k = self::createKarigar($data['name'], $data['phone'], $data['specialization'] ?? null);
        AuditService::log('Orders', 'add_karigar', "Karigar {$k->name} ({$k->phone}) added");

        return back()->with('success', "Karigar {$k->name} added.");
    }

    public function updateKarigar(int $karigar, Request $request)
    {
        $k = User::where('role', 'artisan')->findOrFail($karigar);
        $data = $request->validateWithBag('karigar' . $k->id, $this->karigarRules($k->id), self::KARIGAR_MESSAGES);
        $k->update(['name' => trim($data['name']), 'phone' => $data['phone'], 'specialization' => trim((string) ($data['specialization'] ?? '')) ?: null]);

        return back()->with('success', "Karigar {$k->name} updated.");
    }

    private function addPayment(CustomOrder $order, float $amount, string $method, ?string $reference, ?array $oldMetal = null, ?\DateTimeInterface $paidAt = null): CustomOrderPayment
    {
        $payment = $order->payments()->create(array_intersect_key((array) $oldMetal, array_flip(['metal_type', 'gross_weight', 'purity_pct', 'calc_pct', 'fine_weight', 'metal_rate'])) + [
            'receipt_no' => ReceivableAllocator::nextNumber(CustomOrderPayment::class, 'receipt_no', 'OA-' . date('Y') . '-'),
            'amount' => round($amount, 2),
            'method' => $method,
            'reference' => $reference,
            'paid_at' => $paidAt ?? now(),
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
