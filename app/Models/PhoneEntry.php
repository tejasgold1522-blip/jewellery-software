<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class PhoneEntry extends Model
{
    public const TYPES = [
        'order.create' => 'New custom order', 'order.pay' => 'Advance', 'order.assign' => 'Given to karigar', 'order.metal' => 'Karigar metal',
        'order.status' => 'Order status', 'order.hallmark' => 'Sent to hallmark', 'order.hallmark_back' => 'Back from hallmark',
        'karigar.create' => 'New karigar', 'bill.create' => 'Fast bill',
    ];

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['payload' => 'array', 'result' => 'array', 'made_at' => 'datetime'];
    }

    public function phone()
    {
        return $this->belongsTo(Phone::class);
    }
}
