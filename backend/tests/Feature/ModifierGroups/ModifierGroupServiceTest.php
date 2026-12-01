<?php

namespace Tests\Feature\ModifierGroups;

use App\Http\Controllers\Api\ModifierGroupController;
use App\Models\Category;
use App\Models\ModifierGroup;
use App\Models\ModifierGroupTemplate;
use App\Models\Product;
use App\Models\Tenant;
use App\Models\User;
use App\Services\ModifierGroupService;
use App\Services\ModifierGroupTemplateService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Tests\TestCase;

/**
 * Covers the ModifierGroup resource's Repository/Service migration (see
 * .claude/skills/migrate-resource-to-repository). The products/{product}/
 * modifier-groups route pointed at a controller method (byProduct) that
 * didn't exist at all.
 */
class ModifierGroupServiceTest extends TestCase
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

    public function test_a_tenant_owner_only_sees_their_own_modifier_groups(): void
    {
        [$tenantA, $ownerA] = $this->makeTenantWithOwner('TenantA');
        [$tenantB, $ownerB] = $this->makeTenantWithOwner('TenantB');

        Auth::login($ownerA);
        $service = $this->app->make(ModifierGroupService::class);
        $service->create(['name' => 'Size'], new Request());

        Auth::login($ownerB);
        $service->create(['name' => 'Toppings'], new Request());

        Auth::login($ownerA);
        $this->assertSame(1, $service->list([])->total());
    }

    public function test_create_assigns_the_resolved_tenant_id_not_a_spoofed_one(): void
    {
        [$tenantA, $ownerA] = $this->makeTenantWithOwner('TenantA');
        [$tenantB] = $this->makeTenantWithOwner('TenantB');

        Auth::login($ownerA);
        $service = $this->app->make(ModifierGroupService::class);
        $group = $service->create(['name' => 'Size', 'tenant_id' => $tenantB->id], new Request());

        $this->assertSame($tenantA->id, $group->tenant_id);
    }

    public function test_update_and_delete_go_through_the_repository(): void
    {
        [$tenantA, $ownerA] = $this->makeTenantWithOwner('TenantA');
        Auth::login($ownerA);
        $service = $this->app->make(ModifierGroupService::class);
        $group = $service->create(['name' => 'Size'], new Request());

        $updated = $service->update($group, ['is_required' => true]);
        $this->assertTrue($updated->is_required);

        $service->delete($group);
        $this->assertNull(ModifierGroup::find($group->id));
    }

    public function test_by_product_returns_this_products_modifier_groups(): void
    {
        [$tenantA, $ownerA] = $this->makeTenantWithOwner('TenantA');
        Auth::login($ownerA);

        $category = Category::create(['name' => 'Drinks']);
        $product = Product::create(['tenant_id' => $tenantA->id, 'category_id' => $category->id, 'name' => 'Latte']);
        $group = ModifierGroup::create(['tenant_id' => $tenantA->id, 'name' => 'Size']);
        $product->modifierGroups()->sync([$group->id]);

        $controller = $this->app->make(ModifierGroupController::class);
        $response = $controller->byProduct($product);

        $data = $response->getData(true)['data'];
        $this->assertCount(1, $data);
        $this->assertSame($group->id, $data[0]['id']);
    }

    public function test_create_from_template_copies_group_and_options_and_never_gets_overwritten_by_a_template_edit(): void
    {
        [$tenantA, $ownerA] = $this->makeTenantWithOwner('TenantA');
        Auth::login($ownerA);

        $templateService = $this->app->make(ModifierGroupTemplateService::class);
        $template = $templateService->create([
            'name' => 'Ice Level',
            'name_km' => null,
            'selection_type' => 'single',
            'max_selections' => null,
            'is_required' => true,
            'allow_custom_value' => false,
            'custom_suffix' => null,
            'is_active' => true,
            'sort_order' => 0,
            'options' => [
                ['name' => 'Normal Ice', 'price_adjustment' => 0, 'is_default' => true],
                ['name' => 'Less Ice', 'price_adjustment' => 0, 'is_default' => false],
            ],
        ]);

        $groupService = $this->app->make(ModifierGroupService::class);
        $group = $groupService->createFromTemplate($template, new Request());

        $this->assertSame($tenantA->id, $group->tenant_id);
        $this->assertSame($template->id, $group->template_id);
        $this->assertSame('Ice Level', $group->name);
        $this->assertSame(1, $group->min_selections); // derived from is_required
        $this->assertCount(2, $group->options);
        $option = $group->options->firstWhere('name', 'Normal Ice');
        $this->assertSame('0.00', $option->price_adjustment);
        $this->assertSame($template->optionTemplates->firstWhere('name', 'Normal Ice')->id, $option->template_id);

        // Editing the template afterward must never retroactively touch
        // what's already been copied.
        $optionTemplate = $template->optionTemplates->firstWhere('name', 'Normal Ice');
        $templateService->update($template, [
            'name' => 'Renamed Template',
            'options' => [
                ['id' => $optionTemplate->id, 'name' => 'Renamed Option', 'price_adjustment' => 9.99, 'is_default' => true],
            ],
        ]);

        $this->assertSame('Ice Level', $group->fresh()->name);
        $this->assertSame('Normal Ice', $option->fresh()->name);
        $this->assertSame('0.00', $option->fresh()->price_adjustment);
    }

    public function test_tenant_can_customize_price_on_a_copied_option_independently_of_the_template_and_other_tenants(): void
    {
        [, $ownerA] = $this->makeTenantWithOwner('TenantA');
        [, $ownerB] = $this->makeTenantWithOwner('TenantB');

        Auth::login($ownerA);
        $templateService = $this->app->make(ModifierGroupTemplateService::class);
        $template = $templateService->create([
            'name' => 'Sugar Level',
            'selection_type' => 'single',
            'is_required' => false,
            'options' => [
                ['name' => '0%', 'price_adjustment' => 0, 'is_default' => true],
            ],
        ]);

        $groupService = $this->app->make(ModifierGroupService::class);

        $groupA = $groupService->createFromTemplate($template, new Request());
        $optionA = $groupA->options->first();

        Auth::login($ownerB);
        $groupB = $groupService->createFromTemplate($template, new Request());
        $optionB = $groupB->options->first();

        Auth::login($ownerA);
        $groupService->update($groupA, [
            'options' => [
                ['id' => $optionA->id, 'name' => '0%', 'price_adjustment' => 0.50, 'is_default' => true],
            ],
        ]);

        $this->assertSame('0.50', $optionA->fresh()->price_adjustment);
        $this->assertSame('0.00', $optionB->fresh()->price_adjustment);
        $this->assertSame('0.00', ModifierGroupTemplate::find($template->id)->optionTemplates->first()->price_adjustment);
    }
}
