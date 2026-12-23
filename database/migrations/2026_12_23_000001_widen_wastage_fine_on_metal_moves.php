<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** Fine wastage unrounded (0.260 g × 91.6 % = 0.23816 g), so converting it back gives the grams entered. */
    public function up(): void
    {
        Schema::table('custom_order_metal_moves', function (Blueprint $table) {
            $table->decimal('wastage_fine', 16, 7)->default(0)->change();
        });
    }

    public function down(): void
    {
        Schema::table('custom_order_metal_moves', function (Blueprint $table) {
            $table->decimal('wastage_fine', 12, 3)->default(0)->change();
        });
    }
};
