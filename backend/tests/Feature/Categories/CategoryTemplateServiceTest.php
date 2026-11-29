<?php

namespace Tests\Feature\Categories;

use App\Models\BusinessType;
use App\Models\CategoryTemplate;
use App\Services\CategoryTemplateService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Covers CategoryTemplateService — the platform (super-admin) half of the
 * hybrid category model. No TenantScope here at all (templates are
 * global, not tenant-owned); the real access control is route-level
 * ('superadmin' middleware in routes/api.php — not re-tested here since
 * it's a plain middleware string, not service logic).
 */
class CategoryTemplateServiceTest extends TestCase
{
    use RefreshDatabase;

    public function test_create_syncs_business_types(): void
    {
        $restaurant = BusinessType::firstOrCreate(['code' => 'RESTAURANT'], ['name' => 'Restaurant']);
        $mart = BusinessType::firstOrCreate(['code' => 'MART'], ['name' => 'Mart']);
        $service = $this->app->make(CategoryTemplateService::class);

        $template = $service->create(
            ['name' => 'Beverages', 'name_km' => 'ភេសជ្ជៈ', 'type' => 'drink'],
            [$restaurant->id, $mart->id]
        );

        $this->assertCount(2, $template->businessTypes);
    }

    public function test_update_can_change_business_types(): void
    {
        $restaurant = BusinessType::firstOrCreate(['code' => 'RESTAURANT'], ['name' => 'Restaurant']);
        $mart = BusinessType::firstOrCreate(['code' => 'MART'], ['name' => 'Mart']);
        $service = $this->app->make(CategoryTemplateService::class);
        $template = $service->create(['name' => 'Beverages'], [$restaurant->id]);

        $updated = $service->update($template, ['name' => 'Beverages'], [$mart->id]);

        $this->assertCount(1, $updated->businessTypes);
        $this->assertSame($mart->id, $updated->businessTypes->first()->id);
    }

    public function test_update_with_no_business_type_ids_key_leaves_associations_untouched(): void
    {
        $restaurant = BusinessType::firstOrCreate(['code' => 'RESTAURANT'], ['name' => 'Restaurant']);
        $service = $this->app->make(CategoryTemplateService::class);
        $template = $service->create(['name' => 'Beverages'], [$restaurant->id]);

        // null (not an empty array) means "business_type_ids wasn't sent
        // at all" — the controller only passes null when the request key
        // is absent, same distinction StoreCategoryTemplateRequest relies on.
        $updated = $service->update($template, ['name' => 'Drinks'], null);

        $this->assertSame('Drinks', $updated->name);
        $this->assertCount(1, $updated->businessTypes);
    }

    public function test_list_filters_by_business_type(): void
    {
        $restaurant = BusinessType::firstOrCreate(['code' => 'RESTAURANT'], ['name' => 'Restaurant']);
        $mart = BusinessType::firstOrCreate(['code' => 'MART'], ['name' => 'Mart']);
        $service = $this->app->make(CategoryTemplateService::class);

        $service->create(['name' => 'Beverages'], [$restaurant->id]);
        $service->create(['name' => 'Groceries'], [$mart->id]);

        $all = $service->list([]);
        $this->assertSame(2, $all->total());

        $restaurantOnly = $service->list(['business_type_id' => $restaurant->id]);
        $this->assertSame(1, $restaurantOnly->total());
        $this->assertSame('Beverages', $restaurantOnly->items()[0]->name);
    }

    public function test_delete_removes_the_template(): void
    {
        $service = $this->app->make(CategoryTemplateService::class);
        $template = $service->create(['name' => 'Beverages']);

        $service->delete($template);

        $this->assertNull(CategoryTemplate::find($template->id));
    }
}
