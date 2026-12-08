<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Old metal taken in against a non-GST estimate (Fast Billing). Kept apart from the
 * main old-gold register so it only ever shows in the private non-GST panel.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('estimate_exchange_lines', function (Blueprint $table) {
            $table->id();
            $table->foreignId('invoice_id')->constrained('invoices')->cascadeOnDelete();
            $table->string('metal_type', 20);
            $table->string('purity', 10)->nullable();
            $table->decimal('weight', 10, 3);
            $table->decimal('rate', 12, 2)->nullable();
            $table->decimal('amount', 14, 2);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('estimate_exchange_lines');
    }
};
