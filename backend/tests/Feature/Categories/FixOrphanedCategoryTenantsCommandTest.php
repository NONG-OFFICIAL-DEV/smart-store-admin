<?php

namespace Tests\Feature\Categories;

use App\Models\Tenant;
use App\Models\User;
use App\Services\ProductService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * Covers app/Console/Commands/FixOrphanedCategoryTenants.php — the
 * one-time backfill of categories.tenant_id for the hybrid category
 * model. Operates on the raw category_tenant/products tables directly
 * (same layer the command itself works at), independent of whatever
 * CategoryService's own create() signature looks like after its own
 * simplification.
 */
class FixOrphanedCategoryTenantsCommandTest extends TestCase
{
    use RefreshDatabase;

    private function makeTenantWithOwner(string $name): Tenant
    {
        $owner = User::create([
            'email' => strtolower($name).'@example.test',
            'first_name' => $name,
            'last_name' => 'Owner',
        ]);

        return Tenant::create([
            'name' => $name,
            'slug' => strtolower($name).'-'.substr((string) $owner->id, 0, 8),
            'owner_user_id' => $owner->id,
        ]);
    }

    private function insertRawCategory(string $name): string
    {
        $id = (string) Str::uuid();
        DB::table('categories')->insert([
            'id' => $id,
            'name' => $name,
            'sort_order' => 0,
            'is_active' => true,
            'show_on_pos' => true,
            'show_on_emenu' => true,
            'is_lid_exchange' => false,
            'is_system' => false,
        ]);

        return $id;
    }

    private function makeProduct(string $categoryId, string $tenantId, string $name): string
    {
        $product = $this->app->make(ProductService::class)->create([
            'category_id' => $categoryId,
            'name' => $name,
            'base_price' => 1,
        ], $tenantId);

        return $product->id;
    }

    public function test_a_category_with_no_tenant_link_and_no_product_is_archived(): void
    {
        $categoryId = $this->insertRawCategory('Orphan');

        Artisan::call('categories:fix-orphaned-tenants');

        $row = DB::table('categories')->find($categoryId);
        $this->assertNull($row->tenant_id);
        $this->assertFalse((bool) $row->is_active);
    }

    public function test_a_category_linked_to_exactly_one_tenant_is_backfilled_in_place(): void
    {
        $tenant = $this->makeTenantWithOwner('TenantA');
        $categoryId = $this->insertRawCategory('Drinks');
        DB::table('category_tenant')->insert(['category_id' => $categoryId, 'tenant_id' => $tenant->id]);

        Artisan::call('categories:fix-orphaned-tenants');

        $row = DB::table('categories')->find($categoryId);
        $this->assertSame($tenant->id, $row->tenant_id);
        $this->assertSame(1, DB::table('categories')->where('name', 'Drinks')->count());
    }

    public function test_a_category_whose_only_product_belongs_to_an_unlinked_tenant_is_backfilled_from_the_product(): void
    {
        // No category_tenant row at all — only a product gives away the
        // real owner (the exact mismatch confirmed in live data).
        $tenant = $this->makeTenantWithOwner('TenantA');
        $categoryId = $this->insertRawCategory('Drinks');
        $this->makeProduct($categoryId, $tenant->id, 'Latte');

        Artisan::call('categories:fix-orphaned-tenants');

        $row = DB::table('categories')->find($categoryId);
        $this->assertSame($tenant->id, $row->tenant_id);
    }

    public function test_a_category_shared_by_two_tenants_is_split_into_real_copies_with_products_repointed(): void
    {
        $tenantA = $this->makeTenantWithOwner('TenantA');
        $tenantB = $this->makeTenantWithOwner('TenantB');
        $categoryId = $this->insertRawCategory('Coffee');
        DB::table('category_tenant')->insert(['category_id' => $categoryId, 'tenant_id' => $tenantA->id]);

        $productAId = $this->makeProduct($categoryId, $tenantA->id, 'Americano');
        $productBId = $this->makeProduct($categoryId, $tenantB->id, 'Cappuccino');

        Artisan::call('categories:fix-orphaned-tenants');

        // Original row stays tenant A's (category_tenant's own link wins
        // as "primary") — tenant A's product is untouched.
        $original = DB::table('categories')->find($categoryId);
        $this->assertSame($tenantA->id, $original->tenant_id);
        $this->assertSame($categoryId, DB::table('products')->find($productAId)->category_id);

        // Tenant B gets a real, separate copy — never the same row.
        $copy = DB::table('categories')->where('tenant_id', $tenantB->id)->where('name', 'Coffee')->first();
        $this->assertNotNull($copy);
        $this->assertNotSame($categoryId, $copy->id);
        $this->assertSame($copy->id, DB::table('products')->find($productBId)->category_id);

        $this->assertSame(2, DB::table('categories')->where('name', 'Coffee')->count());
    }

    public function test_dry_run_changes_nothing(): void
    {
        $tenant = $this->makeTenantWithOwner('TenantA');
        $categoryId = $this->insertRawCategory('Drinks');
        DB::table('category_tenant')->insert(['category_id' => $categoryId, 'tenant_id' => $tenant->id]);

        Artisan::call('categories:fix-orphaned-tenants', ['--dry-run' => true]);

        $row = DB::table('categories')->find($categoryId);
        $this->assertNull($row->tenant_id);
    }
}
