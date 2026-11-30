<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Step 3 of 3 merging mart_purchase_orders into purchase_orders: every row
 * (restaurant-original + mart-backfilled by the previous two migrations)
 * now has a target_type set, so it's safe to lock that down — NOT NULL,
 * plus a CHECK constraint as the last line of defense independent of
 * application-level validation (FormRequest/Service), ensuring a row can
 * never end up with e.g. target_type='ingredient' but a product_id set.
 *
 * product_unit_id is deliberately left unconstrained by the CHECK for
 * target_type='product' rows — it was already optional on the old
 * mart_purchase_order_items table, unchanged here.
 */
return new class extends Migration
{
    public function up(): void
    {
        // Laravel's enum ->change() regenerates an invalid "ALTER COLUMN
        // TYPE ... CHECK (...)" statement on Postgres (CHECK isn't valid
        // inside a column TYPE clause) — the enum's own check constraint
        // from migration 008 is untouched and still enforced, so a plain
        // SET NOT NULL is all that's actually needed here.
        DB::statement('ALTER TABLE purchase_order_items ALTER COLUMN target_type SET NOT NULL');

        DB::statement('
            ALTER TABLE purchase_order_items
            ADD CONSTRAINT purchase_order_items_target_consistency_check
            CHECK (
                (target_type = \'ingredient\' AND ingredient_id IS NOT NULL AND product_id IS NULL AND product_unit_id IS NULL)
                OR
                (target_type = \'product\' AND product_id IS NOT NULL AND ingredient_id IS NULL)
            )
        ');

        Schema::dropIfExists('mart_purchase_order_items');
        Schema::dropIfExists('mart_purchase_orders');
    }

    public function down(): void
    {
        DB::statement('ALTER TABLE purchase_order_items DROP CONSTRAINT IF EXISTS purchase_order_items_target_consistency_check');
        DB::statement('ALTER TABLE purchase_order_items ALTER COLUMN target_type DROP NOT NULL');

        // mart_purchase_orders/mart_purchase_order_items are NOT recreated —
        // dropping them is the point of this migration; rolling back past
        // this step does not restore the old Mart-specific tables.
    }
};
