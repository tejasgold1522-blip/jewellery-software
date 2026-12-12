<?php

namespace App\Http\Controllers;

use App\Models\BullionEntry;
use App\Models\Customer;
use App\Models\MetalRate;
use App\Services\AuditService;
use App\Services\ReceivableAllocator;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class BullionController extends Controller
{
    /** Private panel (non-GST login): both books, route names under nongst.bullion.* */
    private bool $private;

    public function __construct()
    {
        $this->private = BullionEntry::showingAllBooks();
        view()->share([
            'privateBooks' => $this->private,
            'rp' => $this->private ? 'nongst.bullion.' : 'bullion.',
            'bullionLayout' => $this->private ? 'nongst.layout' : 'layouts.app',
        ]);
    }

    private function route(string $name, $params = []): string
    {
        return route(($this->private ? 'nongst.bullion.' : 'bullion.') . $name, $params);
    }

    /** Every bullion deal is non-GST: all entries go to the private (non-GST) book. */
    private function isGstBook(Request $request): bool
    {
        return false;
    }

    private static function prefix(bool $isGst, string $gst, string $nonGst): string
    {
        return ($isGst ? $gst : $nonGst) . date('Y') . '-';
    }

    public function index(Request $request)
    {
        $customers = Customer::orderBy('name')->get(['id', 'name', 'phone']);
        $rates = [
            'Gold' => MetalRate::latestRate('Gold', '24K'),
            'Silver' => MetalRate::latestRate('Silver', '999'),
        ];

        if (!$this->private) {
            // Main app: billing only. No transactions, balances or party positions are shown here.
            return view('bullion.index', [
                'customers' => $customers, 'rates' => $rates, 'live' => collect(),
                'balances' => collect(), 'recent' => collect(), 'totals' => [], 'from' => null, 'to' => null,
            ]);
        }

        [$from, $to] = $this->period($request);

        $balances = $this->partyBalances($from, $to);
        $totals = [
            'receivable' => $balances->where('close_cash', '>', 0)->sum('close_cash'),
            'payable' => -$balances->where('close_cash', '<', 0)->sum('close_cash'),
            'gold_collect' => $balances->where('close_gold', '>', 0)->sum('close_gold'),
            'gold_give' => -$balances->where('close_gold', '<', 0)->sum('close_gold'),
            'silver_collect' => $balances->where('close_silver', '>', 0)->sum('close_silver'),
            'silver_give' => -$balances->where('close_silver', '<', 0)->sum('close_silver'),
        ];

        $recent = BullionEntry::with('customer')->latest('entry_date')->latest('id')->take(40)->get();

        // Current position of every party, for the live card next to the party picker.
        $live = BullionEntry::selectRaw("customer_id, SUM(cash_delta) as cash,
                SUM(CASE WHEN metal = 'Gold' THEN metal_delta ELSE 0 END) as gold,
                SUM(CASE WHEN metal = 'Silver' THEN metal_delta ELSE 0 END) as silver")
            ->groupBy('customer_id')->get()
            ->mapWithKeys(fn ($r) => [$r->customer_id => [
                'cash' => round((float) $r->cash, 2), 'gold' => round((float) $r->gold, 3), 'silver' => round((float) $r->silver, 3),
            ]]);

        return view('bullion.index', compact('balances', 'totals', 'recent', 'customers', 'rates', 'from', 'to', 'live'));
    }

    /** Quick-add a bullion party straight from the desk; it comes back pre-selected. */
    public function storeParty(Request $request)
    {
        $data = $request->validate([
            'party_name' => 'required|string|max:120',
            'party_phone' => 'required|string|max:30|unique:customers,phone',
        ], [
            'party_phone.unique' => 'A party with this mobile number already exists. Pick it from the list.',
        ]);

        $customer = DB::transaction(function () use ($data) {
            $next = (Customer::max('id') ?? 0) + 1;
            return Customer::create([
                'customer_code' => 'CUST-' . str_pad($next, 4, '0', STR_PAD_LEFT),
                'name' => trim($data['party_name']),
                'phone' => trim($data['party_phone']),
            ]);
        });

        return redirect($this->route('index'))
            ->with('success', "Party {$customer->name} added.")
            ->with('new_party_id', $customer->id);
    }

    /** 80mm slip for one voucher, with the party's balance right after it. */
    public function printEntry(int $entry, Request $request)
    {
        // A non-GST slip saved from the main desk is printable once, in the session that saved it
        $allBooks = $this->private || in_array($entry, $request->session()->get('bullion_print_ids', []), true);
        $query = fn () => $allBooks ? BullionEntry::withoutGlobalScope('gst_book') : BullionEntry::query();
        $entry = $query()->findOrFail($entry);

        $entries = $entry->voucher_no
            ? $query()->where('voucher_no', $entry->voucher_no)->orderBy('id')->get()
            : collect([$entry]);
        $lastId = $entries->max('id');
        $date = $entry->entry_date->toDateString();

        $after = $query()->where('customer_id', $entry->customer_id)
            ->where(fn ($q) => $q->whereDate('entry_date', '<', $date)
                ->orWhere(fn ($q) => $q->whereDate('entry_date', $date)->where('id', '<=', $lastId)))
            ->selectRaw("COALESCE(SUM(cash_delta),0) as cash,
                COALESCE(SUM(CASE WHEN metal = 'Gold' THEN metal_delta ELSE 0 END),0) as gold,
                COALESCE(SUM(CASE WHEN metal = 'Silver' THEN metal_delta ELSE 0 END),0) as silver")
            ->first();

        $balance = ['cash' => round((float) $after->cash, 2), 'gold' => round((float) $after->gold, 3), 'silver' => round((float) $after->silver, 3)];
        $effect = [
            'cash' => round((float) $entries->sum('cash_delta'), 2),
            'gold' => round((float) $entries->where('metal', 'Gold')->sum('metal_delta'), 3),
            'silver' => round((float) $entries->where('metal', 'Silver')->sum('metal_delta'), 3),
        ];
        $previous = [
            'cash' => round($balance['cash'] - $effect['cash'], 2),
            'gold' => round($balance['gold'] - $effect['gold'], 3),
            'silver' => round($balance['silver'] - $effect['silver'], 3),
        ];

        return view('bullion.print', [
            'mode' => 'voucher',
            'customer' => $entry->customer,
            'entries' => $entries,
            'previous' => $previous,
            'effect' => $effect,
            'balance' => $balance,
            'autoprint' => $request->boolean('autoprint'),
        ]);
    }

    public function party(Customer $customer, Request $request)
    {
        [$from, $to] = $this->period($request, true);

        $opening = BullionEntry::where('customer_id', $customer->id)->whereDate('entry_date', '<', $from)
            ->selectRaw("COALESCE(SUM(cash_delta),0) as cash,
                COALESCE(SUM(CASE WHEN metal = 'Gold' THEN metal_delta ELSE 0 END),0) as gold,
                COALESCE(SUM(CASE WHEN metal = 'Silver' THEN metal_delta ELSE 0 END),0) as silver")
            ->first();

        $cash = (float) $opening->cash;
        $gold = (float) $opening->gold;
        $silver = (float) $opening->silver;
        $openingRow = compact('cash', 'gold', 'silver');

        $entries = BullionEntry::where('customer_id', $customer->id)
            ->whereDate('entry_date', '>=', $from)->whereDate('entry_date', '<=', $to)
            ->orderBy('entry_date')->orderBy('id')->get()
            ->map(function ($e) use (&$cash, &$gold, &$silver) {
                $cash = round($cash + $e->cash_delta, 2);
                if ($e->metal === 'Gold') {
                    $gold = round($gold + $e->metal_delta, 3);
                } elseif ($e->metal === 'Silver') {
                    $silver = round($silver + $e->metal_delta, 3);
                }
                $e->run_cash = $cash;
                $e->run_gold = $gold;
                $e->run_silver = $silver;
                return $e;
            });

        $closing = compact('cash', 'gold', 'silver');

        if ($request->boolean('thermal')) {
            return view('bullion.print', [
                'mode' => 'statement',
                'customer' => $customer,
                'entries' => $entries,
                'openingRow' => $openingRow,
                'balance' => $closing,
                'from' => $from,
                'to' => $to,
                'autoprint' => $request->boolean('autoprint'),
            ]);
        }

        return view('bullion.party',compact('customer', 'entries', 'openingRow', 'closing', 'from', 'to'));
    }

    /**
     * Impure → pure exchange: the party hands over old / impure metal (weight × touch = fine) and
     * takes pure metal back. Whatever fine is not given back stays as metal due to the party;
     * extra pure given becomes metal due from them. Refining / labour charge goes to the money balance.
     */
    /** Rows of one exchange voucher (any book), oldest first; 404 when it is not an exchange. */
    private function exchangeRows(string $voucher)
    {
        $rows = BullionEntry::withoutGlobalScope('gst_book')->where('voucher_no', $voucher)->orderBy('id')->get();
        abort_unless($rows->contains('type', 'exchange_in'), 404);
        return $rows;
    }

    /** Private Books: change an exchange voucher (bars, pure metal, charges) — same number kept. */
    public function editExchange(string $voucher)
    {
        abort_unless($this->private, 404);
        $rows = $this->exchangeRows($voucher);
        $in = $rows->where('type', 'exchange_in')->values();
        $out = $rows->firstWhere('type', 'exchange_out');
        $mc = $rows->firstWhere('type', 'exchange_metal_charge');
        $paid = $rows->firstWhere('type', 'cash_receipt');
        $inFine = (float) $in->sum('fine_weight');
        $perKg = $mc ? ((preg_match('/^([\d.]+) g per kg/', (string) $mc->notes, $m) ? (float) $m[1] : ($inFine > 0 ? round($mc->fine_weight / $inFine * 1000, 3) : 0))) : 0;
        $firstNote = (string) ($in->first()->notes ?? '');
        $notes = trim(preg_replace('/^Bar 1( · )?/', '', $firstNote));

        return view('bullion.exchange_edit', [
            'voucher' => $voucher,
            'first' => $rows->first(),
            'customers' => Customer::orderBy('name')->get(['id', 'name', 'phone']),
            'form' => [
                'customer_id' => $rows->first()->customer_id,
                'entry_date' => $rows->first()->entry_date->toDateString(),
                'metal' => $in->first()->metal,
                'bars' => $in->map(fn ($e) => [
                    'gross' => (float) $e->gross_weight,
                    'purity' => (float) $e->purity_pct,
                    // keep a rounded fine only if it was rounded by hand
                    'fineEdit' => $e->calc_fine_weight !== null && abs($e->calc_fine_weight - $e->fine_weight) >= 0.0005 ? number_format((float) $e->fine_weight, 3, '.', '') : '',
                ])->all(),
                'pure_purity' => $out ? (float) $out->purity_pct : ($in->first()->metal === 'Gold' ? 99.5 : 99.9),
                // Blank when it was the automatic full value, so it follows bar changes
                'pure_weight' => !$out ? '0' : (abs((float) $out->gross_weight - round(($inFine - (float) optional($mc)->fine_weight) * 100 / (float) $out->purity_pct, 3)) < 0.0005
                    ? '' : number_format((float) $out->gross_weight, 3, '.', '')),
                'per_kg' => $perKg,
                'exchange_charge' => (float) optional($rows->firstWhere('type', 'exchange_charge'))->total_amount,
                'settled_now' => (float) optional($paid)->total_amount,
                'payment_method' => $paid->payment_method ?? 'cash',
                'reference_no' => $rows->first()->reference_no,
                'notes' => $notes,
            ],
        ]);
    }

    public function updateExchange(string $voucher, Request $request)
    {
        abort_unless($this->private, 404);
        $this->exchangeRows($voucher);
        return $this->storeExchange($request, $voucher);
    }

    private function storeExchange(Request $request, ?string $editVoucher = null)
    {
        // Several impure bars can come in one exchange; the old single-bar fields still work
        $bars = collect((array) $request->input('bars', []))
            ->filter(fn ($b) => is_array($b) && trim((string) ($b['gross_weight'] ?? '')) !== '')
            ->values();
        if ($bars->isEmpty() && trim((string) $request->input('gross_weight', '')) !== '') {
            $bars = collect([[
                'gross_weight' => $request->input('gross_weight'),
                'purity_pct' => $request->input('purity_pct'),
                'fine_override' => $request->input('fine_override'),
            ]]);
        }
        $request->merge(['bars' => $bars->all()]);

        $data = $request->validate([
            'customer_id' => 'required|exists:customers,id',
            'entry_date' => 'required|date',
            'metal' => ['required', Rule::in(['Gold', 'Silver'])],
            'bars' => 'required|array|min:1|max:50',
            'bars.*.gross_weight' => 'required|numeric|gt:0',
            'bars.*.purity_pct' => 'required|numeric|gt:0|max:100',
            'bars.*.fine_override' => 'nullable|numeric|gt:0|lte:bars.*.gross_weight',
            'pure_purity' => 'required|numeric|gt:0|max:100',
            'pure_weight' => 'nullable|numeric|min:0',
            'exchange_charge' => 'nullable|numeric|min:0',
            'metal_charge_per_kg' => 'nullable|numeric|min:0|max:500',
            'settled_now' => 'nullable|numeric|min:0',
            'payment_method' => 'nullable|string|max:30',
            'reference_no' => 'nullable|string|max:80',
            'notes' => 'nullable|string|max:500',
        ], [
            'bars.required' => 'Enter the weight of the impure metal received.',
            'bars.*.gross_weight.gt' => 'Enter the weight of each impure bar.',
            'bars.*.purity_pct.required' => 'Enter the touch / purity of each impure bar.',
            'bars.*.purity_pct.gt' => 'Enter the touch / purity of each impure bar.',
            'bars.*.fine_override.lte' => 'Fine weight cannot be more than the bar weight.',
        ]);

        // Exact fine is kept for the records; the counter may round the fine it credits (that is what prints)
        $lines = collect($data['bars'])->map(function ($b) {
            $gross = round((float) $b['gross_weight'], 3);
            $purity = (float) $b['purity_pct'];
            $calc = round($gross * $purity / 100, 4);
            $fine = ($b['fine_override'] ?? null) !== null && $b['fine_override'] !== '' ? round((float) $b['fine_override'], 3) : round($calc, 3);
            return compact('gross', 'purity', 'calc', 'fine');
        });
        $inGross = round($lines->sum('gross'), 3);
        $inFine = round($lines->sum('fine'), 3);
        // Metal charge: grams kept per kg of fine exchanged (e.g. 13 g / kg), taken off the metal given back
        $perKg = (float) ($data['metal_charge_per_kg'] ?? 0);
        $metalCharge = round($inFine / 1000 * $perKg, 3);
        $outPurity = (float) $data['pure_purity'];
        $outGross = ($data['pure_weight'] ?? '') === '' || $data['pure_weight'] === null
            ? round(($inFine - $metalCharge) * 100 / $outPurity, 3)
            : round((float) $data['pure_weight'], 3);
        $outFine = round($outGross * $outPurity / 100, 3);
        $charge = round((float) ($data['exchange_charge'] ?? 0), 2);
        $settled = round((float) ($data['settled_now'] ?? 0), 2);

        $isGst = $this->isGstBook($request);
        $old = $editVoucher ? BullionEntry::withoutGlobalScope('gst_book')->where('voucher_no', $editVoucher)->orderBy('id')->first() : null;
        $voucher = $editVoucher ?? ReceivableAllocator::nextNumber(BullionEntry::class, 'voucher_no', self::prefix($isGst, 'BUL-', 'NBL-'));
        $common = [
            'voucher_no' => $voucher,
            'is_gst' => $isGst,
            'customer_id' => $data['customer_id'],
            'branch_id' => $old ? $old->branch_id : Auth::user()?->branch_id,
            'entry_date' => $data['entry_date'],
            'reference_no' => $data['reference_no'] ?? null,
            'created_by' => $old ? $old->created_by : Auth::id(),
        ];

        DB::transaction(function () use ($common, $data, $lines, $inFine, $perKg, $metalCharge, $outGross, $outPurity, $outFine, $charge, $settled, $editVoucher) {
            if ($editVoucher) {
                // Editing: the voucher's old lines are replaced by the new ones, same number
                BullionEntry::withoutGlobalScope('gst_book')->where('voucher_no', $editVoucher)->delete();
            }
            $many = $lines->count() > 1;
            foreach ($lines as $i => $l) {
                $note = trim(($many ? 'Bar ' . ($i + 1) : '') . ($i === 0 && !empty($data['notes']) ? ($many ? ' · ' : '') . $data['notes'] : ''));
                BullionEntry::create($common + [
                    'type' => 'exchange_in', 'metal' => $data['metal'], 'gross_weight' => $l['gross'], 'purity_pct' => $l['purity'],
                    'fine_weight' => $l['fine'], 'calc_fine_weight' => $l['calc'], 'metal_delta' => -$l['fine'], 'notes' => $note !== '' ? $note : null,
                ]);
            }
            if ($metalCharge > 0) {
                $kg = rtrim(rtrim(number_format($perKg, 3), '0'), '.');
                BullionEntry::create($common + [
                    'type' => 'exchange_metal_charge', 'metal' => $data['metal'], 'gross_weight' => $metalCharge, 'purity_pct' => 100,
                    'fine_weight' => $metalCharge, 'metal_delta' => $metalCharge,
                    'notes' => "{$kg} g per kg on " . number_format($inFine, 3) . ' g fine',
                ]);
            }
            if ($outFine > 0) {
                BullionEntry::create($common + [
                    'type' => 'exchange_out', 'metal' => $data['metal'], 'gross_weight' => $outGross, 'purity_pct' => $outPurity,
                    'fine_weight' => $outFine, 'metal_delta' => $outFine,
                ]);
            }
            if ($charge > 0) {
                BullionEntry::create($common + ['type' => 'exchange_charge', 'total_amount' => $charge, 'cash_delta' => $charge]);
            }
            if ($settled > 0) {
                BullionEntry::create($common + [
                    'type' => 'cash_receipt', 'total_amount' => $settled, 'cash_delta' => -$settled,
                    'payment_method' => $data['payment_method'] ?? 'cash', 'notes' => 'Received against exchange',
                ]);
            }
        });

        AuditService::log('Bullion', $editVoucher ? 'exchange_edit' : 'exchange', "Bullion {$voucher}" . ($editVoucher ? ' edited' : '') . ": {$data['metal']} impure " . $lines->count() . " bar(s) {$inGross}g (fine {$inFine}g) exchanged for {$outGross}g @ {$outPurity}%");

        if ($request->boolean('print_slip')) {
            // Saved in the non-GST book, so look past the main-app filter; this session may print it once
            $first = BullionEntry::withoutGlobalScope('gst_book')->where('voucher_no', $voucher)->orderBy('id')->firstOrFail();
            if (!$this->private) {
                $request->session()->push('bullion_print_ids', $first->id);
            }
            return redirect($this->route('print', ['entry' => $first->id, 'autoprint' => 1]));
        }
        if ($editVoucher) {
            return redirect($this->route('party', $data['customer_id']))->with('success', "Exchange voucher {$voucher} updated.");
        }
        return back()->with('success', "Exchange voucher {$voucher} saved.");
    }

    public function store(Request $request)
    {
        if ($request->input('type') === 'exchange') {
            return $this->storeExchange($request);
        }

        $data = $request->validate([
            'customer_id' => 'required|exists:customers,id',
            'entry_date' => 'required|date',
            'type' => ['required', Rule::in(array_diff(array_keys(BullionEntry::TYPES), ['opening']))],
            'metal' => ['required_if:type,' . implode(',', BullionEntry::METAL_TYPES), 'nullable', Rule::in(['Gold', 'Silver'])],
            'gross_weight' => 'nullable|numeric|min:0',
            'purity_pct' => 'nullable|numeric|min:0|max:100',
            'rate' => 'nullable|numeric|min:0',
            'gst_rate' => 'nullable|numeric|min:0|max:28',
            'amount' => 'nullable|numeric|min:0',
            'settled_now' => 'nullable|numeric|min:0',
            'payment_method' => 'nullable|string|max:30',
            'reference_no' => 'nullable|string|max:80',
            'notes' => 'nullable|string|max:500',
        ]);

        $type = $data['type'];
        $isMetal = in_array($type, BullionEntry::METAL_TYPES, true);
        $isPriced = in_array($type, BullionEntry::PRICED_TYPES, true);

        $gross = $isMetal ? round((float) ($data['gross_weight'] ?? 0), 3) : 0;
        $purity = $isMetal ? (float) ($data['purity_pct'] ?? 99.9) : 0;
        $fine = round($gross * $purity / 100, 3);
        $rate = $isPriced ? (float) ($data['rate'] ?? 0) : 0;
        $metalAmount = round($fine * $rate, 2);
        $gstRate = 0.0; // bullion is always non-GST
        $gstAmount = round($metalAmount * $gstRate / 100, 2);
        $total = $isPriced ? round($metalAmount + $gstAmount, 2) : round((float) ($data['amount'] ?? 0), 2);

        if ($isMetal && $fine <= 0) {
            return back()->withErrors(['gross_weight' => 'Enter the metal weight and purity.'])->withInput();
        }
        if ($isPriced && $rate <= 0) {
            return back()->withErrors(['rate' => 'Enter the rate (₹ per gram fine) being fixed.'])->withInput();
        }
        if (!$isMetal && $total <= 0) {
            return back()->withErrors(['amount' => 'Enter the amount.'])->withInput();
        }

        [$cashDelta, $metalDelta] = match ($type) {
            'sale_fixed' => [$total, 0],              // metal delivered and priced: party owes money
            'metal_issue' => [0, $fine],              // metal given, price open: party owes metal
            'metal_delivery' => [0, $fine],           // handing over metal already booked/paid: clears metal we owe
            'rate_fix_sale' => [$total, -$fine],      // price booked: metal debt → money debt (or we now owe delivery)
            'purchase_fixed' => [-$total, 0],         // we received metal and priced it: we owe money
            'metal_receipt' => [0, -$fine],           // party gave metal, price open: we owe metal
            'rate_fix_purchase' => [-$total, $fine],  // priced the metal we hold: our metal debt → money debt
            'cash_receipt' => [-$total, 0],
            'cash_payment' => [$total, 0],
        };

        $isGst = false; // private non-GST book only
        $voucher = ReceivableAllocator::nextNumber(BullionEntry::class, 'voucher_no', self::prefix($isGst, 'BUL-', 'NBL-'));

        DB::transaction(function () use ($data, $type, $isMetal, $gross, $purity, $fine, $rate, $metalAmount, $gstRate, $gstAmount, $total, $cashDelta, $metalDelta, $voucher, $isPriced, $isGst) {
            $common = [
                'voucher_no' => $voucher,
                'is_gst' => $isGst,
                'customer_id' => $data['customer_id'],
                'branch_id' => Auth::user()?->branch_id,
                'entry_date' => $data['entry_date'],
                'reference_no' => $data['reference_no'] ?? null,
                'created_by' => Auth::id(),
            ];

            BullionEntry::create($common + [
                'type' => $type,
                'metal' => $isMetal ? $data['metal'] : null,
                'gross_weight' => $gross,
                'purity_pct' => $purity,
                'fine_weight' => $fine,
                'rate' => $rate,
                'metal_amount' => $metalAmount,
                'gst_rate' => $gstRate,
                'gst_amount' => $gstAmount,
                'total_amount' => $total,
                'cash_delta' => $cashDelta,
                'metal_delta' => $metalDelta,
                'payment_method' => $isMetal ? null : ($data['payment_method'] ?? 'cash'),
                'notes' => $data['notes'] ?? null,
            ]);

            // Money received / paid along with a priced deal (advance on booking, cash on sale…)
            $settled = round((float) ($data['settled_now'] ?? 0), 2);
            if ($isPriced && $settled > 0) {
                $isSale = in_array($type, ['sale_fixed', 'rate_fix_sale'], true);
                BullionEntry::create($common + [
                    'type' => $isSale ? 'cash_receipt' : 'cash_payment',
                    'total_amount' => $settled,
                    'cash_delta' => $isSale ? -$settled : $settled,
                    'payment_method' => $data['payment_method'] ?? 'cash',
                    'notes' => ($isSale ? 'Received' : 'Paid') . " against {$voucher}",
                ]);
            }
        });

        AuditService::log('Bullion', $type, "Bullion {$voucher}: " . BullionEntry::TYPES[$type]);

        $movedToPrivate = !$isGst && !$this->private;
        if ($request->boolean('print_slip')) {
            $first = BullionEntry::withoutGlobalScope('gst_book')->where('voucher_no', $voucher)->orderBy('id')->first();
            if ($movedToPrivate) {
                // Hidden from the main desk; only this session may print the slip it just made
                $request->session()->push('bullion_print_ids', $first->id);
            }
            return redirect($this->route('print', ['entry' => $first->id, 'autoprint' => 1]));
        }
        return back()->with('success', $movedToPrivate
            ? "Bullion voucher {$voucher} saved."
            : "Bullion voucher {$voucher} saved.");
    }

    public function storeOpening(Request $request)
    {
        $data = $request->validate([
            'customer_id' => 'required|exists:customers,id',
            'entry_date' => 'required|date',
            'cash_amount' => 'nullable|numeric|min:0',
            'cash_side' => 'required|in:receivable,payable',
            'gold_fine' => 'nullable|numeric|min:0',
            'gold_side' => 'required|in:collect,give',
            'silver_fine' => 'nullable|numeric|min:0',
            'silver_side' => 'required|in:collect,give',
        ]);

        $isGst = $this->isGstBook($request);
        $voucher = ReceivableAllocator::nextNumber(BullionEntry::class, 'voucher_no', self::prefix($isGst, 'BOP-', 'NOP-'));
        $common = [
            'voucher_no' => $voucher,
            'is_gst' => $isGst,
            'customer_id' => $data['customer_id'],
            'branch_id' => Auth::user()?->branch_id,
            'entry_date' => $data['entry_date'],
            'type' => 'opening',
            'created_by' => Auth::id(),
        ];

        $created = 0;
        DB::transaction(function () use ($data, $common, &$created) {
            if (($cash = round((float) ($data['cash_amount'] ?? 0), 2)) > 0) {
                BullionEntry::create($common + [
                    'total_amount' => $cash,
                    'cash_delta' => $data['cash_side'] === 'receivable' ? $cash : -$cash,
                    'notes' => 'Opening cash balance',
                ]);
                $created++;
            }
            foreach (['Gold' => 'gold', 'Silver' => 'silver'] as $metal => $key) {
                if (($fine = round((float) ($data["{$key}_fine"] ?? 0), 3)) > 0) {
                    BullionEntry::create($common + [
                        'metal' => $metal,
                        'fine_weight' => $fine,
                        'metal_delta' => $data["{$key}_side"] === 'collect' ? $fine : -$fine,
                        'notes' => "Opening {$metal} balance",
                    ]);
                    $created++;
                }
            }
        });

        if (!$created) {
            return back()->withErrors(['cash_amount' => 'Enter at least one opening amount or metal weight.']);
        }

        AuditService::log('Bullion', 'opening', "Opening balance {$voucher} recorded");
        return back()->with('success', "Opening balance {$voucher} recorded.");
    }

    /**
     * Private Books only: wipe one party's bullion entries (so their balances go to zero), after the
     * panel password and a backup file. The party itself is removed only if bullion was all they had —
     * deleting a customer would also take their bills, orders and schemes with it.
     */
    public function destroyParty(Customer $customer, Request $request)
    {
        abort_unless($this->private, 404);
        $request->validate([
            'confirm' => 'required|in:DELETE',
            'password' => 'required|string',
            'remove_party' => 'nullable|boolean',
        ], [
            'confirm.in' => 'Type DELETE in capital letters to confirm.',
            'confirm.required' => 'Type DELETE in capital letters to confirm.',
        ]);
        if (!\Illuminate\Support\Facades\Hash::check($request->password, Auth::guard('nongst')->user()->password)) {
            return back()->withErrors(['password' => 'Wrong panel password. Nothing was deleted.']);
        }

        $query = fn () => BullionEntry::withoutGlobalScope('gst_book')->where('customer_id', $customer->id);
        $count = $query()->count();
        $backup = null;
        if ($count) {
            $backup = app(NonGstDataController::class)->saveBackup('bullion', $customer->id);
            if (!$backup) {
                return back()->withErrors(['confirm' => 'Could not save the backup file, so nothing was deleted.']);
            }
        }

        $usedElsewhere = \App\Models\Invoice::allBooks()->where('customer_id', $customer->id)->exists()
            || \App\Models\CustomOrder::withoutGlobalScope('gst_book')->where('customer_id', $customer->id)->exists()
            || DB::table('customer_receipts')->where('customer_id', $customer->id)->exists()
            || DB::table('gold_schemes')->where('customer_id', $customer->id)->exists()
            || DB::table('repair_jobs')->where('customer_id', $customer->id)->exists()
            || DB::table('old_gold_purchases')->where('customer_id', $customer->id)->exists()
            || DB::table('sales_returns')->where('customer_id', $customer->id)->exists();
        $removeParty = $request->boolean('remove_party') && !$usedElsewhere;
        $name = $customer->name;

        DB::transaction(function () use ($query, $customer, $removeParty) {
            $query()->delete();
            if ($removeParty) {
                $customer->delete();
            }
        });

        AuditService::log('Bullion', 'delete_party', "Deleted {$count} bullion entries of {$name}" . ($removeParty ? ' and the party' : '') . ($backup ? "; backup {$backup}" : ''));

        $msg = "Deleted {$count} bullion entries of {$name}; their bullion balances are now zero." . ($backup ? " Backup: {$backup}." : '');
        if ($removeParty) {
            $msg .= ' The party was removed too.';
        } elseif ($request->boolean('remove_party')) {
            $msg .= ' The party was kept because they have bills, orders or other records.';
        }
        return redirect($this->route('index'))->with('success', $msg);
    }

    public function destroy(BullionEntry $entry)
    {
        $voucher = $entry->voucher_no;
        $entry->delete();
        AuditService::log('Bullion', 'delete', "Deleted bullion entry from {$voucher}");
        return back()->with('success', "Entry from {$voucher} deleted.");
    }

    private function period(Request $request, bool $wide = false): array
    {
        $from = $request->filled('from') ? Carbon::parse($request->from)->toDateString() : ($wide ? now()->startOfYear()->toDateString() : now()->startOfMonth()->toDateString());
        $to = $request->filled('to') ? Carbon::parse($request->to)->toDateString() : now()->toDateString();
        return [$from, $to];
    }

    /** Opening (before $from), movement within the period, and closing (up to $to) per party. */
    private function partyBalances(string $from, string $to)
    {
        return BullionEntry::with('customer:id,name,phone')
            ->whereDate('entry_date', '<=', $to)
            ->selectRaw("customer_id,
                SUM(CASE WHEN entry_date < ? THEN cash_delta ELSE 0 END) as open_cash,
                SUM(CASE WHEN entry_date >= ? AND cash_delta > 0 THEN cash_delta ELSE 0 END) as period_debit,
                SUM(CASE WHEN entry_date >= ? AND cash_delta < 0 THEN -cash_delta ELSE 0 END) as period_credit,
                SUM(cash_delta) as close_cash,
                SUM(CASE WHEN metal = 'Gold' AND entry_date < ? THEN metal_delta ELSE 0 END) as open_gold,
                SUM(CASE WHEN metal = 'Gold' THEN metal_delta ELSE 0 END) as close_gold,
                SUM(CASE WHEN metal = 'Silver' AND entry_date < ? THEN metal_delta ELSE 0 END) as open_silver,
                SUM(CASE WHEN metal = 'Silver' THEN metal_delta ELSE 0 END) as close_silver", [$from, $from, $from, $from, $from])
            ->groupBy('customer_id')
            ->get()
            ->map(function ($row) {
                foreach (['open_cash', 'period_debit', 'period_credit', 'close_cash'] as $k) {
                    $row->{$k} = round((float) $row->{$k}, 2);
                }
                foreach (['open_gold', 'close_gold', 'open_silver', 'close_silver'] as $k) {
                    $row->{$k} = round((float) $row->{$k}, 3);
                }
                return $row;
            })
            ->sortByDesc(fn ($r) => abs($r->close_cash))
            ->values();
    }
}
