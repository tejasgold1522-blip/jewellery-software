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
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Carbon;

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

    /**
     * Load a backup file back in. Records get new ids (links between bills, items, payments and
     * receipts are re-pointed); anything whose number is already in the books is skipped, so
     * restoring the same file twice never doubles it. Missing parties are re-created by mobile.
     */
    public function restore(Request $request)
    {
        $request->validate([
            'backup' => 'required|file|max:51200',
            'password' => 'required|string',
        ]);

        if (!Hash::check($request->password, Auth::guard('nongst')->user()->password)) {
            return back()->withErrors(['password' => 'Wrong panel password. Nothing was restored.']);
        }

        $data = json_decode((string) file_get_contents($request->file('backup')->getRealPath()), true);
        $type = is_array($data) ? ($data['type'] ?? null) : null;
        if (!in_array($type, ['nongst-bills', 'nongst-bullion'], true)) {
            return back()->withErrors(['backup' => 'This is not a JewelERP non-GST backup file.']);
        }

        try {
            $message = DB::transaction(function () use ($data, $type) {
                $customers = $this->restoreCustomers($data['customers'] ?? []);
                return $type === 'nongst-bills'
                    ? $this->restoreBills($data, $customers)
                    : $this->restoreBullion($data, $customers);
            });
        } catch (\Throwable $e) {
            report($e);
            return back()->withErrors(['backup' => 'Restore failed and nothing was changed: ' . $e->getMessage()]);
        }

        AuditService::log('NonGst', 'restore', "Restored {$type}: {$message}");
        return redirect()->route('nongst.data')->with('success', "Restored {$message}.");
    }

    /** Old customer id → current id: same id if it is still the same person, else found by mobile, else re-created. */
    private function restoreCustomers(array $rows): array
    {
        $map = [];
        foreach ($rows as $c) {
            $existing = Customer::find($c['id']);
            if ($existing && (!$c['phone'] || $existing->phone === $c['phone'])) {
                $map[$c['id']] = $existing->id;
                continue;
            }
            $byPhone = $c['phone'] ? Customer::where('phone', $c['phone'])->first() : null;
            $map[$c['id']] = ($byPhone ?? Customer::create([
                'customer_code' => 'CUST-' . str_pad((Customer::max('id') ?? 0) + 1, 4, '0', STR_PAD_LEFT),
                'name' => $c['name'] ?: 'Restored customer',
                'phone' => $c['phone'],
            ]))->id;
        }
        return $map;
    }

    private function restoreBills(array $data, array $customers): string
    {
        $receiptMap = [];
        $receipts = $skippedReceipts = 0;
        foreach ($data['receipts'] ?? [] as $r) {
            $existing = DB::table('customer_receipts')->where('receipt_no', $r['receipt_no'])->value('id');
            if ($existing) {
                $receiptMap[$r['id']] = $existing;
                $skippedReceipts++;
                continue;
            }
            $receiptMap[$r['id']] = $this->insert('customer_receipts', $r, ['customer_id' => $customers[$r['customer_id']] ?? null]);
            $receipts++;
        }

        $bills = $skipped = 0;
        foreach ($data['invoices'] ?? [] as $inv) {
            if (DB::table('invoices')->where('invoice_no', $inv['invoice_no'])->exists()) {
                $skipped++;
                continue;
            }
            $id = $this->insert('invoices', $inv, [
                'customer_id' => $inv['customer_id'] ? ($customers[$inv['customer_id']] ?? null) : null,
                'is_gst' => false,
            ]);
            foreach ($inv['items'] ?? [] as $item) {
                $this->insert('invoice_items', $item, ['invoice_id' => $id]);
            }
            foreach ($inv['exchange_lines'] ?? [] as $line) {
                $this->insert('estimate_exchange_lines', $line, ['invoice_id' => $id]);
            }
            foreach ($inv['payments'] ?? [] as $pay) {
                $this->insert('invoice_payments', $pay, [
                    'invoice_id' => $id,
                    'receipt_id' => $pay['receipt_id'] ? ($receiptMap[$pay['receipt_id']] ?? null) : null,
                ]);
            }
            $bills++;
        }

        return "{$bills} bills and {$receipts} receipts" . ($skipped + $skippedReceipts ? " (" . ($skipped + $skippedReceipts) . " already present, skipped)" : '');
    }

    private function restoreBullion(array $data, array $customers): string
    {
        $restored = 0;
        $skippedVouchers = [];
        $restoredVouchers = []; // a voucher can have several rows; only the first checks the books
        foreach ($data['bullion_entries'] ?? [] as $e) {
            $voucher = $e['voucher_no'];
            if (isset($skippedVouchers[$voucher])
                || (!isset($restoredVouchers[$voucher]) && DB::table('bullion_entries')->where('voucher_no', $voucher)->exists())) {
                $skippedVouchers[$voucher] = true;
                continue;
            }
            $restoredVouchers[$voucher] = true;
            $this->insert('bullion_entries', $e, ['customer_id' => $customers[$e['customer_id']] ?? null, 'is_gst' => false]);
            $restored++;
        }

        return "{$restored} bullion entries" . ($skippedVouchers ? ' (' . count($skippedVouchers) . ' vouchers already present, skipped)' : '');
    }

    /** Insert one backed-up row: only real columns, new id, dates back to DB format, dead links cleared. */
    private function insert(string $table, array $row, array $override = []): int
    {
        static $columns = [];
        $columns[$table] ??= Schema::getColumnListing($table);

        $values = [];
        foreach ($columns[$table] as $col) {
            if ($col === 'id' || !array_key_exists($col, $row)) {
                continue;
            }
            $v = $row[$col];
            if (is_string($v) && preg_match('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}/', $v)) {
                $v = Carbon::parse($v)->setTimezone(config('app.timezone'))->format('Y-m-d H:i:s');
            } elseif (is_bool($v)) {
                $v = (int) $v;
            } elseif (is_array($v)) {
                continue;
            }
            $values[$col] = $v;
        }
        $values = array_merge($values, $override);

        // Links to people/stock that no longer exist are cleared rather than failing the restore
        foreach (['salesperson_id' => 'users', 'cashier_id' => 'users', 'received_by' => 'users', 'created_by' => 'users',
                  'inventory_item_id' => 'inventory_items'] as $col => $ref) {
            if (!empty($values[$col]) && !DB::table($ref)->where('id', $values[$col])->exists()) {
                $values[$col] = null;
            }
        }
        if (array_key_exists('branch_id', $values) && $values['branch_id'] && !DB::table('branches')->where('id', $values['branch_id'])->exists()) {
            $values['branch_id'] = DB::table('branches')->value('id');
        }
        if (array_key_exists('customer_id', $values) && $values['customer_id'] === null && in_array($table, ['customer_receipts', 'bullion_entries'], true)) {
            throw new \RuntimeException("a {$table} row has no customer");
        }

        return DB::table($table)->insertGetId($values);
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
