<?php

namespace Tests\Feature\Categories;

use App\Models\Category;
use App\Models\CategoryTemplate;
use App\Models\Menu;
use App\Models\Tenant;
use App\Models\User;
use App\Services\CategoryService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Tests\TestCase;

/**
 * Covers the Category resource under the hybrid category model — a
 * category is now directly owned by exactly one tenant (real tenant_id
 * column, see FixOrphanedCategoryTenants for the one-time backfill that
 * replaced the old category_tenant/is_system/category_business_type
 * scheme). The system/template half of the old model moved to
 * CategoryTemplate (see CategoryTemplateServiceTest) — this file only
 * covers tenant-owned category behavior: tenant isolation, sort_order
 * re-balancing, "+ Add from templates" copy-not-reference, and the
 * menu_id cleanup (CLAUDE.md documented this as a silent no-op; verified
 * empirically it's actually a hard 500 — Category::$fillable had menu_id
 * and a menu() belongsTo, but the column was never added to the
 * categories table at all).
 */
class CategoryServiceTest extends TestCase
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

    public function test_setting_menu_id_no_longer_exists_as_a_fillable_field(): void
    {
        $this->assertNotContains('menu_id', (new Category())->getFillable());
    }

    public function test_create_assigns_the_callers_own_tenant_id(): void
    {
        [$tenantA, $ownerA] = $this->makeTenantWithOwner('TenantA');
        Auth::login($ownerA);
        $service = $this->app->make(CategoryService::class);

        $category = $service->create(['name' => 'Drinks']);

        $this->assertSame($tenantA->id, $category->tenant_id);
    }

    public function test_a_tenant_never_sees_another_tenants_categories(): void
    {
        [$tenantA, $ownerA] = $this->makeTenantWithOwner('TenantA');
        [, $ownerB] = $this->makeTenantWithOwner('TenantB');
        $service = $this->app->make(CategoryService::class);

        Auth::login($ownerA);
        $service->create(['name' => 'A Category']);

        Auth::login($ownerB);
        $service->create(['name' => 'B Category']);

        $this->assertCount(1, Category::all());
        $this->assertSame('B Category', Category::first()->name);

        Auth::login($ownerA);
        $this->assertCount(1, Category::all());
        $this->assertSame('A Category', Category::first()->name);
    }

    public function test_create_without_sort_order_appends_to_the_end_of_its_parent(): void
    {
        [, $ownerA] = $this->makeTenantWithOwner('TenantA');
        Auth::login($ownerA);
        $service = $this->app->make(CategoryService::class);

        $first = $service->create(['name' => 'Drinks']);
        $second = $service->create(['name' => 'Food']);

        $this->assertSame(1, $first->sort_order);
        $this->assertSame(2, $second->sort_order);
    }

    public function test_inserting_at_a_specific_position_shifts_later_siblings_down(): void
    {
        [, $ownerA] = $this->makeTenantWithOwner('TenantA');
        Auth::login($ownerA);
        $service = $this->app->make(CategoryService::class);

        $a = $service->create(['name' => 'A', 'sort_order' => 0]);
        $b = $service->create(['name' => 'B', 'sort_order' => 1]);

        // Insert C at position 1 — B should shift to 2.
        $c = $service->create(['name' => 'C', 'sort_order' => 1]);

        $this->assertSame(0, $a->fresh()->sort_order);
        $this->assertSame(1, $c->fresh()->sort_order);
        $this->assertSame(2, $b->fresh()->sort_order);
    }

    public function test_moving_a_category_later_shifts_the_ones_in_between_back(): void
    {
        [, $ownerA] = $this->makeTenantWithOwner('TenantA');
        Auth::login($ownerA);
        $service = $this->app->make(CategoryService::class);

        $a = $service->create(['name' => 'A', 'sort_order' => 0]);
        $b = $service->create(['name' => 'B', 'sort_order' => 1]);
        $c = $service->create(['name' => 'C', 'sort_order' => 2]);

        // Move A from 0 to 2 — B and C should each shift back by one:
        // [A=0,B=1,C=2] -> [B=0,C=1,A=2].
        $service->update($a, ['sort_order' => 2]);

        $this->assertSame(0, $b->fresh()->sort_order);
        $this->assertSame(1, $c->fresh()->sort_order);
        $this->assertSame(2, $a->fresh()->sort_order);
    }

    /**
     * The whole point of copying instead of referencing — editing the
     * platform template afterward must never touch a tenant's
     * already-copied row.
     */
    public function test_create_from_template_copies_fields_and_never_gets_overwritten_by_a_template_edit(): void
    {
        [, $ownerA] = $this->makeTenantWithOwner('TenantA');
        $template = CategoryTemplate::create(['name' => 'Beverages', 'name_km' => 'ភេសជ្ជៈ', 'type' => 'drink']);
        Auth::login($ownerA);
        $service = $this->app->make(CategoryService::class);

        $category = $service->createFromTemplate($template);

        $this->assertSame('Beverages', $category->name);
        $this->assertSame('ភេសជ្ជៈ', $category->name_km);
        $this->assertSame('drink', $category->type);
        $this->assertSame($template->id, $category->template_id);

        $template->update(['name' => 'Renamed Template']);

        $this->assertSame('Beverages', $category->fresh()->name);
    }

    public function test_by_menu_returns_categories_belonging_to_the_menus_tenant(): void
    {
        [$tenantA, $ownerA] = $this->makeTenantWithOwner('TenantA');
        [, $ownerB] = $this->makeTenantWithOwner('TenantB');

        $service = $this->app->make(CategoryService::class);
        Auth::login($ownerA);
        $service->create(['name' => 'A Category']);
        Auth::login($ownerB);
        $service->create(['name' => 'B Category']);
        Auth::login($ownerA);

        $menu = Menu::create(['tenant_id' => $tenantA->id, 'name' => 'Lunch']);

        $result = $service->byMenu($menu);
        $this->assertCount(1, $result);
        $this->assertSame('A Category', $result->first()->name);
    }

    public function test_delete_goes_through_the_repository(): void
    {
        [, $ownerA] = $this->makeTenantWithOwner('TenantA');
        Auth::login($ownerA);
        $service = $this->app->make(CategoryService::class);
        $category = $service->create(['name' => 'Drinks']);

        $service->delete($category);
        $this->assertNull(Category::find($category->id));
    }

    public function test_show_on_pos_and_show_on_emenu_default_to_true(): void
    {
        [, $ownerA] = $this->makeTenantWithOwner('TenantA');
        Auth::login($ownerA);
        $service = $this->app->make(CategoryService::class);

        $category = $service->create(['name' => 'Drinks']);

        $this->assertTrue($category->show_on_pos);
        $this->assertTrue($category->show_on_emenu);
    }

    public function test_reorder_rewrites_sort_order_to_match_the_given_sequence(): void
    {
        [, $ownerA] = $this->makeTenantWithOwner('TenantA');
        Auth::login($ownerA);
        $service = $this->app->make(CategoryService::class);

        $a = $service->create(['name' => 'A']);
        $b = $service->create(['name' => 'B']);
        $c = $service->create(['name' => 'C']);

        $service->reorder([$c->id, $a->id, $b->id]);

        $this->assertSame(0, $c->fresh()->sort_order);
        $this->assertSame(1, $a->fresh()->sort_order);
        $this->assertSame(2, $b->fresh()->sort_order);
    }

    public function test_delete_with_reassignment_moves_products_before_deleting(): void
    {
        [$tenantA, $ownerA] = $this->makeTenantWithOwner('TenantA');
        Auth::login($ownerA);
        $service = $this->app->make(CategoryService::class);

        $drinks = $service->create(['name' => 'Drinks']);
        $food = $service->create(['name' => 'Food']);

        $product = \App\Models\Product::create([
            'tenant_id' => $tenantA->id,
            'category_id' => $drinks->id,
            'name' => 'Iced Tea',
            'base_price' => 2.5,
        ]);

        $service->deleteWithReassignment($drinks, $food->id);

        $this->assertNull(Category::find($drinks->id));
        $this->assertSame($food->id, $product->fresh()->category_id);
    }

    public function test_delete_with_reassignment_rejects_reassigning_to_itself(): void
    {
        [, $ownerA] = $this->makeTenantWithOwner('TenantA');
        Auth::login($ownerA);
        $service = $this->app->make(CategoryService::class);
        $drinks = $service->create(['name' => 'Drinks']);

        try {
            $service->deleteWithReassignment($drinks, $drinks->id);
            $this->fail('Expected a 422 when reassigning a category to itself.');
        } catch (\Symfony\Component\HttpKernel\Exception\HttpException $e) {
            $this->assertSame(422, $e->getStatusCode());
        }
    }
}
