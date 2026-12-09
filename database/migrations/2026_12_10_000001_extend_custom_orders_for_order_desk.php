<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('custom_orders', function (Blueprint $table) {
            // null = not decided yet; true = billed with GST; false = billed in the private non-GST book
            $table->boolean('is_gst')->nullable()->after('status');
            $table->json('photos')->nullable()->after('reference_image');
            $table->decimal('making_charge', 12, 2)->default(0)->after('locked_rate');
            $table->foreignId('created_by')->nullable()->after('invoice_id')->constrained('users')->nullOnDelete();
            $table->timestamp('delivered_at')->nullable()->after('expected_delivery');
            $table->index(['is_gst', 'status']);
        });

        Schema::create('custom_order_payments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('custom_order_id')->constrained()->cascadeOnDelete();
            $table->string('receipt_no', 40)->unique();
            $table->decimal('amount', 14, 2);
            $table->string('method', 20)->default('cash');
            $table->string('reference', 60)->nullable();
            $table->timestamp('paid_at');
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('custom_order_payments');
        Schema::table('custom_orders', function (Blueprint $table) {
            $table->dropIndex(['is_gst', 'status']);
            $table->dropConstrainedForeignId('created_by');
            $table->dropColumn(['is_gst', 'photos', 'making_charge', 'delivered_at']);
        });
    }
};
