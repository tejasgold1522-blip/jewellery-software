<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** Advance paid in old metal (any purity): weight × touch = fine, valued at a rate per gram of fine. */
    public function up(): void
    {
        Schema::table('custom_order_payments', function (Blueprint $table) {
            $table->string('metal_type', 10)->nullable()->after('reference');
            $table->decimal('gross_weight', 10, 3)->nullable()->after('metal_type');
            $table->decimal('purity_pct', 6, 2)->nullable()->after('gross_weight');
            $table->decimal('fine_weight', 10, 3)->nullable()->after('purity_pct');
            $table->decimal('metal_rate', 12, 2)->nullable()->after('fine_weight');
        });
    }

    public function down(): void
    {
        Schema::table('custom_order_payments', function (Blueprint $table) {
            $table->dropColumn(['metal_type', 'gross_weight', 'purity_pct', 'fine_weight', 'metal_rate']);
        });
    }
};
