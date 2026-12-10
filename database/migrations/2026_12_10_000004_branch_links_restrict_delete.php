<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Deleting a branch used to delete every bill, stock item, scheme and order of that branch
 * (ON DELETE CASCADE). Business records now block the delete instead (RESTRICT).
 */
return new class extends Migration
{
    private const LINKS = [
        'invoices' => ['branch_id'], 'inventory_items' => ['branch_id'], 'gold_schemes' => ['branch_id'],
        'custom_orders' => ['branch_id'], 'purchase_invoices' => ['branch_id'], 'purchase_orders' => ['branch_id'],
        'old_gold_purchases' => ['branch_id'], 'repair_jobs' => ['branch_id'], 'manufacturing_orders' => ['branch_id'],
        'sales_returns' => ['branch_id'], 'stock_movements' => ['branch_id'], 'stock_adjustments' => ['branch_id'],
        'vouchers' => ['branch_id'], 'expenses' => ['branch_id'], 'salary_payments' => ['branch_id'],
        'attendances' => ['branch_id'], 'leave_requests' => ['branch_id'], 'consumables' => ['branch_id'],
        'stock_transfers' => ['from_branch_id', 'to_branch_id'],
    ];

    public function up(): void
    {
        $this->relink('restrict');
    }

    public function down(): void
    {
        $this->relink('cascade');
    }

    private function relink(string $rule): void
    {
        // SQLite (tests) can't alter foreign keys in place; the controller check covers it there
        if (!in_array(DB::getDriverName(), ['mysql', 'mariadb'], true)) {
            return;
        }
        foreach (self::LINKS as $table => $columns) {
            if (!Schema::hasTable($table)) {
                continue;
            }
            Schema::table($table, function (Blueprint $t) use ($table, $columns, $rule) {
                foreach ($columns as $col) {
                    $t->dropForeign([$col]);
                    $t->foreign($col)->references('id')->on('branches')->onDelete($rule);
                }
            });
        }
    }
};
