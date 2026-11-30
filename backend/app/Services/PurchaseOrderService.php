<?php

namespace App\Services;

use App\Models\Ingredient;
use App\Models\Product;
use App\Models\ProductUnit;
use App\Models\PurchaseOrder;
use App\Models\PurchaseOrderItem;
use App\Models\StockMovement;
use App\Repositories\Contracts\PurchaseOrderRepositoryInterface;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class PurchaseOrderService extends BaseService
{
    /**
     * draft/submitted/confirmed are the only states reachable through a
     * plain status write (submit()/confirm()/cancel(), or update()'s own
     * optional `status` field) — partially_received/received are ONLY ever
     * set by receive() itself, since those are derived from actual
     * quantities received, not something either frontend should be able to
     * set directly. Previously Mart's update() let status jump straight
     * from draft to confirmed with no gate at all; this map is what closes
     * that gap for every PO regardless of item target type.
     */
    private const DIRECT_STATUS_TRANSITIONS = [
        'draft' => ['submitted', 'cancelled'],
        'submitted' => ['confirmed', 'cancelled'],
        'confirmed' => ['cancelled'],
    ];

    public function __construct(
        PurchaseOrderRepositoryInterface $repository,
        private InventoryStockService $inventoryStock,
    ) {
        parent::__construct($repository);
    }

    public function list(array $filters): LengthAwarePaginator
    {
        return $this->repository->paginateServer($filters);
    }

    public function create(array $data, string $tenantId): PurchaseOrder
    {
        return DB::transaction(function () use ($data, $tenantId) {
            $order = $this->repository->create([
                'tenant_id' => $tenantId,
                'branch_id' => $data['branch_id'],
                'supplier_id' => $data['supplier_id'],
                'expected_delivery' => $data['expected_delivery'] ?? null,
                'notes' => $data['notes'] ?? null,
                'created_by_staff_id' => $data['created_by_staff_id'] ?? null,
                'po_number' => $this->generatePoNumber(),
                'status' => 'draft',
            ]);

            $order->update(['total_amount' => $this->createItems($order, $data['items'])]);

            return $order->fresh(['supplier:id,name', 'branch:id,name', 'items']);
        });
    }

    /**
     * Header fields plus, now, line items — items can be replaced on update
     * for EVERY purchase order regardless of target type (previously only
     * true for Mart POs; restaurant/ingredient POs had items frozen after
     * creation, a deliberate historical gap this merge closes). Replacing
     * items is gated to draft/submitted only: once a PO has any received
     * quantity, swapping its line items out from under that bookkeeping
     * would corrupt quantity_received.
     */
    public function update(PurchaseOrder $order, array $data, string $tenantId): PurchaseOrder
    {
        if (array_key_exists('items', $data) && ! in_array($order->status, ['draft', 'submitted'])) {
            throw ValidationException::withMessages([
                'items' => "Items can only be edited while a PO is draft or submitted (current status: {$order->status}).",
            ]);
        }

        if (isset($data['status'])) {
            $this->assertDirectTransitionAllowed($order, $data['status']);
        }

        return DB::transaction(function () use ($order, $data, $tenantId) {
            $headerData = [
                'tenant_id' => $tenantId,
                'branch_id' => $data['branch_id'],
                'supplier_id' => $data['supplier_id'],
                'expected_delivery' => $data['expected_delivery'] ?? null,
                'notes' => $data['notes'] ?? null,
                'created_by_staff_id' => $data['created_by_staff_id'] ?? null,
            ];
            if (isset($data['status'])) {
                $headerData['status'] = $data['status'];
            }
            $order->update($headerData);

            if (array_key_exists('items', $data)) {
                $order->items()->delete();
                $order->update(['total_amount' => $this->createItems($order, $data['items'])]);
            }

            return $order->fresh(['supplier:id,name', 'branch:id,name', 'items']);
        });
    }

    /**
     * Shared by create() and update() — every item must share one
     * target_type (nothing downstream, from receive()'s branching to
     * reporting, is designed to make sense of a mixed PO), snapshotting
     * the ingredient's/product's current name+unit so a later rename
     * doesn't silently rewrite this PO's own history.
     */
    private function createItems(PurchaseOrder $order, array $items): float
    {
        $targetTypes = array_unique(array_column($items, 'target_type'));
        if (count($targetTypes) > 1) {
            throw ValidationException::withMessages([
                'items' => 'A purchase order cannot mix ingredient and product line items.',
            ]);
        }

        $total = 0;
        foreach ($items as $item) {
            $isIngredient = $item['target_type'] === 'ingredient';

            if ($isIngredient) {
                $ingredient = Ingredient::findOrFail($item['ingredient_id']);
                $itemName = $ingredient->name;
                $unitName = $ingredient->unit;
                $qtyPerBase = 1;
            } else {
                $product = Product::findOrFail($item['product_id']);
                $productUnit = isset($item['product_unit_id']) ? ProductUnit::find($item['product_unit_id']) : null;
                $itemName = $product->name;
                $unitName = $productUnit?->unit_name ?? $product->unit ?? 'pcs';
                $qtyPerBase = $productUnit?->qty_per_base ?? 1;
            }

            $totalCost = $item['quantity_ordered'] * $item['unit_cost'];
            $total += $totalCost;

            PurchaseOrderItem::create([
                'purchase_order_id' => $order->id,
                'target_type' => $item['target_type'],
                'ingredient_id' => $isIngredient ? $item['ingredient_id'] : null,
                'product_id' => $isIngredient ? null : $item['product_id'],
                'product_unit_id' => $isIngredient ? null : ($item['product_unit_id'] ?? null),
                'item_name' => $itemName,
                'unit_name' => $unitName,
                'qty_per_base' => $qtyPerBase,
                'quantity_ordered' => $item['quantity_ordered'],
                'quantity_received' => 0,
                'unit_cost' => $item['unit_cost'],
                'total_cost' => $totalCost,
            ]);
        }

        return $total;
    }

    /**
     * draft -> submitted.
     */
    public function submit(PurchaseOrder $order): PurchaseOrder
    {
        if ($order->status !== 'draft') {
            throw ValidationException::withMessages([
                'status' => "Only a draft PO can be submitted (current status: {$order->status}).",
            ]);
        }

        $order->update(['status' => 'submitted']);

        return $order;
    }

    // submitted -> confirmed.
    public function confirm(PurchaseOrder $order): PurchaseOrder
    {
        if ($order->status !== 'submitted') {
            throw ValidationException::withMessages([
                'status' => "Only a submitted PO can be confirmed (current status: {$order->status}).",
            ]);
        }

        $order->update(['status' => 'confirmed']);

        return $order;
    }

    private function assertDirectTransitionAllowed(PurchaseOrder $order, string $newStatus): void
    {
        // Re-sending the PO's own current status (e.g. a form that always
        // includes `status` in its payload, changed or not) is a no-op, not
        // an illegal transition — only a genuine change of status needs to
        // match the map below.
        if ($newStatus === $order->status) {
            return;
        }

        $allowed = self::DIRECT_STATUS_TRANSITIONS[$order->status] ?? [];
        if (! in_array($newStatus, $allowed, true)) {
            throw ValidationException::withMessages([
                'status' => "Cannot move a PO from {$order->status} to {$newStatus} directly.",
            ]);
        }
    }

    /**
     * Records delivery of ordered items, clamped to what's actually still
     * outstanding per line, branching per item target: an ingredient line
     * adjusts the restaurant's inventory_stock/inventory_transactions
     * ledger via InventoryStockService; a product line increments
     * products.stock_quantity directly (respecting qty_per_base — e.g.
     * receiving 2 boxes of 24 cans adds 48 cans) and writes a
     * StockMovement row. Row-locked (order + each line item) so two
     * concurrent "receive" requests for the same PO can't read the same
     * pre-update quantities and double-count — previously only the Mart
     * side did this.
     */
    public function receive(PurchaseOrder $order, array $items, ?string $staffId = null, ?string $notes = null): PurchaseOrder
    {
        return DB::transaction(function () use ($order, $items, $staffId, $notes) {
            $order = PurchaseOrder::lockForUpdate()->findOrFail($order->id);

            if (! in_array($order->status, ['confirmed', 'partially_received'])) {
                throw ValidationException::withMessages([
                    'status' => "PO must be confirmed before it can be received (current status: {$order->status}).",
                ]);
            }

            foreach ($items as $recv) {
                $line = PurchaseOrderItem::where('id', $recv['id'])
                    ->where('purchase_order_id', $order->id)
                    ->lockForUpdate()
                    ->first();
                if (! $line) {
                    continue;
                }

                $qtyToReceive = min((float) $recv['quantity_received'], $line->quantity_ordered - $line->quantity_received);
                if ($qtyToReceive <= 0) {
                    continue;
                }

                $line->update([
                    'quantity_received' => $line->quantity_received + $qtyToReceive,
                    'received_at' => now(),
                ]);

                if ($line->isIngredient()) {
                    $this->inventoryStock->adjust(
                        $order->branch_id,
                        $line->ingredient_id,
                        $qtyToReceive,
                        'purchase',
                        $staffId,
                        $notes ?? "PO# {$order->po_number}"
                    );
                } else {
                    $baseQtyIn = $qtyToReceive * $line->qty_per_base;
                    $product = Product::lockForUpdate()->find($line->product_id);
                    $qtyBefore = (float) $product->stock_quantity;
                    $product->increment('stock_quantity', $baseQtyIn);

                    StockMovement::create([
                        'branch_id' => $order->branch_id,
                        'product_id' => $product->id,
                        'movement_type' => 'purchase',
                        'quantity' => $baseQtyIn,
                        'qty_before' => $qtyBefore,
                        'qty_after' => $qtyBefore + $baseQtyIn,
                        'unit_cost' => $line->unit_cost,
                        'reference_type' => 'purchase_order',
                        'reference_id' => $order->id,
                        'notes' => $notes ?? "Received from PO {$order->po_number}",
                        'staff_id' => $staffId,
                    ]);
                }
            }

            $order->refresh()->load('items');
            $allReceived = $order->items->every(fn ($i) => $i->quantity_received >= $i->quantity_ordered);
            $anyReceived = $order->items->contains(fn ($i) => $i->quantity_received > 0);
            $order->update(['status' => $allReceived ? 'received' : ($anyReceived ? 'partially_received' : $order->status)]);

            return $order->fresh(['supplier:id,name', 'branch:id,name', 'items']);
        });
    }

    public function cancel(PurchaseOrder $order): PurchaseOrder
    {
        if (in_array($order->status, ['received', 'cancelled'])) {
            throw ValidationException::withMessages([
                'status' => "Cannot cancel a PO that is already {$order->status}.",
            ]);
        }

        $order->update(['status' => 'cancelled']);

        return $order;
    }

    public function delete(PurchaseOrder $order): void
    {
        if ($order->status !== 'draft') {
            throw ValidationException::withMessages([
                'status' => 'Only draft POs can be deleted.',
            ]);
        }

        $this->repository->delete($order);
    }

    /**
     * po_number is unique across the WHOLE table, not per tenant — but
     * PurchaseOrder is TenantScope-scoped, so a bare `PurchaseOrder::where(
     * ...)` here would only ever see the current tenant's own rows. Two
     * different tenants each creating their first PO in the same month
     * would both compute "0001" and the second insert would fail on the
     * unique constraint. withoutGlobalScopes() so this check actually
     * matches what the database enforces.
     */
    private function generatePoNumber(): string
    {
        $prefix = 'PO-'.now()->format('Ym').'-';
        $last = PurchaseOrder::withoutGlobalScopes()
            ->where('po_number', 'like', $prefix.'%')
            ->orderByDesc('po_number')
            ->value('po_number');
        $next = $last ? ((int) substr($last, -4)) + 1 : 1;

        return $prefix.str_pad($next, 4, '0', STR_PAD_LEFT);
    }
}
