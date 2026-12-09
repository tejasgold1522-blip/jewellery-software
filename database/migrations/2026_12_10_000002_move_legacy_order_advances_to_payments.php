<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/** Orders booked before the order desk kept their advance in one number: turn it into a receipt. */
return new class extends Migration
{
    public function up(): void
    {
        $orders = DB::table('custom_orders')->where('advance_paid', '>', 0)
            ->whereNotExists(fn ($q) => $q->select(DB::raw(1))->from('custom_order_payments')->whereColumn('custom_order_payments.custom_order_id', 'custom_orders.id'))
            ->get(['id', 'advance_paid', 'created_at']);

        foreach ($orders as $o) {
            DB::table('custom_order_payments')->insert([
                'custom_order_id' => $o->id,
                'receipt_no' => 'OA-OLD-' . str_pad((string) $o->id, 4, '0', STR_PAD_LEFT),
                'amount' => $o->advance_paid,
                'method' => 'cash',
                'paid_at' => $o->created_at ?? now(),
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }
    }

    public function down(): void
    {
        DB::table('custom_order_payments')->where('receipt_no', 'like', 'OA-OLD-%')->delete();
    }
};
