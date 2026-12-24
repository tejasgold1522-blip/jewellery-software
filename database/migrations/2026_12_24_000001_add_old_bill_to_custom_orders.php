<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** Orders booked in the old bill book and entered later: their old bill number and order date. */
    public function up(): void
    {
        Schema::table('custom_orders', function (Blueprint $table) {
            $table->string('old_bill_no', 40)->nullable()->after('order_no')->index();
            $table->date('booked_on')->nullable()->after('old_bill_no');
        });
    }

    public function down(): void
    {
        Schema::table('custom_orders', function (Blueprint $table) {
            $table->dropIndex(['old_bill_no']);
            $table->dropColumn(['old_bill_no', 'booked_on']);
        });
    }
};
