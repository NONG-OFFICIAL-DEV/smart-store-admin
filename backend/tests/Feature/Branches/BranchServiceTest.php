<?php

namespace Tests\Feature\Branches;

use App\Http\Resources\BranchResource;
use App\Models\Branch;
use App\Models\BusinessType;
use App\Models\Tenant;
use App\Models\User;
use App\Services\BranchService;
use App\Services\PlanService;
use App\Services\TenantSubscriptionService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

/**
 * Covers the Branch resource's Repository/Service migration (see
 * .claude/skills/migrate-resource-to-repository). Two real bugs found
 * while migrating: (1) Branch::generateSlug()'s duplicate check ran under
 * TenantScope, so it only ever checked the current tenant's branches even
 * though `slug` is globally unique at the DB level — two tenants both
 * naming a branch "Downtown" would 500 on the DB constraint instead of
 * getting "-1" appended. (2) BranchResource must expose `branch_type`/
 * `business_type` (snake_case) — relation methods are camelCase
 * (branchType()/businessType()), and BranchDetail.vue reads
 * `tenant.business_type.code` unconditionally (no optional chaining),
 * which threw on every load under the old raw-Eloquent-serialization shape.
 */
class BranchServiceTest extends TestCase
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

    private function assignPlanWithBranchLimit(Tenant $tenant, User $owner, ?int $branchesLimit): void
    {
        $plan = $this->app->make(PlanService::class)->create([
            'name' => 'Branch Limited', 'code' => 'branch-limited-'.uniqid(),
            'price_usd' => 10, 'seats' => 99, 'branches_limit' => $branchesLimit,
            'billing_cycles' => [['label' => 'Monthly', 'months' => 1, 'discount_percent' => 0]],
        ]);

        $this->app->make(TenantSubscriptionService::class)
            ->changePlan($tenant, $plan->id, $plan->billingCycles->first()->id, $owner->id);
    }

    public function test_create_rejects_a_branch_beyond_the_plan_branch_limit(): void
    {
        [$tenantA, $ownerA] = $this->makeTenantWithOwner('TenantA');
        $this->assignPlanWithBranchLimit($tenantA, $ownerA, 1);

        Auth::login($ownerA);
        $service = $this->app->make(BranchService::class);
        $service->create(['name' => 'Main', 'address_line1' => '1 St', 'city' => 'PP'], new Request());

        $this->expectException(ValidationException::class);
        $this->expectExceptionMessage('This plan is limited to 1 branches. Upgrade to add more.');

        $service->create(['name' => 'Second', 'address_line1' => '2 St', 'city' => 'PP'], new Request());
    }

    public function test_create_allows_unlimited_branches_when_the_plan_limit_is_null(): void
    {
        [$tenantA, $ownerA] = $this->makeTenantWithOwner('TenantA');
        $this->assignPlanWithBranchLimit($tenantA, $ownerA, null);

        Auth::login($ownerA);
        $service = $this->app->make(BranchService::class);
        $service->create(['name' => 'Main', 'address_line1' => '1 St', 'city' => 'PP'], new Request());
        $branch = $service->create(['name' => 'Second', 'address_line1' => '2 St', 'city' => 'PP'], new Request());

        $this->assertNotNull($branch->id);
        $this->assertSame(2, Branch::where('tenant_id', $tenantA->id)->count());
    }

    public function test_a_tenant_owner_only_sees_their_own_branches(): void
    {
        [$tenantA, $ownerA] = $this->makeTenantWithOwner('TenantA');
        [$tenantB, $ownerB] = $this->makeTenantWithOwner('TenantB');

        Auth::login($ownerA);
        $service = $this->app->make(BranchService::class);
        $service->create(['name' => 'A Branch', 'address_line1' => '1 St', 'city' => 'PP'], new Request());

        Auth::login($ownerB);
        $service->create(['name' => 'B Branch', 'address_line1' => '2 St', 'city' => 'PP'], new Request());

        Auth::login($ownerA);
        $this->assertSame(1, $service->list([])->total());

        Auth::login($ownerB);
        $this->assertSame(1, $service->list([])->total());
    }

    public function test_two_tenants_naming_a_branch_the_same_thing_both_get_a_working_unique_slug(): void
    {
        [$tenantA, $ownerA] = $this->makeTenantWithOwner('TenantA');
        [$tenantB, $ownerB] = $this->makeTenantWithOwner('TenantB');

        Auth::login($ownerA);
        $service = $this->app->make(BranchService::class);
        $branchA = $service->create(['name' => 'Downtown', 'address_line1' => '1 St', 'city' => 'PP'], new Request());

        Auth::login($ownerB);
        $branchB = $service->create(['name' => 'Downtown', 'address_line1' => '2 St', 'city' => 'PP'], new Request());

        $this->assertSame('downtown', $branchA->slug);
        $this->assertSame('downtown-1', $branchB->slug);
    }

    public function test_create_assigns_the_resolved_tenant_id_not_a_spoofed_one(): void
    {
        [$tenantA, $ownerA] = $this->makeTenantWithOwner('TenantA');
        [$tenantB] = $this->makeTenantWithOwner('TenantB');

        Auth::login($ownerA);
        $service = $this->app->make(BranchService::class);

        $branch = $service->create([
            'name' => 'Main', 'address_line1' => '1 St', 'city' => 'PP',
            'tenant_id' => $tenantB->id,
        ], new Request());

        $this->assertSame($tenantA->id, $branch->tenant_id);
    }

    public function test_detail_payload_includes_snake_case_business_type_matching_frontend_expectations(): void
    {
        [$tenantA, $ownerA] = $this->makeTenantWithOwner('TenantA');
        $businessType = BusinessType::firstOrCreate(['code' => 'RESTAURANT'], ['name' => 'Restaurant']);
        $tenantA->update(['business_type_id' => $businessType->id]);

        Auth::login($ownerA);
        $service = $this->app->make(BranchService::class);
        $branch = $service->create(['name' => 'Main', 'address_line1' => '1 St', 'city' => 'PP'], new Request());

        $detail = $service->detail($branch);
        $json = (new BranchResource($detail['branch']))->response()->getData(true);

        $this->assertSame('RESTAURANT', $json['data']['tenant']['business_type']['code']);
        $this->assertArrayHasKey('orders_today', $detail['stats']);
        $this->assertArrayHasKey('total', $detail['table_summary']);
    }

    public function test_update_toggle_and_delete_go_through_the_repository(): void
    {
        [$tenantA, $ownerA] = $this->makeTenantWithOwner('TenantA');

        Auth::login($ownerA);
        $service = $this->app->make(BranchService::class);
        $branch = $service->create(['name' => 'Main', 'address_line1' => '1 St', 'city' => 'PP', 'is_open' => true], new Request());

        $updated = $service->update($branch, ['name' => 'Main Renamed']);
        $this->assertSame('Main Renamed', $updated->name);

        $toggled = $service->toggleOpen($branch);
        $this->assertFalse($toggled->is_open);

        $service->delete($branch);
        $this->assertNull(Branch::find($branch->id));
    }

    public function test_a_freshly_created_branch_exposes_default_printing_settings(): void
    {
        [$tenantA, $ownerA] = $this->makeTenantWithOwner('TenantA');
        Auth::login($ownerA);
        $service = $this->app->make(BranchService::class);
        $branch = $service->create(['name' => 'Main', 'address_line1' => '1 St', 'city' => 'PP'], new Request());

        $json = (new BranchResource($branch))->response()->getData(true);

        $this->assertFalse($json['data']['printing_settings']['kitchen']['enabled']);
        $this->assertTrue($json['data']['printing_settings']['receipt']['auto_print_after_payment']);
        $this->assertSame('40x30', $json['data']['printing_settings']['labels']['label_size']);
    }

    public function test_saved_printing_settings_round_trip_through_the_resource(): void
    {
        [$tenantA, $ownerA] = $this->makeTenantWithOwner('TenantA');
        Auth::login($ownerA);
        $service = $this->app->make(BranchService::class);
        $branch = $service->create(['name' => 'Main', 'address_line1' => '1 St', 'city' => 'PP'], new Request());

        $kitchenCategoryId = (string) \Illuminate\Support\Str::uuid();
        $barCategoryId = (string) \Illuminate\Support\Str::uuid();

        $updated = $service->update($branch, [
            'printing_settings' => [
                'kitchen' => ['enabled' => true, 'category_ids' => [$kitchenCategoryId], 'auto_print' => true, 'copies' => 1, 'paper_size' => '80mm'],
                'bar' => ['enabled' => true, 'category_ids' => [$barCategoryId], 'auto_print' => true, 'copies' => 2, 'paper_size' => '58mm'],
            ],
        ]);

        $json = (new BranchResource($updated))->response()->getData(true);
        $this->assertTrue($json['data']['printing_settings']['kitchen']['enabled']);
        $this->assertSame([$kitchenCategoryId], $json['data']['printing_settings']['kitchen']['category_ids']);
        $this->assertSame(2, $json['data']['printing_settings']['bar']['copies']);
        // Untouched roles still fall back to their defaults.
        $this->assertFalse($json['data']['printing_settings']['labels']['enabled']);
    }

    public function test_another_branchs_printing_settings_are_independent(): void
    {
        [$tenantA, $ownerA] = $this->makeTenantWithOwner('TenantA');
        Auth::login($ownerA);
        $service = $this->app->make(BranchService::class);
        $branchA = $service->create(['name' => 'Branch A', 'address_line1' => '1 St', 'city' => 'PP'], new Request());
        $branchB = $service->create(['name' => 'Branch B', 'address_line1' => '2 St', 'city' => 'PP'], new Request());

        $service->update($branchA, ['printing_settings' => ['kitchen' => ['enabled' => true]]]);

        $jsonA = (new BranchResource($branchA->fresh()))->response()->getData(true);
        $jsonB = (new BranchResource($branchB->fresh()))->response()->getData(true);

        $this->assertTrue($jsonA['data']['printing_settings']['kitchen']['enabled']);
        $this->assertFalse($jsonB['data']['printing_settings']['kitchen']['enabled']);
    }
}
