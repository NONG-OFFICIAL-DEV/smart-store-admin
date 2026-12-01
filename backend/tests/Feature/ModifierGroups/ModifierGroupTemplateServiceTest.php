<?php

namespace Tests\Feature\ModifierGroups;

use App\Models\BusinessType;
use App\Models\ModifierGroupTemplate;
use App\Models\ModifierOptionTemplate;
use App\Services\ModifierGroupTemplateService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Covers ModifierGroupTemplateService — the platform (super-admin) half of
 * the modifier group template system, mirroring CategoryTemplateServiceTest.
 * No TenantScope here at all (templates are global, not tenant-owned); the
 * real access control is route-level ('superadmin' middleware in
 * routes/api.php — not re-tested here since it's a plain middleware
 * string, not service logic). The per-tenant copy/price-customization
 * invariant is covered in ModifierGroupServiceTest instead, since that's
 * where createFromTemplate() lives.
 */
class ModifierGroupTemplateServiceTest extends TestCase
{
    use RefreshDatabase;

    private function baseAttributes(array $overrides = []): array
    {
        return array_merge([
            'name' => 'Ice Level',
            'name_km' => null,
            'selection_type' => 'single',
            'max_selections' => null,
            'is_required' => false,
            'allow_custom_value' => false,
            'custom_suffix' => null,
            'is_active' => true,
            'sort_order' => 0,
            'options' => [
                ['name' => 'Normal Ice', 'price_adjustment' => 0, 'is_default' => true],
            ],
        ], $overrides);
    }

    public function test_create_syncs_business_types_and_option_templates(): void
    {
        $restaurant = BusinessType::firstOrCreate(['code' => 'RESTAURANT'], ['name' => 'Restaurant']);
        $mart = BusinessType::firstOrCreate(['code' => 'MART'], ['name' => 'Mart']);
        $service = $this->app->make(ModifierGroupTemplateService::class);

        $template = $service->create($this->baseAttributes([
            'options' => [
                ['name' => 'Normal Ice', 'price_adjustment' => 0, 'is_default' => true],
                ['name' => 'Less Ice', 'price_adjustment' => 0.1, 'is_default' => false],
            ],
        ]), [$restaurant->id, $mart->id]);

        $this->assertCount(2, $template->businessTypes);
        $this->assertCount(2, $template->optionTemplates);
        $this->assertSame('0.10', $template->optionTemplates->firstWhere('name', 'Less Ice')->price_adjustment);
    }

    public function test_update_can_change_business_types(): void
    {
        $restaurant = BusinessType::firstOrCreate(['code' => 'RESTAURANT'], ['name' => 'Restaurant']);
        $mart = BusinessType::firstOrCreate(['code' => 'MART'], ['name' => 'Mart']);
        $service = $this->app->make(ModifierGroupTemplateService::class);
        $template = $service->create($this->baseAttributes(), [$restaurant->id]);

        $updated = $service->update($template, $this->baseAttributes(), [$mart->id]);

        $this->assertCount(1, $updated->businessTypes);
        $this->assertSame($mart->id, $updated->businessTypes->first()->id);
    }

    public function test_update_with_no_business_type_ids_key_leaves_associations_untouched(): void
    {
        $restaurant = BusinessType::firstOrCreate(['code' => 'RESTAURANT'], ['name' => 'Restaurant']);
        $service = $this->app->make(ModifierGroupTemplateService::class);
        $template = $service->create($this->baseAttributes(), [$restaurant->id]);

        // null (not an empty array) means "business_type_ids wasn't sent at
        // all" — same distinction StoreModifierGroupTemplateRequest relies on.
        $updated = $service->update($template, ['name' => 'Renamed'], null);

        $this->assertSame('Renamed', $updated->name);
        $this->assertCount(1, $updated->businessTypes);
    }

    public function test_update_with_no_options_key_leaves_option_templates_untouched(): void
    {
        $service = $this->app->make(ModifierGroupTemplateService::class);
        $template = $service->create($this->baseAttributes());

        // No 'options' key in the update payload at all — the existing
        // choice must survive untouched, same null-vs-absent distinction
        // as business_type_ids above.
        $updated = $service->update($template, ['name' => 'Renamed']);

        $this->assertSame('Renamed', $updated->name);
        $this->assertCount(1, $updated->optionTemplates);
        $this->assertSame('Normal Ice', $updated->optionTemplates->first()->name);
    }

    public function test_list_filters_by_business_type(): void
    {
        $restaurant = BusinessType::firstOrCreate(['code' => 'RESTAURANT'], ['name' => 'Restaurant']);
        $mart = BusinessType::firstOrCreate(['code' => 'MART'], ['name' => 'Mart']);
        $service = $this->app->make(ModifierGroupTemplateService::class);

        $service->create($this->baseAttributes(['name' => 'Ice Level']), [$restaurant->id]);
        $service->create($this->baseAttributes(['name' => 'Pack Size']), [$mart->id]);

        $all = $service->list([]);
        $this->assertSame(2, $all->total());

        $restaurantOnly = $service->list(['business_type_id' => $restaurant->id]);
        $this->assertSame(1, $restaurantOnly->total());
        $this->assertSame('Ice Level', $restaurantOnly->items()[0]->name);
    }

    public function test_delete_removes_the_template_and_its_option_templates(): void
    {
        $service = $this->app->make(ModifierGroupTemplateService::class);
        $template = $service->create($this->baseAttributes([
            'options' => [
                ['name' => 'Normal Ice', 'price_adjustment' => 0, 'is_default' => true],
                ['name' => 'Less Ice', 'price_adjustment' => 0, 'is_default' => false],
            ],
        ]));
        $optionTemplateIds = $template->optionTemplates->pluck('id');

        $service->delete($template);

        $this->assertNull(ModifierGroupTemplate::find($template->id));
        $this->assertSame(0, ModifierOptionTemplate::whereIn('id', $optionTemplateIds)->count());
    }
}
