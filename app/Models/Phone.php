<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** A phone paired with this PC through the JewelERP Android app. */
class Phone extends Model
{
    protected $guarded = ['id'];
    protected $hidden = ['secret'];

    protected function casts(): array
    {
        return ['secret' => 'encrypted', 'last_seen_at' => 'datetime', 'revoked_at' => 'datetime'];
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function entries()
    {
        return $this->hasMany(PhoneEntry::class);
    }
}
