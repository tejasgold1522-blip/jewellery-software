<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** Existing bullion entries stay in the GST book (visible in the main app as before). */
    public function up(): void
    {
        Schema::table('bullion_entries', function (Blueprint $table) {
            $table->boolean('is_gst')->default(true)->after('voucher_no');
            $table->index(['is_gst', 'customer_id']);
        });
    }

    public function down(): void
    {
        Schema::table('bullion_entries', function (Blueprint $table) {
            $table->dropIndex(['is_gst', 'customer_id']);
            $table->dropColumn('is_gst');
        });
    }
};
