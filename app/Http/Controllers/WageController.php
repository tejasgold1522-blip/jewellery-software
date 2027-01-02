<?php

namespace App\Http\Controllers;

use App\Models\Branch;
use App\Models\WageDay;
use App\Models\WageVoucher;
use App\Models\WageWorker;
use App\Services\AuditService;
use App\Services\ReceivableAllocator;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/** Daily-wage employees: weekly attendance, wage payment and vouchers. */
class WageController extends Controller
{
    /** Today's date at the shop. */
    private static function today(): string
    {
        return now('Asia/Kolkata')->toDateString();
    }

    /** The Monday to Sunday holding this date. @return string[] */
    private static function week(?string $date): array
    {
        $monday = Carbon::parse($date ?: self::today())->startOfWeek(Carbon::MONDAY);

        return array_map(fn ($i) => $monday->copy()->addDays($i)->toDateString(), range(0, 6));
    }

    /** Employees of the week (working now, or marked in that week) with their days. */
    private static function workers(array $week)
    {
        $between = fn ($q) => $q->whereDate('date', '>=', $week[0])->whereDate('date', '<=', $week[6]);

        return WageWorker::with(['days' => $between])
            ->where(fn ($q) => $q->where('is_active', true)->orWhereHas('days', $between))
            ->orderBy('id')->get();
    }

    public function index(Request $request)
    {
        $request->validate(['week' => 'nullable|date']);
        $week = self::week($request->query('week'));
        $workers = self::workers($week);
        $vouchers = WageVoucher::whereIn('id', $workers->flatMap->days->pluck('wage_voucher_id')->filter()->unique())->get()->keyBy('id');

        // Days worked before this week that are still unpaid
        $older = [];
        foreach (WageDay::whereNull('wage_voucher_id')->whereIn('mark', ['P', 'H'])->whereDate('date', '<', $week[0])->orderBy('date')->get() as $d) {
            $older[$d->wage_worker_id]['amount'] = ($older[$d->wage_worker_id]['amount'] ?? 0) + WageDay::VALUE[$d->mark] * (float) $d->rate;
            $older[$d->wage_worker_id]['week'] ??= $d->date->toDateString();
        }

        return view('wages.index', [
            'week' => $week, 'today' => self::today(), 'workers' => $workers, 'vouchers' => $vouchers, 'older' => $older,
            'left' => WageWorker::where('is_active', false)->orderBy('name')->get(),
            'prev' => Carbon::parse($week[0])->subWeek()->toDateString(), 'next' => Carbon::parse($week[0])->addWeek()->toDateString(),
        ]);
    }

    /** Save the week's attendance; with "pay" also pay one employee, or everyone with unpaid days. */
    public function save(Request $request)
    {
        $data = $request->validate([
            'week' => 'required|date',
            'rows' => 'nullable|array',
            'rows.*.rate' => 'required|numeric|gt:0|max:100000',
            'rows.*.extra' => 'nullable|numeric|min:0|max:1000000',
            'rows.*.deduction' => 'nullable|numeric|min:0|max:1000000',
            'rows.*.note' => 'nullable|string|max:255',
            'rows.*.marks' => 'nullable|array',
            'rows.*.marks.*' => 'nullable|in:P,H,A',
            'pay' => 'nullable|string|max:20',
            'paid_on' => 'required_with:pay|nullable|date|before_or_equal:' . self::today(),
            'method' => ['required_with:pay', 'nullable', Rule::in(array_keys(WageVoucher::METHODS))],
        ], [
            'rows.*.rate.*' => 'Enter the rate per day of every employee.',
            'paid_on.before_or_equal' => 'The payment date can\'t be after today.',
        ]);
        $week = self::week($data['week']);
        $rows = $data['rows'] ?? [];
        $pay = $data['pay'] ?? null;

        $made = DB::transaction(function () use ($data, $week, $rows, $pay) {
            $made = [];
            foreach (WageWorker::whereIn('id', array_keys($rows))->orderBy('id')->lockForUpdate()->get() as $worker) {
                $row = $rows[$worker->id];
                $this->mark($worker, $week, $row);
                if ($pay === 'all' || $pay === (string) $worker->id) {
                    $voucher = $this->pay($worker, $week, $row, $data);
                    if (!$voucher && $pay !== 'all') {
                        throw ValidationException::withMessages(['pay' => "{$worker->name} has no unpaid days in this week."]);
                    }
                    $made[] = $voucher;
                }
            }

            return array_values(array_filter($made));
        });

        $back = ['week' => $week[0]];
        if ($made) {
            return redirect()->route('wages.print', ['ids' => implode(',', array_map(fn ($v) => $v->id, $made)), 'autoprint' => 1]);
        }

        return redirect()->route('wages.index', $back)->with('success', $pay ? 'Attendance saved. Nobody has unpaid days in this week.' : 'Attendance saved.');
    }

    /** Write the marks of one employee. Paid days and days still to come are never touched. */
    private function mark(WageWorker $worker, array $week, array $row): void
    {
        $have = $worker->days()->whereDate('date', '>=', $week[0])->whereDate('date', '<=', $week[6])->get()->keyBy(fn ($d) => $d->date->toDateString());
        foreach ($week as $date) {
            $day = $have[$date] ?? null;
            if ($date > self::today() || $day?->wage_voucher_id || !array_key_exists($date, $row['marks'] ?? [])) {
                continue;
            }
            $mark = $row['marks'][$date];
            if (!$mark) {
                $day?->delete();
            } elseif ($day) {
                $day->update(['mark' => $mark, 'rate' => $row['rate']]);
            } else {
                $worker->days()->create(['date' => $date, 'mark' => $mark, 'rate' => $row['rate']]);
            }
        }
    }

    /** One employee's month as a calendar with a tick box for every day worked. */
    public function calendar(Request $request)
    {
        $request->validate(['worker' => 'nullable|integer', 'month' => 'nullable|date_format:Y-m']);
        $today = self::today();
        $month = min($request->query('month') ?: substr($today, 0, 7), substr($today, 0, 7));
        $workers = WageWorker::where('is_active', true)->orWhere('id', (int) $request->query('worker'))->orderBy('id')->get();
        $worker = $workers->firstWhere('id', (int) $request->query('worker')) ?? $workers->first();
        if (!$worker) {
            return redirect()->route('wages.index');
        }
        $first = Carbon::parse($month . '-01');
        $days = $worker->days()->whereDate('date', '>=', $first)->whereDate('date', '<=', $first->copy()->endOfMonth()->toDateString())->get()->keyBy(fn ($d) => $d->date->toDateString());

        return view('wages.calendar', [
            'worker' => $worker, 'workers' => $workers, 'days' => $days, 'today' => $today, 'first' => $first, 'month' => $month,
            'vouchers' => WageVoucher::whereIn('id', $days->pluck('wage_voucher_id')->filter()->unique())->pluck('voucher_no', 'id'),
            'prev' => $first->copy()->subMonth()->format('Y-m'), 'next' => $first->copy()->addMonth()->format('Y-m'),
        ]);
    }

    public function saveCalendar(WageWorker $worker, Request $request)
    {
        $data = $request->validate(['month' => 'required|date_format:Y-m', 'tick' => 'nullable|array', 'tick.*' => 'in:1', 'half' => 'nullable|array', 'half.*' => 'in:1']);
        $first = Carbon::parse($data['month'] . '-01');

        DB::transaction(function () use ($worker, $data, $first) {
            $worker = WageWorker::lockForUpdate()->findOrFail($worker->id);
            // A week either side too, so a new day takes the rate already used in its week
            $near = $worker->days()->whereDate('date', '>=', $first->copy()->subWeek()->toDateString())->whereDate('date', '<=', $first->copy()->endOfMonth()->addWeek()->toDateString())->orderBy('date')->get()
                ->keyBy(fn ($d) => $d->date->toDateString());
            for ($d = $first->copy(); $d->month === $first->month && $d->toDateString() <= self::today(); $d->addDay()) {
                $date = $d->toDateString();
                $day = $near[$date] ?? null;
                if ($day?->wage_voucher_id) {
                    continue;
                }
                if (isset($data['tick'][$date])) {
                    $mark = isset($data['half'][$date]) ? 'H' : 'P';
                    $sameWeek = $near->first(fn ($n) => $n->date->isSameWeek($d, Carbon::MONDAY) && !$n->wage_voucher_id);
                    $day ? $day->update(['mark' => $mark]) : $worker->days()->create(['date' => $date, 'mark' => $mark, 'rate' => $sameWeek->rate ?? $worker->daily_rate]);
                } elseif ($day && $day->mark !== 'A') {
                    $day->delete();     // tick removed; a day marked absent on the week page stays absent
                }
            }
        });

        return redirect()->route('wages.calendar', ['worker' => $worker->id, 'month' => $data['month']])->with('success', "Attendance of {$worker->name} saved.");
    }

    private function pay(WageWorker $worker, array $week, array $row, array $data): ?WageVoucher
    {
        $days = $worker->days()->whereNull('wage_voucher_id')->whereDate('date', '>=', $week[0])->whereDate('date', '<=', $week[6])->orderBy('date')->get();
        $count = $days->sum(fn ($d) => WageDay::VALUE[$d->mark]);
        if ($count <= 0) {
            return null;
        }
        $paidOn = Carbon::parse($data['paid_on'])->toDateString();
        $worked = $days->filter(fn ($d) => $d->mark !== 'A');
        if ($paidOn < $worked->last()->date->toDateString()) {
            throw ValidationException::withMessages(['paid_on' => "{$worker->name} worked on " . $worked->last()->date->format('d-m-Y') . ', so the payment date can\'t be before that.']);
        }
        $rate = (float) $row['rate'];
        $extra = round((float) ($row['extra'] ?? 0), 2);
        $less = round((float) ($row['deduction'] ?? 0), 2);
        $amount = round($count * $rate + $extra - $less, 2);
        if ($amount <= 0) {
            throw ValidationException::withMessages(['pay' => "The amount deducted from {$worker->name} is the full wage or more."]);
        }

        $voucher = WageVoucher::create([
            'voucher_no' => ReceivableAllocator::nextNumber(WageVoucher::class, 'voucher_no', 'WV-' . substr($paidOn, 0, 4) . '-'),
            'wage_worker_id' => $worker->id, 'from_date' => $days->first()->date, 'to_date' => $days->last()->date,
            'marks' => $days->mapWithKeys(fn ($d) => [$d->date->toDateString() => $d->mark])->all(),
            'days' => $count, 'rate' => $rate, 'extra' => $extra, 'deduction' => $less, 'amount' => $amount,
            'method' => $data['method'], 'note' => $row['note'] ?? null, 'paid_on' => $paidOn, 'created_by' => Auth::id(),
        ]);
        WageDay::whereIn('id', $days->pluck('id'))->update(['wage_voucher_id' => $voucher->id, 'rate' => $rate]);
        AuditService::log('Wages', 'pay', "Wage voucher {$voucher->voucher_no}: ₹{$amount} to {$worker->name}, dated " . Carbon::parse($paidOn)->format('d-m-Y'), $voucher);

        return $voucher;
    }

    public function storeWorker(Request $request)
    {
        $worker = WageWorker::create($this->workerData($request));
        AuditService::log('Wages', 'add_employee', "Daily-wage employee {$worker->name} added", $worker);

        return back()->with('success', "{$worker->name} added.");
    }

    public function updateWorker(WageWorker $worker, Request $request)
    {
        $worker->update($this->workerData($request) + ['is_active' => $request->boolean('is_active')]);

        return back()->with('success', "{$worker->name} updated.");
    }

    private function workerData(Request $request): array
    {
        return $request->validate([
            'name' => 'required|string|max:100',
            'phone' => ['nullable', 'regex:/^\d{10}$/'],
            'work' => 'nullable|string|max:100',
            'daily_rate' => 'required|numeric|gt:0|max:100000',
        ], ['phone.regex' => 'Enter a 10-digit mobile number.']);
    }

    /** The week's sheet with a signature column, on A5. */
    public function register(Request $request)
    {
        $request->validate(['week' => 'nullable|date']);
        $week = self::week($request->query('week'));
        $workers = self::workers($week)->filter(fn ($w) => $w->days->isNotEmpty())->values();

        return view('wages.register', [
            // Sunday only when somebody worked on it
            'week' => $workers->contains(fn ($w) => $w->days->contains(fn ($d) => $d->date->toDateString() === $week[6])) ? $week : array_slice($week, 0, 6),
            'workers' => $workers, 'branch' => Branch::main(),
            'vouchers' => WageVoucher::whereIn('id', $workers->flatMap->days->pluck('wage_voucher_id')->filter()->unique())->get()->keyBy('id'),
            'backUrl' => route('wages.index', ['week' => $week[0]]),
        ]);
    }

    /** Vouchers of a period, with totals. */
    public function vouchers(Request $request)
    {
        $f = $request->validate(['from' => 'nullable|date', 'to' => 'nullable|date|after_or_equal:from', 'worker' => 'nullable|integer'],
            ['to.after_or_equal' => 'The "to" date must be on or after the "from" date.']);
        $from = $f['from'] ?? Carbon::parse(self::today())->startOfMonth()->toDateString();
        $to = $f['to'] ?? max($from, self::today());
        $vouchers = WageVoucher::with('worker')->whereDate('paid_on', '>=', $from)->whereDate('paid_on', '<=', $to)
            ->when($f['worker'] ?? null, fn ($q, $id) => $q->where('wage_worker_id', $id))
            ->orderByDesc('paid_on')->orderByDesc('id')->get();

        return view('wages.vouchers', ['vouchers' => $vouchers, 'from' => $from, 'to' => $to, 'worker' => $f['worker'] ?? null, 'workers' => WageWorker::orderBy('name')->get()]);
    }

    /** One or more vouchers, each on its own A5 page. */
    public function printVouchers(Request $request)
    {
        $ids = array_slice(array_filter(array_map('intval', explode(',', (string) $request->query('ids')))), 0, 200);
        $vouchers = WageVoucher::with('worker')->whereIn('id', $ids)->orderBy('id')->get();
        abort_if($vouchers->isEmpty(), 404);

        return view('wages.print', [
            'vouchers' => $vouchers, 'branch' => Branch::main(), 'autoprint' => $request->boolean('autoprint'),
            'backUrl' => route('wages.index', ['week' => $vouchers->first()->from_date->toDateString()]),
        ]);
    }

    /** Cancel a wrong voucher: its days become unpaid again; the voucher stays in the records. */
    public function cancel(WageVoucher $voucher)
    {
        DB::transaction(function () use ($voucher) {
            $voucher = WageVoucher::lockForUpdate()->findOrFail($voucher->id);
            abort_if($voucher->cancelled_at, 422, 'This voucher is already cancelled.');
            WageDay::where('wage_voucher_id', $voucher->id)->update(['wage_voucher_id' => null]);
            $voucher->update(['cancelled_at' => now()]);
            AuditService::log('Wages', 'cancel', "Wage voucher {$voucher->voucher_no} of ₹{$voucher->amount} cancelled", $voucher);
        });

        return back()->with('success', "Voucher {$voucher->voucher_no} cancelled. Its days can be changed and paid again.");
    }

    /** Keep a photo or scan of the voucher after both have signed it. */
    public function storeSigned(WageVoucher $voucher, Request $request)
    {
        $request->validate(['signed' => 'required|file|mimes:jpg,jpeg,png,webp,pdf|max:6144'], [
            'signed.mimes' => 'The signed copy must be a photo (JPG, PNG, WebP) or a PDF.',
            'signed.*' => 'The signed copy could not be added. Use a photo or PDF under 6 MB.',
        ]);
        $old = $voucher->signed_copy;
        $voucher->update(['signed_copy' => $request->file('signed')->store('wages', 'local')]);
        if ($old) {
            Storage::disk('local')->delete($old);
        }
        AuditService::log('Wages', 'signed_copy', "Signed copy kept for wage voucher {$voucher->voucher_no}", $voucher);

        return back()->with('success', "Signed copy of {$voucher->voucher_no} saved.");
    }

    public function signed(WageVoucher $voucher)
    {
        abort_unless($voucher->signed_copy && Storage::disk('local')->exists($voucher->signed_copy), 404);

        return Storage::disk('local')->response($voucher->signed_copy, $voucher->voucher_no . '.' . pathinfo($voucher->signed_copy, PATHINFO_EXTENSION), ['X-Content-Type-Options' => 'nosniff']);
    }
}
