<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** Old metal advance: the % the shop credits (may be lower than the tested touch). */
    public function up(): void
    {
        Schema::table('custom_order_payments', function (Blueprint $table) {
            $table->decimal('calc_pct', 6, 2)->nullable()->after('purity_pct');
        });
    }

    public function down(): void
    {
        Schema::table('custom_order_payments', function (Blueprint $table) {
            $table->dropColumn('calc_pct');
        });
    }
};
