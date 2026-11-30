<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Step 2 of 3 merging mart_purchase_orders into purchase_orders: copy every
 * row across, preserving ids verbatim (both tables already use independent
 * random UUIDv4 primary keys — collision risk is negligible, but this is
 * still worth a manual pre-flight check in production: SELECT count(*)
 * FROM mart_purchase_orders mpo JOIN purchase_orders po ON po.id = mpo.id
 * should return 0 before running this against real data).
 *
 * mart_purchase_orders doesn't exist yet in a freshly-migrated test/dev DB
 * that never had the old Mart tables — guard with to_regclass so this
 * migration is a safe no-op there instead of failing on a missing table.
 *
 * stock_movements.reference_type is rewritten from 'mart_purchase_order' to
 * 'purchase_order' for every row written by the old Mart receive flow (the
 * only write site, confirmed via MartPurchaseOrderService.php:148 — no
 * other backend or frontend code reads that literal) so the ledger's own
 * self-description stays consistent with what every NEW receive from here
 * on will write.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (!DB::selectOne("SELECT to_regclass('public.mart_purchase_orders') AS t")->t) {
            return;
        }

        DB::statement('
            INSERT INTO purchase_orders (
                id, tenant_id, branch_id, supplier_id, po_number, status,
                expected_delivery, total_amount, notes, created_by_staff_id,
                created_at, updated_at
            )
            SELECT
                id, tenant_id, branch_id, supplier_id, po_number, status,
                expected_delivery, total_amount, notes, created_by_staff_id,
                created_at, updated_at
            FROM mart_purchase_orders
        ');

        DB::statement("
            INSERT INTO purchase_order_items (
                id, purchase_order_id, target_type, ingredient_id,
                product_id, product_unit_id, item_name, unit_name, qty_per_base,
                quantity_ordered, quantity_received, unit_cost, total_cost, received_at
            )
            SELECT
                id, mart_purchase_order_id, 'product', NULL,
                product_id, product_unit_id, product_name, unit_name, qty_per_base,
                quantity_ordered, quantity_received, unit_cost, total_cost, received_at
            FROM mart_purchase_order_items
        ");

        DB::statement("
            UPDATE stock_movements
            SET reference_type = 'purchase_order'
            WHERE reference_type = 'mart_purchase_order'
        ");
    }

    /**
     * Only undoes this migration's own copy — deletes exactly the rows
     * whose ids still exist in mart_purchase_orders (which migration 3
     * hasn't dropped yet at this point in a reverse run). Does not restore
     * stock_movements.reference_type; treat this whole merge as a one-way
     * door past migration 3.
     */
    public function down(): void
    {
        if (!DB::selectOne("SELECT to_regclass('public.mart_purchase_orders') AS t")->t) {
            return;
        }

        DB::statement('
            DELETE FROM purchase_order_items
            WHERE purchase_order_id IN (SELECT id FROM mart_purchase_orders)
              AND target_type = \'product\'
        ');
        DB::statement('DELETE FROM purchase_orders WHERE id IN (SELECT id FROM mart_purchase_orders)');
    }
};
