<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** Karigar's line of work (e.g. Gold ornaments, Stone setting). */
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('specialization', 120)->nullable()->after('phone');
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn('specialization');
        });
    }
};
