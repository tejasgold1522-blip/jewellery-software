<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('custom_orders', function (Blueprint $table) {
            $table->decimal('wastage_pct', 5, 2)->default(0)->after('locked_rate');
            $table->string('making_charge_type', 10)->default('per_gram')->after('wastage_pct'); // per_gram | fixed
        });
    }

    public function down(): void
    {
        Schema::table('custom_orders', function (Blueprint $table) {
            $table->dropColumn(['wastage_pct', 'making_charge_type']);
        });
    }
};
