<?php

namespace App\Http\Controllers;

use App\Models\CustomOrder;
use App\Models\Invoice;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/** Private Books: one month as a calendar, each day shaded by its sales (GST + non-GST, shop bills + custom orders). */
class SalesHeatmapController extends Controller
{
    public const VIEWS = [
        'total' => 'All sales',
        'bills' => 'Shop bills',
        'orders' => 'Custom orders delivered',
        'booked' => 'New orders booked',
    ];

    private const EMPTY = ['total' => 0.0, 'bills' => 0.0, 'orders' => 0.0, 'booked' => 0.0, 'bills_n' => 0, 'orders_n' => 0, 'booked_n' => 0];

    public function __invoke(Request $request)
    {
        $view = is_string($request->view) && isset(self::VIEWS[$request->view]) ? $request->view : 'total';
        $month = is_string($request->month) && preg_match('/^20\d{2}-(0[1-9]|1[0-2])$/', $request->month)
            ? Carbon::createFromFormat('!Y-m', $request->month) : now()->startOfMonth();
        $end = $month->copy()->endOfMonth();

        // Every bill of both books that is not cancelled, at its full value (before advance and old metal)
        $invoices = Invoice::allBooks()->with('customer')
            ->whereBetween('billed_at', [$month, $end])
            ->whereNotIn('status', ['cancelled', 'estimate'])
            ->inNumberOrder()->get();
        // Bills made on delivering a custom order
        $orderOf = CustomOrder::whereIn('invoice_id', $invoices->pluck('id'))->get(['id', 'order_no', 'invoice_id'])->keyBy('invoice_id');
        // Orders taken in the month. Their value is an estimate and becomes a sale only when billed, so it is never in the total
        $booked = CustomOrder::with('customer')->where('status', '!=', 'cancelled')
            ->where(fn ($q) => $q->whereBetween('booked_on', [$month->toDateString(), $end])
                ->orWhere(fn ($w) => $w->whereNull('booked_on')->whereBetween('created_at', [$month, $end])))
            ->orderBy('id')->get();

        $days = [];
        for ($d = $month->copy(); $d <= $end; $d->addDay()) {
            $days[$d->toDateString()] = self::EMPTY;
        }
        foreach ($invoices as $inv) {
            $day = $inv->billed_at->toDateString();
            $kind = $orderOf->has($inv->id) ? 'orders' : 'bills';
            $days[$day][$kind] += $inv->saleValue();
            $days[$day]["{$kind}_n"]++;
            $days[$day]['total'] += $inv->saleValue();
        }
        foreach ($booked as $order) {
            $day = $order->orderDate()->toDateString();
            $days[$day]['booked'] += (float) $order->estimated_amount;
            $days[$day]['booked_n']++;
        }
        $days = collect($days);

        $steps = self::steps($days->pluck($view));
        $sum = collect(self::EMPTY)->map(fn ($v, $k) => $days->sum($k));
        $active = $days->filter(fn ($d) => $d[$view] > 0);
        $day = is_string($request->day) && $days->has($request->day) ? $request->day : null;

        return view('nongst.heatmap', [
            'view' => $view, 'month' => $month, 'days' => $days, 'sum' => $sum, 'steps' => $steps,
            'level' => fn (float $v) => self::level($v, $steps),
            'weeks' => $days->keys()->groupBy(fn ($d) => Carbon::parse($d)->startOfWeek(Carbon::MONDAY)->toDateString()),
            'best' => $active->isEmpty() ? null : $active->sortByDesc($view)->keys()->first(),
            'average' => $active->isEmpty() ? 0 : $active->avg($view), 'activeDays' => $active->count(),
            'day' => $day, 'orderOf' => $orderOf,
            'dayBills' => $day ? $invoices->filter(fn ($i) => $i->billed_at->toDateString() === $day) : collect(),
            'dayBooked' => $day ? $booked->filter(fn ($o) => $o->orderDate()->toDateString() === $day) : collect(),
        ]);
    }

    /**
     * Upper limit of each colour, light to dark. The days with sales are shared evenly over up to five
     * colours, so one very big day does not make all the others look the same.
     */
    public static function steps(Collection $values): array
    {
        $v = $values->filter(fn ($x) => $x > 0)->map(fn ($x) => round((float) $x, 2))->sort()->values();
        if ($v->isEmpty()) {
            return [];
        }

        return collect(range(1, 5))->map(fn ($i) => $v[(int) ceil($v->count() * $i / 5) - 1])->unique()->values()->all();
    }

    /** 0 = nothing that day, else 1 (lightest) to 5 (darkest); the best day is always the darkest. */
    public static function level(float $value, array $steps): int
    {
        if ($value <= 0 || !$steps) {
            return 0;
        }
        foreach ($steps as $i => $limit) {
            if (round($value, 2) <= $limit) {
                return 5 - count($steps) + $i + 1;
            }
        }

        return 5;
    }
}
