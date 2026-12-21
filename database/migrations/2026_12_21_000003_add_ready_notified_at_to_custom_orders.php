<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** When the customer was last told on WhatsApp that the order is ready. */
    public function up(): void
    {
        Schema::table('custom_orders', function (Blueprint $table) {
            $table->timestamp('ready_notified_at')->nullable()->after('hallmark_back_at');
        });
    }

    public function down(): void
    {
        Schema::table('custom_orders', function (Blueprint $table) {
            $table->dropColumn('ready_notified_at');
        });
    }
};
