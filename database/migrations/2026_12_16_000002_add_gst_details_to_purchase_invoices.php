<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** Purchase bills: GST (input tax credit) or non-GST (Private Books), with the supplier's own bill no and tax split. */
    public function up(): void
    {
        Schema::table('purchase_invoices', function (Blueprint $table) {
            $table->boolean('is_gst')->default(true)->after('bill_no');
            $table->string('supplier_bill_no', 40)->nullable()->after('is_gst');
            $table->string('item_name', 120)->nullable()->after('bill_date');
            $table->string('hsn', 10)->nullable()->after('item_name');
            $table->decimal('metal_rate', 12, 2)->nullable()->after('metal_weight');
            $table->decimal('taxable_value', 14, 2)->default(0)->after('making_amount');
            $table->decimal('gst_rate', 5, 2)->default(0)->after('taxable_value');
            $table->string('gst_type', 10)->default('intra')->after('gst_rate');
            $table->decimal('cgst_amount', 14, 2)->default(0)->after('gst_type');
            $table->decimal('sgst_amount', 14, 2)->default(0)->after('cgst_amount');
            $table->decimal('igst_amount', 14, 2)->default(0)->after('sgst_amount');
            $table->decimal('round_off', 10, 2)->default(0)->after('gst_amount');
            $table->string('payment_method', 20)->nullable()->after('paid_amount');
            $table->text('notes')->nullable()->after('status');
            $table->foreignId('created_by')->nullable()->after('notes')->constrained('users')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('purchase_invoices', function (Blueprint $table) {
            $table->dropConstrainedForeignId('created_by');
            $table->dropColumn(['is_gst', 'supplier_bill_no', 'item_name', 'hsn', 'metal_rate', 'taxable_value', 'gst_rate', 'gst_type',
                'cgst_amount', 'sgst_amount', 'igst_amount', 'round_off', 'payment_method', 'notes']);
        });
    }
};
