<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * On MySQL / MariaDB the first non-null timestamp column of a table was created with
     * "ON UPDATE CURRENT_TIMESTAMP", so any later update of the row (e.g. applying the payment
     * to a bill) reset back-dated bill dates to the current time. Keep the default, drop the auto-update.
     */
    private const COLUMNS = [
        'invoices' => 'billed_at',
        'invoice_payments' => 'paid_at',
        'customer_receipts' => 'received_at',
        'custom_order_payments' => 'paid_at',
        'custom_order_metal_moves' => 'moved_at',
        'login_histories' => 'logged_in_at',
        'metal_rates' => 'effective_at',
    ];

    public function up(): void
    {
        if (!in_array(DB::getDriverName(), ['mysql', 'mariadb'], true)) {
            return;
        }
        foreach (self::COLUMNS as $table => $column) {
            $col = DB::selectOne('select extra from information_schema.columns where table_schema = database() and table_name = ? and column_name = ?', [$table, $column]);
            if ($col && stripos((string) $col->extra, 'on update') !== false) {
                DB::statement("ALTER TABLE `{$table}` MODIFY `{$column}` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP");
            }
        }
    }

    public function down(): void
    {
        // Not restored: the auto-update was never wanted.
    }
};
