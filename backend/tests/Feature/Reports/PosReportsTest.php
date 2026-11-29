<?php

namespace Tests\Feature\Reports;

use App\Http\Controllers\Api\PosReportsController;
use App\Models\Branch;
use App\Models\Category;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Payment;
use App\Models\Product;
use App\Models\Refund;
use App\Models\Role;
use App\Models\Staff;
use App\Models\Tenant;
use App\Models\User;
use App\Services\PosReportsService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Tests\TestCase;

/**
 * PosReportsService backs the POS Reports page's Overview/Sales/Products/
 * Payments/Inventory tabs. These tests pin down the one formula every tab
 * must agree on (net sales = gross − discounts − refunds, paid orders only)
 * and the two access rules (refunds count on their OWN day, staff can't see
 * another branch's figures).
 */
class PosReportsTest extends TestCase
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

    private function makeBranch(Tenant $tenant, string $name = 'Main'): Branch
    {
        return Branch::create(['tenant_id' => $tenant->id, 'name' => $name, 'address_line1' => 'x', 'city' => 'Phnom Penh']);
    }

    private function makeStaff(Branch $branch): Staff
    {
        $role = Role::create(['tenant_id' => $branch->tenant_id, 'name' => 'Cashier (fixture)']);
        $user = User::create([
            'email' => 'staff-'.uniqid().'@example.test',
            'first_name' => 'Staff', 'last_name' => 'Member',
        ]);

        return Staff::create([
            'tenant_id' => $branch->tenant_id, 'branch_id' => $branch->id,
            'user_id' => $user->id, 'role_id' => $role->id,
        ]);
    }

    private function makeOrder(Branch $branch, array $overrides = []): Order
    {
        $order = Order::create(array_merge([
            'branch_id' => $branch->id,
            'order_number' => 'ORD-'.uniqid(),
            'status' => 'completed',
            'order_type' => 'dine_in',
            'source' => 'pos',
            'subtotal' => 10,
            'discount_amount' => 0,
            'total_amount' => 10,
        ], $overrides));

        if (isset($overrides['created_at'])) {
            $order->forceFill(['created_at' => $overrides['created_at']])->save();
        }

        return $order;
    }

    private function makeRefund(Order $order, float $amount, string $createdAt): Refund
    {
        $payment = Payment::create([
            'order_id' => $order->id,
            'branch_id' => $order->branch_id,
            'payment_method' => 'cash',
            'amount' => $order->total_amount,
            'status' => 'completed',
        ]);

        $staff = $this->makeStaff(Branch::find($order->branch_id));

        $refund = Refund::create([
            'payment_id' => $payment->id,
            'order_id' => $order->id,
            'staff_id' => $staff->id,
            'amount' => $amount,
            'status' => 'completed',
            'method' => 'original_method',
            'reason' => 'test refund',
        ]);
        $refund->forceFill(['created_at' => $createdAt])->save();

        return $refund;
    }

    public function test_net_sales_formula_matches_gross_minus_discounts_minus_refunds_for_five_orders(): void
    {
        [$tenant, $owner] = $this->makeTenantWithOwner('TenantA');
        Auth::login($owner);
        $branch = $this->makeBranch($tenant);

        // 5 orders on the same business day, hand-calculable:
        // subtotal 100+80+60+40+20 = 300, discounts 10+0+5+0+0 = 15
        $this->makeOrder($branch, ['subtotal' => 100, 'discount_amount' => 10, 'total_amount' => 90, 'created_at' => '2026-03-10 09:00:00']);
        $this->makeOrder($branch, ['subtotal' => 80, 'discount_amount' => 0, 'total_amount' => 80, 'created_at' => '2026-03-10 10:00:00']);
        $this->makeOrder($branch, ['subtotal' => 60, 'discount_amount' => 5, 'total_amount' => 55, 'created_at' => '2026-03-10 11:00:00']);
        $this->makeOrder($branch, ['subtotal' => 40, 'discount_amount' => 0, 'total_amount' => 40, 'created_at' => '2026-03-10 12:00:00']);
        $order5 = $this->makeOrder($branch, ['subtotal' => 20, 'discount_amount' => 0, 'total_amount' => 20, 'created_at' => '2026-03-10 13:00:00']);

        // One refund against order 5, same day: 300 - 15 - 8 = 277 net.
        $this->makeRefund($order5, 8, '2026-03-10 14:00:00');

        $result = $this->app->make(PosReportsService::class)->sales([$branch->id], '2026-03-10', '2026-03-10');

        $this->assertSame(300.0, $result['kpis']['gross']);
        $this->assertSame(15.0, $result['kpis']['discounts']);
        $this->assertSame(8.0, $result['kpis']['refunds']);
        $this->assertSame(277.0, $result['kpis']['net']);
        $this->assertSame(5, $result['kpis']['orders']);
        $this->assertSame(round(277.0 / 5, 2), $result['kpis']['avg_order']);
    }

    public function test_cancelled_and_pending_orders_are_excluded_from_net_sales(): void
    {
        [$tenant, $owner] = $this->makeTenantWithOwner('TenantB');
        Auth::login($owner);
        $branch = $this->makeBranch($tenant);

        $this->makeOrder($branch, ['status' => 'completed', 'subtotal' => 50, 'total_amount' => 50, 'created_at' => '2026-03-10 09:00:00']);
        $this->makeOrder($branch, ['status' => 'cancelled', 'subtotal' => 999, 'total_amount' => 999, 'created_at' => '2026-03-10 09:00:00']);
        $this->makeOrder($branch, ['status' => 'pending', 'subtotal' => 999, 'total_amount' => 999, 'created_at' => '2026-03-10 09:00:00']);

        $result = $this->app->make(PosReportsService::class)->sales([$branch->id], '2026-03-10', '2026-03-10');

        $this->assertSame(50.0, $result['kpis']['gross']);
        $this->assertSame(1, $result['kpis']['orders']);
    }

    public function test_a_refund_is_counted_on_the_day_it_happened_not_the_original_order_day(): void
    {
        [$tenant, $owner] = $this->makeTenantWithOwner('TenantC');
        Auth::login($owner);
        $branch = $this->makeBranch($tenant);

        $order = $this->makeOrder($branch, ['subtotal' => 100, 'total_amount' => 100, 'created_at' => '2026-03-10 09:00:00']);
        // Refund processed a week later.
        $this->makeRefund($order, 30, '2026-03-17 09:00:00');

        $saleDay = $this->app->make(PosReportsService::class)->sales([$branch->id], '2026-03-10', '2026-03-10');
        $refundDay = $this->app->make(PosReportsService::class)->sales([$branch->id], '2026-03-17', '2026-03-17');

        // The sale's own day shows the full gross, untouched by a refund
        // that hadn't happened yet.
        $this->assertSame(100.0, $saleDay['kpis']['gross']);
        $this->assertSame(0.0, $saleDay['kpis']['refunds']);
        $this->assertSame(100.0, $saleDay['kpis']['net']);

        // The day the refund actually happened shows it, even though no
        // sale occurred that day (net correctly goes negative).
        $this->assertSame(0.0, $refundDay['kpis']['gross']);
        $this->assertSame(30.0, $refundDay['kpis']['refunds']);
        $this->assertSame(-30.0, $refundDay['kpis']['net']);
    }

    public function test_branch_filter_narrows_sales_to_that_branch_only(): void
    {
        [$tenant, $owner] = $this->makeTenantWithOwner('TenantD');
        Auth::login($owner);
        $branchA = $this->makeBranch($tenant, 'A');
        $branchB = $this->makeBranch($tenant, 'B');

        $this->makeOrder($branchA, ['subtotal' => 100, 'total_amount' => 100, 'created_at' => '2026-03-10 09:00:00']);
        $this->makeOrder($branchB, ['subtotal' => 40, 'total_amount' => 40, 'created_at' => '2026-03-10 09:00:00']);

        $result = $this->app->make(PosReportsService::class)->sales([$branchA->id], '2026-03-10', '2026-03-10');

        $this->assertSame(100.0, $result['kpis']['gross']);
        $this->assertSame(1, $result['kpis']['orders']);
    }

    public function test_staff_is_forced_onto_their_own_branch_regardless_of_the_requested_branch_id(): void
    {
        [$tenant, $owner] = $this->makeTenantWithOwner('TenantE');
        $branchMine = $this->makeBranch($tenant, 'Mine');
        $branchOther = $this->makeBranch($tenant, 'Other');
        $staff = $this->makeStaff($branchMine);
        Auth::login($staff->user);

        $this->makeOrder($branchMine, ['subtotal' => 20, 'total_amount' => 20, 'created_at' => '2026-03-10 09:00:00']);
        $this->makeOrder($branchOther, ['subtotal' => 500, 'total_amount' => 500, 'created_at' => '2026-03-10 09:00:00']);

        // Staff explicitly asks for the OTHER branch's data.
        $request = Request::create('/v1/reports/pos/sales', 'GET', [
            'from' => '2026-03-10', 'to' => '2026-03-10', 'branch_id' => $branchOther->id,
        ]);

        $response = $this->app->make(PosReportsController::class)->sales($request);
        $data = $response->getData(true)['data'];

        // Still only sees their own branch's 20, not the other branch's 500.
        $this->assertSame(20.0, (float) $data['kpis']['gross']);
    }

    public function test_owner_sees_every_branch_when_none_is_specified(): void
    {
        [$tenant, $owner] = $this->makeTenantWithOwner('TenantF');
        Auth::login($owner);
        $branchA = $this->makeBranch($tenant, 'A');
        $branchB = $this->makeBranch($tenant, 'B');

        $this->makeOrder($branchA, ['subtotal' => 100, 'total_amount' => 100, 'created_at' => '2026-03-10 09:00:00']);
        $this->makeOrder($branchB, ['subtotal' => 40, 'total_amount' => 40, 'created_at' => '2026-03-10 09:00:00']);

        $request = Request::create('/v1/reports/pos/sales', 'GET', ['from' => '2026-03-10', 'to' => '2026-03-10']);
        $response = $this->app->make(PosReportsController::class)->sales($request);
        $data = $response->getData(true)['data'];

        $this->assertSame(140.0, (float) $data['kpis']['gross']);
        $this->assertSame(2, $data['kpis']['orders']);
    }

    public function test_an_owner_cannot_be_handed_another_tenants_branch_id(): void
    {
        [$tenantA, $ownerA] = $this->makeTenantWithOwner('TenantG');
        [$tenantB] = $this->makeTenantWithOwner('TenantH');
        Auth::login($ownerA);
        $foreignBranch = $this->makeBranch($tenantB, 'Foreign');

        $request = Request::create('/v1/reports/pos/sales', 'GET', [
            'from' => '2026-03-10', 'to' => '2026-03-10', 'branch_id' => $foreignBranch->id,
        ]);

        $this->expectException(\Symfony\Component\HttpKernel\Exception\HttpException::class);
        $this->app->make(PosReportsController::class)->sales($request);
    }

    public function test_overview_kpis_include_a_trend_pct_against_the_previous_equal_length_period(): void
    {
        [$tenant, $owner] = $this->makeTenantWithOwner('TenantI');
        Auth::login($owner);
        $branch = $this->makeBranch($tenant);

        // This period: 2026-03-10 (net 100). Previous equal-length period: 2026-03-09 (net 50).
        $this->makeOrder($branch, ['subtotal' => 100, 'total_amount' => 100, 'created_at' => '2026-03-10 09:00:00']);
        $this->makeOrder($branch, ['subtotal' => 50, 'total_amount' => 50, 'created_at' => '2026-03-09 09:00:00']);

        $result = $this->app->make(PosReportsService::class)->overview([$branch->id], '2026-03-10', '2026-03-10');

        $this->assertSame(100.0, $result['kpis']['net_sales']['value']);
        $this->assertSame(100.0, $result['kpis']['net_sales']['trend_pct']); // (100-50)/50 * 100
    }

    public function test_products_report_ranks_products_and_sums_option_counts(): void
    {
        [$tenant, $owner] = $this->makeTenantWithOwner('TenantJ');
        Auth::login($owner);
        $branch = $this->makeBranch($tenant);
        $category = Category::create(['tenant_id' => $tenant->id, 'name' => 'Drinks']);
        $product = Product::create(['tenant_id' => $tenant->id, 'category_id' => $category->id, 'name' => 'Iced Latte', 'base_price' => 4.5]);

        // Recent (not a fixed historical date) — slow_items is always
        // measured against true "now" regardless of the report's own
        // from/to range (see PosReportsService::products()'s comment), so
        // the fixture must actually be within the real last 14 days.
        $soldAt = now()->subDays(2);
        $order = $this->makeOrder($branch, ['subtotal' => 9, 'total_amount' => 9, 'created_at' => $soldAt->toDateTimeString()]);
        $item = OrderItem::create([
            'order_id' => $order->id, 'product_id' => $product->id, 'product_name' => $product->name,
            'quantity' => 2, 'unit_price' => 4.5, 'total_price' => 9,
        ]);
        \App\Models\OrderItemModifier::create([
            'order_item_id' => $item->id, 'option_name' => 'Oat Milk', 'price_adjustment' => 0.5, 'quantity' => 2,
        ]);

        // A 3-day window around $soldAt, not the exact single day — this
        // test only exercises the aggregation/grouping logic, not day-
        // boundary precision (already covered by the sales() tests above),
        // so it doesn't need to fight the UTC-vs-Phnom-Penh offset here.
        $result = $this->app->make(PosReportsService::class)->products(
            [$branch->id],
            $soldAt->copy()->subDay()->toDateString(),
            $soldAt->copy()->addDay()->toDateString(),
            null,
            null
        );

        $this->assertCount(1, $result['products']);
        $this->assertSame(2, $result['products'][0]['qty_sold']);
        $this->assertSame('Drinks', $result['products'][0]['category']);
        $this->assertCount(1, $result['options']);
        $this->assertSame(2, $result['options'][0]['count']);
        $this->assertSame(1.0, $result['options'][0]['extra_revenue']);
        // Never sold in the last 14 days — only this one product exists and
        // it WAS just sold, so it must not show up as slow.
        $this->assertSame([], $result['slow_items']);
    }

    public function test_payments_report_splits_currency_and_groups_exchange_rates(): void
    {
        [$tenant, $owner] = $this->makeTenantWithOwner('TenantK');
        Auth::login($owner);
        $branch = $this->makeBranch($tenant);
        $order = $this->makeOrder($branch, ['created_at' => '2026-03-10 09:00:00']);

        $payment = Payment::create([
            'order_id' => $order->id, 'branch_id' => $branch->id, 'payment_method' => 'cash',
            'amount' => 10, 'status' => 'completed', 'exchange_rate' => 4100,
            'received_amounts' => ['USD' => 3, 'KHR' => 8200],
        ]);
        $payment->forceFill(['paid_at' => '2026-03-10 09:05:00'])->save();

        $result = $this->app->make(PosReportsService::class)->payments([$branch->id], '2026-03-10', '2026-03-10');

        $this->assertCount(1, $result['methods']);
        $this->assertSame('cash', $result['methods'][0]['method']);
        $this->assertSame(100.0, $result['methods'][0]['pct']);
        $this->assertSame(3.0, $result['currency_split']['usd']);
        $this->assertSame(8200.0, $result['currency_split']['khr']);
        $this->assertCount(1, $result['exchange_rates']);
        $this->assertSame(4100.0, $result['exchange_rates'][0]['rate']);
    }

    public function test_inventory_report_computes_stock_value_at_cost_and_reports_no_recipes(): void
    {
        [$tenant, $owner] = $this->makeTenantWithOwner('TenantL');
        Auth::login($owner);
        $branch = $this->makeBranch($tenant);
        $ingredient = \App\Models\Ingredient::create(['tenant_id' => $tenant->id, 'name' => 'Milk', 'unit' => 'L', 'unit_cost' => 2, 'reorder_point' => 5]);
        \App\Models\InventoryStock::create(['branch_id' => $branch->id, 'ingredient_id' => $ingredient->id, 'quantity_on_hand' => 10]);

        $result = $this->app->make(PosReportsService::class)->inventory([$branch->id], '2026-03-01', '2026-03-10');

        $this->assertSame(20.0, $result['kpis']['stock_value']); // 10 * 2
        $this->assertFalse($result['has_recipes']);
        $this->assertNull($result['recipe_cost_margin']);
    }

    public function test_low_stock_rows_include_days_left_and_status(): void
    {
        [$tenant, $owner] = $this->makeTenantWithOwner('TenantM');
        Auth::login($owner);
        $branch = $this->makeBranch($tenant);
        $milk = \App\Models\Ingredient::create(['tenant_id' => $tenant->id, 'name' => 'Milk', 'unit' => 'L', 'unit_cost' => 2, 'reorder_point' => 20]);
        \App\Models\InventoryStock::create(['branch_id' => $branch->id, 'ingredient_id' => $milk->id, 'quantity_on_hand' => 10]);

        // 10 days of usage totalling 20L (2L/day average) over 2026-03-01..10.
        $usage = \App\Models\InventoryTransaction::create([
            'branch_id' => $branch->id, 'ingredient_id' => $milk->id,
            'transaction_type' => 'usage', 'quantity' => -20, 'unit_cost' => 2,
        ]);
        $usage->forceFill(['created_at' => '2026-03-05 12:00:00'])->save();

        $result = $this->app->make(PosReportsService::class)->inventory([$branch->id], '2026-03-01', '2026-03-10');

        $this->assertCount(1, $result['low_stock']);
        $row = $result['low_stock'][0];
        $this->assertSame('Milk', $row['name']);
        $this->assertSame('low_stock', $row['status']);
        // 10L on hand / (20L over 10 days = 2L/day) = 5 days left.
        $this->assertSame(5.0, $row['days_left']);
    }

    public function test_out_of_stock_status_and_null_days_left_with_no_usage_recorded(): void
    {
        [$tenant, $owner] = $this->makeTenantWithOwner('TenantN');
        Auth::login($owner);
        $branch = $this->makeBranch($tenant);
        $sugar = \App\Models\Ingredient::create(['tenant_id' => $tenant->id, 'name' => 'Sugar', 'unit' => 'kg', 'unit_cost' => 1, 'reorder_point' => 5]);
        \App\Models\InventoryStock::create(['branch_id' => $branch->id, 'ingredient_id' => $sugar->id, 'quantity_on_hand' => 0]);

        $result = $this->app->make(PosReportsService::class)->inventory([$branch->id], '2026-03-01', '2026-03-10');

        $this->assertCount(1, $result['low_stock']);
        $this->assertSame('out_of_stock', $result['low_stock'][0]['status']);
        $this->assertNull($result['low_stock'][0]['days_left']);
    }

    public function test_usage_vs_counted_reports_a_loss_when_actual_usage_exceeds_recipe_theory(): void
    {
        [$tenant, $owner] = $this->makeTenantWithOwner('TenantO');
        Auth::login($owner);
        $branch = $this->makeBranch($tenant);
        $category = Category::create(['tenant_id' => $tenant->id, 'name' => 'Drinks']);
        $product = Product::create(['tenant_id' => $tenant->id, 'category_id' => $category->id, 'name' => 'Iced Latte', 'base_price' => 4.5]);
        $milk = \App\Models\Ingredient::create(['tenant_id' => $tenant->id, 'name' => 'Milk', 'unit' => 'L', 'unit_cost' => 2]);
        \App\Models\ProductRecipe::create(['product_id' => $product->id, 'ingredient_id' => $milk->id, 'quantity' => 0.2, 'unit' => 'L']);

        // 10 lattes sold → recipe predicts 10 * 0.2 = 2L theoretical usage.
        $order = $this->makeOrder($branch, ['created_at' => '2026-03-10 09:00:00']);
        OrderItem::create([
            'order_id' => $order->id, 'product_id' => $product->id, 'product_name' => $product->name,
            'quantity' => 10, 'unit_price' => 4.5, 'total_price' => 45,
        ]);

        // But 3L was actually logged as consumed — a 1L loss (spillage,
        // over-pouring, etc. beyond what the recipe accounts for).
        $usage = \App\Models\InventoryTransaction::create([
            'branch_id' => $branch->id, 'ingredient_id' => $milk->id,
            'transaction_type' => 'usage', 'quantity' => -3, 'unit_cost' => 2,
        ]);
        $usage->forceFill(['created_at' => '2026-03-10 10:00:00'])->save();

        $result = $this->app->make(PosReportsService::class)->inventory([$branch->id], '2026-03-10', '2026-03-10');

        $this->assertTrue($result['has_recipes']);
        $this->assertCount(1, $result['usage_vs_counted']);
        $row = $result['usage_vs_counted'][0];
        $this->assertSame('Milk', $row['name']);
        $this->assertSame(2.0, $row['theoretical_usage']);
        $this->assertSame(3.0, $row['actual_usage']);
        $this->assertSame(1.0, $row['loss']);
    }

    public function test_shift_list_reports_orders_and_sales_within_the_drawers_own_open_period(): void
    {
        [$tenant, $owner] = $this->makeTenantWithOwner('TenantP');
        Auth::login($owner);
        $branch = $this->makeBranch($tenant);
        $staff = $this->makeStaff($branch);

        $drawerService = $this->app->make(\App\Services\CashDrawerService::class);
        $drawer = $drawerService->open(['branch_id' => $branch->id, 'staff_id' => $staff->id, 'opening_float' => 100]);
        $drawer->forceFill(['opened_at' => '2026-03-10 08:00:00'])->save();

        // Inside the shift window.
        $this->makeOrder($branch, ['subtotal' => 50, 'total_amount' => 50, 'created_at' => '2026-03-10 09:00:00']);
        // Before the shift opened — must not be counted.
        $this->makeOrder($branch, ['subtotal' => 999, 'total_amount' => 999, 'created_at' => '2026-03-10 07:00:00']);

        $result = $this->app->make(PosReportsService::class)->shift([$branch->id], '2026-03-10', '2026-03-10', 4100, 2000);

        $this->assertCount(1, $result['shifts']);
        $this->assertSame(1, $result['shifts'][0]['orders']);
        $this->assertSame(50.0, $result['shifts'][0]['sales']);
        $this->assertSame('open', $result['shifts'][0]['status']);
    }

    public function test_a_closed_shift_over_the_threshold_needs_review_until_marked(): void
    {
        [$tenant, $owner] = $this->makeTenantWithOwner('TenantQ');
        Auth::login($owner);
        $branch = $this->makeBranch($tenant);
        $staff = $this->makeStaff($branch);

        $drawerService = $this->app->make(\App\Services\CashDrawerService::class);
        $drawer = $drawerService->open(['branch_id' => $branch->id, 'staff_id' => $staff->id, 'opening_float' => 100]);
        $drawer->forceFill(['opened_at' => '2026-03-10 08:00:00'])->save();
        // $1 short in USD = 4,100 KHR-equivalent at the given rate — over
        // the 2,000 KHR threshold.
        $drawerService->close($drawer, 99, 0, 'Short');

        $result = $this->app->make(PosReportsService::class)->shift([$branch->id], '2026-03-10', '2026-03-10', 4100, 2000);
        $this->assertSame('needs_review', $result['shifts'][0]['status']);

        $drawerService->markReviewed($drawer->fresh(), $owner);
        $resultAfter = $this->app->make(PosReportsService::class)->shift([$branch->id], '2026-03-10', '2026-03-10', 4100, 2000);
        $this->assertSame('closed', $resultAfter['shifts'][0]['status']);
    }

    public function test_shift_detail_returns_reconciliation_aggregates_and_the_cash_log(): void
    {
        [$tenant, $owner] = $this->makeTenantWithOwner('TenantR');
        Auth::login($owner);
        $branch = $this->makeBranch($tenant);
        $staff = $this->makeStaff($branch);

        $drawerService = $this->app->make(\App\Services\CashDrawerService::class);
        $drawer = $drawerService->open(['branch_id' => $branch->id, 'staff_id' => $staff->id, 'opening_float' => 100]);
        $drawerService->cashIn($drawer, 20, 'Float top-up', $staff);

        $result = $this->app->make(PosReportsService::class)->shiftDetail($drawer->fresh());

        $this->assertSame(100.0, $result['aggregates']['opening_float']);
        $this->assertSame(20.0, $result['aggregates']['cash_in']);
        $this->assertCount(1, $result['cash_transactions']);
        $this->assertSame('cash_in', $result['cash_transactions'][0]['type']);

        $drawerArray = $result['drawer']->resolve();
        $this->assertSame($drawer->id, $drawerArray['id']);
        $this->assertNull($drawerArray['actual_cash']);
        $this->assertNull($drawerArray['reviewed_at']);

        $drawerService->close($drawer->fresh(), 118, 0, 'All good');
        $closedResult = $this->app->make(PosReportsService::class)->shiftDetail($drawer->fresh());
        $closedDrawerArray = $closedResult['drawer']->resolve();
        $this->assertSame(118.0, (float) $closedDrawerArray['actual_cash']);
        $this->assertNotNull($closedDrawerArray['variance']);
    }
}
