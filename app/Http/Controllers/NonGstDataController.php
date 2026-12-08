<?php

namespace App\Http\Controllers;

use App\Models\BullionEntry;
use App\Models\Customer;
use App\Models\CustomerReceipt;
use App\Models\Invoice;
use App\Services\AuditService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;

/**
 * Private panel: download a backup of the non-GST book (bills or bullion) and wipe it.
 * Every wipe first writes a backup file to storage/app/private/backups/nongst, so nothing is lost by accident.
 */
class NonGstDataController extends Controller
{
    private const DIR = 'backups/nongst';

    public function index()
    {
        $bills = Invoice::allBooks()->where('is_gst', false);
        $bullion = BullionEntry::withoutGlobalScope('gst_book')->where('is_gst', false);

        $files = collect(Storage::files(self::DIR))
            ->filter(fn ($f) => str_ends_with($f, '.json'))
            ->map(fn ($f) => ['name' => basename($f), 'size' => Storage::size($f), 'time' => Storage::lastModified($f)])
            ->sortByDesc('time')->values();

        return view('nongst.data', [
            'stats' => [
                'bills' => [
                    'count' => (clone $bills)->count(),
                    'total' => (float) (clone $bills)->sum('grand_total'),
                    'receipts' => CustomerReceipt::where('is_gst', false)->count(),
                    'first' => (clone $bills)->min('billed_at'),
                    'last' => (clone $bills)->max('billed_at'),
                ],
                'bullion' => [
                    'count' => (clone $bullion)->count(),
                    'vouchers' => (clone $bullion)->distinct()->count('voucher_no'),
                    'first' => (clone $bullion)->min('entry_date'),
                    'last' => (clone $bullion)->max('entry_date'),
                ],
            ],
            'files' => $files,
        ]);
    }

    public function download(string $what)
    {
        $name = $this->fileName($what);

        return response()->streamDownload(
            fn () => print(json_encode($this->snapshot($what), JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE)),
            $name,
            ['Content-Type' => 'application/json']
        );
    }

    /** Download one of the backups saved automatically before a delete. */
    public function file(string $name)
    {
        abort_unless(preg_match('/^nongst-(bills|bullion)-[0-9-]+\.json$/', $name), 404);
        $path = self::DIR . '/' . $name;
        abort_unless(Storage::exists($path), 404);

        return Storage::download($path, $name, ['Content-Type' => 'application/json']);
    }

    public function destroy(string $what, Request $request)
    {
        $request->validate([
            'confirm' => 'required|in:DELETE',
            'password' => 'required|string',
        ], [
            'confirm.in' => 'Type DELETE in capital letters to confirm.',
        ]);

        if (!Hash::check($request->password, Auth::guard('nongst')->user()->password)) {
            return back()->withErrors(['password' => 'Wrong panel password. Nothing was deleted.']);
        }

        // Safety copy first; if it cannot be written, do not delete anything.
        $name = $this->fileName($what);
        $saved = Storage::put(self::DIR . '/' . $name, json_encode($this->snapshot($what), JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));
        if (!$saved) {
            return back()->withErrors(['confirm' => 'Could not save the backup file, so nothing was deleted.']);
        }

        $counts = DB::transaction(function () use ($what) {
            if ($what === 'bills') {
                // Items, payments, old-metal lines and modifications go with the bill (cascade)
                $bills = Invoice::allBooks()->where('is_gst', false)->delete();
                $receipts = CustomerReceipt::where('is_gst', false)->delete();
                return "{$bills} bills and {$receipts} receipts";
            }
            $entries = BullionEntry::withoutGlobalScope('gst_book')->where('is_gst', false)->delete();
            return "{$entries} bullion entries";
        });

        AuditService::log('NonGst', 'wipe_' . $what, "Deleted non-GST {$what} ({$counts}); backup {$name}");

        return redirect()->route('nongst.data')->with('success', "Deleted {$counts}. Backup saved as {$name} (listed below).");
    }

    private function fileName(string $what): string
    {
        return 'nongst-' . $what . '-' . now()->format('Y-m-d-His') . '.json';
    }

    /** Everything in the non-GST book of that kind, with the parties' names for reading the file later. */
    private function snapshot(string $what): array
    {
        if ($what === 'bills') {
            $invoices = Invoice::allBooks()->where('is_gst', false)->with(['items', 'payments', 'exchangeLines'])->orderBy('id')->get();
            $receipts = CustomerReceipt::where('is_gst', false)->orderBy('id')->get();
            $customerIds = $invoices->pluck('customer_id')->merge($receipts->pluck('customer_id'));
            $data = ['invoices' => $invoices->toArray(), 'receipts' => $receipts->toArray()];
        } else {
            $entries = BullionEntry::withoutGlobalScope('gst_book')->where('is_gst', false)->orderBy('id')->get();
            $customerIds = $entries->pluck('customer_id');
            $data = ['bullion_entries' => $entries->toArray()];
        }

        return [
            'type' => "nongst-{$what}",
            'created_at' => now()->toDateTimeString(),
            'customers' => Customer::whereIn('id', $customerIds->filter()->unique())->get(['id', 'customer_code', 'name', 'phone'])->toArray(),
        ] + $data;
    }
}
