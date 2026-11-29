<?php

namespace App\Services;

use App\Models\CashDrawer;
use App\Models\CashTransaction;
use App\Models\Ingredient;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Payment;
use App\Models\Product;
use App\Models\Refund;
use App\Traits\ResolvesBusinessDay;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Backs the POS Reports page (src/views/reports/ReportsPage.vue) — one
 * method per tab, each doing its own grouping/aggregation in SQL rather
 * than handing raw rows to the browser. Shared counting rules live in
 * salesMetrics() so every tab that touches "net sales" agrees with every
 * other one:
 *
 *   Net sales = paid orders' subtotal − discounts − refunds
 *   (paid = orders.status = 'completed'; voided/cancelled and
 *   pending/draft orders are excluded entirely)
 *   Orders   = count of paid orders
 *   Average order = net sales / orders
 *
 * Refunds are counted on the day THEY happened (refunds.created_at), not
 * the day of the original order — a refund processed today reduces TODAY's
 * net sales even if the sale itself was last week.
 */
class PosReportsService
{
    use ResolvesBusinessDay;

    public function __construct(
        private InventoryReportService $inventoryReports,
        private CashDrawerService $cashDrawers,
    ) {
    }

    // ── Shared ───────────────────────────────────────────────────────────────

    private function salesMetrics(array $branchIds, Carbon $start, Carbon $end): array
    {
        $orders = Order::whereIn('branch_id', $branchIds)
            ->where('status', 'completed')
            ->whereBetween('created_at', [$start, $end]);

        $gross = (float) (clone $orders)->sum('subtotal');
        $discounts = (float) (clone $orders)->sum('discount_amount');
        $orderCount = (clone $orders)->count();

        $refunds = (float) Refund::whereHas('order', fn ($q) => $q->whereIn('branch_id', $branchIds))
            ->where('status', 'completed')
            ->whereBetween('created_at', [$start, $end])
            ->sum('amount');

        $net = $gross - $discounts - $refunds;
        $avgOrder = $orderCount > 0 ? $net / $orderCount : 0.0;

        return [
            'gross' => round($gross, 2),
            'discounts' => round($discounts, 2),
            'refunds' => round($refunds, 2),
            'net' => round($net, 2),
            'orders' => $orderCount,
            'avg_order' => round($avgOrder, 2),
        ];
    }

    private function trendPct(float $current, float $previous): ?float
    {
        if ($previous == 0.0) return null;

        return round((($current - $previous) / $previous) * 100, 1);
    }

    // $days must come from the bare calendar dates, not from diffing the
    // UTC-converted start/end instants — those are 23:59:59 apart (end is
    // end-of-day), and diffInDays() returns a precise fractional value
    // (≈0.9999), not a truncated whole-day count, so adding 1 to it nearly
    // doubles the shift instead of moving back exactly one period length.
    private function previousRange(string $from, string $to, Carbon $start, Carbon $end): array
    {
        $days = Carbon::parse($from)->diffInDays(Carbon::parse($to)) + 1;

        return [(clone $start)->subDays($days), (clone $end)->subDays($days)];
    }

    // Groups completed orders by Phnom-Penh calendar day, independent of
    // whatever timezone the DB session itself happens to be running in
    // (AT TIME ZONE makes this explicit rather than relying on an
    // environment-specific session default).
    private function dailySeries(array $branchIds, Carbon $start, Carbon $end): array
    {
        $rows = Order::whereIn('branch_id', $branchIds)
            ->where('status', 'completed')
            ->whereBetween('created_at', [$start, $end])
            ->select(
                DB::raw("(created_at AT TIME ZONE '".self::TIMEZONE."')::date as day"),
                DB::raw('COUNT(*) as orders'),
                DB::raw('SUM(subtotal) as revenue')
            )
            ->groupBy('day')
            ->orderBy('day')
            ->get();

        return $rows->map(fn ($r) => [
            'date' => $r->day,
            'orders' => (int) $r->orders,
            'revenue' => round((float) $r->revenue, 2),
        ])->values()->all();
    }

    private function hourlySeries(array $branchIds, Carbon $start, Carbon $end): array
    {
        $rows = Order::whereIn('branch_id', $branchIds)
            ->where('status', 'completed')
            ->whereBetween('created_at', [$start, $end])
            ->select(
                DB::raw("EXTRACT(HOUR FROM created_at AT TIME ZONE '".self::TIMEZONE."') as hour"),
                DB::raw('COUNT(*) as orders')
            )
            ->groupBy('hour')
            ->orderBy('hour')
            ->get()
            ->keyBy(fn ($r) => (int) $r->hour);

        return collect(range(0, 23))->map(fn ($h) => [
            'hour' => $h,
            'label' => sprintf('%02d:00', $h),
            'orders' => (int) ($rows[$h]->orders ?? 0),
        ])->values()->all();
    }

    // ── Overview ─────────────────────────────────────────────────────────────

    public function overview(array $branchIds, string $from, string $to): array
    {
        [$start, $end] = $this->businessDayRange($from, $to);
        [$prevStart, $prevEnd] = $this->previousRange($from, $to, $start, $end);

        $current = $this->salesMetrics($branchIds, $start, $end);
        $previous = $this->salesMetrics($branchIds, $prevStart, $prevEnd);

        $daily = $this->dailySeries($branchIds, $start, $end);
        $dailyPrevious = $this->dailySeries($branchIds, $prevStart, $prevEnd);

        // "Busy hours" is always TODAY's hourly pattern (or the single day
        // selected, when `from` === `to`), not summed across a wider range
        // — a week-wide hourly sum would blur which hour is actually busy
        // on any given day.
        $busyFrom = $from === $to ? $from : $this->today();
        [$busyStart, $busyEnd] = $this->businessDayRange($busyFrom, $busyFrom);
        $hourly = $this->hourlySeries($branchIds, $busyStart, $busyEnd);
        $peakHour = collect($hourly)->sortByDesc('orders')->first();

        $topProducts = OrderItem::join('orders', 'orders.id', '=', 'order_items.order_id')
            ->whereIn('orders.branch_id', $branchIds)
            ->where('orders.status', 'completed')
            ->whereBetween('orders.created_at', [$start, $end])
            ->select('order_items.product_name', DB::raw('SUM(order_items.quantity) as qty'), DB::raw('SUM(order_items.total_price) as revenue'))
            ->groupBy('order_items.product_name')
            ->orderByDesc('qty')
            ->limit(5)
            ->get();

        $orderTypes = Order::whereIn('branch_id', $branchIds)
            ->where('status', 'completed')
            ->whereBetween('created_at', [$start, $end])
            ->select('order_type', DB::raw('COUNT(*) as orders'), DB::raw('SUM(total_amount) as amount'))
            ->groupBy('order_type')
            ->get();
        $orderTypeTotal = max(1, $orderTypes->sum('orders'));

        $payments = Payment::whereIn('branch_id', $branchIds)
            ->where('status', 'completed')
            ->whereBetween('paid_at', [$start, $end])
            ->select('payment_method', DB::raw('COUNT(*) as count'), DB::raw('SUM(amount) as amount'))
            ->groupBy('payment_method')
            ->get();
        $paymentTotal = max(0.01, $payments->sum('amount'));

        return [
            'kpis' => [
                'net_sales' => ['value' => $current['net'], 'trend_pct' => $this->trendPct($current['net'], $previous['net'])],
                'orders' => ['value' => $current['orders'], 'trend_pct' => $this->trendPct($current['orders'], $previous['orders'])],
                'avg_order' => ['value' => $current['avg_order'], 'trend_pct' => $this->trendPct($current['avg_order'], $previous['avg_order'])],
            ],
            'sales_chart' => ['current' => $daily, 'previous' => $dailyPrevious],
            'busy_hours' => ['date' => $busyFrom, 'hours' => $hourly, 'peak' => $peakHour],
            'top_products' => $topProducts->map(fn ($p) => [
                'name' => $p->product_name,
                'qty' => (int) $p->qty,
                'revenue' => round((float) $p->revenue, 2),
            ])->values()->all(),
            'order_types' => $orderTypes->map(fn ($t) => [
                'type' => $t->order_type,
                'orders' => (int) $t->orders,
                'amount' => round((float) $t->amount, 2),
                'pct' => round($t->orders / $orderTypeTotal * 100, 1),
            ])->values()->all(),
            'payments' => $payments->map(fn ($p) => [
                'method' => $p->payment_method,
                'amount' => round((float) $p->amount, 2),
                'pct' => round($p->amount / $paymentTotal * 100, 1),
            ])->values()->all(),
            'alert' => $this->cashDrawerAlert($branchIds),
        ];
    }

    // Best-effort today — CashDrawer is still single-currency (USD) until
    // Phase 6's KHR/needs-review schema work lands; this reads what already
    // exists (variance) rather than waiting on that.
    private function cashDrawerAlert(array $branchIds): ?array
    {
        // Placeholder threshold until Phase 6 adds a real tenant setting —
        // roughly 2,000 KHR at the default 4,100 rate.
        $thresholdUsd = 0.5;

        [$todayStart, $todayEnd] = $this->businessDayRange($this->today(), $this->today());
        $shortDrawer = CashDrawer::whereIn('branch_id', $branchIds)
            ->whereNotNull('variance')
            ->where('variance', '<', -$thresholdUsd)
            ->whereBetween('opened_at', [$todayStart, $todayEnd])
            ->with('branch:id,name')
            ->orderByDesc('opened_at')
            ->first();

        if (!$shortDrawer) return null;

        return [
            'type' => 'cash_drawer_short',
            'branch_name' => $shortDrawer->branch?->name,
            'variance' => (float) $shortDrawer->variance,
            'cash_drawer_id' => $shortDrawer->id,
        ];
    }

    // ── Sales ────────────────────────────────────────────────────────────────

    public function sales(array $branchIds, string $from, string $to): array
    {
        [$start, $end] = $this->businessDayRange($from, $to);
        $metrics = $this->salesMetrics($branchIds, $start, $end);

        $trend = $from === $to
            ? $this->hourlySeries($branchIds, $start, $end)
            : $this->dailySeries($branchIds, $start, $end);

        $heatmap = Order::whereIn('branch_id', $branchIds)
            ->where('status', 'completed')
            ->whereBetween('created_at', [$start, $end])
            ->select(
                DB::raw("EXTRACT(DOW FROM created_at AT TIME ZONE '".self::TIMEZONE."') as weekday"),
                DB::raw("EXTRACT(HOUR FROM created_at AT TIME ZONE '".self::TIMEZONE."') as hour"),
                DB::raw('COUNT(*) as orders')
            )
            ->groupBy('weekday', 'hour')
            ->get()
            ->map(fn ($r) => ['weekday' => (int) $r->weekday, 'hour' => (int) $r->hour, 'orders' => (int) $r->orders])
            ->values()->all();

        $byOrderType = Order::whereIn('branch_id', $branchIds)
            ->where('status', 'completed')
            ->whereBetween('created_at', [$start, $end])
            ->select('order_type', DB::raw('COUNT(*) as orders'), DB::raw('SUM(total_amount) as amount'))
            ->groupBy('order_type')->get();

        $bySource = Order::whereIn('branch_id', $branchIds)
            ->where('status', 'completed')
            ->whereBetween('created_at', [$start, $end])
            ->select('source', DB::raw('COUNT(*) as orders'), DB::raw('SUM(total_amount) as amount'))
            ->groupBy('source')->get();

        // Only meaningful when aggregating across more than one branch.
        $byBranch = count($branchIds) > 1
            ? Order::whereIn('branch_id', $branchIds)
                ->where('status', 'completed')
                ->whereBetween('orders.created_at', [$start, $end])
                ->join('branches', 'branches.id', '=', 'orders.branch_id')
                ->select('branches.name as branch_name', DB::raw('COUNT(*) as orders'), DB::raw('SUM(orders.total_amount) as amount'))
                ->groupBy('branches.name')->get()
            : collect();

        $refundsVoids = $this->refundsVoidsDiscounts($branchIds, $start, $end);

        return [
            'kpis' => $metrics,
            'trend' => ['granularity' => $from === $to ? 'hour' : 'day', 'series' => $trend],
            'heatmap' => $heatmap,
            'by_order_type' => $byOrderType->map(fn ($r) => ['type' => $r->order_type, 'orders' => (int) $r->orders, 'amount' => round((float) $r->amount, 2)])->values()->all(),
            'by_source' => $bySource->map(fn ($r) => ['source' => $r->source, 'orders' => (int) $r->orders, 'amount' => round((float) $r->amount, 2)])->values()->all(),
            'by_branch' => $byBranch->map(fn ($r) => ['branch' => $r->branch_name, 'orders' => (int) $r->orders, 'amount' => round((float) $r->amount, 2)])->values()->all(),
            'refunds_voids_discounts' => $refundsVoids,
        ];
    }

    // Refunds + cancelled orders ("voids" — no separate void entity exists,
    // see CLAUDE.md-adjacent research this session) + discounted orders, one
    // combined feed sorted newest-first, capped to keep the payload sane.
    private function refundsVoidsDiscounts(array $branchIds, Carbon $start, Carbon $end): array
    {
        $refunds = Refund::whereHas('order', fn ($q) => $q->whereIn('branch_id', $branchIds))
            ->where('status', 'completed')
            ->whereBetween('created_at', [$start, $end])
            ->with(['order:id,order_number', 'staff:id,user_id'])
            ->latest('created_at')
            ->limit(50)
            ->get()
            ->map(fn ($r) => [
                'type' => 'refund',
                'date' => $r->created_at,
                'order_id' => $r->order_id,
                'order_number' => $r->order?->order_number,
                'staff_id' => $r->staff_id,
                'amount' => (float) $r->amount,
                'reason' => $r->reason,
            ]);

        $voids = Order::whereIn('branch_id', $branchIds)
            ->where('status', 'cancelled')
            ->whereBetween('completed_at', [$start, $end])
            ->select('id', 'order_number', 'staff_id', 'total_amount', 'completed_at')
            ->latest('completed_at')
            ->limit(50)
            ->get()
            ->map(fn ($o) => [
                'type' => 'void',
                'date' => $o->completed_at,
                'order_id' => $o->id,
                'order_number' => $o->order_number,
                'staff_id' => $o->staff_id,
                'amount' => (float) $o->total_amount,
                // No reason column exists for a cancelled order today.
                'reason' => null,
            ]);

        $discounts = Order::whereIn('branch_id', $branchIds)
            ->where('status', 'completed')
            ->where('discount_amount', '>', 0)
            ->whereBetween('created_at', [$start, $end])
            ->select('id', 'order_number', 'staff_id', 'discount_amount', 'coupon_code', 'created_at')
            ->latest('created_at')
            ->limit(50)
            ->get()
            ->map(fn ($o) => [
                'type' => 'discount',
                'date' => $o->created_at,
                'order_id' => $o->id,
                'order_number' => $o->order_number,
                'staff_id' => $o->staff_id,
                'amount' => (float) $o->discount_amount,
                // Only a coupon code is ever captured — a manual/ad-hoc
                // discount has no reason text anywhere in the schema.
                'reason' => $o->coupon_code,
            ]);

        return $refunds->concat($voids)->concat($discounts)
            ->sortByDesc('date')
            ->values()
            ->take(50)
            ->all();
    }

    // ── Products ─────────────────────────────────────────────────────────────

    public function products(array $branchIds, string $from, string $to, ?string $search, ?string $categoryId): array
    {
        [$start, $end] = $this->businessDayRange($from, $to);

        $base = OrderItem::join('orders', 'orders.id', '=', 'order_items.order_id')
            ->join('products', 'products.id', '=', 'order_items.product_id')
            ->whereIn('orders.branch_id', $branchIds)
            ->where('orders.status', 'completed')
            ->whereBetween('orders.created_at', [$start, $end])
            ->when($search, fn ($q) => $q->where('order_items.product_name', 'ilike', "%{$search}%"))
            ->when($categoryId, fn ($q) => $q->where('products.category_id', $categoryId));

        $rows = (clone $base)
            ->leftJoin('categories', 'categories.id', '=', 'products.category_id')
            ->select(
                'products.id as product_id',
                'products.name',
                'products.image_url',
                'categories.name as category_name',
                DB::raw('SUM(order_items.quantity) as qty_sold'),
                DB::raw('SUM(order_items.total_price) as revenue')
            )
            ->groupBy('products.id', 'products.name', 'products.image_url', 'categories.name')
            ->orderByDesc('revenue')
            ->get();

        $totalRevenue = max(0.01, $rows->sum('revenue'));

        $categoryShare = $rows->groupBy('category_name')
            ->map(fn ($g, $name) => ['category' => $name ?: 'Uncategorized', 'revenue' => round((float) $g->sum('revenue'), 2)])
            ->sortByDesc('revenue')
            ->values()
            ->map(fn ($c) => $c + ['pct' => round($c['revenue'] / $totalRevenue * 100, 1)])
            ->all();

        $options = DB::table('order_item_modifiers')
            ->join('order_items', 'order_items.id', '=', 'order_item_modifiers.order_item_id')
            ->join('orders', 'orders.id', '=', 'order_items.order_id')
            ->whereIn('orders.branch_id', $branchIds)
            ->where('orders.status', 'completed')
            ->whereBetween('orders.created_at', [$start, $end])
            ->select(
                'order_item_modifiers.option_name',
                DB::raw('COALESCE(order_item_modifiers.custom_value, order_item_modifiers.option_name) as label'),
                DB::raw('SUM(order_item_modifiers.quantity) as count'),
                DB::raw('SUM(order_item_modifiers.price_adjustment * order_item_modifiers.quantity) as extra_revenue')
            )
            ->groupBy('order_item_modifiers.option_name', 'label')
            ->orderByDesc('count')
            ->get();

        // "Not sold in 14 days" is a catalog-health check, not scoped to the
        // selected period — always measured against the last 14 real days,
        // regardless of what date range the filter bar is showing.
        $slowSince = Carbon::now(self::TIMEZONE)->subDays(14)->utc();
        $lastSoldByProduct = OrderItem::join('orders', 'orders.id', '=', 'order_items.order_id')
            ->whereIn('orders.branch_id', $branchIds)
            ->where('orders.status', 'completed')
            ->select('order_items.product_id', DB::raw('MAX(orders.created_at) as last_sold_at'))
            ->groupBy('order_items.product_id')
            ->pluck('last_sold_at', 'product_id');

        $slowItems = Product::whereIn('tenant_id', fn ($q) => $q->select('tenant_id')->from('branches')->whereIn('id', $branchIds))
            ->get(['id', 'name', 'category_id'])
            ->filter(function ($p) use ($lastSoldByProduct, $slowSince) {
                $lastSold = $lastSoldByProduct[$p->id] ?? null;

                return !$lastSold || Carbon::parse($lastSold)->lt($slowSince);
            })
            ->map(fn ($p) => ['product_id' => $p->id, 'name' => $p->name, 'last_sold_at' => $lastSoldByProduct[$p->id] ?? null])
            ->values()
            ->all();

        return [
            'products' => $rows->map(fn ($r) => [
                'product_id' => $r->product_id,
                'name' => $r->name,
                'image_url' => $r->image_url,
                'category' => $r->category_name,
                'qty_sold' => (int) $r->qty_sold,
                'revenue' => round((float) $r->revenue, 2),
                'pct_of_sales' => round($r->revenue / $totalRevenue * 100, 1),
            ])->values()->all(),
            'category_share' => $categoryShare,
            'options' => $options->map(fn ($o) => [
                'label' => $o->label,
                'count' => (int) $o->count,
                'extra_revenue' => round((float) $o->extra_revenue, 2),
            ])->values()->all(),
            'slow_items' => $slowItems,
        ];
    }

    // ── Payments ─────────────────────────────────────────────────────────────

    public function payments(array $branchIds, string $from, string $to): array
    {
        [$start, $end] = $this->businessDayRange($from, $to);

        $methods = Payment::whereIn('branch_id', $branchIds)
            ->where('status', 'completed')
            ->whereBetween('paid_at', [$start, $end])
            ->select('payment_method', DB::raw('COUNT(*) as count'), DB::raw('SUM(amount) as amount'))
            ->groupBy('payment_method')
            ->get();
        $methodTotal = max(0.01, $methods->sum('amount'));

        // received_amounts is a {"USD":.., "KHR":..} map — sum each
        // currency key across every cash-eligible payment in range (not
        // just payment_method='cash': any method can still be settled in a
        // mix of USD/KHR cash via received_amounts).
        $receivedRows = Payment::whereIn('branch_id', $branchIds)
            ->where('status', 'completed')
            ->whereNotNull('received_amounts')
            ->whereBetween('paid_at', [$start, $end])
            ->pluck('received_amounts');
        $usdReceived = 0.0;
        $khrReceived = 0.0;
        foreach ($receivedRows as $amounts) {
            $usdReceived += (float) ($amounts['USD'] ?? 0);
            $khrReceived += (float) ($amounts['KHR'] ?? 0);
        }

        $cashVsQrTrend = Payment::whereIn('branch_id', $branchIds)
            ->where('status', 'completed')
            ->whereIn('payment_method', ['cash', 'qr_code'])
            ->whereBetween('paid_at', [$start, $end])
            ->select(
                DB::raw("(paid_at AT TIME ZONE '".self::TIMEZONE."')::date as day"),
                'payment_method',
                DB::raw('SUM(amount) as amount')
            )
            ->groupBy('day', 'payment_method')
            ->orderBy('day')
            ->get()
            ->groupBy('day')
            ->map(function ($rows, $day) {
                $byMethod = $rows->pluck('amount', 'payment_method');

                return ['date' => $day, 'cash' => round((float) ($byMethod['cash'] ?? 0), 2), 'qr_code' => round((float) ($byMethod['qr_code'] ?? 0), 2)];
            })
            ->values()
            ->all();

        $exchangeRates = Payment::whereIn('branch_id', $branchIds)
            ->where('status', 'completed')
            ->whereNotNull('exchange_rate')
            ->whereBetween('paid_at', [$start, $end])
            ->select('exchange_rate', DB::raw('COUNT(*) as count'), DB::raw('MIN(paid_at) as first_used_at'), DB::raw('MAX(paid_at) as last_used_at'))
            ->groupBy('exchange_rate')
            ->orderByDesc('last_used_at')
            ->get();

        return [
            'methods' => $methods->map(fn ($m) => [
                'method' => $m->payment_method,
                'count' => (int) $m->count,
                'amount' => round((float) $m->amount, 2),
                'pct' => round($m->amount / $methodTotal * 100, 1),
            ])->values()->all(),
            'currency_split' => ['usd' => round($usdReceived, 2), 'khr' => round($khrReceived, 2)],
            'cash_vs_qr_trend' => $cashVsQrTrend,
            'exchange_rates' => $exchangeRates->map(fn ($r) => [
                'rate' => (float) $r->exchange_rate,
                'count' => (int) $r->count,
                'first_used_at' => $r->first_used_at,
                'last_used_at' => $r->last_used_at,
            ])->values()->all(),
        ];
    }

    // ── Inventory (food tenants only) ────────────────────────────────────────

    public function inventory(array $branchIds, string $from, string $to): array
    {
        // Reuses the existing ingredient-inventory report wholesale (same
        // low/out-of-stock classification, same movement_summary grouping)
        // instead of re-deriving it — only branch_id is actually used by
        // that service for a single branch; for "all branches" we run it
        // once per branch and merge, since it isn't whereIn-aware itself.
        $base = ['summary' => ['total_ingredients' => 0, 'low_stock_count' => 0, 'out_of_stock_count' => 0], 'stock' => collect(), 'low_stock' => collect(), 'movement_summary' => collect()];
        foreach ($branchIds as $branchId) {
            $r = $this->inventoryReports->report(['branch_id' => $branchId, 'date_from' => $from, 'date_to' => $to]);
            $base['summary']['total_ingredients'] += $r['summary']['total_ingredients'];
            $base['summary']['low_stock_count'] += $r['summary']['low_stock_count'];
            $base['summary']['out_of_stock_count'] += $r['summary']['out_of_stock_count'];
            $base['stock'] = $base['stock']->concat($r['stock']);
            $base['low_stock'] = $base['low_stock']->concat($r['low_stock']);
            foreach ($r['movement_summary'] as $type => $qty) {
                $base['movement_summary'][$type] = ($base['movement_summary'][$type] ?? 0) + $qty;
            }
        }

        $stockValue = $base['stock']->sum(fn ($s) => (float) $s->quantity_on_hand * (float) ($s->ingredient?->unit_cost ?? 0));

        [$start, $end] = $this->businessDayRange($from, $to);
        $wasteRows = DB::table('inventory_transactions')
            ->join('ingredients', 'ingredients.id', '=', 'inventory_transactions.ingredient_id')
            ->whereIn('inventory_transactions.branch_id', $branchIds)
            ->where('inventory_transactions.transaction_type', 'waste')
            ->whereBetween('inventory_transactions.created_at', [$start, $end])
            ->select(
                'inventory_transactions.id',
                'ingredients.name as ingredient_name',
                DB::raw('ABS(inventory_transactions.quantity) as quantity'),
                'inventory_transactions.unit_cost',
                'inventory_transactions.notes',
                'inventory_transactions.staff_id',
                'inventory_transactions.created_at'
            )
            ->orderByDesc('inventory_transactions.created_at')
            ->get();
        $wasteCost = $wasteRows->sum(fn ($w) => (float) $w->quantity * (float) $w->unit_cost);

        // Recipe cost/margin + theoretical-usage-vs-counted — only if any
        // recipe actually exists; otherwise this section is simply absent
        // from the response (frontend hides it) rather than returning
        // misleading zeros.
        $hasRecipes = DB::table('product_recipes')->exists();
        $recipeCostMargin = null;
        if ($hasRecipes) {
            $recipeCostMargin = DB::table('product_recipes')
                ->join('products', 'products.id', '=', 'product_recipes.product_id')
                ->join('ingredients', 'ingredients.id', '=', 'product_recipes.ingredient_id')
                ->whereIn('products.tenant_id', fn ($q) => $q->select('tenant_id')->from('branches')->whereIn('id', $branchIds))
                ->select('products.id as product_id', 'products.name', 'products.base_price', DB::raw('SUM(product_recipes.quantity * ingredients.unit_cost) as recipe_cost'))
                ->groupBy('products.id', 'products.name', 'products.base_price')
                ->get()
                ->map(function ($r) {
                    $price = (float) $r->base_price;
                    $cost = (float) $r->recipe_cost;
                    $margin = $price > 0 ? round((($price - $cost) / $price) * 100, 1) : null;

                    return ['product_id' => $r->product_id, 'name' => $r->name, 'recipe_cost' => round($cost, 2), 'price' => round($price, 2), 'margin_pct' => $margin];
                })
                ->sortBy('margin_pct')
                ->values()
                ->all();
        }

        // Average daily usage per (branch, ingredient) over the selected
        // range — used to estimate "days left" per low-stock row. Usage
        // transactions are stored as negative quantities (stock going
        // down), hence ABS().
        $rangeDays = max(1, Carbon::parse($from)->diffInDays(Carbon::parse($to)) + 1);
        $usageByKey = DB::table('inventory_transactions')
            ->whereIn('branch_id', $branchIds)
            ->where('transaction_type', 'usage')
            ->whereBetween('created_at', [$start, $end])
            ->select('branch_id', 'ingredient_id', DB::raw('SUM(ABS(quantity)) as total_usage'))
            ->groupBy('branch_id', 'ingredient_id')
            ->get()
            ->keyBy(fn ($r) => $r->branch_id.':'.$r->ingredient_id);

        $lowStock = $base['low_stock']->map(function ($s) use ($usageByKey, $rangeDays) {
            $usageRow = $usageByKey[$s->branch_id.':'.$s->ingredient_id] ?? null;
            $avgDailyUsage = $usageRow ? ((float) $usageRow->total_usage / $rangeDays) : 0.0;

            return [
                'ingredient_id' => $s->ingredient_id,
                'branch_id' => $s->branch_id,
                'name' => $s->ingredient?->name,
                'unit' => $s->ingredient?->unit,
                'quantity_on_hand' => (float) $s->quantity_on_hand,
                'reorder_point' => $s->ingredient?->reorder_point !== null ? (float) $s->ingredient->reorder_point : null,
                // null = no usage recorded in range, so "days left" can't
                // be estimated — the frontend shows "—", not a false "∞".
                'days_left' => $avgDailyUsage > 0 ? round((float) $s->quantity_on_hand / $avgDailyUsage, 1) : null,
                'status' => $s->quantity_on_hand <= 0 ? 'out_of_stock' : 'low_stock',
            ];
        })->values()->all();

        // Theoretical usage (units sold × recipe quantity) vs what was
        // actually logged as consumed — only meaningful once a recipe
        // exists to predict consumption from; the frontend hides this
        // section entirely when has_recipes is false.
        $usageVsCounted = null;
        if ($hasRecipes) {
            $theoretical = DB::table('order_items')
                ->join('orders', 'orders.id', '=', 'order_items.order_id')
                ->join('product_recipes', 'product_recipes.product_id', '=', 'order_items.product_id')
                ->join('ingredients', 'ingredients.id', '=', 'product_recipes.ingredient_id')
                ->whereIn('orders.branch_id', $branchIds)
                ->where('orders.status', 'completed')
                ->whereBetween('orders.created_at', [$start, $end])
                ->select('ingredients.id as ingredient_id', 'ingredients.name', DB::raw('SUM(product_recipes.quantity * order_items.quantity) as theoretical_usage'))
                ->groupBy('ingredients.id', 'ingredients.name')
                ->get()
                ->keyBy('ingredient_id');

            $actualByIngredient = DB::table('inventory_transactions')
                ->whereIn('branch_id', $branchIds)
                ->where('transaction_type', 'usage')
                ->whereBetween('created_at', [$start, $end])
                ->select('ingredient_id', DB::raw('SUM(ABS(quantity)) as actual_usage'))
                ->groupBy('ingredient_id')
                ->pluck('actual_usage', 'ingredient_id');

            $ingredientIds = $theoretical->keys()->merge($actualByIngredient->keys())->unique();
            $usageVsCounted = $ingredientIds->map(function ($id) use ($theoretical, $actualByIngredient) {
                $theoreticalUsage = (float) ($theoretical[$id]->theoretical_usage ?? 0);
                $actualUsage = (float) ($actualByIngredient[$id] ?? 0);

                return [
                    'ingredient_id' => $id,
                    'name' => $theoretical[$id]->name ?? Ingredient::find($id)?->name,
                    'theoretical_usage' => round($theoreticalUsage, 2),
                    'actual_usage' => round($actualUsage, 2),
                    'loss' => round($actualUsage - $theoreticalUsage, 2),
                ];
            })->sortByDesc(fn ($r) => abs($r['loss']))->values()->all();
        }

        return [
            'kpis' => [
                'stock_value' => round($stockValue, 2),
                'low_stock_count' => $base['summary']['low_stock_count'],
                'waste_cost' => round($wasteCost, 2),
            ],
            'low_stock' => $lowStock,
            'movements' => $base['movement_summary'],
            'waste' => $wasteRows->map(fn ($w) => [
                'id' => $w->id,
                'ingredient' => $w->ingredient_name,
                'quantity' => (float) $w->quantity,
                'cost' => round((float) $w->quantity * (float) $w->unit_cost, 2),
                'reason' => $w->notes,
                'staff_id' => $w->staff_id,
                'date' => $w->created_at,
            ])->values()->all(),
            'has_recipes' => $hasRecipes,
            'recipe_cost_margin' => $recipeCostMargin,
            'usage_vs_counted' => $usageVsCounted,
        ];
    }

    // ── Shift & cash drawer ──────────────────────────────────────────────────

    /**
     * $exchangeRate/$thresholdKhr come from the tenant's own pos_settings
     * (resolved by the controller, not re-derived here) — "needs review"
     * combines both currencies' variance into one riel-equivalent figure
     * using the CURRENT rate, same approximation this whole page already
     * makes for aggregate money (see useReportMoney.js's frontend
     * counterpart) since there's no single historical rate for a shift
     * that may have taken cash in both currencies throughout the day.
     */
    public function shift(array $branchIds, string $from, string $to, float $exchangeRate, float $thresholdKhr): array
    {
        [$start, $end] = $this->businessDayRange($from, $to);

        $drawers = CashDrawer::whereIn('branch_id', $branchIds)
            ->whereBetween('opened_at', [$start, $end])
            ->with(['branch:id,name', 'staff.user:id,first_name,last_name'])
            ->orderByDesc('opened_at')
            ->get();

        $shifts = $drawers->map(function ($d) use ($exchangeRate, $thresholdKhr) {
            $periodEnd = $d->closed_at ?? now();
            $orderStats = Order::where('branch_id', $d->branch_id)
                ->where('status', 'completed')
                ->whereBetween('created_at', [$d->opened_at, $periodEnd])
                ->selectRaw('COUNT(*) as cnt, COALESCE(SUM(total_amount), 0) as total')
                ->first();

            $varianceKhrEquivalent = (float) ($d->variance_khr ?? 0) + (float) ($d->variance ?? 0) * $exchangeRate;
            $needsReview = $d->closed_at && !$d->reviewed_at && abs($varianceKhrEquivalent) > $thresholdKhr;

            return [
                'id' => $d->id,
                'branch_id' => $d->branch_id,
                'branch_name' => $d->branch?->name,
                'cashier_name' => $d->staff_id === null
                    ? 'Owner'
                    : trim(($d->staff?->user?->first_name ?? '').' '.($d->staff?->user?->last_name ?? '')),
                'opened_at' => $d->opened_at,
                'closed_at' => $d->closed_at,
                'orders' => (int) $orderStats->cnt,
                'sales' => round((float) $orderStats->total, 2),
                'variance' => $d->variance !== null ? (float) $d->variance : null,
                'variance_khr' => $d->variance_khr !== null ? (float) $d->variance_khr : null,
                'reviewed_at' => $d->reviewed_at,
                'status' => !$d->closed_at ? 'open' : ($needsReview ? 'needs_review' : 'closed'),
            ];
        })->values()->all();

        return ['shifts' => $shifts];
    }

    /**
     * One shift's full reconciliation + its cash in/out log — reuses
     * CashDrawerService::status() (the exact same live-reconciliation
     * formula the Active Shift widget and close() itself use) rather than
     * re-deriving the math here.
     */
    public function shiftDetail(CashDrawer $drawer): array
    {
        $aggregates = $this->cashDrawers->status($drawer);

        $transactions = CashTransaction::where('cash_drawer_id', $drawer->id)
            ->with('staff.user:id,first_name,last_name')
            ->orderByDesc('created_at')
            ->get()
            ->map(fn ($t) => [
                'id' => $t->id,
                'type' => $t->type,
                'amount' => (float) $t->amount,
                'currency' => $t->currency,
                'reason' => $t->reason,
                'staff_name' => $t->staff_id === null ? 'Owner' : trim(($t->staff?->user?->first_name ?? '').' '.($t->staff?->user?->last_name ?? '')),
                'created_at' => $t->created_at,
            ])->values()->all();

        return [
            'drawer' => new \App\Http\Resources\CashDrawerResource(
                $drawer->load(['branch', 'staff.user', 'reviewer'])
            ),
            'aggregates' => $aggregates,
            'cash_transactions' => $transactions,
        ];
    }
}
