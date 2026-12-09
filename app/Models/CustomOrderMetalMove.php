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

    /** Effect on the karigar's fine balance (+ = karigar holds more of our metal). */
    public function signedFine(): float
    {
        return match ($this->type) {
            'issue' => (float) $this->fine_weight,
            default => -((float) $this->fine_weight + (float) $this->wastage_fine),
        };
    }
}
