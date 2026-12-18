<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** Sample / model pieces lent to the karigar for a custom order (not part of the metal balance). */
    public function up(): void
    {
        Schema::create('custom_order_samples', function (Blueprint $table) {
            $table->id();
            $table->foreignId('custom_order_id')->constrained()->cascadeOnDelete();
            $table->foreignId('karigar_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('description', 150);
            $table->decimal('weight', 10, 3)->nullable();
            $table->string('notes', 200)->nullable();
            $table->timestamp('given_at')->nullable();
            $table->timestamp('returned_at')->nullable();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('custom_order_samples');
    }
};
