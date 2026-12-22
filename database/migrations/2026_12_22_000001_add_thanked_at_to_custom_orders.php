<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** When the thank you note was last opened on WhatsApp after delivery. */
    public function up(): void
    {
        Schema::table('custom_orders', function (Blueprint $table) {
            $table->timestamp('thanked_at')->nullable()->after('ready_notified_at');
        });
    }

    public function down(): void
    {
        Schema::table('custom_orders', function (Blueprint $table) {
            $table->dropColumn('thanked_at');
        });
    }
};
