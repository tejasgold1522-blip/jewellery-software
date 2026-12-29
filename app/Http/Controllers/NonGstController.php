<?php

namespace App\Http\Controllers;

use App\Models\Customer;
use App\Models\CustomerReceipt;
use App\Models\Invoice;
use App\Models\InvoicePayment;
use App\Services\InvoiceService;
use App\Services\ReceivableAllocator;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;

/**
 * Standalone non-GST panel. Uses its own 'nongst' guard and credentials, independent of
 * staff logins. Shows non-GST bills separately plus the combined GST + non-GST picture.
 */
class NonGstController extends Controller
{
    public function showLogin()
    {
        if (Auth::guard('nongst')->check()) {
            return redirect()->route('nongst.dashboard');
        }
        return view('nongst.login');
    }

    public function login(Request $request)
    {
        $credentials = $request->validate([
            'username' => 'required|string',
            'password' => 'required|string',
        ]);

        $throttleKey = 'nongst|' . Str::lower($credentials['username']) . '|' . $request->ip();
        if (RateLimiter::tooManyAttempts($throttleKey, 5)) {
            $seconds = RateLimiter::availableIn($throttleKey);
            return back()->withErrors(['username' => "Too many attempts. Try again in {$seconds} seconds."])->onlyInput('username');
        }

        if (!Auth::guard('nongst')->attempt($credentials)) {
            RateLimiter::hit($throttleKey, 60);
            return back()->withErrors(['username' => 'Invalid username or password.'])->onlyInput('username');
        }

        RateLimiter::clear($throttleKey);
        $request->session()->regenerate();
        $request->session()->put('nongst_last_seen', now()->timestamp);
        Auth::guard('nongst')->user()->update(['last_login_at' => now()]);

        return redirect()->intended(route('nongst.dashboard'));
    }

    public function logout(Request $request)
    {
        // Only drop the non-GST guard; a staff session in the same browser stays signed in
        Auth::guard('nongst')->logout();
        $request->session()->forget('nongst_last_seen');
        $request->session()->regenerateToken();
        return redirect()->route('nongst.login')->with('status', 'Non-GST panel locked.');
    }

    public function dashboard(Request $request, ReceivableAllocator $allocator)
    {
        $from = $request->filled('from') ? Carbon::parse($request->from)->startOfDay() : now()->startOfMonth();
        $to = $request->filled('to') ? Carbon::parse($request->to)->endOfDay() : now()->endOfDay();
        $tab = $request->get('tab', 'nongst');

        $periodInvoices = Invoice::allBooks()->with('customer')
            ->whereBetween('billed_at', [$from, $to])
            ->whereNotIn('status', ['cancelled', 'estimate']);

        $sales = (clone $periodInvoices)->selectRaw('is_gst, COUNT(*) as bills, COALESCE(SUM(' . Invoice::SALE_VALUE_SQL . '),0) as total,
                COALESCE(SUM(cgst_amount + sgst_amount + igst_amount),0) as tax')
            ->groupBy('is_gst')->get()->keyBy(fn ($r) => $r->is_gst ? 'gst' : 'nongst');

        $outstanding = Invoice::allBooks()->whereNotIn('status', ReceivableAllocator::CLOSED_STATUSES)
            ->selectRaw('is_gst, COALESCE(SUM(balance_due),0) as due')->groupBy('is_gst')->get()
            ->keyBy(fn ($r) => $r->is_gst ? 'gst' : 'nongst');

        // Collections = dated receipts + payments taken directly on bills (walk-in)
        $receiptTotals = CustomerReceipt::whereBetween('received_at', [$from, $to])
            ->selectRaw('is_gst, COALESCE(SUM(amount),0) as total')->groupBy('is_gst')->get()
            ->keyBy(fn ($r) => $r->is_gst ? 'gst' : 'nongst');
        $directTotals = InvoicePayment::join('invoices', 'invoices.id', '=', 'invoice_payments.invoice_id')
            ->whereNull('invoice_payments.receipt_id')
            ->whereBetween('invoice_payments.paid_at', [$from, $to])
            ->selectRaw('invoices.is_gst as is_gst, COALESCE(SUM(invoice_payments.amount),0) as total')->groupBy('invoices.is_gst')->get()
            ->keyBy(fn ($r) => $r->is_gst ? 'gst' : 'nongst');

        $stats = [];
        foreach (['gst', 'nongst'] as $book) {
            $stats[$book] = [
                'bills' => (int) ($sales[$book]->bills ?? 0),
                'sales' => (float) ($sales[$book]->total ?? 0),
                'tax' => (float) ($sales[$book]->tax ?? 0),
                'collected' => (float) ($receiptTotals[$book]->total ?? 0) + (float) ($directTotals[$book]->total ?? 0),
                'outstanding' => (float) ($outstanding[$book]->due ?? 0),
            ];
        }
        $stats['all'] = collect(['bills', 'sales', 'tax', 'collected', 'outstanding'])
            ->mapWithKeys(fn ($k) => [$k => $stats['gst'][$k] + $stats['nongst'][$k]])->all();

        $invoices = (clone $periodInvoices)
            ->when($tab === 'nongst', fn ($q) => $q->where('is_gst', false))
            ->inNumberOrder('desc')
            ->paginate(30, ['*'], 'page')->withQueryString();

        $receipts = CustomerReceipt::with('customer')->whereBetween('received_at', [$from, $to])
            ->orderByDesc('received_at')->get();

        $customerBalances = collect();
        if ($tab === 'customers') {
            $customerBalances = Invoice::allBooks()->with('customer')
                ->whereNotNull('customer_id')
                ->whereNotIn('status', ReceivableAllocator::CLOSED_STATUSES)
                ->selectRaw('customer_id,
                    SUM(CASE WHEN is_gst = 1 THEN balance_due ELSE 0 END) as gst_due,
                    SUM(CASE WHEN is_gst = 0 THEN balance_due ELSE 0 END) as nongst_due,
                    SUM(balance_due) as total_due')
                ->groupBy('customer_id')
                ->havingRaw('SUM(balance_due) > 0')
                ->orderByDesc('total_due')
                ->get();
        }

        return view('nongst.dashboard', compact('stats', 'invoices', 'receipts', 'customerBalances', 'tab', 'from', 'to'));
    }

    public function pos(InvoiceService $service)
    {
        $data = $service->posViewData(false);
        $data['layout'] = 'nongst.layout';
        $data['storeRoute'] = route('nongst.pos.store');
        return view('pos.index', $data);
    }

    public function storePos(Request $request, InvoiceService $service)
    {
        $request->validate([
            'branch_id' => 'required|exists:branches,id',
            'items' => 'required|array|min:1',
            'payment_method' => 'required|string',
            'paid_amount' => 'required|numeric|min:0',
        ]);

        $invoice = $service->createFromRequest($request, false, Auth::guard('web')->id());

        return redirect()->route('nongst.invoice', $invoice->id)
            ->with('success', "Non-GST bill {$invoice->invoice_no} generated.");
    }

    public function showInvoice(int $invoice, Request $request)
    {
        $invoice = Invoice::allBooks()->with(['branch', 'customer', 'salesperson', 'cashier', 'items.inventoryItem', 'payments', 'exchangeLines'])->findOrFail($invoice);

        return view('pos.invoice', [
            'invoice' => $invoice,
            'format' => $request->get('format', 'a4'),
            'layout' => 'nongst.layout',
            'invoiceRoute' => 'nongst.invoice',
            'backUrl' => $invoice->is_gst ? route('nongst.dashboard', ['tab' => 'all']) : route('nongst.pos'),
        ]);
    }

    public function cancelInvoice(int $invoice, InvoiceService $service)
    {
        $invoice = Invoice::allBooks()->where('is_gst', false)->findOrFail($invoice);
        $service->cancel($invoice);
        return back()->with('success', "Bill {$invoice->invoice_no} cancelled and stock restored.");
    }

    public function customer(Customer $customer, ReceivableAllocator $allocator)
    {
        return view('nongst.customer', [
            'customer' => $customer,
            'statement' => $allocator->statement($customer, null),
            'gstDue' => $allocator->dueFor($customer, true),
            'nongstDue' => $allocator->dueFor($customer, false),
            'gstAdvance' => $allocator->advanceFor($customer, true),
            'nongstAdvance' => $allocator->advanceFor($customer, false),
        ]);
    }

    public function storeReceipt(Customer $customer, Request $request, ReceivableAllocator $allocator)
    {
        $data = $request->validate([
            'book' => 'required|in:gst,nongst',
            'amount' => 'required|numeric|min:1',
            'method' => 'required|string|max:30',
            'received_at' => 'nullable|date',
            'reference_no' => 'nullable|string|max:80',
            'notes' => 'nullable|string|max:500',
        ]);
        $isGst = $data['book'] === 'gst';

        $receipt = DB::transaction(function () use ($customer, $data, $isGst, $allocator) {
            $receipt = $allocator->createReceipt($customer, $isGst, (float) $data['amount'], [
                'method' => $data['method'],
                'reference_no' => $data['reference_no'] ?? null,
                'notes' => $data['notes'] ?? null,
                'received_at' => isset($data['received_at']) ? Carbon::parse($data['received_at'])->setTimeFrom(now()) : now(),
            ]);
            $allocator->allocate($customer, $isGst);
            return $receipt->refresh();
        });

        $msg = "Payment {$receipt->receipt_no} recorded and adjusted against oldest bills.";
        if ($receipt->unallocated_amount > 0) {
            $msg .= ' ₹' . number_format($receipt->unallocated_amount, 2) . ' kept as advance.';
        }
        return back()->with('success', $msg);
    }

    public function destroyReceipt(CustomerReceipt $receipt, ReceivableAllocator $allocator)
    {
        $no = $receipt->receipt_no;
        DB::transaction(fn () => $allocator->reverseReceipt($receipt));
        return back()->with('success', "Payment {$no} reversed; bills re-adjusted.");
    }

    public function showPassword()
    {
        return view('nongst.password');
    }

    public function updatePassword(Request $request)
    {
        $data = $request->validate([
            'current_password' => 'required|string',
            'password' => 'required|string|min:8|confirmed',
        ]);

        $account = Auth::guard('nongst')->user();
        if (!Hash::check($data['current_password'], $account->password)) {
            return back()->withErrors(['current_password' => 'Current password is incorrect.']);
        }
        if (Auth::guard('web')->check() && Hash::check($data['password'], Auth::guard('web')->user()->password)) {
            return back()->withErrors(['password' => 'Use a password different from your staff login.']);
        }

        $account->update(['password' => $data['password']]);
        return back()->with('success', 'Non-GST panel password changed.');
    }
}
