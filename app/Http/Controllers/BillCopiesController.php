<?php

namespace App\Http\Controllers;

use App\Models\Invoice;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;

/** Duplicate copies of all bills of a period in one document, to print or save as PDF for the shop's record. */
class BillCopiesController extends Controller
{
    public function __invoke(Request $request)
    {
        $data = $request->validate([
            'from' => 'nullable|date_format:Y-m-d',
            'to' => 'nullable|date_format:Y-m-d|after_or_equal:from',
            'size' => ['nullable', Rule::in(['a5', 'a4'])],
            'book' => ['nullable', Rule::in(['all', 'gst', 'nongst'])],
        ], ['to.after_or_equal' => 'The "to" date must be after the "from" date.']);

        // Bills without GST are only ever listed in Private Books
        $private = $request->routeIs('nongst.*');
        $book = $private ? ($data['book'] ?? 'all') : 'gst';
        $from = Carbon::parse($data['from'] ?? now()->startOfMonth())->startOfDay();
        $to = Carbon::parse($data['to'] ?? max(now()->toDateString(), $from->toDateString()))->endOfDay();

        $invoices = ($private ? Invoice::allBooks() : Invoice::query())
            ->with(['branch', 'customer', 'items', 'exchangeLines', 'payments'])
            ->whereBetween('billed_at', [$from, $to])
            ->where('invoice_type', '!=', 'estimate')
            ->when($book !== 'all', fn ($q) => $q->where('is_gst', $book === 'gst'))
            ->inNumberOrder()
            ->get();

        return view('pos.bill_copies', [
            'invoices' => $invoices,
            'words' => $invoices->mapWithKeys(fn ($i) => [$i->id => QuickBillingController::amountInWords((float) $i->grand_total)]),
            'from' => $from, 'to' => $to, 'private' => $private, 'book' => $book,
            'size' => $data['size'] ?? 'a5',
            'backUrl' => route($private ? 'nongst.dashboard' : 'pos.invoices'),
        ]);
    }
}
