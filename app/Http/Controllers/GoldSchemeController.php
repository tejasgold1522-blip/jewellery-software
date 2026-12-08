<?php

namespace App\Http\Controllers;

use App\Models\Branch;
use App\Models\Customer;
use App\Models\GoldScheme;
use App\Models\SchemeInstallment;
use App\Services\AuditService;
use App\Services\ReceivableAllocator;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Monthly savings schemes. Each member gets a card with a barcode of the scheme number;
 * scanning it opens the scheme, one click collects the next instalment and prints a
 * thermal receipt (received, total paid, remaining, maturity date).
 */
class GoldSchemeController extends Controller
{
    public const METHODS = ['cash' => 'Cash', 'upi' => 'UPI', 'card' => 'Card', 'bank_transfer' => 'Bank'];

    public function index(Request $request)
    {
        $q = trim((string) $request->query('q', ''));
        $schemes = GoldScheme::with(['customer', 'branch', 'installments'])
            ->when($q !== '', fn ($query) => $query->where(fn ($w) => $w
                ->where('scheme_no', 'like', "%{$q}%")
                ->orWhereHas('customer', fn ($c) => $c->where('phone', 'like', "%{$q}%")->orWhere('name', 'like', "%{$q}%"))))
            ->latest()->get();
        $customers = Customer::orderBy('name')->get();
        $branches = Branch::where('is_active', true)->get();

        return view('schemes.index', compact('schemes', 'customers', 'branches', 'q'));
    }

    /** Barcode scanner / search box: one match opens it, several are listed. */
    public function scan(Request $request)
    {
        $code = strtoupper(trim((string) $request->query('code', '')));
        if ($code === '') {
            return redirect()->route('schemes.index');
        }

        $exact = GoldScheme::where('scheme_no', $code)->first();
        if ($exact) {
            return redirect()->route('schemes.show', $exact);
        }

        $matches = GoldScheme::whereHas('customer', fn ($c) => $c->where('phone', $code))->get();
        if ($matches->count() === 1) {
            return redirect()->route('schemes.show', $matches->first());
        }

        return redirect()->route('schemes.index', ['q' => $code])
            ->with($matches->isEmpty() ? 'error' : 'info', $matches->isEmpty() ? "No scheme found for \"{$code}\"." : 'Several schemes match — pick one.');
    }

    public function show(GoldScheme $scheme)
    {
        $scheme->load(['customer', 'branch', 'installments']);

        return view('schemes.show', ['scheme' => $scheme, 'methods' => self::METHODS]);
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'branch_id' => 'required|exists:branches,id',
            'customer_id' => 'nullable|required_without:new_customer_phone|exists:customers,id',
            'new_customer_name' => 'nullable|required_with:new_customer_phone|string|max:120',
            'new_customer_phone' => 'nullable|required_without:customer_id|string|max:20',
            'scheme_name' => 'required|string',
            'monthly_amount' => 'required|numeric|min:100',
            'duration_months' => 'required|integer|min:3|max:36',
            'bonus_amount' => 'nullable|numeric|min:0',
            'start_date' => 'required|date',
            'collect_first' => 'nullable|boolean',
            'method' => 'nullable|in:' . implode(',', array_keys(self::METHODS)),
        ], [
            'customer_id.required_without' => 'Pick a customer or enter a new customer\'s mobile.',
            'new_customer_name.required_with' => 'Enter the new customer\'s name.',
        ]);

        $scheme = DB::transaction(function () use ($data) {
            $customerId = $data['customer_id'] ?? null;
            if (!$customerId) {
                $phone = trim($data['new_customer_phone']);
                $customer = Customer::where('phone', $phone)->first() ?? Customer::create([
                    'customer_code' => 'CUST-' . str_pad((Customer::max('id') ?? 0) + 1, 4, '0', STR_PAD_LEFT),
                    'name' => trim($data['new_customer_name']),
                    'phone' => $phone,
                ]);
                $customerId = $customer->id;
            }

            $start = Carbon::parse($data['start_date']);
            $months = (int) $data['duration_months'];

            $scheme = GoldScheme::create([
                'branch_id' => $data['branch_id'],
                'customer_id' => $customerId,
                'scheme_name' => $data['scheme_name'],
                'monthly_amount' => $data['monthly_amount'],
                'duration_months' => $months,
                'start_date' => $start,
                'scheme_no' => ReceivableAllocator::nextNumber(GoldScheme::class, 'scheme_no', 'SCH-' . $start->format('Y') . '-'),
                'bonus_amount' => $data['bonus_amount'] ?? $data['monthly_amount'],
                'maturity_date' => (clone $start)->addMonths($months),
                'total_paid' => 0,
                'status' => 'active',
            ]);

            for ($i = 1; $i <= $months; $i++) {
                SchemeInstallment::create([
                    'gold_scheme_id' => $scheme->id,
                    'installment_no' => $i,
                    'amount' => $data['monthly_amount'],
                    'due_date' => (clone $start)->addMonths($i - 1),
                    'status' => 'pending',
                ]);
            }

            return $scheme;
        });

        AuditService::log('GoldScheme', 'enroll', "Enrolled scheme {$scheme->scheme_no}", $scheme);

        if ($request->boolean('collect_first')) {
            $first = $scheme->installments()->orderBy('installment_no')->first();
            $this->markPaid($first, $data['method'] ?? 'cash');
        }

        // Print the barcode sticker for the scheme book straight away
        return redirect()->route('schemes.label', ['scheme' => $scheme, 'autoprint' => 1])
            ->with('success', "Scheme {$scheme->scheme_no} enrolled.");
    }

    /** Collect the next pending instalment of a scheme (the scan → collect flow). */
    public function collect(GoldScheme $scheme, Request $request)
    {
        $next = $scheme->installments()->where('status', 'pending')->orderBy('installment_no')->first();
        if (!$next) {
            return back()->with('info', 'All instalments are already paid.');
        }

        return $this->payInstallment($next, $request);
    }

    public function payInstallment(SchemeInstallment $installment, Request $request)
    {
        if ($installment->status === 'paid') {
            return back()->with('info', 'Installment already paid.');
        }

        $method = $request->input('method', 'cash');
        if (!array_key_exists($method, self::METHODS)) {
            $method = 'cash';
        }
        $this->markPaid($installment, $method);

        return redirect()->route('schemes.receipt', ['installment' => $installment, 'autoprint' => 1])
            ->with('success', "Instalment #{$installment->installment_no} collected.");
    }

    public const LABEL_SIZES = ['50x25', '38x25', '40x30', '50x30', '75x50', '100x50'];

    /** Barcode-only sticker for the scheme book, sized for a barcode label printer. */
    public function label(GoldScheme $scheme, Request $request)
    {
        $size = in_array($request->query('size'), self::LABEL_SIZES, true) ? $request->query('size') : '50x25';
        [$w, $h] = array_map('intval', explode('x', $size));

        return view('schemes.label', [
            'scheme' => $scheme,
            'size' => $size, 'w' => $w, 'h' => $h,
            'sizes' => self::LABEL_SIZES,
            'explicit' => $request->has('size'),
            'autoprint' => $request->boolean('autoprint'),
        ]);
    }

    public function card(GoldScheme $scheme, Request $request)
    {
        $scheme->load(['customer', 'branch', 'installments']);

        return view('schemes.print', ['mode' => 'card', 'scheme' => $scheme, 'installment' => null, 'autoprint' => $request->boolean('autoprint')]);
    }

    public function receipt(SchemeInstallment $installment, Request $request)
    {
        abort_unless($installment->status === 'paid', 404);
        $scheme = $installment->scheme->load(['customer', 'branch', 'installments']);

        return view('schemes.print', ['mode' => 'receipt', 'scheme' => $scheme, 'installment' => $installment, 'autoprint' => $request->boolean('autoprint')]);
    }

    public function destroy(GoldScheme $scheme)
    {
        $no = $scheme->scheme_no;
        $scheme->installments()->delete();
        $scheme->delete();

        AuditService::log('GoldScheme', 'delete', "Deleted scheme {$no}");
        return redirect()->route('schemes.index')->with('success', "Gold scheme {$no} deleted successfully.");
    }

    private function markPaid(SchemeInstallment $installment, string $method): void
    {
        DB::transaction(function () use ($installment, $method) {
            $installment->update([
                'paid_date' => now(),
                'method' => $method,
                'receipt_no' => ReceivableAllocator::nextNumber(SchemeInstallment::class, 'receipt_no', 'SR-' . date('Y') . '-'),
                'status' => 'paid',
            ]);

            $scheme = $installment->scheme;
            $scheme->increment('total_paid', $installment->amount);

            if ($scheme->installments()->where('status', 'pending')->count() === 0) {
                $scheme->update(['status' => 'matured']);
            }
        });
        AuditService::log('GoldScheme', 'collect', "Collected instalment #{$installment->installment_no} of {$installment->scheme->scheme_no} ({$method})", $installment->scheme);
    }
}
