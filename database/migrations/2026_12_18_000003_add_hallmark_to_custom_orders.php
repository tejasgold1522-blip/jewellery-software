<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** Finished piece sent to the hallmarking centre after the karigar hands it over. */
    public function up(): void
    {
        Schema::table('custom_orders', function (Blueprint $table) {
            $table->timestamp('hallmark_sent_at')->nullable()->after('assigned_at');
            $table->timestamp('hallmark_back_at')->nullable()->after('hallmark_sent_at');
            $table->string('huid', 20)->nullable()->after('hallmark_back_at');
        });
    }

    public function down(): void
    {
        Schema::table('custom_orders', function (Blueprint $table) {
            $table->dropColumn(['hallmark_sent_at', 'hallmark_back_at', 'huid']);
        });
    }
};
