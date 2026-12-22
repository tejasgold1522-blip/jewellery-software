<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** Final bill figures printed before delivery ("Print only"); no bill exists until the order is delivered. */
    public function up(): void
    {
        Schema::table('custom_orders', function (Blueprint $table) {
            $table->json('final_draft')->nullable()->after('thanked_at');
        });
    }

    public function down(): void
    {
        Schema::table('custom_orders', function (Blueprint $table) {
            $table->dropColumn('final_draft');
        });
    }
};
