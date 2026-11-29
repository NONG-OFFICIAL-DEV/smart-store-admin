<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Branch;
use App\Models\Customer;
use App\Models\KitchenDisplayTicket;
use App\Models\LoyaltyTransaction;
use App\Models\ModifierGroup;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\OrderItemModifier;
use App\Models\ModifierOption;
use App\Models\ProductVariant;
use App\Models\OrderStatusHistory;
use App\Models\Payment;
use App\Models\Product;
use App\Models\Table;
use App\Services\CashDrawerService;
use App\Services\TableSessionService;
use App\Traits\ResolvesCashReceived;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class CoffeePOSorderController extends Controller
{
    use ResolvesCashReceived;

    public function __construct(
        private TableSessionService $tableSessions,
        private CashDrawerService $cashDrawers
    ) {
    }

    // ── POST /api/v1/coffee/pos/orders ────────────────────────────────────
    public function coffeeOrders(Request $request)
    {
        $request->validate([
            'branch_id'              => 'required|uuid|exists:branches,id',
            'payment_method'         => 'required|in:cash,card,qr,transfer,pay_later',
            'cash_tendered'          => 'nullable|numeric|min:0',
            'received_usd'           => 'nullable|numeric|min:0',
            'received_khr'           => 'nullable|numeric|min:0',
            'change_given'           => 'nullable|numeric|min:0',
            'notes'                  => 'nullable|string|max:500',
            'discount_amount'        => 'nullable|numeric|min:0',
            'order_type'             => 'nullable|in:dine_in,takeaway,delivery',
            'table_id'               => 'nullable|uuid',
            'customer_id'            => 'nullable|uuid',
            'items'                  => 'required|array|min:1',
            'items.*.product_id'     => 'required|uuid|exists:products,id',
            'items.*.variant_id'     => 'nullable|uuid|exists:product_variants,id',
            'items.*.quantity'       => 'required|integer|min:1',
            'items.*.price'          => 'nullable|numeric|min:0',
            'items.*.note'           => 'nullable|string|max:200',
            'items.*.customizations' => 'nullable',   // accept any shape — object or array
            'items.*.modifier_option_ids'   => 'nullable|array',
            'items.*.modifier_option_ids.*' => 'uuid|exists:modifier_options,id',
            // A free-typed value for a group with allow_custom_value — no
            // modifier_options row to point at, e.g. {group_id, value: "80"}.
            'items.*.custom_modifier_values'              => 'nullable|array',
            'items.*.custom_modifier_values.*.group_id'    => 'required|uuid|exists:modifier_groups,id',
            'items.*.custom_modifier_values.*.value'       => 'required|string|max:50',
        ]);

        $branch  = Branch::with('tenant.businessType')->findOrFail($request->branch_id);
        $cashier = auth()->user();
        $staff   = $cashier->staff;

        // Resolved through the model layer (not a raw `exists:` rule) so a
        // cross-tenant id gets a clean 404 instead of silently bypassing
        // TenantScope — table_id/customer_id are optional, so absence is fine.
        $orderType = $request->order_type ?? 'takeaway';
        $table     = $request->filled('table_id') ? Table::find($request->table_id) : null;
        if ($request->filled('table_id') && ! $table) {
            abort(response()->json(['success' => false, 'message' => 'Table not found.'], 422));
        }
        $customer = $request->filled('customer_id') ? Customer::find($request->customer_id) : null;
        if ($request->filled('customer_id') && ! $customer) {
            abort(response()->json(['success' => false, 'message' => 'Customer not found.'], 422));
        }

        $paymentMethodMap = [
            'cash'     => 'cash',
            'card'     => 'card',
            'qr'       => 'qr_code',
            'transfer' => 'online',
        ];

        return DB::transaction(function () use (
            $request,
            $branch,
            $cashier,
            $staff,
            $paymentMethodMap,
            $orderType,
            $table,
            $customer
        ) {
            $subtotal  = 0;
            $itemsData = [];

            foreach ($request->items as $item) {
                $product = Product::with(['branchOverrides' => fn($q) => $q->where('branch_id', $branch->id)])
                    ->findOrFail($item['product_id']);

                // branch_product_overrides can hide a product at this
                // specific branch (is_available=false) or re-price it
                // (override_price) — same table Mart POS checkout reads,
                // see MartPosController::storeOrders()'s own comment.
                $branchOverride = $product->branchOverrides->first();
                if ($branchOverride?->is_available === false) {
                    abort(response()->json([
                        'success' => false,
                        'message' => "'{$product->name}' is not available at this branch.",
                    ], 422));
                }

                // ── Resolve variant ────────────────────────────────────────────────
                $variant  = isset($item['variant_id'])
                    ? ProductVariant::find($item['variant_id'])
                    : null;

                // ── Resolve selected modifier options — additive price deltas ──────
                // (e.g. oat milk +$0.50, extra shot +$0.75). Resolved through the
                // model layer so a cross-tenant id silently contributes nothing
                // rather than bypassing TenantScope.
                $modifierOptions = !empty($item['modifier_option_ids'])
                    ? ModifierOption::whereIn('id', $item['modifier_option_ids'])->get()
                    : collect();

                // A free-typed value for a group with allow_custom_value (e.g.
                // "Sugar: 80%") — no modifier_options row to resolve, always
                // priced at 0 (the custom input has no price of its own).
                $customModifierValues = collect($item['custom_modifier_values'] ?? [])
                    ->map(function ($c) {
                        $group = ModifierGroup::find($c['group_id']);
                        return $group ? ['group' => $group, 'value' => $c['value']] : null;
                    })
                    ->filter()
                    ->values();

                // Base price + variant adjustment + modifier deltas — always
                // derived server-side. Client-submitted `items.*.price` is never
                // trusted for billing (it would let any POS caller sell an item
                // at an arbitrary price). branchOverride substitutes for
                // base_price only — a variant's own price_adjustment is a
                // delta off whatever base is used, same as Mart POS.
                $unitPrice = (float) ($branchOverride?->override_price ?? $product->base_price)
                    + (float) ($variant?->price_adjustment ?? 0)
                    + (float) $modifierOptions->sum('price_adjustment');

                // ── Parse customizations — display only, never hits DB ────────────
                $customizationsSnapshot = $this->parseCustomizations(
                    $item['customizations'] ?? null
                );

                // Inject variant into customizations snapshot for print ticket
                // so barista sees "Size: M" on the order ticket
                if ($variant) {
                    array_unshift($customizationsSnapshot, [
                        'label' => 'Size',
                        'value' => $variant->name,
                    ]);
                }

                foreach ($customModifierValues as $c) {
                    $customizationsSnapshot[] = [
                        'label' => $c['group']->name,
                        'value' => $c['value'] . ($c['group']->custom_suffix ?: '%'),
                    ];
                }

                $totalPrice = $unitPrice * $item['quantity'];
                $subtotal  += $totalPrice;

                $itemsData[] = [
                    'product_id'      => $product->id,
                    'variant_id'      => $variant?->id,       // snapshot FK
                    'product_name'    => $product->name,
                    'variant_name'    => $variant?->name,      // snapshot label
                    'unit_name'       => $product->unit ?? 'cup',
                    'quantity'        => $item['quantity'],
                    'unit_price'      => $unitPrice,
                    'discount_amount' => 0,
                    'total_price'     => $totalPrice,
                    'notes'           => $item['note'] ?? null,
                    'status'          => 'served',
                    '_customizations' => $customizationsSnapshot,
                    // In-memory only — stripped before OrderItem::create(),
                    // used right after to persist OrderItemModifier rows so
                    // the kitchen display, bill, and any later reprint have
                    // real data instead of just this request's response.
                    '_modifierOptions' => $modifierOptions,
                    '_customModifierValues' => $customModifierValues,
                    // Also in-memory only (no category_id column on
                    // order_items) — lets buildOrderTicket() tag each
                    // ticket item with its category so Settings > Printing's
                    // Kitchen/Bar category assignment can split one order
                    // across role tickets (Phase 3).
                    '_category_id'    => $product->category_id,
                ];
            }

            // ── Totals ─────────────────────────────────────────────────────
            // Clamp discount to the subtotal so it can never drive the order negative.
            $discountAmount      = min((float) ($request->discount_amount ?? 0), $subtotal);
            $taxRate             = (float) ($branch->tax_rate ?? $branch->tenant->tax_rate ?? 0);
            $serviceChargeRate   = (float) ($branch->service_charge_rate ?? 0);
            $taxAmount           = round(($subtotal - $discountAmount) * $taxRate, 2);
            $serviceChargeAmount = round($subtotal * $serviceChargeRate, 2);
            $totalAmount         = $subtotal - $discountAmount + $taxAmount + $serviceChargeAmount;

            // Stamped so a receipt reprinted after the tenant changes their
            // rate still shows the rate that was actually in effect here.
            $exchangeRate = (float) ($branch->tenant->pos_settings['khr_exchange_rate']
                ?? \App\Models\Tenant::DEFAULT_POS_SETTINGS['khr_exchange_rate']);
            $baseCurrency = $branch->tenant->currency ?? 'USD';
            [$receivedAmounts, $receivedBase] = $this->resolveCashReceived($request, $exchangeRate, $baseCurrency, $totalAmount);

            // ── Reject short cash payments instead of silently completing the order ──
            if (
                $request->payment_method === 'cash'
                && ($request->filled('cash_tendered') || $request->filled('received_usd') || $request->filled('received_khr'))
                && $receivedBase < $totalAmount
            ) {
                abort(response()->json([
                    'success' => false,
                    'message' => 'Cash tendered is less than the order total.',
                ], 422));
            }

            // ── Cash requires an open register — checked BEFORE any order/
            // payment row is created, so a rejected cash sale never leaves a
            // partial write behind. Card/QR/transfer/pay_later are
            // unaffected — only cash is tied to the physical cash drawer.
            // Some tenants don't use this feature at all (pos_settings.
            // cash_register_enabled === false) — for them, cash payments
            // behave exactly as if cash registers never existed.
            $cashRegisterEnabled = ($branch->tenant->pos_settings['cash_register_enabled'] ?? true) !== false;
            $openCashDrawer = null;
            if ($request->payment_method === 'cash' && $cashRegisterEnabled) {
                $openCashDrawer = $this->cashDrawers->findOpenForBranch($branch->id);
                if (! $openCashDrawer) {
                    abort(response()->json([
                        'success' => false,
                        'message' => 'No cash register is open for this branch — open a shift before taking cash payments.',
                    ], 422));
                }
            }

            $payLater = $request->payment_method === 'pay_later';

            // Joins the table's running tab (opening one if none is open
            // yet) — occupies the table as a side effect. A second round
            // rung up at the same table before it's paid joins the SAME
            // session rather than starting a new one.
            $session = $orderType === 'dine_in' && $table
                ? $this->tableSessions->getOrCreateOpenSession($table->id)
                : null;

            // ── Create order ───────────────────────────────────────────────
            $order = Order::create([
                'branch_id'             => $branch->id,
                'cashier_id'            => $staff?->id,
                'order_type'            => $orderType,
                'table_id'              => $table?->id,
                'table_session_id'      => $session?->id,
                'customer_id'           => $customer?->id,
                'status'                => $payLater ? 'pending' : 'completed',
                'source'                => 'pos',
                'subtotal'              => $subtotal,
                'tax_amount'            => $taxAmount,
                'service_charge_amount' => $serviceChargeAmount,
                'discount_amount'       => $discountAmount,
                'total_amount'          => $totalAmount,
                'notes'                 => $request->notes,
                'queue_number'          => $this->generateQueueNumber($branch->id),
                'completed_at'          => $payLater ? null : now(),
            ]);

            // ── Create order items + their modifiers ────────────────────────
            foreach ($itemsData as $itemData) {
                $modifierOptions = $itemData['_modifierOptions'];
                $customModifierValues = $itemData['_customModifierValues'];
                unset($itemData['_customizations'], $itemData['_modifierOptions'], $itemData['_customModifierValues'], $itemData['_category_id']);

                $orderItem = OrderItem::create([
                    'order_id' => $order->id,
                    ...$itemData,
                ]);

                foreach ($modifierOptions as $option) {
                    OrderItemModifier::create([
                        'order_item_id'      => $orderItem->id,
                        'modifier_option_id' => $option->id,
                        'option_name'        => $option->name,
                        'price_adjustment'   => $option->price_adjustment,
                    ]);
                }

                foreach ($customModifierValues as $c) {
                    OrderItemModifier::create([
                        'order_item_id'      => $orderItem->id,
                        'modifier_option_id' => null,
                        'option_name'        => $c['group']->name,
                        'custom_value'       => $c['value'] . ($c['group']->custom_suffix ?: '%'),
                        'price_adjustment'   => 0,
                    ]);
                }
            }

            // ── Payment record ── skipped entirely for pay-later: nothing was
            // actually collected yet, so recording a Payment now would be a
            // false record. Settled later via OrderController::settlePayment().
            $cashTendered = null;
            $changeGiven  = null;
            $payment      = null;

            if (! $payLater) {
                $cashTendered = $receivedBase;
                $changeGiven  = $request->payment_method === 'cash'
                    ? max(0, round($receivedBase - $totalAmount, 2))
                    : null;

                $payment = Payment::create([
                    'order_id'        => $order->id,
                    'branch_id'       => $branch->id,
                    'staff_id'        => $staff?->id,
                    'cash_drawer_id'  => $openCashDrawer?->id,
                    'payment_method'  => $paymentMethodMap[$request->payment_method] ?? 'cash',
                    'amount'          => $totalAmount,
                    'change_given'    => $changeGiven,
                    'received_amounts' => $request->payment_method === 'cash' ? $receivedAmounts : null,
                    'currency'        => $branch->tenant->currency ?? 'USD',
                    'exchange_rate'   => $exchangeRate,
                    'status'          => 'completed',
                    'paid_at'         => now(),
                ]);
            }

            // Food tenants need a kitchen ticket for every order, whether it
            // came from the e-menu or was rung up here on the POS directly —
            // see OrderController::store() for the same gate. Mart/retail
            // and coffee-counter tenants have no prep step, so none is
            // created for them. A branch can also opt out entirely
            // (kitchen_ticket_enabled) if it doesn't actually staff a
            // Kitchen Display — otherwise tickets just pile up in 'new'
            // forever with no one to progress them.
            if ($branch->tenant->businessType?->category === 'food' && $branch->kitchen_ticket_enabled) {
                KitchenDisplayTicket::create([
                    'order_id'  => $order->id,
                    'branch_id' => $branch->id,
                ]);
            }

            // ── Status history ─────────────────────────────────────────────
            OrderStatusHistory::create([
                'order_id'    => $order->id,
                'from_status' => null,
                'to_status'   => $order->status,
                'notes'       => $payLater
                    ? "Coffee POS sale (pay later) · {$cashier->email}"
                    : "Coffee POS sale · {$cashier->email}",
            ]);

            // Table occupancy is deliberately NOT tied to payment — a
            // customer paying in full here can still be sitting at the
            // table. The session (and the table) only frees up when staff
            // explicitly marks the table available, not as a side effect
            // of this payment.

            $order->load('items');

            // LoyaltyObserver::created() (fired synchronously inside
            // Order::create() above, since this order is inserted already
            // 'completed') already credited the customer in the DB — but
            // the $customer instance captured earlier in this method is a
            // separate, now-stale object. Re-fetch its balance and the
            // stamps this exact order just earned straight from the ledger
            // so the receipt reflects reality rather than the pre-award
            // snapshot.
            $stampsEarned = 0;
            if ($customer && ! $payLater) {
                $customer->refresh();
                $stampsEarned = (int) (LoyaltyTransaction::where('order_id', $order->id)
                    ->where('type', 'earn')
                    ->value('points') ?? 0);
            }

            return response()->json([
                'success' => true,
                'data'    => [
                    'id'                   => $order->id,
                    'order_number'         => $order->order_number,
                    'queue_number'         => $order->queue_number,
                    'queue_number_display' => '#' . $order->queue_number,
                    'order_type'           => $order->order_type,
                    'table_number'         => $table?->table_number,
                    'customer_name'        => $customer ? trim("{$customer->first_name} {$customer->last_name}") : null,
                    'subtotal'             => (float) $order->subtotal,
                    'discount'             => (float) $order->discount_amount,
                    'tax'                  => (float) $order->tax_amount,
                    'service_charge'       => (float) $order->service_charge_amount,
                    'total_amount'         => (float) $order->total_amount,
                    'payment_method'       => $request->payment_method,
                    'cash_tendered'        => $cashTendered,
                    'change_given'         => $changeGiven,
                    'payment_id'           => $payment?->id,
                    'prints'               => $this->buildPrints(
                        $order,
                        $payment,
                        $branch,
                        $cashier,
                        $itemsData,   // carry customizations from memory
                        $table,
                        $customer,
                        $stampsEarned
                    ),
                ],
            ], 201);
        });
    }

    // ── Parse customizations — accepts any shape ───────────────────────────
    // Handles: null, [], {}, JSON string, key-value object, array of objects
    private function parseCustomizations(mixed $raw): array
    {
        if (empty($raw)) return [];

        // Decode if JSON string
        if (is_string($raw)) {
            $raw = json_decode($raw, true) ?? [];
        }

        if (!is_array($raw)) return [];

        $result = [];

        foreach ($raw as $key => $value) {
            if ($value === null || $value === '' || $value === false) continue;

            // Already shaped as { label, value } — pass through
            if (is_array($value) && isset($value['label'], $value['value'])) {
                $result[] = $value;
                continue;
            }

            // Key-value object: { sugar: "No Sugar", variant_name: "M" }
            if (is_string($key)) {
                $result[] = [
                    'label' => $key,
                    'value' => (string) $value,
                ];
                continue;
            }

            // Indexed array of strings: ["No Sugar", "Oat Milk"]
            if (is_string($value)) {
                $result[] = [
                    'label' => null,
                    'value' => $value,
                ];
            }
        }

        return $result;
    }

    // ── Build all 3 print payloads ─────────────────────────────────────────
    private function buildPrints(
        Order $order,
        ?Payment $payment,
        Branch $branch,
        $cashier,
        array $itemsData,
        ?Table $table = null,
        ?Customer $customer = null,
        int $stampsEarned = 0
    ): array {
        return [
            'order_ticket' => $this->buildOrderTicket($order, $cashier, $itemsData, $table),
            'queue_ticket' => $this->buildQueueTicket($order),
            'receipt'      => $this->buildReceipt($order, $payment, $branch, $cashier, $itemsData, $table, $customer, $stampsEarned),
        ];
    }

    // ── 1. Order ticket — bar/counter, shows what to make ─────────────────
    private function buildOrderTicket(Order $order, $cashier, array $itemsData, ?Table $table = null): array
    {
        return [
            'type'                 => 'order_ticket',
            'order_number'         => $order->order_number,
            'queue_number'         => $order->queue_number,
            'queue_number_display' => '#' . $order->queue_number,
            'order_type'           => $order->order_type,
            'table_number'         => $table?->table_number,
            'cashier'              => $cashier->full_name,
            'time'                 => now()->format('h:i A'),
            'date'                 => now()->format('d/m/Y'),
            'notes'                => $order->notes,
            'items'                => collect($itemsData)->map(fn($i) => [
                'name'           => $i['product_name'],
                'quantity'       => $i['quantity'],
                'customizations' => $i['_customizations'] ?? [],
                // → [{ label: "sugar", value: "No Sugar" }, { label: "variant_name", value: "M" }]
                'note'           => $i['notes'],
                // Lets the frontend split this one ticket into separate
                // Kitchen/Bar tickets per Settings > Printing's category
                // assignment (Phase 3) — unassigned categories default to
                // the kitchen ticket there, not here.
                'category_id'    => $i['_category_id'] ?? null,
            ]),
        ];
    }

    // ── 2. Queue ticket — customer facing ─────────────────────────────────
    private function buildQueueTicket(Order $order): array
    {
        return [
            'type'                 => 'queue_ticket',
            'queue_number'         => $order->queue_number,
            'queue_number_display' => '#' . $order->queue_number,
            'order_number'         => $order->order_number,
            'item_count'           => $order->items->sum('quantity'),
            'time'                 => now()->format('h:i A'),
            'date'                 => now()->format('d/m/Y'),
        ];
    }

    // ── 3. Receipt — full financials ───────────────────────────────────────
    private function buildReceipt(
        Order $order,
        ?Payment $payment,
        Branch $branch,
        $cashier,
        array $itemsData,
        ?Table $table = null,
        ?Customer $customer = null,
        int $stampsEarned = 0
    ): array {
        return [
            'type'                 => 'receipt',
            'order_number'         => $order->order_number,
            'queue_number'         => $order->queue_number,
            'queue_number_display' => '#' . $order->queue_number,
            'order_type'           => $order->order_type,
            'table_number'         => $table?->table_number,
            'customer_name'        => $customer ? trim("{$customer->first_name} {$customer->last_name}") : null,
            'loyalty_stamps_earned' => $customer ? $stampsEarned : null,
            'loyalty_new_balance'   => $customer?->loyalty_points,
            'branch_name'          => $branch->name,
            'branch_address'       => $branch->address ?? null,
            'branch_phone'         => $branch->phone   ?? null,
            'cashier'              => $cashier->full_name,
            'date'                 => now()->toDateTimeString(),
            'items'                => collect($itemsData)->map(fn($i) => [
                'name'           => $i['product_name'],
                'unit'           => $i['unit_name'],
                'qty'            => $i['quantity'],
                'unit_price'     => (float) $i['unit_price'],
                'total_price'    => (float) $i['total_price'],
                'customizations' => $i['_customizations'] ?? [],
                'note'           => $i['notes'],
            ]),
            'subtotal'             => (float) $order->subtotal,
            'discount'             => (float) $order->discount_amount,
            'tax'                  => (float) $order->tax_amount,
            'service_charge'       => (float) $order->service_charge_amount,
            'total'                => (float) $order->total_amount,
            // No Payment row for a pay-later sale — flag it explicitly as
            // 'pay_later' rather than leaving it null, so the receipt can
            // show "Unpaid" instead of silently omitting the whole section.
            'payment_method'       => $payment?->payment_method ?? 'pay_later',
            'cash_tendered'        => $payment ? (float) ($payment->amount + ($payment->change_given ?? 0)) : null,
            'change_given'         => $payment ? (float) ($payment->change_given ?? 0) : null,
            'received_amounts'     => $payment?->received_amounts,
            'printed_at'           => now()->format('d/m/Y H:i'),
        ];
    }

    // ── Queue number generator ─────────────────────────────────────────────
    private function generateQueueNumber(string $branchId): int
    {
        $last = Order::where('branch_id', $branchId)
            ->whereDate('created_at', now()->toDateString())
            ->whereNotNull('queue_number')
            ->orderByDesc('queue_number')
            ->lockForUpdate()
            ->value('queue_number');

        return ($last ?? 0) + 1;
    }
}
