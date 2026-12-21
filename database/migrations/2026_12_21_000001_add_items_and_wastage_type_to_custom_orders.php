<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * items: several pieces on one order [{name, weight, notes}].
     * wastage_type: pct = wastage_pct of the weight; fixed = wastage_g grams on the whole order.
     */
    public function up(): void
    {
        Schema::table('custom_orders', function (Blueprint $table) {
            $table->json('items')->nullable()->after('title');
            $table->string('wastage_type', 10)->default('pct')->after('wastage_pct');
            $table->decimal('wastage_g', 10, 3)->default(0)->after('wastage_type');
        });
    }

    public function down(): void
    {
        Schema::table('custom_orders', function (Blueprint $table) {
            $table->dropColumn(['items', 'wastage_type', 'wastage_g']);
        });
    }
};
