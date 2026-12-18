<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** A sample / model piece (e.g. a ring to copy) lent to the karigar; tracked until it comes back. */
class CustomOrderSample extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['given_at' => 'datetime', 'returned_at' => 'datetime'];
    }

    public function order()
    {
        return $this->belongsTo(CustomOrder::class, 'custom_order_id');
    }

    public function karigar()
    {
        return $this->belongsTo(User::class, 'karigar_id');
    }

    public function isOut(): bool
    {
        return $this->returned_at === null;
    }
}
