<?php

namespace App\Services;

use App\Models\CustomOrderMetalMove;
use Illuminate\Support\Carbon;

/**
 * Metal given to and taken from one karigar, date by date with a running fine balance.
 * Only entries of orders the current panel can see (GST orders in the main app, all in Private Books).
 */
class KarigarLedger
{
    /** [metal => opening, rows, given, taken, wastage, closing] in unrounded fine grams (+ = karigar holds our metal). */
    public static function build(int $karigarId, ?Carbon $from = null, ?Carbon $to = null): array
    {
        $moves = CustomOrderMetalMove::with('order')->whereHas('order')->where('karigar_id', $karigarId)
            ->when($to, fn ($q) => $q->where('moved_at', '<=', $to->copy()->endOfDay()))
            ->orderBy('moved_at')->orderBy('id')->get()->groupBy('metal_type');

        $out = [];
        foreach ($moves->has('Silver') ? ['Gold', 'Silver'] : ['Gold'] as $metal) {
            $s = ['opening' => 0.0, 'rows' => [], 'given' => 0.0, 'taken' => 0.0, 'wastage' => 0.0];
            $balance = 0.0;
            foreach ($moves->get($metal, []) as $m) {
                $balance = self::settle($balance + $m->signedFine());
                if ($from && $m->moved_at->lt($from->copy()->startOfDay())) {
                    $s['opening'] = $balance;
                    continue;
                }
                $given = $m->type === 'issue' ? $m->exactFine() : 0.0;
                $taken = $m->type === 'issue' ? 0.0 : $m->exactFine();
                $wastage = $m->type === 'receive' ? $m->exactWastage() : 0.0;
                $s['given'] += $given;
                $s['taken'] += $taken;
                $s['wastage'] += $wastage;
                $s['rows'][] = ['move' => $m, 'details' => self::details($m), 'given' => $given, 'taken' => $taken, 'wastage' => $wastage, 'balance' => $balance];
            }
            $s['closing'] = $balance;
            $out[$metal] = $s;
        }

        return $out;
    }

    private static function details(CustomOrderMetalMove $m): string
    {
        $items = $m->order->itemList();
        $piece = $m->item_index !== null && isset($items[$m->item_index]) ? $items[$m->item_index]['name'] : $m->order->title;
        $text = match ($m->type) {
            'issue' => 'Metal given' . ($m->form ? " ({$m->form})" : ''),
            'return' => 'Metal taken back' . ($m->form ? " ({$m->form})" : ''),
            default => "Piece received: {$piece}" . ((float) $m->stone_weight > 0 ? ', stone ' . number_format((float) $m->stone_weight, 3) . ' g less' : ''),
        };

        return $text . ($m->notes ? " - {$m->notes}" : '');
    }

    /** What a scale cannot show counts as settled. */
    private static function settle(float $v): float
    {
        return abs($v) <= 0.0005 ? 0.0 : round($v, 7);
    }
}
