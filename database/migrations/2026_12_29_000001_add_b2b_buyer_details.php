<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Remembered for the next bill
        Schema::table('customers', function (Blueprint $table) {
            $table->string('gstin', 15)->nullable()->index()->after('pan_number');
            $table->string('company_name', 150)->nullable()->after('gstin');
        });
        // As printed on the bill: later changes to the customer never alter an old invoice
        Schema::table('invoices', function (Blueprint $table) {
            $table->string('buyer_gstin', 15)->nullable()->index()->after('customer_name');
            $table->string('buyer_name', 150)->nullable()->after('buyer_gstin');
            $table->string('buyer_address', 255)->nullable()->after('buyer_name');
        });
    }

    public function down(): void
    {
        Schema::table('invoices', fn (Blueprint $table) => $table->dropColumn(['buyer_gstin', 'buyer_name', 'buyer_address']));
        Schema::table('customers', fn (Blueprint $table) => $table->dropColumn(['gstin', 'company_name']));
    }
};
