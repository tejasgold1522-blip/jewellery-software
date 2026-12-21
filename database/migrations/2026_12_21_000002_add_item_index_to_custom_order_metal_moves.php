<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** Which item of a several-item order a received piece is (0-based); null = the whole order. */
    public function up(): void
    {
        Schema::table('custom_order_metal_moves', function (Blueprint $table) {
            $table->unsignedSmallInteger('item_index')->nullable()->after('karigar_id');
        });
    }

    public function down(): void
    {
        Schema::table('custom_order_metal_moves', function (Blueprint $table) {
            $table->dropColumn('item_index');
        });
    }
};
