<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** The exact fine (weight × touch) when the counter rounds the fine it credits; never printed. */
    public function up(): void
    {
        Schema::table('bullion_entries', function (Blueprint $table) {
            $table->decimal('calc_fine_weight', 12, 4)->nullable()->after('fine_weight');
        });
    }

    public function down(): void
    {
        Schema::table('bullion_entries', function (Blueprint $table) {
            $table->dropColumn('calc_fine_weight');
        });
    }
};
