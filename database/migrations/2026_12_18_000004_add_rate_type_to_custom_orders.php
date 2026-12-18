<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** fixed = rate fixed at booking; delivery = billed at the rate on the day of delivery (booking rate is only for the estimate). */
    public function up(): void
    {
        Schema::table('custom_orders', function (Blueprint $table) {
            $table->string('rate_type', 10)->default('fixed')->after('locked_rate');
        });
    }

    public function down(): void
    {
        Schema::table('custom_orders', function (Blueprint $table) {
            $table->dropColumn('rate_type');
        });
    }
};
