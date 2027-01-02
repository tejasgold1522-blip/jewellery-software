<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Daily-wage employees: no login needed
        Schema::create('wage_workers', function (Blueprint $table) {
            $table->id();
            $table->string('name', 100);
            $table->string('phone', 15)->nullable();
            $table->string('work', 100)->nullable();
            $table->decimal('daily_rate', 10, 2);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });
        Schema::create('wage_vouchers', function (Blueprint $table) {
            $table->id();
            $table->string('voucher_no', 30)->unique();
            $table->foreignId('wage_worker_id')->constrained()->restrictOnDelete();
            $table->date('from_date');
            $table->date('to_date');
            $table->json('marks');                     // date => P | H | A, as it was when paid
            $table->decimal('days', 5, 1);
            $table->decimal('rate', 10, 2);
            $table->decimal('extra', 10, 2)->default(0);
            $table->decimal('deduction', 10, 2)->default(0);
            $table->decimal('amount', 12, 2);
            $table->string('method', 20)->default('cash');
            $table->string('note', 255)->nullable();
            $table->date('paid_on')->index();          // may be an earlier date; created_at keeps when it was entered
            $table->string('signed_copy')->nullable();
            $table->timestamp('cancelled_at')->nullable();
            $table->foreignId('created_by')->nullable();
            $table->timestamps();
        });
        Schema::create('wage_days', function (Blueprint $table) {
            $table->id();
            $table->foreignId('wage_worker_id')->constrained()->cascadeOnDelete();
            $table->date('date');
            $table->string('mark', 1);                 // P present, H half day, A absent
            $table->decimal('rate', 10, 2);
            $table->foreignId('wage_voucher_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamps();
            $table->unique(['wage_worker_id', 'date']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('wage_days');
        Schema::dropIfExists('wage_vouchers');
        Schema::dropIfExists('wage_workers');
    }
};
