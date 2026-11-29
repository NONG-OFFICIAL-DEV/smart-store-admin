<?php

namespace Tests\Feature\Pos;

use App\Http\Controllers\Api\HospitalityPosController;
use App\Models\Branch;
use App\Models\BranchProductOverride;
use App\Models\Category;
use App\Models\Tenant;
use App\Models\User;
use App\Services\ProductService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Tests\TestCase;

/**
 * The Food POS product grid (FoodPos.vue) reads this endpoint directly — it
 * used to never apply branch_product_overrides at all, so a cashier could
 * see (and tap) a product that was actually marked unavailable at this
 * branch, or see the wrong price vs. what checkout would end up charging.
 */
class HospitalityPosProductsTest extends TestCase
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
        $category = Category::create(['name' => 'Drinks']);

        return $this->app->make(ProductService::class)->create([
            'category_id' => $category->id,
            'name' => 'Iced Latte',
            'base_price' => 4.5,
        ], $tenantId);
    }

    private function fetch(string $branchId): array
    {
        $request = Request::create('/v1/hospitality/pos/products', 'GET', ['branch_id' => $branchId]);

        $response = $this->app->make(HospitalityPosController::class)->productHospitalityPos($request);

        return $response->getData(true)['data']['data'];
    }

    public function test_the_grid_shows_the_branchs_override_price_not_the_base_price(): void
    {
        [$tenant, $owner] = $this->makeTenantWithOwner('TenantA');
        Auth::login($owner);
        $branch = $this->makeBranch($tenant);
        $product = $this->makeProduct($tenant->id); // base_price 4.5

        BranchProductOverride::create([
            'branch_id' => $branch->id,
            'product_id' => $product->id,
            'override_price' => 3.0,
        ]);

        $items = $this->fetch($branch->id);

        $this->assertCount(1, $items);
        $this->assertSame(3.0, (float) $items[0]['base_price']);
    }

    public function test_a_product_marked_unavailable_at_this_branch_is_hidden_from_the_grid(): void
    {
        [$tenant, $owner] = $this->makeTenantWithOwner('TenantA');
        Auth::login($owner);
        $branch = $this->makeBranch($tenant);
        $product = $this->makeProduct($tenant->id);

        BranchProductOverride::create([
            'branch_id' => $branch->id,
            'product_id' => $product->id,
            'is_available' => false,
        ]);

        $this->assertCount(0, $this->fetch($branch->id));
    }

    public function test_a_different_branch_without_the_override_still_shows_the_base_price(): void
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

        BranchProductOverride::create([
            'branch_id' => $branchA->id,
            'product_id' => $product->id,
            'override_price' => 3.0,
            'is_available' => false,
        ]);

        $items = $this->fetch($branchB->id);

        $this->assertCount(1, $items);
        $this->assertSame(4.5, (float) $items[0]['base_price']);
    }
}
