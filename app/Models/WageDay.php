<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** One employee's attendance on one date. */
class WageDay extends Model
{
    public const VALUE = ['P' => 1.0, 'H' => 0.5, 'A' => 0.0];

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['date' => 'date:Y-m-d', 'rate' => 'decimal:2'];
    }

    public function worker()
    {
        return $this->belongsTo(WageWorker::class, 'wage_worker_id');
    }
}
