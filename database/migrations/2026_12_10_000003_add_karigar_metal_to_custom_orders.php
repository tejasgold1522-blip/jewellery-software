<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('custom_orders', function (Blueprint $table) {
            $table->foreignId('karigar_id')->nullable()->after('customer_id')->constrained('users')->nullOnDelete();
            $table->timestamp('assigned_at')->nullable()->after('karigar_id');
        });

        // Karigar metal ledger per order: metal issued (any purity), metal returned, finished piece received
        Schema::create('custom_order_metal_moves', function (Blueprint $table) {
            $table->id();
            $table->foreignId('custom_order_id')->constrained()->cascadeOnDelete();
            $table->foreignId('karigar_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('voucher_no', 40)->unique();
            $table->string('type', 10); // issue, return, receive
            $table->string('metal_type', 10);
            $table->string('form', 40)->nullable(); // bar, old gold, scrap, finished piece…
            $table->decimal('weight', 12, 3);
            $table->decimal('stone_weight', 12, 3)->default(0);
            $table->decimal('purity_pct', 6, 2);
            $table->decimal('fine_weight', 12, 3);
            $table->decimal('wastage_pct', 6, 2)->default(0);
            $table->decimal('wastage_fine', 12, 3)->default(0);
            $table->decimal('labour_charge', 12, 2)->default(0);
            $table->string('notes')->nullable();
            $table->timestamp('moved_at');
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamps();
            $table->index(['karigar_id', 'metal_type']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('custom_order_metal_moves');
        Schema::table('custom_orders', function (Blueprint $table) {
            $table->dropConstrainedForeignId('karigar_id');
            $table->dropColumn('assigned_at');
        });
    }
};
