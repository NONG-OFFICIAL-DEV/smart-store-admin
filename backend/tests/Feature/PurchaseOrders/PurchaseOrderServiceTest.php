<?php

namespace Tests\Feature\PurchaseOrders;

use App\Models\Branch;
use App\Models\Category;
use App\Models\Ingredient;
use App\Models\InventoryStock;
use App\Models\Product;
use App\Models\PurchaseOrder;
use App\Models\StockMovement;
use App\Models\Supplier;
use App\Models\Tenant;
use App\Models\User;
use App\Services\PurchaseOrderService;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

/**
 * Covers the unified purchase_orders/purchase_order_items schema — the
 * restaurant/ingredient system and the old Mart/product system (merged from
 * mart_purchase_orders/mart_purchase_order_items) now share one table, one
 * Service, one Controller, each line item carrying target_type +
 * ingredient_id XOR product_id/product_unit_id.
 *
 * PurchaseOrderController::receive() previously did
 * $ingredient->increment('stock_quantity', ...) — a column that doesn't
 * exist on `ingredients` at all, so every "receive" click fatally errored.
 * The correct logic (InventoryStockService::adjust()) already existed on
 * the dead PurchaseOrder::receive() model method but had zero callers.
 * Also: routes referenced submit/confirm actions that never existed
 * anywhere — without them a PO could never leave 'draft', which also meant
 * `receive` was unreachable from the UI. Both gaps fixed together.
 *
 * The merge also tightens status transitions for every PO regardless of
 * target type: generic update({'status' => ...}) can no longer skip
 * straight from draft to confirmed (the old Mart service allowed this) —
 * partially_received/received are only ever reachable through receive()
 * itself.
 */
class PurchaseOrderServiceTest extends TestCase
{
    use RefreshDatabase;

    private function makeTenantWithOwner(string $name): array
    {
        $owner = User::create([
            'email' => strtolower($name).'@example.test',
            'first_name' => $name,
            'last_name' => 'Owner',
            'is_super_admin' => false,
        ]);

        $tenant = Tenant::create([
            'name' => $name,
            'slug' => strtolower($name).'-'.substr((string) $owner->id, 0, 8),
            'owner_user_id' => $owner->id,
        ]);

        return [$tenant, $owner];
    }

    private function setUpIngredientOrder(string $tenantSlug): array
    {
        [$tenant, $owner] = $this->makeTenantWithOwner($tenantSlug);
        Auth::login($owner);
        $branch = Branch::create(['tenant_id' => $tenant->id, 'name' => 'B', 'address_line1' => 'x', 'city' => 'y']);
        $supplier = Supplier::create(['tenant_id' => $tenant->id, 'name' => 'Acme Supplies']);
        $ingredient = Ingredient::create(['tenant_id' => $tenant->id, 'name' => 'Flour', 'unit' => 'kg']);

        $service = $this->app->make(PurchaseOrderService::class);
        $order = $service->create([
            'branch_id' => $branch->id,
            'supplier_id' => $supplier->id,
            'items' => [
                ['target_type' => 'ingredient', 'ingredient_id' => $ingredient->id, 'quantity_ordered' => 10, 'unit_cost' => 2],
            ],
        ], $tenant->id);

        return [$service, $order, $ingredient, $branch];
    }

    private function setUpProductOrder(string $tenantSlug): array
    {
        [$tenant, $owner] = $this->makeTenantWithOwner($tenantSlug);
        Auth::login($owner);
        $branch = Branch::create(['tenant_id' => $tenant->id, 'name' => 'B', 'address_line1' => 'x', 'city' => 'y']);
        $supplier = Supplier::create(['tenant_id' => $tenant->id, 'name' => 'Acme Supplies']);
        $category = Category::create(['tenant_id' => $tenant->id, 'name' => 'Drinks']);
        $product = Product::create([
            'tenant_id' => $tenant->id,
            'category_id' => $category->id,
            'name' => 'Soda Can',
            'base_price' => 1,
            'stock_quantity' => 0,
        ]);

        $service = $this->app->make(PurchaseOrderService::class);
        $order = $service->create([
            'branch_id' => $branch->id,
            'supplier_id' => $supplier->id,
            'items' => [
                ['target_type' => 'product', 'product_id' => $product->id, 'quantity_ordered' => 10, 'unit_cost' => 2],
            ],
        ], $tenant->id);

        return [$service, $order, $product, $branch];
    }

    public function test_create_generates_po_number_and_computes_total_for_ingredient_targets(): void
    {
        [, $order] = $this->setUpIngredientOrder('TenantA');

        $this->assertStringStartsWith('PO-', $order->po_number);
        $this->assertSame('20.00', $order->total_amount);
        $this->assertSame('draft', $order->status);
        $this->assertSame('ingredient', $order->items->first()->target_type);
    }

    public function test_create_generates_po_number_and_computes_total_for_product_targets(): void
    {
        [, $order] = $this->setUpProductOrder('TenantA2');

        $this->assertStringStartsWith('PO-', $order->po_number);
        $this->assertSame('20.00', $order->total_amount);
        $this->assertSame('draft', $order->status);
        $this->assertSame('product', $order->items->first()->target_type);
        $this->assertSame('Soda Can', $order->items->first()->item_name);
    }

    public function test_create_rejects_mixing_ingredient_and_product_targets_in_one_po(): void
    {
        [$tenant, $owner] = $this->makeTenantWithOwner('TenantMix');
        Auth::login($owner);
        $branch = Branch::create(['tenant_id' => $tenant->id, 'name' => 'B', 'address_line1' => 'x', 'city' => 'y']);
        $supplier = Supplier::create(['tenant_id' => $tenant->id, 'name' => 'Acme Supplies']);
        $ingredient = Ingredient::create(['tenant_id' => $tenant->id, 'name' => 'Flour', 'unit' => 'kg']);
        $category = Category::create(['tenant_id' => $tenant->id, 'name' => 'Drinks']);
        $product = Product::create(['tenant_id' => $tenant->id, 'category_id' => $category->id, 'name' => 'Soda', 'base_price' => 1, 'stock_quantity' => 0]);

        $service = $this->app->make(PurchaseOrderService::class);

        $this->expectException(ValidationException::class);
        $service->create([
            'branch_id' => $branch->id,
            'supplier_id' => $supplier->id,
            'items' => [
                ['target_type' => 'ingredient', 'ingredient_id' => $ingredient->id, 'quantity_ordered' => 1, 'unit_cost' => 1],
                ['target_type' => 'product', 'product_id' => $product->id, 'quantity_ordered' => 1, 'unit_cost' => 1],
            ],
        ], $tenant->id);
    }

    public function test_receive_is_rejected_before_the_po_is_confirmed(): void
    {
        [$service, $order] = $this->setUpIngredientOrder('TenantB');
        $item = $order->items->first();

        $this->expectException(ValidationException::class);
        $service->receive($order, [['id' => $item->id, 'quantity_received' => 5]]);
    }

    public function test_full_workflow_submit_confirm_receive_adjusts_ingredient_stock_via_inventory_ledger(): void
    {
        [$service, $order, $ingredient, $branch] = $this->setUpIngredientOrder('TenantC');
        $item = $order->items->first();

        $service->submit($order);
        $service->confirm($order->refresh());

        $received = $service->receive($order->refresh(), [
            ['id' => $item->id, 'quantity_received' => 4],
        ]);

        $this->assertSame('partially_received', $received->status);
        $stock = InventoryStock::where('branch_id', $branch->id)->where('ingredient_id', $ingredient->id)->first();
        $this->assertSame('4.0000', $stock->quantity_on_hand);
    }

    public function test_confirm_receive_adjusts_product_stock_quantity_and_writes_stock_movement(): void
    {
        [$service, $order, $product, $branch] = $this->setUpProductOrder('TenantC2');
        $item = $order->items->first();

        $service->submit($order);
        $service->confirm($order->refresh());

        $received = $service->receive($order->refresh(), [
            ['id' => $item->id, 'quantity_received' => 10],
        ]);

        $this->assertSame('received', $received->status);
        $this->assertSame(10.0, (float) $product->refresh()->stock_quantity);

        $movement = StockMovement::where('product_id', $product->id)->where('branch_id', $branch->id)->first();
        $this->assertNotNull($movement);
        $this->assertSame('purchase_order', $movement->reference_type);
        $this->assertSame($order->id, $movement->reference_id);
    }

    public function test_receive_clamps_to_remaining_quantity_for_ingredient_targets(): void
    {
        [$service, $order, $ingredient, $branch] = $this->setUpIngredientOrder('TenantE');
        $item = $order->items->first();

        $service->submit($order);
        $service->confirm($order->refresh());
        $service->receive($order->refresh(), [['id' => $item->id, 'quantity_received' => 999]]);

        $stock = InventoryStock::where('branch_id', $branch->id)->where('ingredient_id', $ingredient->id)->first();
        $this->assertSame('10.0000', $stock->quantity_on_hand);
    }

    public function test_receive_clamps_to_remaining_quantity_for_product_targets(): void
    {
        [$service, $order, $product] = $this->setUpProductOrder('TenantE2');
        $item = $order->items->first();

        $service->submit($order);
        $service->confirm($order->refresh());
        $service->receive($order->refresh(), [['id' => $item->id, 'quantity_received' => 999]]);

        $this->assertSame(10.0, (float) $product->refresh()->stock_quantity);
    }

    public function test_receiving_the_full_remaining_quantity_marks_the_po_received(): void
    {
        [$service, $order] = $this->setUpIngredientOrder('TenantD');
        $item = $order->items->first();

        $service->submit($order);
        $service->confirm($order->refresh());
        $received = $service->receive($order->refresh(), [
            ['id' => $item->id, 'quantity_received' => 10],
        ]);

        $this->assertSame('received', $received->status);
    }

    public function test_cannot_submit_a_non_draft_po(): void
    {
        [$service, $order] = $this->setUpIngredientOrder('TenantF');
        $service->submit($order);

        $this->expectException(ValidationException::class);
        $service->submit($order->refresh());
    }

    public function test_update_cannot_jump_status_directly_from_draft_to_confirmed(): void
    {
        [$service, $order] = $this->setUpProductOrder('TenantK');

        $this->expectException(ValidationException::class);
        $service->update($order, [
            'branch_id' => $order->branch_id,
            'supplier_id' => $order->supplier_id,
            'status' => 'confirmed',
        ], $order->tenant_id);
    }

    public function test_update_can_advance_status_one_legal_step_via_generic_update(): void
    {
        [$service, $order] = $this->setUpProductOrder('TenantL');

        $updated = $service->update($order, [
            'branch_id' => $order->branch_id,
            'supplier_id' => $order->supplier_id,
            'status' => 'submitted',
        ], $order->tenant_id);

        $this->assertSame('submitted', $updated->status);
    }

    /**
     * A form that always includes `status` in its update payload (e.g.
     * MartPoForm.vue's status dropdown, pre-filled to the PO's current
     * value) must not have that identity "transition" rejected — only a
     * genuine change of status needs to match the direct-transition map.
     */
    public function test_update_resending_the_same_status_is_a_no_op_not_a_rejected_transition(): void
    {
        [$service, $order] = $this->setUpProductOrder('TenantL2');

        $updated = $service->update($order, [
            'branch_id' => $order->branch_id,
            'supplier_id' => $order->supplier_id,
            'status' => 'draft',
        ], $order->tenant_id);

        $this->assertSame('draft', $updated->status);
    }

    public function test_update_replaces_ingredient_line_items_and_recomputes_total(): void
    {
        [$service, $order, , $branch] = $this->setUpIngredientOrder('TenantG');
        $tenant = Tenant::find($order->tenant_id);
        $ingredient2 = Ingredient::create(['tenant_id' => $tenant->id, 'name' => 'Sugar', 'unit' => 'kg']);

        $updated = $service->update($order, [
            'branch_id' => $order->branch_id,
            'supplier_id' => $order->supplier_id,
            'items' => [
                ['target_type' => 'ingredient', 'ingredient_id' => $ingredient2->id, 'quantity_ordered' => 5, 'unit_cost' => 3],
            ],
        ], $tenant->id);

        $this->assertCount(1, $updated->items);
        $this->assertSame('Sugar', $updated->items->first()->item_name);
        $this->assertSame('15.00', $updated->total_amount);
    }

    public function test_update_replaces_product_line_items_and_recomputes_total(): void
    {
        [$service, $order] = $this->setUpProductOrder('TenantG2');
        $category = Category::where('tenant_id', $order->tenant_id)->first();
        $product2 = Product::create([
            'tenant_id' => $order->tenant_id,
            'category_id' => $category->id,
            'name' => 'Juice Box',
            'base_price' => 1,
            'stock_quantity' => 0,
        ]);

        $updated = $service->update($order, [
            'branch_id' => $order->branch_id,
            'supplier_id' => $order->supplier_id,
            'items' => [
                ['target_type' => 'product', 'product_id' => $product2->id, 'quantity_ordered' => 5, 'unit_cost' => 3],
            ],
        ], $order->tenant_id);

        $this->assertCount(1, $updated->items);
        $this->assertSame('Juice Box', $updated->items->first()->item_name);
        $this->assertSame('15.00', $updated->total_amount);
    }

    public function test_update_item_replacement_is_blocked_once_confirmed(): void
    {
        [$service, $order] = $this->setUpProductOrder('TenantM');
        $service->submit($order);
        $service->confirm($order->refresh());

        $this->expectException(ValidationException::class);
        $service->update($order->refresh(), [
            'branch_id' => $order->branch_id,
            'supplier_id' => $order->supplier_id,
            'items' => [
                ['target_type' => 'product', 'product_id' => $order->items->first()->product_id, 'quantity_ordered' => 1, 'unit_cost' => 1],
            ],
        ], $order->tenant_id);
    }

    public function test_delete_is_blocked_once_a_po_is_submitted(): void
    {
        [$service, $order] = $this->setUpIngredientOrder('TenantG3');
        $service->submit($order);

        $this->expectException(ValidationException::class);
        $service->delete($order->refresh());
    }

    public function test_cancel_is_blocked_once_received(): void
    {
        [$service, $order] = $this->setUpIngredientOrder('TenantH');
        $item = $order->items->first();
        $service->submit($order);
        $service->confirm($order->refresh());
        $service->receive($order->refresh(), [['id' => $item->id, 'quantity_received' => 10]]);

        $this->expectException(ValidationException::class);
        $service->cancel($order->refresh());
    }

    public function test_receive_is_blocked_once_cancelled(): void
    {
        [$service, $order] = $this->setUpProductOrder('TenantN');
        $service->cancel($order);
        $item = $order->items->first();

        $this->expectException(ValidationException::class);
        $service->receive($order->refresh(), [['id' => $item->id, 'quantity_received' => 1]]);
    }

    public function test_a_tenant_only_sees_their_own_orders(): void
    {
        $this->setUpIngredientOrder('TenantI');
        [$serviceJ] = $this->setUpIngredientOrder('TenantJ');

        // TenantJ's owner is currently logged in (setUpIngredientOrder logs
        // in as the new owner each time) — list() with no tenant filter
        // still goes through TenantScope, so only TenantJ's own order
        // should show.
        $this->assertSame(1, $serviceJ->list([])->total());
    }

    public function test_item_check_constraint_rejects_mismatched_target_and_ids(): void
    {
        [, $order] = $this->setUpIngredientOrder('TenantO');
        $item = $order->items->first();

        $this->expectException(QueryException::class);
        DB::statement('
            INSERT INTO purchase_order_items (
                id, purchase_order_id, target_type, ingredient_id, product_id,
                item_name, quantity_ordered, unit_cost, total_cost
            ) VALUES (
                gen_random_uuid(), ?, \'ingredient\', ?, gen_random_uuid(),
                \'bad\', 1, 1, 1
            )
        ', [$order->id, $item->ingredient_id]);
    }
}
