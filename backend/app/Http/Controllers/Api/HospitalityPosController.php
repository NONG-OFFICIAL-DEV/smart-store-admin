<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Branch;
use App\Models\Product;
use Illuminate\Http\Request;

class HospitalityPosController extends Controller
{
       // ── GET /api/v1/hospitality/pos/products ─────────────────────────────────────────
    // Products with their units — for POS product grid in hospitality module (restaurant, cafe, etc.)
    public function productHospitalityPos(Request $request)
    {

        $request->validate([
            'branch_id'   => 'required|uuid|exists:branches,id',
            'category_id' => 'nullable|uuid',
            'search'      => 'nullable|string',
        ]);

        $branch = Branch::findOrFail($request->branch_id);

        // branch_id only resolves the tenant above — this is the actual
        // per-branch scoping: branch_product_overrides can hide a product
        // at this branch (is_available=false) or re-price it
        // (override_price), same table coffeeOrders() reads at checkout
        // so what the cashier sees here is what actually gets charged.
        // See MartPosController::products()'s identical pattern.
        $products = Product::with([
            'variants',
            'category:id,name',
            'modifierGroups' => fn($q) => $q->orderBy('product_modifier_groups.sort_order'),
            // Unavailable choices are still sent — the POS dialog shows them
            // disabled with "Sold out" rather than hiding them outright.
            'modifierGroups.options' => fn($q) => $q->orderBy('sort_order'),
            'branchOverrides' => fn($q) => $q->where('branch_id', $branch->id),
        ])

            ->where('tenant_id', $branch->tenant_id)
            ->where('is_available', true)
            ->whereDoesntHave(
                'branchOverrides',
                fn($q) => $q->where('branch_id', $branch->id)->where('is_available', false)
            )
            ->when($request->category_id, fn($q) => $q->where('category_id', $request->category_id))
            ->when(
                $request->search,
                fn($q) =>
                $q->where('name', 'ilike', "%{$request->search}%")
                    ->orWhere('barcode', $request->search)
                    ->orWhereHas(
                        'activeUnits',
                        fn($u) =>
                        $u->where('barcode', $request->search)
                    )
            )
            ->orderBy('sort_order')
            ->paginate(40);

        $products->getCollection()->transform(function ($product) {
            $override = $product->branchOverrides->first();
            if ($override?->override_price !== null) {
                $product->base_price = (float) $override->override_price;
            }
            unset($product->branchOverrides);
            return $product;
        });

        return response()->json(['success' => true, 'data' => $products]);
    }

}
