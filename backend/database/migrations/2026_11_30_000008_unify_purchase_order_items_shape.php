<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Step 1 of 3 merging mart_purchase_order_items into purchase_order_items:
 * add the polymorphic shape (target_type + product_id/product_unit_id +
 * item_name/unit_name/qty_per_base snapshot fields, mirroring what
 * mart_purchase_order_items already had) and rename unit_price/total_price
 * to unit_cost/total_cost (matching ingredients.unit_cost/
 * inventory_transactions.unit_cost/stock_movements.unit_cost naming already
 * used everywhere else in this schema — the restaurant PO's old names were
 * the lone outlier).
 *
 * ingredient_id becomes nullable here (a product-target row has none) — its
 * existing restrictOnDelete FK is dropped and re-added around the
 * nullability change since Postgres won't let a column with a constraint
 * change shape in one step the way a bare column can.
 *
 * Every EXISTING row is backfilled as target_type='ingredient' in the same
 * migration (not deferred to the next one) since this is purely a
 * same-table, same-tenant-data operation — no cross-table copy yet, that's
 * step 2's job.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('purchase_order_items', function (Blueprint $table) {
            $table->enum('target_type', ['ingredient', 'product'])->nullable()->after('purchase_order_id');
            $table->foreignUuid('product_id')->nullable()->after('ingredient_id')
                ->constrained('products')->restrictOnDelete();
            $table->foreignUuid('product_unit_id')->nullable()->after('product_id')
                ->constrained('product_units')->nullOnDelete();
            $table->string('item_name', 200)->nullable()->after('product_unit_id');
            $table->string('unit_name', 50)->nullable()->after('item_name');
            $table->decimal('qty_per_base', 12, 3)->default(1)->after('unit_name');
        });

        Schema::table('purchase_order_items', function (Blueprint $table) {
            $table->dropForeign(['ingredient_id']);
        });
        Schema::table('purchase_order_items', function (Blueprint $table) {
            $table->uuid('ingredient_id')->nullable()->change();
        });
        Schema::table('purchase_order_items', function (Blueprint $table) {
            $table->foreign('ingredient_id')->references('id')->on('ingredients')->restrictOnDelete();
        });

        Schema::table('purchase_order_items', function (Blueprint $table) {
            $table->renameColumn('unit_price', 'unit_cost');
            $table->renameColumn('total_price', 'total_cost');
        });

        DB::statement("
            UPDATE purchase_order_items
            SET target_type = 'ingredient',
                item_name = ingredients.name,
                unit_name = ingredients.unit,
                qty_per_base = 1
            FROM ingredients
            WHERE purchase_order_items.ingredient_id = ingredients.id
              AND purchase_order_items.target_type IS NULL
        ");
    }

    /**
     * Reverts the schema shape, not the backfilled data — rolling back a
     * data-bearing merge migration is inherently lossy past this point,
     * same as any other irreversible consolidation migration.
     */
    public function down(): void
    {
        Schema::table('purchase_order_items', function (Blueprint $table) {
            $table->renameColumn('unit_cost', 'unit_price');
            $table->renameColumn('total_cost', 'total_price');
        });

        Schema::table('purchase_order_items', function (Blueprint $table) {
            $table->dropForeign(['ingredient_id']);
        });
        Schema::table('purchase_order_items', function (Blueprint $table) {
            $table->uuid('ingredient_id')->nullable(false)->change();
        });
        Schema::table('purchase_order_items', function (Blueprint $table) {
            $table->foreign('ingredient_id')->references('id')->on('ingredients')->restrictOnDelete();
        });

        Schema::table('purchase_order_items', function (Blueprint $table) {
            $table->dropConstrainedForeignId('product_unit_id');
            $table->dropConstrainedForeignId('product_id');
            $table->dropColumn(['target_type', 'item_name', 'unit_name', 'qty_per_base']);
        });
    }
};
