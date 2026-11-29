<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * One-time backfill for the hybrid category model: categories.tenant_id
 * (a real column now) is populated from the OLD category_tenant pivot —
 * except category_tenant turned out not to be fully trustworthy on its
 * own (some products reference a category whose tenant was never
 * actually linked via category_tenant at all), so the real source of
 * truth used here is the UNION of (a) category_tenant links and (b) the
 * distinct tenant_id values of products that actually point at the
 * category.
 *
 * For each category:
 *   - union is empty (no tenant link, no product)      -> archive in
 *     place (is_active = false, tenant_id stays NULL). Nothing
 *     references it, so there's nothing to lose.
 *   - union has exactly one tenant                      -> backfill
 *     tenant_id directly, same row, no copy needed.
 *   - union has more than one tenant                    -> the row
 *     becomes the first tenant's (category_tenant's own order wins if
 *     it was linked at all, so an explicit old link is preferred over a
 *     merely-inferred one); a REAL copy (new row, new id) is created for
 *     every other tenant, and that tenant's own products are repointed
 *     from the old shared id to their copy's new id. This is the step
 *     that actually eliminates the old "shared row" bug (e.g. the
 *     historical "Ice coffee" row 3 different tenants all edited).
 */
class FixOrphanedCategoryTenants extends Command
{
    protected $signature = 'categories:fix-orphaned-tenants {--dry-run}';

    protected $description = 'Backfill categories.tenant_id from category_tenant + product ownership, splitting any category shared by more than one tenant into real per-tenant copies.';

    public function handle(): int
    {
        $dryRun = (bool) $this->option('dry-run');

        $categories = DB::table('categories')->select('id', 'name')->get();

        if ($categories->isEmpty()) {
            $this->info('No categories found.');

            return self::SUCCESS;
        }

        foreach ($categories as $category) {
            $this->fixCategory($category, $dryRun);
        }

        return self::SUCCESS;
    }

    private function fixCategory(object $category, bool $dryRun): void
    {
        $tenantLinks = DB::table('category_tenant')
            ->where('category_id', $category->id)
            ->pluck('tenant_id')
            ->all();

        $productTenants = DB::table('products')
            ->where('category_id', $category->id)
            ->whereNotNull('tenant_id')
            ->distinct()
            ->pluck('tenant_id')
            ->all();

        // category_tenant's own order wins (an explicit old link is
        // preferred as the "primary" owner over a merely-inferred one),
        // then any product tenant not already included.
        $union = array_values(array_unique(array_merge($tenantLinks, $productTenants)));

        if (empty($union)) {
            $this->line("'{$category->name}' ({$category->id}) has no tenant link and no product — archiving.");
            if (!$dryRun) {
                DB::table('categories')->where('id', $category->id)->update(['is_active' => false]);
            }

            return;
        }

        if (count($union) === 1) {
            $this->info("'{$category->name}' ({$category->id}) belongs to exactly one tenant — backfilling tenant_id.");
            if (!$dryRun) {
                DB::table('categories')->where('id', $category->id)->update(['tenant_id' => $union[0]]);
            }

            return;
        }

        $primary = $union[0];
        $others = array_slice($union, 1);
        $this->warn("'{$category->name}' ({$category->id}) is shared by " . count($union) . ' tenants — splitting into real per-tenant copies.');

        if ($dryRun) {
            $this->line("  would keep this row for tenant {$primary}");
            foreach ($others as $tenantId) {
                $this->line("  would clone a new row for tenant {$tenantId} and repoint its products");
            }

            return;
        }

        DB::transaction(function () use ($category, $primary, $others) {
            DB::table('categories')->where('id', $category->id)->update(['tenant_id' => $primary]);

            $source = (array) DB::table('categories')->where('id', $category->id)->first();
            unset($source['id'], $source['tenant_id'], $source['template_id'], $source['created_at'], $source['updated_at']);

            foreach ($others as $tenantId) {
                $newId = (string) Str::uuid();
                DB::table('categories')->insert(array_merge($source, [
                    'id' => $newId,
                    'tenant_id' => $tenantId,
                    'template_id' => null,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]));

                $moved = DB::table('products')
                    ->where('category_id', $category->id)
                    ->where('tenant_id', $tenantId)
                    ->update(['category_id' => $newId]);

                $this->line("  cloned -> {$newId} for tenant {$tenantId} ({$moved} product(s) repointed)");
            }
        });
    }
}
