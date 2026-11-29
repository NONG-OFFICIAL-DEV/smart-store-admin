<?php

namespace Tests\Feature\Pos;

use App\Http\Controllers\Api\MartPosController;
use App\Models\Branch;
use App\Models\Category;
use App\Models\Customer;
use App\Models\Order;
use App\Models\Tenant;
use App\Models\User;
use App\Services\ProductService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Tests\TestCase;

/**
 * Mart POS checkout never accepted customer_id at all — a sale could never
 * attach to a customer, so Loyalty could never accrue. Customer stays
 * optional (walk-in sales must keep working with no customer_id at all).
 */
class MartPosOrderTest extends TestCase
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

    private function makeBranch(Tenant $tenant): Branch
    {
        return Branch::create([
            'tenant_id' => $tenant->id,
            'name' => 'Main Branch',
            'address_line1' => '123 Main St',
            'city' => 'Phnom Penh',
        ]);
    }

    private function makeProduct(string $tenantId): \App\Models\Product
    {
        $category = Category::create(['name' => 'Groceries']);

        return $this->app->make(ProductService::class)->create([
            'category_id' => $category->id,
            'name' => 'Rice 5kg',
            'base_price' => 8.0,
            'stock_quantity' => 100,
        ], $tenantId);
    }

    // Cash payments now require an open cash register — every test here
    // defaults to payment_method 'cash', so submit() opens one the first
    // time it sees a given branch_id (idempotent per test, since each test
    // method creates its own fresh tenant/branch).
    private array $openedDrawerBranches = [];

    private function ensureOpenCashDrawer(string $branchId): void
    {
        if (in_array($branchId, $this->openedDrawerBranches, true)) {
            return;
        }

        $branch = Branch::find($branchId);
        $role = \App\Models\Role::create(['tenant_id' => $branch->tenant_id, 'name' => 'Cashier Role (fixture)']);
        $user = User::create([
            'email' => 'drawer-'.substr((string) \Illuminate\Support\Str::uuid(), 0, 8).'@example.test',
            'first_name' => 'Drawer', 'last_name' => 'Staff',
        ]);
        $staff = \App\Models\Staff::create([
            'tenant_id' => $branch->tenant_id, 'branch_id' => $branchId,
            'user_id' => $user->id, 'role_id' => $role->id,
        ]);

        $this->app->make(\App\Services\CashDrawerService::class)->open([
            'branch_id' => $branchId, 'staff_id' => $staff->id, 'opening_float' => 0,
        ]);

        $this->openedDrawerBranches[] = $branchId;
    }

    private function submit(array $overrides = []): \Illuminate\Http\JsonResponse
    {
        if (! empty($overrides['branch_id'])) {
            $this->ensureOpenCashDrawer($overrides['branch_id']);
        }

        $request = Request::create('/mart/pos/orders', 'POST', array_merge([
            'payment_method' => 'cash',
        ], $overrides));

        return $this->app->make(MartPosController::class)->storeOrders($request);
    }

    public function test_a_sale_can_attach_to_a_customer(): void
    {
        [$tenant, $owner] = $this->makeTenantWithOwner('TenantA');
        Auth::login($owner);
        $branch = $this->makeBranch($tenant);
        $product = $this->makeProduct($tenant->id);
        $customer = Customer::create([
            'tenant_id' => $tenant->id,
            'first_name' => 'Sok',
            'last_name' => 'Dara',
        ]);

        $response = $this->submit([
            'branch_id' => $branch->id,
            'customer_id' => $customer->id,
            'items' => [
                ['product_id' => $product->id, 'quantity' => 1],
            ],
        ]);

        $data = $response->getData(true)['data'];
        $this->assertSame('Sok Dara', $data['customer_name']);

        $order = Order::firstWhere('order_number', $data['order_number']);
        $this->assertSame($customer->id, $order->customer_id);
    }

    public function test_checkout_charges_the_branchs_override_price_not_the_base_price(): void
    {
        [$tenant, $owner] = $this->makeTenantWithOwner('TenantA');
        Auth::login($owner);
        $branch = $this->makeBranch($tenant);
        $product = $this->makeProduct($tenant->id); // base_price 8.0

        \App\Models\BranchProductOverride::create([
            'branch_id' => $branch->id,
            'product_id' => $product->id,
            'override_price' => 6.5,
        ]);

        $response = $this->submit([
            'branch_id' => $branch->id,
            'items' => [
                ['product_id' => $product->id, 'quantity' => 2],
            ],
        ]);

        $data = $response->getData(true)['data'];
        // 2 x $6.50 override, not 2 x $8.00 base_price.
        $this->assertSame(13.0, (float) $data['subtotal']);
    }

    public function test_checkout_rejects_a_product_marked_unavailable_at_this_branch(): void
    {
        [$tenant, $owner] = $this->makeTenantWithOwner('TenantA');
        Auth::login($owner);
        $branch = $this->makeBranch($tenant);
        $product = $this->makeProduct($tenant->id);

        \App\Models\BranchProductOverride::create([
            'branch_id' => $branch->id,
            'product_id' => $product->id,
            'is_available' => false,
        ]);

        $response = $this->submit([
            'branch_id' => $branch->id,
            'items' => [
                ['product_id' => $product->id, 'quantity' => 1],
            ],
        ]);

        $data = $response->getData(true);
        $this->assertFalse($data['success']);
        $this->assertStringContainsString('not available at this branch', $data['errors'][0]);
    }

    public function test_a_different_branch_without_the_override_still_charges_base_price(): void
    {
        [$tenant, $owner] = $this->makeTenantWithOwner('TenantA');
        Auth::login($owner);
        $branchA = $this->makeBranch($tenant);
        $branchB = Branch::create([
            'tenant_id' => $tenant->id,
            'name' => 'Second Branch',
            'address_line1' => '456 Side St',
            'city' => 'Phnom Penh',
        ]);
        $product = $this->makeProduct($tenant->id);

        \App\Models\BranchProductOverride::create([
            'branch_id' => $branchA->id,
            'product_id' => $product->id,
            'override_price' => 6.5,
        ]);

        $response = $this->submit([
            'branch_id' => $branchB->id,
            'items' => [
                ['product_id' => $product->id, 'quantity' => 1],
            ],
        ]);

        $this->assertSame(8.0, (float) $response->getData(true)['data']['subtotal']);
    }

    public function test_a_walk_in_sale_with_no_customer_still_succeeds(): void
    {
        [$tenant, $owner] = $this->makeTenantWithOwner('TenantA');
        Auth::login($owner);
        $branch = $this->makeBranch($tenant);
        $product = $this->makeProduct($tenant->id);

        $response = $this->submit([
            'branch_id' => $branch->id,
            'items' => [
                ['product_id' => $product->id, 'quantity' => 1],
            ],
        ]);

        $data = $response->getData(true)['data'];
        $this->assertNull($data['customer_name']);

        $order = Order::firstWhere('order_number', $data['order_number']);
        $this->assertNull($order->customer_id);
    }

    public function test_a_customer_belonging_to_another_tenant_is_rejected(): void
    {
        [$tenantA, $ownerA] = $this->makeTenantWithOwner('TenantA');
        [$tenantB] = $this->makeTenantWithOwner('TenantB');
        Auth::login($ownerA);
        $branchA = $this->makeBranch($tenantA);
        $product = $this->makeProduct($tenantA->id);
        $foreignCustomer = Customer::create([
            'tenant_id' => $tenantB->id,
            'first_name' => 'Other',
            'last_name' => 'Tenant',
        ]);

        $this->expectException(HttpResponseException::class);

        $this->submit([
            'branch_id' => $branchA->id,
            'customer_id' => $foreignCustomer->id,
            'items' => [
                ['product_id' => $product->id, 'quantity' => 1],
            ],
        ]);
    }

    public function test_pay_later_creates_a_pending_sale_with_no_payment_but_still_deducts_stock(): void
    {
        [$tenant, $owner] = $this->makeTenantWithOwner('TenantA');
        Auth::login($owner);
        $branch = $this->makeBranch($tenant);
        $product = $this->makeProduct($tenant->id);

        $response = $this->submit([
            'branch_id' => $branch->id,
            'payment_method' => 'pay_later',
            'items' => [
                ['product_id' => $product->id, 'quantity' => 3],
            ],
        ]);

        $data = $response->getData(true)['data'];
        $this->assertSame('pay_later', $data['payment_method']);
        $this->assertNull($data['payment_id']);

        $order = Order::firstWhere('order_number', $data['order_number']);
        $this->assertSame('pending', $order->status);
        $this->assertCount(0, $order->payments);
        $this->assertSame(97.0, $product->fresh()->stock_quantity);
    }
}
