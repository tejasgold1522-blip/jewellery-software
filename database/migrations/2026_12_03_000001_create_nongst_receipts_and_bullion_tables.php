<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Separate book for non-GST bills: hidden from the main app, visible only in the non-GST panel
        Schema::table('invoices', function (Blueprint $table) {
            $table->boolean('is_gst')->default(true)->after('gst_type');
            $table->index(['is_gst', 'customer_id']);
        });

        // Independent credentials for the non-GST panel (not linked to staff users)
        Schema::create('nongst_accounts', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('username', 60)->unique();
            $table->string('password');
            $table->rememberToken();
            $table->timestamp('last_login_at')->nullable();
            $table->timestamps();
        });

        // Date-wise customer payments; allocated FIFO to the oldest open invoices of the same book
        Schema::create('customer_receipts', function (Blueprint $table) {
            $table->id();
            $table->string('receipt_no', 40)->unique();
            $table->foreignId('customer_id')->constrained()->cascadeOnDelete();
            $table->foreignId('branch_id')->nullable()->constrained()->nullOnDelete();
            $table->boolean('is_gst')->default(true);
            $table->decimal('amount', 14, 2);
            $table->decimal('unallocated_amount', 14, 2)->default(0); // advance left after settling all dues
            $table->string('method', 30);
            $table->string('reference_no', 80)->nullable();
            $table->timestamp('received_at');
            $table->text('notes')->nullable();
            $table->foreignId('received_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['customer_id', 'is_gst', 'received_at']);
        });

        Schema::table('invoice_payments', function (Blueprint $table) {
            $table->foreignId('receipt_id')->nullable()->after('invoice_id')->constrained('customer_receipts')->cascadeOnDelete();
        });

        // Bullion ledger. Signed deltas from the shop's view:
        //   cash_delta  > 0 → party owes us money (receivable), < 0 → we owe party (payable)
        //   metal_delta > 0 → party owes us fine metal (to collect), < 0 → we owe party metal (to give)
        Schema::create('bullion_entries', function (Blueprint $table) {
            $table->id();
            $table->string('voucher_no', 40)->index();
            $table->foreignId('customer_id')->constrained()->cascadeOnDelete();
            $table->foreignId('branch_id')->nullable()->constrained()->nullOnDelete();
            $table->date('entry_date');
            $table->string('type', 30); // opening, sale_fixed, metal_issue, rate_fix_sale, purchase_fixed, metal_receipt, rate_fix_purchase, cash_receipt, cash_payment
            $table->string('metal', 20)->nullable(); // Gold, Silver
            $table->decimal('gross_weight', 12, 3)->default(0);
            $table->decimal('purity_pct', 6, 2)->default(0);
            $table->decimal('fine_weight', 12, 3)->default(0);
            $table->decimal('rate', 12, 2)->default(0); // ₹ per gram fine
            $table->decimal('metal_amount', 14, 2)->default(0);
            $table->decimal('gst_rate', 5, 2)->default(0);
            $table->decimal('gst_amount', 12, 2)->default(0);
            $table->decimal('total_amount', 14, 2)->default(0);
            $table->decimal('cash_delta', 14, 2)->default(0);
            $table->decimal('metal_delta', 12, 3)->default(0);
            $table->string('payment_method', 30)->nullable();
            $table->string('reference_no', 80)->nullable();
            $table->text('notes')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['customer_id', 'entry_date']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('bullion_entries');
        Schema::table('invoice_payments', function (Blueprint $table) {
            $table->dropConstrainedForeignId('receipt_id');
        });
        Schema::dropIfExists('customer_receipts');
        Schema::dropIfExists('nongst_accounts');
        Schema::table('invoices', function (Blueprint $table) {
            $table->dropIndex(['is_gst', 'customer_id']);
            $table->dropColumn('is_gst');
        });
    }
};
