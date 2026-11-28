<?php

namespace App\Services;

use App\Exceptions\PaySessionException;
use App\Models\Customer;
use App\Models\LoyaltyRedemption;
use App\Models\LoyaltyTransaction;
use App\Models\Order;
use App\Models\Payment;
use App\Models\Table;
use App\Models\TableSession;
use App\Models\User;
use App\Traits\ResolvesCashReceived;
use Illuminate\Database\QueryException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

// ─────────────────────────────────────────────────────────────────────────────
// Single shared place for everything table-session related: opening/reusing
// a table's running tab and building its merged bill. Every dine-in
// order-creation path (OrderController::store(), Coffee/Mart POS
// controllers) goes through this service rather than touching
// `table_sessions`/`tables` directly.
//
// Table occupancy is staff-controlled, not a blanket side effect of order
// status changes — a paid order doesn't necessarily mean the customer has
// left. Two things close a session/free a table:
//   1. An explicit staff status change (TableService::updateStatus()).
//   2. paySession() itself — tapping Pay on a table IS staff explicitly
//      closing out its whole tab, so that one payment path does free the
//      table on full payment. An order paid in full at Quick Sale
//      checkout does NOT (see CoffeePOSorderController::coffeeOrders()) —
//      ringing up a round there doesn't mean the party is leaving.
// ─────────────────────────────────────────────────────────────────────────────
class TableSessionService
{
    use ResolvesCashReceived;

    public function __construct(private LoyaltyRedemptionService $redemptions)
    {
    }

    // Same "still open" rule as the old openOrdersForTable() query (not
    // cancelled/refunded, not yet paid) — a session has nothing left owing
    // once every one of its orders fails this check.
    private function hasActiveOrder(string $sessionId): bool
    {
        return Order::where('table_session_id', $sessionId)
            ->whereNotIn('status', ['cancelled', 'refunded'])
            ->whereDoesntHave('payments')
            ->exists();
    }

    public function getOpenSession(string $tableId): ?TableSession
    {
        return TableSession::where('table_id', $tableId)
            ->where('status', TableSession::STATUS_OPEN)
            ->first();
    }

    public function isTableOccupied(string $tableId): bool
    {
        return $this->getOpenSession($tableId) !== null;
    }

    // Reuses the table's current open session if one exists; otherwise opens
    // a new one and marks the table occupied. The partial unique index on
    // table_sessions (table_id) WHERE status='open' is what actually
    // guarantees "one open session per table" under concurrent requests —
    // this just makes losing that race a clean re-fetch instead of a 500.
    public function getOrCreateOpenSession(string $tableId): TableSession
    {
        $existing = $this->getOpenSession($tableId);
        if ($existing) {
            return $existing;
        }

        $table = Table::findOrFail($tableId);

        try {
            $session = TableSession::create([
                'table_id'  => $tableId,
                'branch_id' => $table->branch_id,
                'status'    => TableSession::STATUS_OPEN,
                'opened_at' => now(),
                'opened_by' => auth()->user()?->staff?->id,
            ]);
        } catch (QueryException $e) {
            if (($e->errorInfo[1] ?? null) == 23505 || str_contains($e->getMessage(), 'table_sessions_one_open_per_table')) {
                return $this->getOpenSession($tableId) ?? throw $e;
            }
            throw $e;
        }

        $this->syncTableStatus($tableId);

        return $session;
    }

    // Every non-cancelled/refunded order in the session, items merged by
    // product + variant + unit price + modifier set — "Coca x1" on one
    // ticket and "Coca x1" on another becomes one "Coca x2" line, the same
    // merge OrderDetailDialog.vue already does client-side today, just
    // computed once here so every consumer (bill, receipt, Pay dialog) sees
    // the identical total. Returns {session: null} for a closed/missing
    // session rather than erroring — callers render "No open bill" from that.
    public function getSessionBill(string $sessionId): array
    {
        $session = TableSession::with('table')->find($sessionId);
        if (!$session || $session->status !== TableSession::STATUS_OPEN) {
            return ['session' => null];
        }

        // Unpaid only — a session can now carry already-settled orders
        // alongside new ones (sessions no longer close on payment), and
        // this bill represents what's still owed, not the table's full
        // order history.
        $orders = Order::where('table_session_id', $sessionId)
            ->whereNotIn('status', ['cancelled', 'refunded'])
            ->whereDoesntHave('payments')
            ->with(['items.modifiers'])
            ->get();

        return [
            'session' => [
                'id'        => $session->id,
                'table_id'  => $session->table_id,
                'status'    => $session->status,
                'opened_at' => $session->opened_at,
            ],
            ...$this->summarize($orders),
        ];
    }

    // Shared by getSessionBill() (an open, still-unpaid session) and
    // paySession()'s receipt (the same orders, now paid) — one merge rule,
    // one totals rule, for every consumer of "what does this session add
    // up to."
    private function summarize(Collection $orders): array
    {
        $merged = [];
        foreach ($orders as $order) {
            foreach ($order->items as $item) {
                $modifiersKey = $item->modifiers
                    ->pluck('modifier_option_id')
                    ->sort()
                    ->implode(',');
                $key = implode('|', [$item->product_id, $item->variant_id ?? '', (string) $item->unit_price, $modifiersKey]);

                $merged[$key] ??= [
                    'product_id'   => $item->product_id,
                    'variant_id'   => $item->variant_id,
                    'product_name' => $item->product_name,
                    'variant_name' => $item->variant_name,
                    'unit_price'   => (float) $item->unit_price,
                    'quantity'     => 0,
                    'total_price'  => 0,
                    // Same concatenation as OrderController::formatOrder() —
                    // a custom free-text group (e.g. "Sugar Level") has no
                    // value of its own without appending custom_value, so a
                    // bare option_name alone would print "Sugar Level" with
                    // no "55%"/"80%" shown at all.
                    'modifiers'    => $item->modifiers->map(fn($m) => [
                        'name'  => $m->custom_value ? "{$m->option_name} {$m->custom_value}" : $m->option_name,
                        'price' => (float) $m->price_adjustment,
                    ])->values(),
                ];

                $merged[$key]['quantity']    += $item->quantity;
                $merged[$key]['total_price'] += (float) $item->total_price;
            }
        }

        return [
            'order_count'    => $orders->count(),
            'order_ids'      => $orders->pluck('id')->values(),
            'items'          => array_values($merged),
            'subtotal'       => (float) $orders->sum('subtotal'),
            'discount'       => (float) $orders->sum('discount_amount'),
            'tax'            => (float) $orders->sum('tax_amount'),
            'service_charge' => (float) $orders->sum('service_charge_amount'),
            'total'          => (float) $orders->sum('total_amount'),
        ];
    }

    // ── PATCH /api/v1/table-sessions/{tableSession}/pay ─────────────────────
    // The fix for "PAY only pays one order": every non-cancelled, unpaid
    // order in the session is paid and closed together, in one transaction,
    // instead of the caller having to pay each order one at a time. Still
    // writes one Payment row per order (not one pooled row) so every
    // existing "is this order paid" check (Order::payments()) keeps working
    // unchanged — table_session_id on each row is just the paper trail
    // tying them back to the same checkout. Returns the whole session's
    // receipt data (items merged, totals, payment, paid_at) straight from
    // this response — callers must not re-fetch, there'll be nothing open
    // left to fetch once this returns.
    public function paySession(string $sessionId, array $paymentData, ?string $staffId = null, ?User $staffUser = null): array
    {
        return DB::transaction(function () use ($sessionId, $paymentData, $staffId, $staffUser) {
            $session = TableSession::lockForUpdate()->find($sessionId);
            if (!$session) {
                throw new \RuntimeException('Session not found.');
            }
            if ($session->status !== TableSession::STATUS_OPEN) {
                throw new PaySessionException('This table session is already closed.');
            }

            $orders = Order::where('table_session_id', $sessionId)
                ->whereNotIn('status', ['cancelled', 'refunded'])
                ->whereDoesntHave('payments')
                ->with(['items.modifiers'])
                ->get();

            if ($orders->isEmpty()) {
                throw new PaySessionException('This session has no unpaid orders left to pay.');
            }

            $total = (float) $orders->sum('total_amount');

            // A reward redeemed at bill-payment time can't rewrite an
            // order's own discount_amount (those orders already exist) —
            // it discounts the payment total instead. Resolved and
            // confirmed inside this same transaction so a failed payment
            // never leaves a reward marked used with nothing actually paid.
            $redemption = null;
            $discountAmount = 0.0;
            if (!empty($paymentData['redemption_code'])) {
                if (!$staffUser) {
                    throw new PaySessionException('A staff login is required to redeem a reward.');
                }

                [$redemption, $discountAmount] = $this->resolveRedemptionDiscount(
                    $paymentData['redemption_code'],
                    $session->branch->tenant_id,
                    $total
                );
            }

            $payableTotal = max(0, $total - $discountAmount);
            $baseCurrency = $session->branch->tenant->currency ?? 'USD';
            // Stamped onto every payment row so a receipt reprinted after
            // the tenant changes their rate still shows the rate that was
            // actually in effect when this payment was taken.
            $exchangeRate = (float) ($session->branch->tenant->pos_settings['khr_exchange_rate']
                ?? \App\Models\Tenant::DEFAULT_POS_SETTINGS['khr_exchange_rate']);
            [$receivedAmounts, $cashTendered] = $this->resolveCashReceivedFromArray($paymentData, $exchangeRate, $baseCurrency, $payableTotal);

            if ($paymentData['payment_method'] === 'cash' && $cashTendered < $payableTotal) {
                throw new PaySessionException('Cash tendered is less than the session total.');
            }

            $changeGiven = $paymentData['payment_method'] === 'cash' ? max(0, round($cashTendered - $payableTotal, 2)) : null;
            $requestedMethod = $paymentData['payment_method'];
            // Same request vocabulary as OrderController::settlePayment()
            // (cash/card/qr/transfer) mapped onto payments.payment_method's
            // actual DB enum (cash/card/qr_code/online/...).
            $paymentMethod = ['cash' => 'cash', 'card' => 'card', 'qr' => 'qr_code', 'transfer' => 'online'][$requestedMethod] ?? 'cash';
            $branchId = $session->branch_id;
            // Staff-entered bank/QR transaction reference or card approval
            // code — optional, never required. No dedicated column exists
            // for this, so it's stored in the nearest fit, same as a
            // gateway reference is meant to be used for.
            $reference = $paymentData['reference'] ?? null;

            // Walking from the last order backwards so each one absorbs as
            // much of the discount as it can cover — guarantees no payment
            // row ever goes negative while the sum collected still lands
            // exactly on $payableTotal, regardless of how the discount
            // compares to any single order's own total.
            $remainingDiscount = $discountAmount;
            $paymentAmounts = [];
            foreach ($orders->reverse() as $order) {
                $take = min($remainingDiscount, (float) $order->total_amount);
                $paymentAmounts[$order->id] = (float) $order->total_amount - $take;
                $remainingDiscount -= $take;
            }

            $orders->each(function (Order $order, int $index) use ($session, $requestedMethod, $paymentMethod, $changeGiven, $branchId, $staffId, $orders, $exchangeRate, $reference, $paymentAmounts, $receivedAmounts) {
                Payment::create([
                    'order_id'         => $order->id,
                    'table_session_id' => $session->id,
                    'branch_id'        => $branchId,
                    'staff_id'         => $staffId,
                    'payment_method'   => $paymentMethod,
                    'amount'           => $paymentAmounts[$order->id],
                    // The customer only hands back/receives one amount of
                    // change for the whole bill — recorded once, on the
                    // last order processed, rather than split/duplicated
                    // across every row in the session. Same reasoning for
                    // the reference and the received-cash split.
                    'change_given'     => $index === $orders->count() - 1 ? $changeGiven : null,
                    'received_amounts' => $index === $orders->count() - 1 && $requestedMethod === 'cash' ? $receivedAmounts : null,
                    'gateway_transaction_id' => $index === $orders->count() - 1 ? $reference : null,
                    'currency'         => $order->branch->tenant->currency ?? 'USD',
                    'exchange_rate'    => $exchangeRate,
                    'status'           => 'completed',
                    'paid_at'          => now(),
                ]);

                // Reuses the exact same transition Order::updateStatus()
                // already does for a single order — history log, status,
                // completed_at.
                Order::updateStatus($order->id, 'completed', $staffId, 'Session payment');
            });

            if ($redemption) {
                $this->redemptions->confirm($redemption, $staffUser, $orders->last()->id, $branchId);
            }

            // Same customer_id across every order in a session in
            // practice (attached once when the tab was opened) — the
            // ledger entries this payment just triggered (via
            // Order::updateStatus() above flipping each order to
            // 'completed', which LoyaltyObserver hooks on updated()) are
            // looked up fresh rather than recomputed, same approach as
            // the Quick Sale receipts.
            $customerId = $orders->first(fn (Order $o) => $o->customer_id)?->customer_id;
            $customer = $customerId ? Customer::find($customerId) : null;
            $stampsEarned = $customer
                ? (int) LoyaltyTransaction::whereIn('order_id', $orders->pluck('id'))->where('type', 'earn')->sum('points')
                : 0;

            // Tapping Pay here is staff explicitly closing out the table's
            // whole tab (unlike an order paid in full at Quick Sale
            // checkout, which never does this — see
            // CoffeePOSorderController::coffeeOrders()) — so this is the
            // one payment path that does free the table on full payment.
            $this->closeSessionIfEmpty($session->id);

            $session->refresh();

            return [
                'session' => [
                    'id'        => $session->id,
                    'table_id'  => $session->table_id,
                    'status'    => $session->status,
                    'closed_at' => $session->closed_at,
                ],
                ...$this->summarize($orders),
                'payment' => [
                    'method'          => $paymentMethod,
                    'cash_tendered'   => $cashTendered,
                    'change_given'    => (float) ($changeGiven ?? 0),
                    'received_amounts' => $requestedMethod === 'cash' ? $receivedAmounts : null,
                    'exchange_rate'   => $exchangeRate,
                    'reference'       => $reference,
                    'discount_amount' => $discountAmount,
                    'paid_at'       => now(),
                ],
                'customer' => $customer ? [
                    'id'                    => $customer->id,
                    'name'                  => trim("{$customer->first_name} {$customer->last_name}"),
                    'loyalty_stamps_earned' => $stampsEarned,
                    'loyalty_new_balance'   => $customer->loyalty_points,
                ] : null,
            ];
        });
    }

    /**
     * @return array{0: LoyaltyRedemption, 1: float}
     */
    private function resolveRedemptionDiscount(string $code, string $tenantId, float $total): array
    {
        $redemption = $this->redemptions->findByCode($code);

        if (!$redemption || $redemption->tenant_id !== $tenantId) {
            throw new PaySessionException('This reward code is not valid at this shop.');
        }

        if ($redemption->status !== 'pending') {
            throw new PaySessionException(match ($redemption->status) {
                'redeemed' => 'This reward code has already been used.',
                'expired' => 'This reward code has expired.',
                'cancelled' => 'This reward code was cancelled.',
                default => 'This reward code is no longer valid.',
            });
        }

        $instruction = $this->redemptions->discountInstruction($redemption->reward);

        $discountAmount = match ($instruction['type']) {
            'discount_amount' => $instruction['amount'],
            'discount_percent' => round($total * $instruction['percent'] / 100, 2),
            // free_item (or a reward with no monetary type configured) has
            // no numeric effect on the bill here — the cashier removes the
            // free item from the order/bill themselves; this just confirms
            // the redemption so it can't be reused.
            default => 0.0,
        };

        return [$redemption, min(max(0, $discountAmount), $total)];
    }

    // Staff explicitly marking a table anything other than "occupied"
    // (TableService::updateStatus()) is the one thing that closes an open
    // session — not payment, not an order being cancelled/refunded. Guards
    // on hasActiveOrder() so a table with a still-unpaid order never loses
    // its session (and with it, the ability to pay via paySession()) out
    // from under a staff member's status change.
    public function closeSessionIfEmpty(string $sessionId): void
    {
        $session = TableSession::find($sessionId);
        if (!$session || $session->status !== TableSession::STATUS_OPEN) {
            return;
        }

        if ($this->hasActiveOrder($sessionId)) {
            return;
        }

        $session->update(['status' => TableSession::STATUS_CLOSED, 'closed_at' => now()]);
        $this->syncTableStatus($session->table_id);
    }

    public function syncTableStatus(string $tableId): void
    {
        $table = Table::find($tableId);
        if (!$table || !in_array($table->status, [Table::STATUS_AVAILABLE, Table::STATUS_OCCUPIED], true)) {
            return;
        }

        Table::updateStatus($tableId, $this->isTableOccupied($tableId) ? Table::STATUS_OCCUPIED : Table::STATUS_AVAILABLE);
    }
}
