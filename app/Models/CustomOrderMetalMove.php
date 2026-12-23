<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * One karigar metal movement on a custom order. Fine = net weight × purity %.
 * Balance with karigar = fine issued − fine returned − fine in piece − wastage allowed.
 */
class CustomOrderMetalMove extends Model
{
    protected $guarded = ['id'];

    public const TYPES = ['issue' => 'Metal issued', 'return' => 'Metal returned', 'receive' => 'Piece received'];

    protected function casts(): array
    {
        return ['moved_at' => 'datetime'];
    }

    public function order()
    {
        return $this->belongsTo(CustomOrder::class, 'custom_order_id');
    }

    public function karigar()
    {
        return $this->belongsTo(User::class, 'karigar_id');
    }

    /** Fine from the weighed grams, unrounded: 0.685 g × 91.6 % must convert back to 0.685 g, not 0.684 g. */
    public function exactFine(): float
    {
        return ((float) $this->weight - (float) $this->stone_weight) * (float) $this->purity_pct / 100;
    }

    /** Fine wastage allowed, unrounded: % of the net weight, or the fixed grams entered at the piece's purity. */
    public function exactWastage(): float
    {
        if ((float) $this->wastage_pct > 0) {
            return ((float) $this->weight - (float) $this->stone_weight) * (float) $this->wastage_pct / 100;
        }
        $purity = (float) $this->purity_pct;

        return $purity > 0 ? round((float) $this->wastage_fine * 100 / $purity, 3) * $purity / 100 : (float) $this->wastage_fine;
    }

    /** Effect on the karigar's fine balance (+ = karigar holds more of our metal). */
    public function signedFine(): float
    {
        return match ($this->type) {
            'issue' => $this->exactFine(),
            default => -($this->exactFine() + $this->exactWastage()),
        };
    }
}
