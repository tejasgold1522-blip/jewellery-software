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
        // Dates picked the wrong way round: read them as the same period
        if ($request->filled(['from', 'to']) && is_string($request->from) && is_string($request->to) && $request->from > $request->to) {
            $request->merge(['from' => $request->to, 'to' => $request->from]);
        }
        $data = $request->validate([
            'from' => 'nullable|date_format:Y-m-d',
            'to' => 'nullable|date_format:Y-m-d',
            'size' => ['nullable', Rule::in(['a5', 'a4'])],
            'book' => ['nullable', Rule::in(['all', 'gst', 'nongst'])],
            'branch_id' => 'nullable|integer',
        ]);

        // Bills without GST are only ever listed in Private Books
        $private = $request->routeIs('nongst.*');
        $book = $private ? ($data['book'] ?? 'all') : 'gst';
        $from = Carbon::parse($data['from'] ?? now()->startOfMonth())->startOfDay();
        $to = Carbon::parse($data['to'] ?? max(now()->toDateString(), $from->toDateString()))->endOfDay();

        $invoices = ($private ? Invoice::allBooks() : Invoice::query())
            ->with(['branch', 'customer', 'items', 'exchangeLines', 'payments'])
            ->whereBetween('billed_at', [$from, $to])
            ->where('invoice_type', '!=', 'estimate')
            ->when($data['branch_id'] ?? null, fn ($q, $b) => $q->where('branch_id', $b))
            ->when($book !== 'all', fn ($q) => $q->where('is_gst', $book === 'gst'))
            ->inNumberOrder()
            ->get();

        return view('pos.bill_copies', [
            'invoices' => $invoices,
            'words' => $invoices->mapWithKeys(fn ($i) => [$i->id => QuickBillingController::amountInWords((float) $i->grand_total)]),
            'from' => $from, 'to' => $to, 'private' => $private, 'book' => $book,
            'size' => $data['size'] ?? 'a5',
            'branchId' => $data['branch_id'] ?? null,
            'fromFiling' => !$private && $request->boolean('filing'),
            'autoprint' => $request->boolean('autoprint') && $invoices->isNotEmpty(),
            'backUrl' => match (true) {
                $private => route('nongst.dashboard'),
                $request->boolean('filing') => route('finance.gst', array_filter(['from' => $from->toDateString(), 'to' => $to->toDateString(), 'branch_id' => $data['branch_id'] ?? null])),
                default => route('pos.invoices'),
            },
        ]);
    }
}
